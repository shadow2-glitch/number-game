(function () {
    'use strict';

    var lobby = document.getElementById('lobby');
    var button = document.getElementById('mic-button');
    var status = document.getElementById('mic-status');
    var audioBox = document.getElementById('voice-audio');
    if (!lobby || !button || !status || !audioBox) { return; }

    var code = lobby.getAttribute('data-code')
        || new URLSearchParams(window.location.search).get('code') || '';
    var token = '';
    try { token = sessionStorage.getItem('tnc:room:' + code + ':token') || ''; } catch (error) { token = ''; }

    var localStream = null;
    var enabled = false;
    var busy = false;
    var latestState = null;
    var peers = new Map();
    var lastSignalId = 0;
    var signalTimer = null;
    var signalPolling = false;

    function setStatus(message) {
        status.textContent = message;
    }

    function api(path, options) {
        var config = options || {};
        var headers = Object.assign(
            { 'Content-Type': 'application/json', 'X-Player-Token': token },
            config.headers || {}
        );

        return fetch('/api' + path, {
            method: config.method || 'GET',
            headers: headers,
            body: config.body,
        }).then(function (response) {
            return response.json().catch(function () { return {}; }).then(function (data) {
                if (!response.ok) {
                    var message = (data.error && data.error.message) || 'Voice request failed.';
                    throw new Error(message);
                }
                return data;
            });
        });
    }

    function setButton() {
        button.textContent = enabled ? 'Mic on' : 'Mic off';
        button.setAttribute('aria-pressed', enabled ? 'true' : 'false');
        button.classList.toggle('is-on', enabled);
    }

    function closePeer(playerId) {
        var peer = peers.get(playerId);
        if (!peer) { return; }
        if (peer.audio) { peer.audio.remove(); }
        try { peer.pc.close(); } catch (error) { /* Already closed. */ }
        peers.delete(playerId);
    }

    function closeAllPeers() {
        Array.from(peers.keys()).forEach(closePeer);
    }

    function ensurePeer(playerId) {
        var existing = peers.get(playerId);
        if (existing) { return existing; }

        var pc = new RTCPeerConnection({
            iceServers: [{ urls: 'stun:stun.l.google.com:19302' }],
        });

        var peer = { pc: pc, audio: null, offerSent: false, pendingIce: [] };
        peers.set(playerId, peer);

        pc.onicecandidate = function (event) {
            if (event.candidate) {
                sendSignal(playerId, 'ice', event.candidate.toJSON()).catch(function () {});
            }
        };

        pc.ontrack = function (event) {
            if (!peer.audio) {
                peer.audio = document.createElement('audio');
                peer.audio.autoplay = true;
                audioBox.appendChild(peer.audio);
            }
            if (event.streams && event.streams[0]) {
                peer.audio.srcObject = event.streams[0];
            }
        };

        if (localStream) {
            localStream.getTracks().forEach(function (track) {
                pc.addTrack(track, localStream);
            });
        }

        return peer;
    }

    function sendSignal(toPlayerId, type, payload) {
        return api('/rooms/' + encodeURIComponent(code) + '/signals', {
            method: 'POST',
            body: JSON.stringify({ toPlayerId: toPlayerId, type: type, payload: payload }),
        });
    }

    async function flushIce(peer) {
        while (peer.pendingIce.length) {
            var candidate = peer.pendingIce.shift();
            try { await peer.pc.addIceCandidate(candidate); } catch (error) { /* Stale candidate. */ }
        }
    }

    async function processSignal(signal) {
        var peer = ensurePeer(signal.fromPlayerId);

        if (signal.type === 'offer') {
            if (peer.pc.signalingState !== 'stable') { return; }
            await peer.pc.setRemoteDescription(signal.payload);
            await flushIce(peer);
            var answer = await peer.pc.createAnswer();
            await peer.pc.setLocalDescription(answer);
            await sendSignal(signal.fromPlayerId, 'answer', peer.pc.localDescription.toJSON());
            return;
        }

        if (signal.type === 'answer') {
            if (peer.pc.signalingState !== 'have-local-offer') { return; }
            await peer.pc.setRemoteDescription(signal.payload);
            await flushIce(peer);
            return;
        }

        if (signal.type === 'ice') {
            var candidate = new RTCIceCandidate(signal.payload);
            if (peer.pc.remoteDescription) {
                await peer.pc.addIceCandidate(candidate).catch(function () {});
            } else {
                peer.pendingIce.push(candidate);
            }
        }
    }

    async function pollSignals() {
        if (!enabled || signalPolling) { return; }
        signalPolling = true;
        try {
            var data = await api('/rooms/' + encodeURIComponent(code) + '/signals?after=' + lastSignalId);
            for (var i = 0; i < data.signals.length; i += 1) {
                lastSignalId = Math.max(lastSignalId, data.signals[i].id);
                await processSignal(data.signals[i]);
            }
        } catch (error) {
            setStatus('Voice signaling unavailable');
        } finally {
            signalPolling = false;
        }
    }

    async function syncPeers(state) {
        latestState = state;
        if (!enabled || !localStream || !state || !state.players) { return; }

        var me = state.players.find(function (player) { return player.you; });
        if (!me) { return; }

        var activeIds = new Set();
        for (var i = 0; i < state.players.length; i += 1) {
            var player = state.players[i];
            if (player.id === me.id || !player.micEnabled || !player.connected) { continue; }
            activeIds.add(player.id);

            var peer = ensurePeer(player.id);
            if (me.id < player.id && !peer.offerSent && peer.pc.signalingState === 'stable') {
                peer.offerSent = true;
                try {
                    await peer.pc.setLocalDescription(await peer.pc.createOffer());
                    await sendSignal(player.id, 'offer', peer.pc.localDescription.toJSON());
                } catch (error) {
                    peer.offerSent = false;
                }
            }
        }

        Array.from(peers.keys()).forEach(function (playerId) {
            if (!activeIds.has(playerId)) { closePeer(playerId); }
        });
    }

    async function fetchState() {
        var state = await api('/rooms/' + encodeURIComponent(code) + '/state');
        await syncPeers(state);
    }

    async function setMicEnabled(value) {
        return api('/rooms/' + encodeURIComponent(code) + '/mic', {
            method: 'POST',
            body: JSON.stringify({ enabled: value }),
        });
    }

    async function enableVoice() {
        if (!token) {
            setStatus('Join the room first');
            return;
        }
        if (!navigator.mediaDevices || !navigator.mediaDevices.getUserMedia || typeof RTCPeerConnection === 'undefined') {
            setStatus('Microphone unavailable here');
            return;
        }

        localStream = await navigator.mediaDevices.getUserMedia({ audio: true });
        await setMicEnabled(true);
        enabled = true;
        setButton();
        setStatus('Voice on');
        signalTimer = window.setInterval(pollSignals, 1200);
        await fetchState().catch(function () {});
        pollSignals();
    }

    async function disableVoice() {
        enabled = false;
        if (signalTimer) {
            window.clearInterval(signalTimer);
            signalTimer = null;
        }
        closeAllPeers();
        if (localStream) {
            localStream.getTracks().forEach(function (track) { track.stop(); });
            localStream = null;
        }
        setButton();
        setStatus('Voice chat');
        await setMicEnabled(false).catch(function () {});
    }

    window.addEventListener('tnc:room-state', function (event) {
        syncPeers(event.detail).catch(function () {});
    });

    button.addEventListener('click', async function () {
        if (busy) { return; }
        busy = true;
        button.disabled = true;
        try {
            if (enabled) {
                await disableVoice();
            } else {
                await enableVoice();
            }
        } catch (error) {
            if (localStream && !enabled) {
                localStream.getTracks().forEach(function (track) { track.stop(); });
                localStream = null;
            }
            setButton();
            setStatus(error && error.name === 'NotAllowedError' ? 'Microphone permission denied' : (error.message || 'Microphone unavailable'));
        } finally {
            busy = false;
            button.disabled = false;
            setButton();
        }
    });

    setButton();
})();
