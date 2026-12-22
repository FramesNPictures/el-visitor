// An expression giving a function that collects the data, as a promise of one object. Rendered with the
// sections of the chosen version in place of the marker, by the @visitor script and BrowserScript::collector().
(function () {
    'use strict';

    // Functions returning an object, or a promise of one, to be merged into the data collected
    var sections = [];

    /* __EL_VISITOR_SECTIONS__ */

    return function collect() {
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
    };
})()
