(function () {
    'use strict';

    var joinCode = document.getElementById('code');
    if (joinCode && !joinCode.hasAttribute('readonly')) {
        joinCode.addEventListener('input', function () {
            var clean = joinCode.value.toUpperCase().replace(/[^A-Z0-9]/g, '');
            if (clean !== joinCode.value) {
                joinCode.value = clean;
            }
        });
    }

    var copyButtons = document.querySelectorAll('[data-copy-code]');
    copyButtons.forEach(function (button) {
        button.addEventListener('click', function () {
            var code = button.getAttribute('data-code') || '';
            var original = button.textContent;

            function done() {
                button.textContent = 'Copied!';
                window.setTimeout(function () {
                    button.textContent = original;
                }, 1500);
            }

            if (navigator.clipboard && navigator.clipboard.writeText) {
                navigator.clipboard.writeText(code).then(done).catch(function () {});
            } else {
                var helper = document.createElement('textarea');
                helper.value = code;
                helper.setAttribute('readonly', '');
                helper.style.position = 'fixed';
                helper.style.opacity = '0';
                document.body.appendChild(helper);
                helper.select();
                try {
                    document.execCommand('copy');
                    done();
                } catch (error) {
                    /* Clipboard unavailable in this browser. */
                }
                document.body.removeChild(helper);
            }
        });
    });
})();
