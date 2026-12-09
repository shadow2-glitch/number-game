(function () {
    'use strict';

    var root = document.getElementById('computer-game');
    if (!root) { return; }

    var GAME_KEY = 'tnc:computer_game_id';
    var MATCH_KEY = 'tnc:computer_match_id';
    var accountBox = document.getElementById('computer-account');
    var errorBox = document.getElementById('computer-error');
    var setupBox = document.getElementById('computer-setup');
    var difficultyField = document.getElementById('difficulty');
    var computersField = document.getElementById('computers');
    var startButton = document.getElementById('computer-start');
    var panel = document.getElementById('computer-panel');
    var countdownValue = document.getElementById('computer-countdown');
    var targetValue = document.getElementById('computer-target');
    var numbersBox = document.getElementById('computer-numbers');
    var opponentsBox = document.getElementById('computer-opponents');
    var answerForm = document.getElementById('computer-answer-form');
    var answerField = document.getElementById('expression');
    var builder = window.TncExpressionBuilder ? window.TncExpressionBuilder.attach({
        input: answerField,
        stage: numbersBox,
        preview: document.getElementById('expression-preview'),
        getTarget: function () { return Number(targetValue.textContent); },
    }) : null;
    var submitButton = document.getElementById('computer-submit');
    var resultBox = document.getElementById('computer-result');
    var leaderboardList = document.getElementById('leaderboard-list');
    var quitButton = document.getElementById('computer-quit');
    var popup = document.getElementById('computer-popup');
    var popupSummary = document.getElementById('computer-popup-summary');
    var popupResults = document.getElementById('computer-popup-results');
    var continueButton = document.getElementById('computer-continue');
    var popupQuitButton = document.getElementById('computer-popup-quit');
    var popupShownFor = '';

    var gameId = '';
    var matchId = '';
    try {
        gameId = sessionStorage.getItem(GAME_KEY) || '';
        matchId = sessionStorage.getItem(MATCH_KEY) || '';
    } catch (error) { gameId = ''; matchId = ''; }
    var pollTimer = null;
    var polling = false;
    var endsAt = 0;
    var clockOffset = 0;
    var lastWarningSecond = null;
    var lastResultKey = '';
    var latestMatchStatus = '';

    function accountToken() {
        try { return localStorage.getItem('tnc:account_token') || ''; } catch (error) { return ''; }
    }

    function api(path, options) {
        var config = options || {};
        var headers = Object.assign({ 'Content-Type': 'application/json' }, config.headers || {});
        var token = accountToken();
        if (token) { headers['X-Account-Token'] = token; }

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

    function playSound(kind) {
        if (window.TncSound) { window.TncSound.play(kind); }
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

    function loadLeaderboard() {
        return api('/leaderboard?limit=10').then(function (data) {
            leaderboardList.textContent = '';

            if (!data.results.length) {
                var item = document.createElement('li');
                item.className = 'scoreboard__item';
                item.textContent = 'No computer scores yet.';
                leaderboardList.appendChild(item);
                return;
            }

            data.results.forEach(function (entry) {
                var row = document.createElement('li');
                row.className = 'scoreboard__item';

                var label = document.createElement('span');
                label.textContent = entry.rank + '. @' + entry.username;

                var score = document.createElement('span');
                score.className = 'scoreboard__score';
                score.textContent = entry.computerScore + ' pts · ' + entry.gamesPlayed + ' games';

                row.appendChild(label);
                row.appendChild(score);
                leaderboardList.appendChild(row);
            });
        }).catch(function () {});
    }

    function loadMe() {
        return api('/accounts/me').then(function (data) {
            notice(
                accountBox,
                'Signed in as @' + data.username + ' · ' + data.account.computerScore + ' computer points · ' + data.account.gamesPlayed + ' games',
                'info'
            );
        }).catch(function () {});
    }

    function resultMessage(result) {
        var human = result.humanValue === null ? 'no answer' : result.humanValue;
        var base = 'You: ' + human + ' · Computer: ' + result.computerValue + ' · +' + result.points + ' pts.';
        if (result.outcome === 'win') { return 'You win! ' + base; }
        if (result.outcome === 'draw') { return 'Draw. ' + base; }
        return 'Computer wins. ' + base;
    }

    function renderGame(game) {
        panel.hidden = false;
        targetValue.textContent = game.target;

        if (builder) {
            builder.setNumbers(
                game.numbers || [],
                (game.settings && game.settings.operations) || ['+'],
                String(game.id) + ':' + game.target + ':' + (game.numbers || []).join(','),
                Boolean(game.locked || game.result)
            );
        } else {
            numbersBox.textContent = '';
            (game.numbers || []).forEach(function (number) {
                var chip = document.createElement('span');
                chip.className = 'chip';
                chip.textContent = number;
                numbersBox.appendChild(chip);
            });
        }

        opponentsBox.textContent = '';
        (game.opponents || []).forEach(function (opponent) {
            var row = document.createElement('div');
            row.className = 'opponent-row';

            var avatar = document.createElement('span');
            avatar.className = 'player__avatar avatar-' + (opponent.avatar || 'purple');
            avatar.setAttribute('aria-hidden', 'true');
            avatar.textContent = opponent.name.charAt(0).toUpperCase();

            var name = document.createElement('span');
            name.className = 'opponent-row__name';
            name.textContent = opponent.name;

            var status = document.createElement('span');
            status.className = 'opponent-row__status';
            if (game.result) {
                status.textContent = opponent.value + ' · +' + opponent.points + ' pts';
            } else {
                status.textContent = opponent.answered ? 'Answered' : 'Thinking…';
            }

            row.appendChild(avatar);
            row.appendChild(name);
            row.appendChild(status);
            opponentsBox.appendChild(row);
        });

        clockOffset = game.serverNow - Date.now();
        endsAt = Date.parse(game.countdown.endsAt);
        updateCountdown();

        if (difficultyField && game.settings) {
            difficultyField.value = game.settings.difficulty;
        }

        if (game.submission) {
            answerField.value = game.submission.expression || '';
        }

        var locked = Boolean(game.locked || game.result);
        answerField.disabled = locked;
        submitButton.disabled = locked;

        if (game.result) {
            var resultKey = String(game.id) + ':' + game.result.outcome + ':' + game.result.points;
            if (resultKey !== lastResultKey) {
                lastResultKey = resultKey;
                playSound(game.result.outcome === 'win' ? 'win' : 'complete');
            }
            setupBox.hidden = false;
            startButton.textContent = 'Play again';
            notice(resultBox, resultMessage(game.result), game.result.outcome === 'win' ? '' : 'info');
            loadLeaderboard();
            loadMe();
        } else if (game.locked) {
            setupBox.hidden = true;
            notice(resultBox, 'Answer locked.', 'info');
        } else {
            setupBox.hidden = true;
            hide(resultBox);
        }

        return game;
    }

    function renderPopup(match, game) {
        if (!popup || !game || !game.result) { return; }

        var key = String(game.id);
        if (popupShownFor === key && !popup.hidden) { return; }

        popupSummary.textContent = 'Round ' + game.roundNumber + ' · Target ' + game.target
            + ' · Your match score: ' + match.humanScore + ' pts'
            + (match.status === 'finished' ? ' · Winner: ' + (match.winnerName || '—') : '');

        popupResults.textContent = '';

        var humanRow = document.createElement('div');
        humanRow.className = 'round-popup__row' + (game.result.points > 0 ? ' round-popup__row--best' : '');
        var humanHead = document.createElement('div');
        humanHead.className = 'round-popup__head';
        var humanLabel = document.createElement('strong');
        humanLabel.textContent = 'You';
        var humanPoints = document.createElement('span');
        humanPoints.textContent = '+' + game.result.points + ' pts';
        humanHead.appendChild(humanLabel);
        humanHead.appendChild(humanPoints);
        var humanMeta = document.createElement('div');
        humanMeta.className = 'round-popup__meta';
        humanMeta.textContent = (game.submission
            ? game.submission.expression + ' = ' + game.result.humanValue
            : 'No answer submitted.')
            + ' · Numbers: ' + (game.numbers || []).join(', ');
        humanRow.appendChild(humanHead);
        humanRow.appendChild(humanMeta);
        popupResults.appendChild(humanRow);

        (game.result.opponents || game.opponents || []).forEach(function (opponent, opponentIndex) {
            var row = document.createElement('div');
            row.className = 'round-popup__row' + (opponent.points > 0 ? ' round-popup__row--best' : '');

            var head = document.createElement('div');
            head.className = 'round-popup__head';
            var label = document.createElement('strong');
            label.textContent = opponent.name;
            var points = document.createElement('span');
            points.textContent = '+' + opponent.points + ' pts';
            head.appendChild(label);
            head.appendChild(points);

            var meta = document.createElement('div');
            meta.className = 'round-popup__meta';
            meta.textContent = 'Answer: ' + opponent.value
                + (opponent.numbers && opponent.numbers.length ? ' · Numbers: ' + opponent.numbers.join(', ') : '')
                + (match.opponents && match.opponents[opponentIndex] ? ' · Match score: ' + match.opponents[opponentIndex].score + ' pts' : '');

            row.appendChild(head);
            row.appendChild(meta);
            popupResults.appendChild(row);
        });

        if (continueButton) {
            continueButton.textContent = match.status === 'finished' || match.status === 'abandoned' ? 'Back to game settings' : 'Continue';
        }

        popupShownFor = key;
        popup.hidden = false;
    }

    function renderMatch(match) {
        if (!match) { return null; }
        latestMatchStatus = match.status;
        matchId = String(match.id);
        try { sessionStorage.setItem(MATCH_KEY, matchId); } catch (error) { /* Ignore. */ }

        if (match.game) {
            gameId = String(match.game.id);
            try { sessionStorage.setItem(GAME_KEY, gameId); } catch (error) { /* Ignore. */ }
            renderGame(match.game);
        }

        if (match.status === 'abandoned') {
            panel.hidden = true;
            if (popup) { popup.hidden = true; }
            setupBox.hidden = false;
            startButton.textContent = 'Start match';
            notice(accountBox, 'Match quit. Your leaderboard points from finished rounds are kept.', 'info');
        } else if (match.status === 'finished') {
            setupBox.hidden = false;
            startButton.textContent = 'Start new match';
            notice(resultBox, 'Match winner: ' + (match.winnerName || '—') + ' · You ' + match.humanScore + ' pts', 'info');
            if (match.game) { renderPopup(match, match.game); }
        } else if (match.status === 'intermission' && match.game && match.game.result) {
            setupBox.hidden = true;
            notice(resultBox, resultMessage(match.game.result), 'info');
            renderPopup(match, match.game);
        } else if (match.status === 'playing') {
            if (popup) { popup.hidden = true; }
        }

        return match;
    }

    function pollMatch() {
        if (!matchId || polling) { return; }
        polling = true;

        api('/computer/matches/' + encodeURIComponent(matchId)).then(function (data) {
            renderMatch(data.match);
            if (data.match.status === 'playing') {
                schedule(1000);
            } else if (data.match.status === 'intermission') {
                schedule(3000);
            }
        }).catch(function (error) {
            notice(errorBox, error.message, 'error');
            schedule(3000);
        }).finally(function () {
            polling = false;
        });
    }

    function schedule(delay) {
        window.clearTimeout(pollTimer);
        if (delay > 0) {
            pollTimer = window.setTimeout(matchId ? pollMatch : pollGame, delay);
        }
    }

    function pollGame() {
        if (!gameId || polling) { return; }
        polling = true;

        api('/computer/games/' + encodeURIComponent(gameId)).then(function (data) {
            renderGame(data.game);
            if (data.game.status === 'playing') {
                schedule(1000);
            }
        }).catch(function (error) {
            notice(errorBox, error.message, 'error');
            schedule(3000);
        }).finally(function () {
            polling = false;
        });
    }

    loadLeaderboard();

    if (!accountToken()) {
        notice(accountBox, 'Choose a username to play against the computer and save your score. Guests can still play multiplayer rooms.', 'info');
        startButton.textContent = 'Choose username to play';
        startButton.addEventListener('click', function () {
            window.location.href = '/username?next=%2Fcomputer';
        });
        window.setInterval(updateCountdown, 250);
        return;
    }

    loadMe();

    if (matchId) {
        api('/computer/matches/' + encodeURIComponent(matchId)).then(function (data) {
            renderMatch(data.match);
            if (data.match.status === 'playing' || data.match.status === 'intermission') { schedule(1000); }
        }).catch(function () {
            matchId = '';
            try { sessionStorage.removeItem(MATCH_KEY); } catch (error) { /* Ignore. */ }
        });
    } else if (gameId) {
        api('/computer/games/' + encodeURIComponent(gameId)).then(function (data) {
            renderGame(data.game);
            if (data.game.matchId) {
                matchId = String(data.game.matchId);
                try { sessionStorage.setItem(MATCH_KEY, matchId); } catch (error) { /* Ignore. */ }
                schedule(1000);
            } else if (data.game.status === 'playing') {
                schedule(1000);
            }
        }).catch(function () {
            gameId = '';
            try { sessionStorage.removeItem(GAME_KEY); } catch (error) { /* Ignore. */ }
        });
    }

    window.setInterval(updateCountdown, 250);

    var winConditionField = document.getElementById('win_condition');
    var winValueField = document.getElementById('win_value');

    function filterWinValues() {
        if (!winConditionField || !winValueField) { return; }
        var allowed = winConditionField.value === 'score' ? ['5', '10', '15', '20'] : ['3', '5', '10'];
        Array.prototype.forEach.call(winValueField.options, function (option) {
            option.disabled = allowed.indexOf(option.value) === -1;
        });
        if (allowed.indexOf(winValueField.value) === -1) {
            winValueField.value = winConditionField.value === 'score' ? '10' : '5';
        }
    }

    if (winConditionField) {
        winConditionField.addEventListener('change', filterWinValues);
    }
    filterWinValues();

    function fieldValue(id, fallback) {
        var field = document.getElementById(id);
        return field ? field.value : fallback;
    }

    function quitMatch(button) {
        if (!matchId) { return Promise.resolve(); }
        if (button) { button.disabled = true; }
        window.clearTimeout(pollTimer);

        return api('/computer/matches/' + encodeURIComponent(matchId) + '/quit', {
            method: 'POST',
            body: '{}',
        }).then(function (data) {
            renderMatch(data.match);
            loadLeaderboard();
            loadMe();
        }).catch(function (error) {
            notice(errorBox, error.message, 'error');
        }).finally(function () {
            if (button) { button.disabled = false; }
        });
    }

    if (continueButton) {
        continueButton.addEventListener('click', function () {
            if (latestMatchStatus === 'finished' || latestMatchStatus === 'abandoned') {
                if (popup) { popup.hidden = true; }
                setupBox.hidden = false;
                startButton.textContent = 'Start match';
                setupBox.scrollIntoView({ behavior: 'smooth', block: 'start' });
                return;
            }

            continueButton.disabled = true;
            api('/computer/matches/' + encodeURIComponent(matchId) + '/continue', {
                method: 'POST',
                body: '{}',
            }).then(function (data) {
                if (popup) { popup.hidden = true; }
                renderMatch(data.match);
                if (data.match.status === 'playing') { schedule(1000); }
            }).catch(function (error) {
                notice(errorBox, error.message, 'error');
            }).finally(function () {
                continueButton.disabled = false;
            });
        });
    }

    if (quitButton) {
        quitButton.addEventListener('click', function () { quitMatch(quitButton); });
    }

    if (popupQuitButton) {
        popupQuitButton.addEventListener('click', function () { quitMatch(popupQuitButton); });
    }

    startButton.addEventListener('click', function () {
        hide(errorBox);
        startButton.disabled = true;

        var operations = Array.prototype.map.call(
            root.querySelectorAll('input[name="operations[]"]:checked'),
            function (box) { return box.value; }
        );

        api('/computer/matches', {
            method: 'POST',
            body: JSON.stringify({
                difficulty: fieldValue('difficulty', 'balanced'),
                computers: parseInt(fieldValue('computers', '1'), 10),
                numbers: parseInt(fieldValue('numbers', '3'), 10),
                time_limit: parseInt(fieldValue('time_limit', '30'), 10),
                target_limit: parseInt(fieldValue('target_limit', '20'), 10),
                required_operations: fieldValue('required_operations', 'any'),
                win_condition: fieldValue('win_condition', 'score'),
                win_value: parseInt(fieldValue('win_value', '10'), 10),
                operations: operations,
            }),
        }).then(function (data) {
            matchId = String(data.match.id);
            gameId = String(data.match.game.id);
            try {
                sessionStorage.setItem(MATCH_KEY, matchId);
                sessionStorage.setItem(GAME_KEY, gameId);
            } catch (error) { /* Ignore. */ }
            answerField.value = '';
            renderMatch(data.match);
            schedule(1000);
        }).catch(function (error) {
            notice(errorBox, error.message, 'error');
        }).finally(function () {
            startButton.disabled = false;
        });
    });

    answerForm.addEventListener('submit', function (event) {
        event.preventDefault();
        hide(errorBox);
        hide(resultBox);

        api('/computer/games/' + encodeURIComponent(gameId) + '/submit', {
            method: 'POST',
            body: JSON.stringify({ expression: answerField.value.trim() }),
        }).then(function (data) {
            if (data.locked === false && !data.game) {
                var messages = (data.errors || []).map(function (item) { return item.message; });
                notice(resultBox, messages.join(' '), 'error');
                return;
            }

            var game = data.game || data;
            if (game.matchId) { matchId = String(game.matchId); }
            playSound('submit');
            renderGame(game);
            if (game.status === 'playing' || matchId) { schedule(1000); }
        }).catch(function (error) {
            notice(errorBox, error.message, 'error');
        });
    });
})();
