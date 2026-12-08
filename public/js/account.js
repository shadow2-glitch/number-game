(function () {
    'use strict';

    var TOKEN_KEY = 'tnc:account_token';
    var USERNAME_KEY = 'tnc:account_username';

    function stored(key) {
        try { return localStorage.getItem(key) || ''; } catch (error) { return ''; }
    }

    function store(key, value) {
        try { localStorage.setItem(key, value); } catch (error) { /* Storage unavailable. */ }
    }

    function accountToken() { return stored(TOKEN_KEY); }
    function accountUsername() { return stored(USERNAME_KEY); }

    function safeNext() {
        var next = new URLSearchParams(window.location.search).get('next') || '/';
        if (next.charAt(0) !== '/' || next.charAt(1) === '/' || next.indexOf('/username') === 0) {
            return '/';
        }
        return next;
    }

    function notice(element, message, variant) {
        if (!element) { return; }
        element.textContent = message;
        element.className = 'notice' + (variant ? ' notice--' + variant : '');
        element.hidden = false;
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

    var chip = document.getElementById('account-chip');
    var username = accountUsername();
    if (chip && username) {
        chip.textContent = '@' + username;
    }

    if (!accountToken() && chip && !username) {
        chip.textContent = 'Choose username';
    }

    var claimForm = document.getElementById('username-form');
    var currentBox = document.getElementById('account-current');
    var currentName = document.getElementById('account-current-name');
    var continueLink = document.getElementById('account-continue');
    var errorBox = document.getElementById('multiplayer-error');

    function showCurrent(name) {
        if (claimForm) { claimForm.hidden = true; }
        if (errorBox) { errorBox.hidden = true; }
        if (currentBox) { currentBox.hidden = false; }
        if (currentName) { currentName.textContent = '@' + name; }
        if (continueLink) { continueLink.href = safeNext(); }
        if (chip) { chip.textContent = '@' + name; }
    }

    if (claimForm && accountToken()) {
        if (username) {
            showCurrent(username);
        } else {
            api('/accounts/me').then(function (data) {
                store(USERNAME_KEY, data.username);
                showCurrent(data.username);
            }).catch(function () {
                claimForm.hidden = false;
            });
        }
    }

    if (claimForm) {
        var field = document.getElementById('username');
        if (field) {
            field.addEventListener('input', function () {
                field.value = field.value.replace(/[^A-Za-z0-9_]/g, '').slice(0, 20);
            });
        }

        claimForm.addEventListener('submit', function (event) {
            event.preventDefault();
            if (errorBox) { errorBox.hidden = true; }

            api('/accounts', {
                method: 'POST',
                body: JSON.stringify({ username: field ? field.value.trim() : '' }),
            }).then(function (data) {
                store(TOKEN_KEY, data.token);
                store(USERNAME_KEY, data.username);
                window.location.href = safeNext();
            }).catch(function (error) {
                notice(errorBox, error.message, 'error');
            });
        });
    }

    ['host', 'player'].forEach(function (id) {
        var input = document.getElementById(id);
        if (input && username) {
            input.value = username;
            input.readOnly = true;
        }
    });

    var leaderboardToggle = document.getElementById('home-leaderboard-toggle');
    var homeLeaderboard = document.getElementById('home-leaderboard');
    var homeLeaderboardList = document.getElementById('home-leaderboard-list');
    var leaderboardLoaded = false;

    function renderHomeLeaderboard(results) {
        homeLeaderboardList.textContent = '';

        if (!results.length) {
            var empty = document.createElement('li');
            empty.className = 'home-leaderboard__item';
            empty.textContent = 'No scores yet.';
            homeLeaderboardList.appendChild(empty);
            return;
        }

        results.forEach(function (entry) {
            var row = document.createElement('li');
            row.className = 'home-leaderboard__item';

            var rank = document.createElement('span');
            rank.className = 'home-leaderboard__rank';
            rank.textContent = String(entry.rank);

            var name = document.createElement('span');
            name.className = 'home-leaderboard__name';
            name.textContent = '@' + entry.username;

            var score = document.createElement('span');
            score.className = 'home-leaderboard__score';
            score.textContent = entry.score + ' pts';

            row.appendChild(rank);
            row.appendChild(name);
            row.appendChild(score);
            homeLeaderboardList.appendChild(row);
        });
    }

    if (leaderboardToggle && homeLeaderboard && homeLeaderboardList) {
        leaderboardToggle.addEventListener('click', function () {
            var opening = homeLeaderboard.hidden;
            homeLeaderboard.hidden = !opening;
            leaderboardToggle.setAttribute('aria-expanded', opening ? 'true' : 'false');
            if (!opening) { return; }

            api('/leaderboard?limit=10').then(function (data) {
                leaderboardLoaded = true;
                renderHomeLeaderboard(data.results || []);
            }).catch(function () {
                homeLeaderboardList.textContent = '';
                var item = document.createElement('li');
                item.className = 'home-leaderboard__item';
                item.textContent = 'Leaderboard unavailable.';
                homeLeaderboardList.appendChild(item);
            });
        });
    }

    var searchForm = document.getElementById('friend-search-form');
    if (searchForm) {
        var queryField = document.getElementById('friend-search');
        var resultsBox = document.getElementById('friend-results');

        searchForm.addEventListener('submit', function (event) {
            event.preventDefault();
            var query = queryField ? queryField.value.trim() : '';
            resultsBox.hidden = false;
            resultsBox.textContent = '';

            api('/accounts/search?q=' + encodeURIComponent(query)).then(function (data) {
                resultsBox.textContent = '';

                if (!data.results.length) {
                    var empty = document.createElement('p');
                    empty.className = 'friend-result__meta';
                    empty.textContent = 'No username matches that search.';
                    resultsBox.appendChild(empty);
                    return;
                }

                data.results.forEach(function (result) {
                    var row = document.createElement('div');
                    row.className = 'friend-result';

                    var main = document.createElement('span');
                    main.className = 'friend-result__main';
                    main.textContent = '@' + result.username;

                    var meta = document.createElement('span');
                    meta.className = 'friend-result__meta';
                    var presence = result.online
                        ? (result.roomCode ? 'Online · waiting in room ' + result.roomCode : 'Online · in a game')
                        : 'Offline';
                    meta.textContent = presence + ' · ' + result.computerScore + ' pts';

                    row.appendChild(main);
                    row.appendChild(meta);

                    if (result.roomCode) {
                        var join = document.createElement('a');
                        join.className = 'btn btn--small btn--primary friend-result__join';
                        join.href = '/lobby?code=' + encodeURIComponent(result.roomCode);
                        join.textContent = 'Join room';
                        row.appendChild(join);
                    }

                    resultsBox.appendChild(row);
                });
            }).catch(function (error) {
                resultsBox.textContent = '';
                var message = document.createElement('p');
                message.className = 'friend-result__meta';
                message.textContent = error.message;
                resultsBox.appendChild(message);
            });
        });
    }
})();
