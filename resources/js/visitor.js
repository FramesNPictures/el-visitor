(function (config) {
    'use strict';

    // Each version has its own interval, so the full one can follow the basic one at once
    var STORAGE_KEY = 'el-visitor.next.' + config.version;

    // Storage access throws when the browser blocks it; the endpoint enforces the interval as well.
    function isDue() {
        try {
            var wait = Number(localStorage.getItem(STORAGE_KEY)) - Date.now();

            // A wait longer than the interval means that the interval or the clock has changed
            return !(wait > 0 && wait <= config.interval * 1000);
        } catch (e) {
            return true;
        }
    }

    function postpone(seconds) {
        try {
            localStorage.setItem(STORAGE_KEY, String(Date.now() + seconds * 1000));
        } catch (e) {}
    }

    function retryOnNextPage() {
        try {
            localStorage.removeItem(STORAGE_KEY);
        } catch (e) {}
    }

    // Functions returning an object, or a promise of one, to be merged into the data sent
    var sections = [];

    /* __EL_VISITOR_SECTIONS__ */

    function collect() {
        return Promise.all(sections.map(function (read) {
            // One unsupported API must not cost us the rest
            return new Promise(function (resolve) {
                resolve(read());
            }).catch(function () {
                return {};
            });
        })).then(function (results) {
            return Object.assign.apply(null, [{}].concat(results));
        });
    }

    function announce(data) {
        document.dispatchEvent(new CustomEvent('visitor:collected', {
            detail: { version: config.version, data: data }
        }));
    }

    function send(data) {
        return fetch(config.url, {
            method: 'POST',
            credentials: 'same-origin',
            keepalive: true,
            headers: {
                'Accept': 'application/json',
                'Content-Type': 'application/json',
                'X-CSRF-TOKEN': config.csrfToken || '',
                'X-Visitor-Token': config.token
            },
            body: JSON.stringify(data)
        }).then(function (response) {
            if (!response.ok) {
                throw new Error('HTTP ' + response.status);
            }

            return response.json();
        }).then(function (result) {
            postpone(result.next);

            if (result.stored) {
                announce(data);
            }
        });
    }

    function run() {
        if (!isDue()) {
            return;
        }

        // Claimed up front, so that other tabs do not send it as well
        postpone(config.interval);

        collect().then(send).catch(retryOnNextPage);
    }

    if (document.readyState === 'complete') {
        run();
    } else {
        window.addEventListener('load', run);
    }
})(__EL_VISITOR_CONFIG__);
