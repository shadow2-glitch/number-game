(function () {
    'use strict';

    var SETTINGS_KEY = 'tnc:settings';
    var DEFAULT_SETTINGS = {
        difficulty: 'balanced',
        players: 3,
        numbers: 3,
        time_limit: 30,
        target_limit: 20,
        operations: ['+', '-', '*'],
        required_operations: 'at_least_two',
        win_condition: 'score',
        win_value: 10,
    };

    function accountToken() {
        try { return localStorage.getItem('tnc:account_token') || ''; } catch (error) { return ''; }
    }

    function tokenKey(code) { return 'tnc:room:' + code + ':token'; }
    function hostKey(code) { return 'tnc:room:' + code + ':host'; }
    function nameKey(code) { return 'tnc:room:' + code + ':name'; }

    function storedSettings() {
        try {
            var raw = sessionStorage.getItem(SETTINGS_KEY);
            if (!raw) { return Object.assign({}, DEFAULT_SETTINGS); }
            return Object.assign({}, DEFAULT_SETTINGS, JSON.parse(raw));
        } catch (error) {
            return Object.assign({}, DEFAULT_SETTINGS);
        }
    }

    function api(path, options) {
        var config = options || {};
        var headers = Object.assign({ 'Content-Type': 'application/json' }, config.headers || {});

        return fetch('/api' + path, {
            method: config.method || 'GET',
            headers: headers,
            body: config.body,
        }).then(function (response) {
            return response.json().catch(function () { return {}; }).then(function (data) {
                if (!response.ok) {
                    var message = (data.error && data.error.message) || 'The request could not be completed.';
                    throw new Error(message);
                }
                return data;
            });
        });
    }

    function notice(element, message, variant) {
        if (!element) { return; }
        element.textContent = message;
        element.className = 'notice' + (variant ? ' notice--' + variant : '');
        element.hidden = false;
    }

    function hide(element) {
        if (element) { element.hidden = true; }
    }

    function currentCode() {
        return new URLSearchParams(window.location.search).get('code') || '';
    }

    function selectedAvatar(form) {
        var checked = form ? form.querySelector('input[name="avatar"]:checked') : null;
        return checked ? checked.value : 'blue';
    }

    function playSound(kind) {
        if (window.TncSound) { window.TncSound.play(kind); }
    }

    /* Settings screen */
    var settingsForm = document.getElementById('settings-form');
    if (settingsForm) {
        var saved = storedSettings();
        Object.keys(saved).forEach(function (key) {
            var field = settingsForm.elements[key];
            if (field && !Array.prototype.slice.call(field).some) {
                if (field.type === 'checkbox') { field.checked = Boolean(saved[key] && saved[key].length); }
                else if (field.value !== undefined) { field.value = saved[key]; }
            }
        });

        Array.prototype.forEach.call(settingsForm.querySelectorAll('input[name="operations[]"]'), function (box) {
            box.checked = saved.operations.indexOf(box.value) !== -1;
        });

        var winCondition = document.getElementById('win_condition');
        var winValue = document.getElementById('win_value');

        function filterWinValues() {
            if (!winCondition || !winValue) { return; }
            var allowed = winCondition.value === 'score' ? ['5', '10', '15', '20'] : ['3', '5', '10'];
            Array.prototype.forEach.call(winValue.options, function (option) {
                option.disabled = allowed.indexOf(option.value) === -1;
            });
            if (allowed.indexOf(winValue.value) === -1) { winValue.value = allowed[0]; }
        }

        if (winCondition) { winCondition.addEventListener('change', filterWinValues); }
        filterWinValues();

        settingsForm.addEventListener('submit', function (event) {
            event.preventDefault();
            var operations = Array.prototype.map.call(
                settingsForm.querySelectorAll('input[name="operations[]"]:checked'),
                function (box) { return box.value; }
            );

            var data = {
                difficulty: settingsForm.elements.difficulty.value,
                players: parseInt(settingsForm.elements.players.value, 10),
                numbers: parseInt(settingsForm.elements.numbers.value, 10),
                time_limit: parseInt(settingsForm.elements.time_limit.value, 10),
                target_limit: parseInt(settingsForm.elements.target_limit.value, 10),
                operations: operations,
                required_operations: settingsForm.elements.required_operations.value,
                win_condition: settingsForm.elements.win_condition.value,
                win_value: parseInt(settingsForm.elements.win_value.value, 10),
            };

            sessionStorage.setItem(SETTINGS_KEY, JSON.stringify(data));

            var roomCode = currentCode();
            var roomToken = roomCode ? sessionStorage.getItem(tokenKey(roomCode)) : '';
            var savedBox = document.getElementById('settings-saved');

            if (roomCode && roomToken) {
                api('/rooms/' + encodeURIComponent(roomCode) + '/settings', {
                    method: 'POST',
                    headers: { 'X-Player-Token': roomToken },
                    body: JSON.stringify({ settings: data }),
                }).then(function () {
                    notice(savedBox, 'Room settings saved.');
                }).catch(function (error) {
                    notice(savedBox, error.message, 'error');
                });
            } else {
                notice(savedBox, 'Settings saved. Create a room to use them.');
            }
        });
    }

    /* Create screen */
    var createForm = document.getElementById('create-form');
    if (createForm) {
        createForm.addEventListener('submit', function (event) {
            event.preventDefault();
            var nameField = document.getElementById('host');
            var errorBox = document.getElementById('multiplayer-error');
            hide(errorBox);

            var accountHeader = accountToken() ? { 'X-Account-Token': accountToken() } : {};
            api('/rooms', {
                method: 'POST',
                headers: accountHeader,
                body: JSON.stringify({ name: nameField.value.trim(), avatar: selectedAvatar(createForm), settings: storedSettings() }),
            }).then(function (data) {
                sessionStorage.setItem(tokenKey(data.code), data.token);
                sessionStorage.setItem(hostKey(data.code), data.isHost ? '1' : '0');
                sessionStorage.setItem(nameKey(data.code), data.name);
                window.location.href = '/lobby?code=' + encodeURIComponent(data.code);
            }).catch(function (error) {
                notice(errorBox, error.message, 'error');
            });
        });
    }

    /* Join screen */
    var joinForm = document.getElementById('join-form');
    if (joinForm) {
        var urlCode = currentCode();
        if (urlCode) { document.getElementById('code').value = urlCode; }

        joinForm.addEventListener('submit', function (event) {
            event.preventDefault();
            var code = document.getElementById('code').value.trim().toUpperCase();
            var name = document.getElementById('player').value.trim();
            var errorBox = document.getElementById('multiplayer-error');
            hide(errorBox);

            var joinAccountHeader = accountToken() ? { 'X-Account-Token': accountToken() } : {};
            api('/rooms/' + encodeURIComponent(code) + '/join', {
                method: 'POST',
                headers: joinAccountHeader,
                body: JSON.stringify({ name: name, avatar: selectedAvatar(joinForm) }),
            }).then(function (data) {
                sessionStorage.setItem(tokenKey(data.code), data.token);
                sessionStorage.setItem(hostKey(data.code), data.isHost ? '1' : '0');
                sessionStorage.setItem(nameKey(data.code), data.name);
                window.location.href = '/lobby?code=' + encodeURIComponent(data.code);
            }).catch(function (error) {
                notice(errorBox, error.message, 'error');
            });
        });
    }

    /* Lobby screen */
    var lobby = document.getElementById('lobby');
    if (!lobby) { return; }

    var code = lobby.getAttribute('data-code') || currentCode();
    var token = sessionStorage.getItem(tokenKey(code));
    var statusBox = document.getElementById('lobby-status');
    var errorBox = document.getElementById('multiplayer-error');
    var playersBox = document.getElementById('lobby-players');
    var countdownBox = document.getElementById('countdown');
    var countdownValue = document.getElementById('countdown-value');
    var gamePanel = document.getElementById('game-panel');
    var targetValue = document.getElementById('target-number');
    var numbersBox = document.getElementById('private-numbers');
    var answerForm = document.getElementById('answer-form');
    var answerField = document.getElementById('expression');
    var builder = window.TncExpressionBuilder ? window.TncExpressionBuilder.attach({
        input: answerField,
        stage: numbersBox,
        preview: document.getElementById('expression-preview'),
        getTarget: function () { return Number(targetValue.textContent); },
    }) : null;
    var answerResult = document.getElementById('answer-result');
    var hostControls = document.getElementById('host-controls');
    var hostGameControls = document.getElementById('host-game-controls');
    var cancelButton = document.getElementById('cancel-button');
    var endButton = document.getElementById('end-button');
    var historyButton = document.getElementById('history-button');
    var historyList = document.getElementById('history-list');
    var startButton = document.getElementById('start-button');
    var settingsLink = document.getElementById('settings-link');
    var leaveButton = document.getElementById('leave-button');
    var quitButton = document.getElementById('quit-button');
    var readyControls = document.getElementById('ready-controls');
    var readyButton = document.getElementById('ready-button');
    var roundPopup = document.getElementById('round-popup');
    var popupSummary = document.getElementById('round-popup-summary');
    var popupResults = document.getElementById('round-popup-results');
    var popupReadyButton = document.getElementById('popup-ready-button');
    var popupCloseButton = document.getElementById('popup-close-button');
    var popupReadyStatus = document.getElementById('popup-ready-status');
    var latestYou = null;
    var latestStatus = '';
    var popupShownKey = '';
    var scoreboardBox = document.getElementById('scoreboard');
    var scoreboardList = document.getElementById('scoreboard-list');
    var resultsBox = document.getElementById('round-results');
    var roundSummary = document.getElementById('round-summary');
    var resultsList = document.getElementById('round-results-list');
    var winnerBox = document.getElementById('winner-banner');
    var winnerName = document.getElementById('winner-name');
    var winnerReason = document.getElementById('winner-reason');
    var pollTimer = null;
    var clockOffset = 0;
    var endsAt = 0;
    var polling = false;
    var lastWarningSecond = null;
    var lastRoundKey = null;
    var lastRoundSeen = false;
    var lastWinnerKey = '';

    if (!token) {
        notice(errorBox, 'This room is not registered on this device. Join again to continue.', 'error');
        notice(statusBox, 'Waiting for a player token.', 'info');
        return;
    }

    function renderPlayers(players) {
        playersBox.textContent = '';

        var title = document.createElement('h2');
        title.className = 'players-title';
        title.textContent = 'Players in this room';

        var list = document.createElement('ul');
        list.className = 'players';

        if (!players.length) {
            var empty = document.createElement('li');
            empty.className = 'players__empty';
            empty.textContent = 'No players have joined yet.';
            list.appendChild(empty);
        }

        players.forEach(function (player) {
            var row = document.createElement('li');
            row.className = 'player' + (player.connected ? '' : ' player--offline');

            var avatar = document.createElement('span');
            avatar.className = 'player__avatar avatar-' + (player.avatar || 'blue');
            avatar.setAttribute('aria-hidden', 'true');
            avatar.textContent = player.name.charAt(0).toUpperCase();

            var name = document.createElement('span');
            name.className = 'player__name';
            name.textContent = player.name;

            var score = document.createElement('span');
            score.className = 'player__score';
            score.textContent = (player.score || 0) + ' pts';

            var badges = document.createElement('span');
            badges.className = 'player__badges';
            if (player.host) {
                var host = document.createElement('span');
                host.className = 'badge';
                host.textContent = 'Host';
                badges.appendChild(host);
            }
            if (player.you) {
                var you = document.createElement('span');
                you.className = 'badge badge--you';
                you.textContent = 'You';
                badges.appendChild(you);
            }
            var state = document.createElement('span');
            state.className = 'player__status';
            state.textContent = (player.connected ? (player.submitted ? 'Answered' : 'Online') : 'Offline')
                + (player.ready ? ' · Ready' : '')
                + (player.micEnabled ? ' · Mic on' : '');
            badges.appendChild(state);

            row.appendChild(avatar);
            row.appendChild(name);
            row.appendChild(score);
            row.appendChild(badges);
            list.appendChild(row);
        });

        playersBox.appendChild(title);
        playersBox.appendChild(list);
    }

    function updateCountdown() {
        if (!endsAt) { return; }
        var remaining = Math.max(0, Math.ceil((endsAt - (Date.now() + clockOffset)) / 1000));
        var minutes = Math.floor(remaining / 60);
        var seconds = remaining % 60;
        countdownValue.textContent = String(minutes).padStart(2, '0') + ':' + String(seconds).padStart(2, '0');

        if (remaining > 0 && remaining <= 3 && remaining !== lastWarningSecond) {
            lastWarningSecond = remaining;
            playSound('warning');
        }
        if (remaining > 3) { lastWarningSecond = null; }
    }

    function renderHistory(data) {
        historyList.textContent = '';
        historyList.hidden = false;

        if (!data.rounds.length) {
            var empty = document.createElement('p');
            empty.className = 'card__subtitle';
            empty.textContent = 'No completed rounds yet.';
            historyList.appendChild(empty);
            return;
        }

        data.rounds.slice().reverse().forEach(function (round) {
            var card = document.createElement('div');
            card.className = 'result-row';

            var head = document.createElement('div');
            head.className = 'result-row__head';
            var title = document.createElement('strong');
            title.textContent = (round.kind === 'tiebreak' ? 'Tie-break' : 'Round ' + round.roundNumber)
                + ' · Target ' + round.target;
            var status = document.createElement('span');
            status.textContent = round.status;
            head.appendChild(title);
            head.appendChild(status);

            var meta = document.createElement('div');
            meta.className = 'result-row__meta';
            meta.textContent = (round.results || []).map(function (entry) {
                return entry.name + ': ' + (entry.submitted ? entry.expression + ' = ' + entry.value : 'no answer')
                    + ' (+' + entry.points + ')';
            }).join(' · ');

            card.appendChild(head);
            card.appendChild(meta);
            historyList.appendChild(card);
        });

        if (data.winner) {
            var winner = document.createElement('p');
            winner.className = 'card__subtitle';
            winner.textContent = 'Winner: ' + data.winner.name;
            historyList.appendChild(winner);
        }
    }

    function renderScoreboard(players) {
        scoreboardBox.textContent = '';

        var title = document.createElement('h2');
        title.className = 'players-title';
        title.textContent = 'Scoreboard';

        var list = document.createElement('ol');
        list.className = 'scoreboard__list';

        players.slice().sort(function (a, b) {
            return (b.score || 0) - (a.score || 0);
        }).forEach(function (player) {
            var row = document.createElement('li');
            row.className = 'scoreboard__item';

            var label = document.createElement('span');
            label.textContent = player.name + (player.you ? ' (you)' : '');

            var points = document.createElement('span');
            points.className = 'scoreboard__score';
            points.textContent = (player.score || 0) + ' pts';

            row.appendChild(label);
            row.appendChild(points);
            list.appendChild(row);
        });

        scoreboardBox.appendChild(title);
        scoreboardBox.appendChild(list);
        scoreboardBox.hidden = false;
    }

    function renderLastRound(round) {
        resultsList.textContent = '';

        if (!round) {
            resultsBox.hidden = true;
            return;
        }

        var kind = round.kind === 'tiebreak' ? 'Tie-break' : 'Round ' + round.roundNumber;
        roundSummary.textContent = kind + ' · Target ' + round.target
            + (round.status === 'cancelled' ? ' · Cancelled — no answers, replayed.' : '');

        (round.results || []).forEach(function (entry) {
            var row = document.createElement('li');
            row.className = 'result-row' + (entry.best ? ' result-row--best' : '');

            var head = document.createElement('div');
            head.className = 'result-row__head';

            var label = document.createElement('strong');
            label.textContent = entry.name;

            var points = document.createElement('span');
            points.textContent = '+' + (entry.points || 0) + ' pts';

            head.appendChild(label);
            head.appendChild(points);

            var meta = document.createElement('div');
            meta.className = 'result-row__meta';
            if (entry.submitted) {
                meta.textContent = entry.expression + ' = ' + entry.value
                    + ' · ' + (entry.outcome === 'exact' ? 'exact' : distanceText(entry.distance))
                    + (entry.best ? ' · best answer' : '');
            } else {
                meta.textContent = 'No answer submitted.';
            }
            if (entry.numbers && entry.numbers.length) {
                meta.textContent += ' · Numbers: ' + entry.numbers.join(', ');
            }

            row.appendChild(head);
            row.appendChild(meta);
            resultsList.appendChild(row);
        });

        resultsBox.hidden = false;
    }

    function roundKey(round) {
        return round ? round.roundNumber + ':' + round.kind + ':' + round.createdAt : '';
    }

    function renderRoundPopup(state) {
        var round = state.lastRound;
        if (!round || !roundPopup) { return; }

        var kind = round.kind === 'tiebreak' ? 'Tie-break round' : 'Round ' + round.roundNumber;
        popupSummary.textContent = kind + ' · Target ' + round.target
            + (round.status === 'cancelled' ? ' · Cancelled' : '')
            + (state.winner ? ' · Winner: ' + state.winner.name : '');

        popupResults.textContent = '';
        var totals = {};
        state.players.forEach(function (player) { totals[player.id] = player.score || 0; });
        (round.results || []).forEach(function (entry) {
            var row = document.createElement('div');
            row.className = 'round-popup__row' + (entry.best ? ' round-popup__row--best' : '');

            var head = document.createElement('div');
            head.className = 'round-popup__head';
            var label = document.createElement('strong');
            label.textContent = entry.name;
            var points = document.createElement('span');
            points.textContent = '+' + entry.points + ' pts';
            head.appendChild(label);
            head.appendChild(points);

            var meta = document.createElement('div');
            meta.className = 'round-popup__meta';
            meta.textContent = (entry.submitted
                ? entry.expression + ' = ' + entry.value
                : 'No answer submitted.')
                + (entry.numbers && entry.numbers.length ? ' · Numbers: ' + entry.numbers.join(', ') : '');
            if (entry.best) { meta.textContent += ' · best answer'; }
            if (totals[entry.playerId] !== undefined) { meta.textContent += ' · Total ' + totals[entry.playerId] + ' pts'; }

            row.appendChild(head);
            row.appendChild(meta);
            popupResults.appendChild(row);
        });

        var readyCount = state.players.filter(function (player) { return player.ready; }).length;
        popupReadyStatus.textContent = state.status === 'finished'
            ? 'Game finished.'
            : 'Ready: ' + readyCount + '/' + state.players.length + ' players';
        if (popupReadyButton) {
            popupReadyButton.hidden = !(state.status === 'waiting' && state.roundNumber > 0);
            popupReadyButton.textContent = state.you && state.you.ready ? 'Ready ✓' : 'Ready';
            popupReadyButton.disabled = Boolean(state.you && state.you.ready);
        }
        if (popupCloseButton) {
            popupCloseButton.textContent = state.status === 'finished' ? 'Back to room' : 'View lobby';
        }
    }

    function maybeShowRoundPopup(state) {
        if (!roundPopup) { return; }

        if (state.status === 'playing') {
            roundPopup.hidden = true;
            return;
        }

        if (!state.lastRound || (state.status !== 'waiting' && state.status !== 'finished')) {
            return;
        }

        var key = roundKey(state.lastRound);
        if (key !== popupShownKey) {
            popupShownKey = key;
            renderRoundPopup(state);
            roundPopup.hidden = false;
        } else if (!roundPopup.hidden) {
            renderRoundPopup(state);
        }
    }

    function distanceText(distance) {
        return distance + ' away';
    }

    function renderWinner(winner) {
        if (!winner) {
            winnerBox.hidden = true;
            return;
        }

        winnerName.textContent = winner.name;
        var reasons = {
            score: 'Reached the winning score.',
            rounds: 'All rounds finished.',
            tie: 'Tied after tie-break rounds.',
        };
        winnerReason.textContent = reasons[winner.reason] || '';
        winnerBox.hidden = false;
    }

    function render(state) {
        hide(errorBox);
        var codeValue = lobby.querySelector('.room-code__value');
        if (codeValue) { codeValue.textContent = state.code; }

        var labels = {
            waiting: state.roundNumber > 0 ? 'Round complete — waiting for every player to be ready…' : 'Waiting for players…',
            playing: state.roundKind === 'tiebreak'
                ? 'Tie-break round — submit your answer before time runs out.'
                : 'Game in progress — submit your answer before time runs out.',
            finished: 'Game finished.',
            expired: 'This room has expired.',
        };
        notice(statusBox, labels[state.status] || state.status, state.status === 'expired' ? 'error' : 'info');

        renderPlayers(state.players);
        renderScoreboard(state.players);
        renderLastRound(state.lastRound);
        renderWinner(state.winner);

        if (state.countdown) {
            clockOffset = state.serverNow - Date.now();
            endsAt = Date.parse(state.countdown.endsAt);
            countdownBox.hidden = false;
            updateCountdown();
        } else {
            countdownBox.hidden = true;
            endsAt = 0;
        }

        var you = state.you;
        latestYou = you;
        latestStatus = state.status;
        var inGame = state.status === 'playing' || state.status === 'finished';

        if (inGame && you) {
            gamePanel.hidden = false;
            targetValue.textContent = state.target;

            if (builder) {
                builder.setNumbers(
                    you.privateNumbers || [],
                    (state.settings && state.settings.operations) || ['+'],
                    code + ':' + state.roundNumber + ':' + state.target + ':' + (you.privateNumbers || []).join(','),
                    state.status !== 'playing' || Boolean(you.submission)
                );
            } else {
                numbersBox.textContent = '';
                (you.privateNumbers || []).forEach(function (number) {
                    var chip = document.createElement('span');
                    chip.className = 'chip';
                    chip.textContent = number;
                    numbersBox.appendChild(chip);
                });
            }

            if (you.submission) {
                answerField.value = you.submission.expression || '';
                answerField.disabled = true;
                answerForm.querySelector('button').disabled = true;
                notice(answerResult, 'Answer locked: ' + (you.submission.expression || 'submitted'), 'info');
            } else if (state.status === 'playing') {
                answerField.disabled = false;
                answerForm.querySelector('button').disabled = false;
                hide(answerResult);
            } else {
                answerField.disabled = true;
                answerForm.querySelector('button').disabled = true;
                notice(answerResult, 'Time expired — no answer was submitted.', 'info');
            }
        } else {
            gamePanel.hidden = true;
        }

        var connected = state.players.filter(function (player) { return player.connected; }).length;
        if (you && you.host && state.status === 'waiting' && state.roundNumber === 0) {
            hostControls.hidden = false;
            startButton.disabled = connected < 2;
            settingsLink.href = '/settings?code=' + encodeURIComponent(state.code)
                + '&host=' + encodeURIComponent(you.name);
        } else {
            hostControls.hidden = true;
        }

        if (hostGameControls) {
            hostGameControls.hidden = !(you && you.host && state.status === 'playing');
        }

        if (readyControls && readyButton) {
            var showReady = Boolean(you && state.status === 'waiting' && state.roundNumber > 0);
            readyControls.hidden = !showReady;
            readyButton.textContent = you && you.ready ? 'Ready ✓' : 'Ready for next round';
            readyButton.setAttribute('aria-pressed', you && you.ready ? 'true' : 'false');
            readyButton.disabled = Boolean(you && you.ready);
        }

        var roundKey = state.lastRound
            ? state.lastRound.roundNumber + ':' + state.lastRound.kind + ':' + state.lastRound.createdAt
            : null;
        if (!lastRoundSeen) {
            lastRoundKey = roundKey;
            lastRoundSeen = true;
        } else if (roundKey && roundKey !== lastRoundKey) {
            lastRoundKey = roundKey;
            playSound(state.winner ? 'win' : 'complete');
        }

        if (state.winner) {
            var winnerKey = state.winner.name + ':' + state.winner.reason;
            if (winnerKey !== lastWinnerKey) {
                lastWinnerKey = winnerKey;
                playSound('win');
            }
        }

        maybeShowRoundPopup(state);
        window.dispatchEvent(new CustomEvent('tnc:room-state', { detail: state }));
    }

    function schedule(delay) {
        window.clearTimeout(pollTimer);
        if (delay > 0) { pollTimer = window.setTimeout(poll, delay); }
    }

    function poll() {
        if (polling) { return; }
        polling = true;

        api('/rooms/' + encodeURIComponent(code) + '/state', {
            headers: { 'X-Player-Token': token },
        }).then(function (state) {
            render(state);
            if (state.status === 'playing') { schedule(1000); }
            else if (state.status === 'waiting') { schedule(2000); }
            else { schedule(0); }
        }).catch(function (error) {
            notice(errorBox, error.message, 'error');
            schedule(3000);
        }).finally(function () {
            polling = false;
        });
    }

    function hostAction(path, button) {
        if (!button) { return; }
        var original = button.textContent;
        button.disabled = true;
        button.textContent = 'Working…';

        api('/rooms/' + encodeURIComponent(code) + path, {
            method: 'POST',
            headers: { 'X-Player-Token': token },
            body: '{}',
        }).then(function () {
            schedule(0);
            poll();
        }).catch(function (error) {
            notice(errorBox, error.message, 'error');
        }).finally(function () {
            button.disabled = false;
            button.textContent = original;
        });
    }

    if (cancelButton) {
        cancelButton.addEventListener('click', function () { hostAction('/cancel', cancelButton); });
    }

    if (endButton) {
        endButton.addEventListener('click', function () { hostAction('/end', endButton); });
    }

    if (historyButton) {
        historyButton.addEventListener('click', function () {
            var original = historyButton.textContent;
            historyButton.disabled = true;
            historyButton.textContent = 'Loading…';

            api('/rooms/' + encodeURIComponent(code) + '/history', {
                headers: { 'X-Player-Token': token },
            }).then(function (data) {
                renderHistory(data);
            }).catch(function (error) {
                notice(errorBox, error.message, 'error');
            }).finally(function () {
                historyButton.disabled = false;
                historyButton.textContent = original;
            });
        });
    }

    function setReady(value, button) {
        if (button) { button.disabled = true; }

        return api('/rooms/' + encodeURIComponent(code) + '/ready', {
            method: 'POST',
            headers: { 'X-Player-Token': token },
            body: JSON.stringify({ ready: value }),
        }).then(function () {
            if (value && roundPopup) { roundPopup.hidden = true; }
            schedule(0);
            poll();
        }).catch(function (error) {
            notice(errorBox, error.message, 'error');
        }).finally(function () {
            if (button) { button.disabled = false; }
        });
    }

    if (readyButton) {
        readyButton.addEventListener('click', function () {
            setReady(!(latestYou && latestYou.ready), readyButton);
        });
    }

    if (popupReadyButton) {
        popupReadyButton.addEventListener('click', function () {
            setReady(true, popupReadyButton);
        });
    }

    if (popupCloseButton) {
        popupCloseButton.addEventListener('click', function () {
            if (latestStatus === 'finished' && latestYou && latestYou.host) {
                popupCloseButton.disabled = true;
                api('/rooms/' + encodeURIComponent(code) + '/reset', {
                    method: 'POST',
                    headers: { 'X-Player-Token': token },
                    body: '{}',
                }).then(function () {
                    if (roundPopup) { roundPopup.hidden = true; }
                    window.scrollTo({ top: 0, behavior: 'smooth' });
                    schedule(0);
                    poll();
                }).catch(function (error) {
                    notice(errorBox, error.message, 'error');
                }).finally(function () {
                    popupCloseButton.disabled = false;
                });
                return;
            }

            if (roundPopup) { roundPopup.hidden = true; }
            window.scrollTo({ top: 0, behavior: 'smooth' });
        });
    }

    if (startButton) {
        startButton.addEventListener('click', function () {
            startButton.disabled = true;
            api('/rooms/' + encodeURIComponent(code) + '/start', {
                method: 'POST',
                headers: { 'X-Player-Token': token },
                body: '{}',
            }).then(function () {
                schedule(0);
                poll();
            }).catch(function (error) {
                notice(errorBox, error.message, 'error');
                schedule(0);
                poll();
            });
        });
    }

    if (answerForm) {
        answerForm.addEventListener('submit', function (event) {
            event.preventDefault();
            var expression = answerField.value.trim();

            api('/rooms/' + encodeURIComponent(code) + '/submit', {
                method: 'POST',
                headers: { 'X-Player-Token': token },
                body: JSON.stringify({ expression: expression }),
            }).then(function (result) {
                if (result.locked) {
                    playSound('submit');
                    answerField.disabled = true;
                    answerForm.querySelector('button').disabled = true;
                    notice(answerResult, result.message || 'Answer locked.', 'info');
                } else {
                    var messages = (result.errors || []).map(function (error) { return error.message; });
                    notice(answerResult, messages.join(' '), 'error');
                }
                schedule(0);
                poll();
            }).catch(function (error) {
                notice(errorBox, error.message, 'error');
            });
        });
    }

    function leaveRoom(button) {
        if (button) { button.disabled = true; }

        return api('/rooms/' + encodeURIComponent(code) + '/leave', {
            method: 'POST',
            headers: { 'X-Player-Token': token },
            body: '{}',
        }).then(function () {
            window.location.href = '/';
        }).catch(function (error) {
            notice(errorBox, error.message, 'error');
            if (button) { button.disabled = false; }
        });
    }

    if (leaveButton) {
        leaveButton.addEventListener('click', function () { leaveRoom(leaveButton); });
    }

    if (quitButton) {
        quitButton.addEventListener('click', function () { leaveRoom(quitButton); });
    }

    window.setInterval(updateCountdown, 1000);
    poll();
})();
