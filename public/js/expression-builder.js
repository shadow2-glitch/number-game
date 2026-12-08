(function () {
    'use strict';

    var SYMBOLS = { '+': '+', '-': '−', '*': '×', '/': '÷' };
    var TOKEN_VALUES = { '+': '+', '-': '-', '−': '-', '*': '*', '×': '*', '/': '/', '÷': '/' };

    function evaluate(expression) {
        var tokens = [];
        for (var i = 0; i < expression.length; i += 1) {
            var character = expression.charAt(i);
            if (/\s/.test(character)) { continue; }
            if (/[0-9]/.test(character)) {
                var digits = character;
                while (i + 1 < expression.length && /[0-9]/.test(expression.charAt(i + 1))) {
                    digits += expression.charAt(i + 1);
                    i += 1;
                }
                tokens.push(Number(digits));
                continue;
            }
            if (TOKEN_VALUES[character]) {
                tokens.push(TOKEN_VALUES[character]);
                continue;
            }
            if (character === '(' || character === ')') {
                tokens.push(character);
                continue;
            }
            return null;
        }

        var position = 0;

        function peek() { return tokens[position]; }

        function parseExpression() {
            var value = parseTerm();
            if (value === null) { return null; }
            while (peek() === '+' || peek() === '-') {
                var operator = tokens[position];
                position += 1;
                var right = parseTerm();
                if (right === null) { return null; }
                value = operator === '+' ? value + right : value - right;
            }
            return value;
        }

        function parseTerm() {
            var value = parseFactor();
            if (value === null) { return null; }
            while (peek() === '*' || peek() === '/') {
                var operator = tokens[position];
                position += 1;
                var right = parseFactor();
                if (right === null) { return null; }
                if (operator === '/') {
                    if (right === 0 || value % right !== 0) { return null; }
                    value = value / right;
                } else {
                    value *= right;
                }
            }
            return value;
        }

        function parseFactor() {
            var token = peek();
            if (typeof token === 'number') {
                position += 1;
                return token;
            }
            if (token === '(') {
                position += 1;
                var value = parseExpression();
                if (value === null || peek() !== ')') { return null; }
                position += 1;
                return value;
            }
            return null;
        }

        if (!tokens.length) { return null; }
        var result = parseExpression();
        return position === tokens.length ? result : null;
    }

    function attach(options) {
        var input = options.input;
        var stage = options.stage;
        var preview = options.preview || null;
        var numbers = [];
        var allowedOps = ['+'];
        var ops = [];
        var parens = [];
        var selectedIndex = null;
        var disabled = false;
        var currentKey = '';
        var leadOpen = false;
        var trailClose = false;

        function buildExpression() {
            var expression = leadOpen ? '( ' : '';
            numbers.forEach(function (number, index) {
                if (index > 0) {
                    var state = parens[index - 1] || 0;
                    if (state === 2 || state === 3) { expression += ') '; }
                    expression += (SYMBOLS[ops[index - 1]] || ops[index - 1]) + ' ';
                    if (state === 1 || state === 3) { expression += '( '; }
                }
                expression += String(number) + ' ';
            });
            if (trailClose) { expression += ') '; }
            return expression.trim();
        }

        function sync() {
            var expression = buildExpression();
            if (input) { input.value = expression; }
            if (preview) {
                var value = numbers.length ? evaluate(expression) : null;
                preview.textContent = value === null ? 'Result: —' : 'Result: ' + value;
                var target = typeof options.getTarget === 'function' ? Number(options.getTarget()) : NaN;
                preview.classList.toggle('is-over', value !== null && Number.isFinite(target) && value > target);
            }
            return expression;
        }

        function render() {
            stage.textContent = '';
            var row = document.createElement('div');
            row.className = 'builder-row';

            var leadButton = document.createElement('button');
            leadButton.type = 'button';
            leadButton.className = 'builder-paren-btn';
            leadButton.textContent = leadOpen ? '(' : '()';
            leadButton.disabled = disabled;
            leadButton.title = 'Toggle bracket before the first number';
            leadButton.setAttribute('aria-label', 'Toggle leading bracket');
            leadButton.addEventListener('click', function () {
                leadOpen = !leadOpen;
                render();
            });
            row.appendChild(leadButton);

            numbers.forEach(function (number, index) {
                if (index > 0) {
                    var gap = index - 1;
                    var state = parens[gap] || 0;

                    if (state === 2 || state === 3) {
                        var close = document.createElement('span');
                        close.className = 'builder-paren-symbol';
                        close.textContent = ')';
                        row.appendChild(close);
                    }

                    var opButton = document.createElement('button');
                    opButton.type = 'button';
                    opButton.className = 'builder-op';
                    opButton.textContent = SYMBOLS[ops[gap]] || ops[gap];
                    opButton.disabled = disabled;
                    opButton.setAttribute('aria-label', 'Change operation ' + (SYMBOLS[ops[gap]] || ops[gap]));
                    opButton.addEventListener('click', function () {
                        var currentIndex = allowedOps.indexOf(ops[gap]);
                        ops[gap] = allowedOps[(currentIndex + 1) % allowedOps.length];
                        render();
                    });
                    row.appendChild(opButton);

                    var parenButton = document.createElement('button');
                    parenButton.type = 'button';
                    parenButton.className = 'builder-paren-btn';
                    parenButton.textContent = ['()', '(', ')', '( )'][state];
                    parenButton.disabled = disabled;
                    parenButton.title = 'Toggle brackets around this step';
                    parenButton.setAttribute('aria-label', 'Toggle brackets');
                    parenButton.addEventListener('click', function () {
                        parens[gap] = (parens[gap] + 1) % 4;
                        render();
                    });
                    row.appendChild(parenButton);

                    if (state === 1 || state === 3) {
                        var open = document.createElement('span');
                        open.className = 'builder-paren-symbol';
                        open.textContent = '(';
                        row.appendChild(open);
                    }
                }

                var tile = document.createElement('button');
                tile.type = 'button';
                tile.className = 'chip builder-tile' + (selectedIndex === index ? ' is-selected' : '');
                tile.textContent = String(number);
                tile.disabled = disabled;
                tile.setAttribute('aria-label', 'Number ' + number + '. Tap two numbers to swap their order.');
                tile.addEventListener('click', function () {
                    if (selectedIndex === null) {
                        selectedIndex = index;
                    } else if (selectedIndex === index) {
                        selectedIndex = null;
                    } else {
                        var temp = numbers[selectedIndex];
                        numbers[selectedIndex] = numbers[index];
                        numbers[index] = temp;
                        selectedIndex = null;
                    }
                    render();
                });
                row.appendChild(tile);
            });

            var trailButton = document.createElement('button');
            trailButton.type = 'button';
            trailButton.className = 'builder-paren-btn';
            trailButton.textContent = trailClose ? ')' : '()';
            trailButton.disabled = disabled;
            trailButton.title = 'Toggle bracket after the last number';
            trailButton.setAttribute('aria-label', 'Toggle trailing bracket');
            trailButton.addEventListener('click', function () {
                trailClose = !trailClose;
                render();
            });
            row.appendChild(trailButton);

            stage.appendChild(row);
            sync();
        }

        return {
            setNumbers: function (nextNumbers, nextAllowedOps, key, nextDisabled) {
                var normalizedOps = (nextAllowedOps || []).filter(function (operation) {
                    return Object.prototype.hasOwnProperty.call(SYMBOLS, operation);
                });
                allowedOps = normalizedOps.length ? normalizedOps : ['+'];
                disabled = Boolean(nextDisabled);
                if (input) { input.readOnly = true; }

                if (key !== currentKey) {
                    currentKey = key;
                    numbers = (nextNumbers || []).slice();
                    ops = numbers.slice(1).map(function () { return allowedOps[0]; });
                    parens = numbers.slice(1).map(function () { return 0; });
                    selectedIndex = null;
                    leadOpen = false;
                    trailClose = false;
                }
                render();
            },
            setDisabled: function (value) {
                disabled = Boolean(value);
                render();
            },
            getExpression: function () {
                return buildExpression();
            },
        };
    }

    window.TncExpressionBuilder = { attach: attach };
})();
