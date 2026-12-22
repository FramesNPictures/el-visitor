// An expression giving trackStay(options), which measures how long the page is visible: time in a
// background tab or a minimised window does not count. Rendered by BrowserScript::stayTracker().
//
//   options.delay   milliseconds the page must be visible before it counts as shown, 2000 by default
//   options.shown   called once with the seconds visible, when the page has been visible for `delay`
//   options.hidden  called with the seconds visible so far, each time the page is hidden after it was shown,
//                   which includes the visitor leaving it: the last chance to report, so use sendBeacon
//
// Returns { seconds: function } giving the seconds visible so far.
(function () {
    'use strict';

    return function trackStay(options) {
        options = options || {};

        var delay = typeof options.delay === 'number' ? options.delay : 2000;
        var visibleMs = 0;
        var since = null;
        var shown = false;
        var timer = null;

        function isVisible() {
            return document.visibilityState === 'visible';
        }

        function seconds() {
            return Math.round((visibleMs + (since === null ? 0 : Date.now() - since)) / 1000);
        }

        function call(callback) {
            try {
                if (typeof callback === 'function') {
                    callback(seconds());
                }
            } catch (e) {}
        }

        function becameVisible() {
            since = Date.now();

            if (shown) {
                return;
            }

            // Counted from when the page is visible, and from the start each time it is hidden before that
            clearTimeout(timer);
            timer = setTimeout(function () {
                if (!shown && isVisible()) {
                    shown = true;
                    call(options.shown);
                }
            }, delay);
        }

        function becameHidden() {
            clearTimeout(timer);

            if (since === null) {
                return;
            }

            visibleMs += Date.now() - since;
            since = null;

            if (shown) {
                call(options.hidden);
            }
        }

        document.addEventListener('visibilitychange', function () {
            if (isVisible()) {
                becameVisible();
            } else {
                becameHidden();
            }
        });

        // Older Safari leaves the page without a visibilitychange; becameHidden() ignores the second call
        window.addEventListener('pagehide', becameHidden);

        // Back from the back/forward cache: the same page, visible again
        window.addEventListener('pageshow', function (event) {
            if (event.persisted && isVisible() && since === null) {
                becameVisible();
            }
        });

        if (isVisible()) {
            becameVisible();
        }

        return { seconds: seconds };
    };
})()
