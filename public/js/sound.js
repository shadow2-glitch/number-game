(function () {
    'use strict';

    var STORAGE_KEY = 'tnc:sound_enabled';
    var button = document.getElementById('sound-toggle');
    var context = null;

    function storedEnabled() {
        try { return localStorage.getItem(STORAGE_KEY) === '1'; } catch (error) { return false; }
    }

    function storeEnabled(value) {
        try { localStorage.setItem(STORAGE_KEY, value ? '1' : '0'); } catch (error) { /* Ignore. */ }
    }

    var enabled = storedEnabled();

    function ensureContext() {
        if (!context) {
            var AudioContextClass = window.AudioContext || window.webkitAudioContext;
            if (!AudioContextClass) { return null; }
            context = new AudioContextClass();
        }
        if (context.state === 'suspended') {
            context.resume().catch(function () {});
        }
        return context;
    }

    function tone(frequency, offset, duration, type, volume) {
        var ctx = ensureContext();
        if (!ctx) { return; }

        var oscillator = ctx.createOscillator();
        var gain = ctx.createGain();
        var start = ctx.currentTime + offset;

        oscillator.type = type || 'sine';
        oscillator.frequency.setValueAtTime(frequency, start);
        gain.gain.setValueAtTime(0.0001, start);
        gain.gain.exponentialRampToValueAtTime(volume || 0.055, start + 0.015);
        gain.gain.exponentialRampToValueAtTime(0.0001, start + duration);
        oscillator.connect(gain);
        gain.connect(ctx.destination);
        oscillator.start(start);
        oscillator.stop(start + duration + 0.02);
    }

    function play(kind) {
        if (!enabled) { return; }

        if (kind === 'click') {
            tone(660, 0, 0.07, 'triangle', 0.04);
        } else if (kind === 'warning') {
            tone(880, 0, 0.09, 'triangle', 0.05);
        } else if (kind === 'submit') {
            tone(523, 0, 0.09, 'sine', 0.05);
            tone(784, 0.08, 0.12, 'sine', 0.05);
        } else if (kind === 'complete') {
            tone(523, 0, 0.1, 'sine', 0.05);
            tone(659, 0.09, 0.1, 'sine', 0.05);
            tone(784, 0.18, 0.16, 'sine', 0.05);
        } else if (kind === 'win') {
            [523, 659, 784, 1047].forEach(function (frequency, index) {
                tone(frequency, index * 0.09, 0.16, 'triangle', 0.055);
            });
        }
    }

    function renderButton() {
        if (!button) { return; }
        button.textContent = enabled ? 'Sound on' : 'Sound off';
        button.setAttribute('aria-pressed', enabled ? 'true' : 'false');
        button.classList.toggle('is-on', enabled);
    }

    if (button) {
        button.addEventListener('click', function () {
            enabled = !enabled;
            storeEnabled(enabled);
            renderButton();
            if (enabled) {
                ensureContext();
                play('click');
            }
        });
    }

    document.addEventListener('click', function (event) {
        if (!enabled || (event.target && event.target.id === 'sound-toggle')) { return; }
        var target = event.target && event.target.closest ? event.target.closest('.btn, .game-btn') : null;
        if (target) { play('click'); }
    });

    window.TncSound = {
        play: play,
        isEnabled: function () { return enabled; },
    };

    renderButton();
})();
