// Device, preference, connection and client hint details, sent in addition to basic.js.

function matches(query) {
    return window.matchMedia ? window.matchMedia(query).matches : undefined;
}

// First of the values the media feature currently has
function media(feature, values) {
    return values.filter(function (value) {
        return matches('(' + feature + ': ' + value + ')');
    })[0];
}

sections.push(function () {
    var options = Intl.DateTimeFormat(undefined, { hour: 'numeric' }).resolvedOptions();

    return {
        locale: options.locale,
        calendar: options.calendar,
        numberingSystem: options.numberingSystem,
        hourCycle: options.hourCycle
    };
});

sections.push(function () {
    return {
        availableWidth: screen.availWidth,
        availableHeight: screen.availHeight,
        colorDepth: screen.colorDepth,
        pixelRatio: window.devicePixelRatio,
        orientation: screen.orientation && screen.orientation.type,
        colorGamut: media('color-gamut', ['rec2020', 'p3', 'srgb']),
        hdr: matches('(dynamic-range: high)')
    };
});

sections.push(function () {
    return {
        cpuCores: navigator.hardwareConcurrency,
        memory: navigator.deviceMemory,
        maxTouchPoints: navigator.maxTouchPoints
    };
});

sections.push(function () {
    var gl = document.createElement('canvas').getContext('webgl');

    if (!gl) {
        return {};
    }

    var info = gl.getExtension('WEBGL_debug_renderer_info');
    var result = {
        gpuVendor: gl.getParameter(info ? info.UNMASKED_VENDOR_WEBGL : gl.VENDOR),
        gpuRenderer: gl.getParameter(info ? info.UNMASKED_RENDERER_WEBGL : gl.RENDERER)
    };
    var lose = gl.getExtension('WEBGL_lose_context');

    // Browsers limit the number of live contexts, so do not hold on to this one
    if (lose) {
        lose.loseContext();
    }

    return result;
});

sections.push(function () {
    return {
        vendor: navigator.vendor,
        pdfViewer: navigator.pdfViewerEnabled,
        automated: navigator.webdriver,
        doNotTrack: navigator.doNotTrack === '1',
        globalPrivacyControl: navigator.globalPrivacyControl,
        displayMode: media('display-mode', ['fullscreen', 'standalone', 'minimal-ui', 'browser'])
    };
});

sections.push(function () {
    return {
        colorScheme: media('prefers-color-scheme', ['dark', 'light']),
        contrast: media('prefers-contrast', ['more', 'less', 'custom', 'no-preference']),
        reducedMotion: matches('(prefers-reduced-motion: reduce)'),
        forcedColors: matches('(forced-colors: active)'),
        pointer: media('pointer', ['fine', 'coarse', 'none']),
        hover: matches('(hover: hover)')
    };
});

sections.push(function () {
    var current = navigator.connection || {};

    return {
        connectionType: current.effectiveType,
        connectionDownlink: current.downlink,
        connectionRtt: current.rtt,
        saveData: current.saveData
    };
});

sections.push(function () {
    var data = navigator.userAgentData;

    if (!data || !data.getHighEntropyValues) {
        return Promise.resolve({});
    }

    var hints = ['architecture', 'bitness', 'fullVersionList', 'model', 'platformVersion'];

    return data.getHighEntropyValues(hints).then(function (values) {
        return {
            uaBrands: (values.fullVersionList || data.brands).slice(0, 10).map(function (brand) {
                return brand.brand + ' ' + brand.version;
            }),
            uaPlatform: data.platform,
            uaPlatformVersion: values.platformVersion,
            uaArchitecture: values.architecture,
            uaBitness: values.bitness,
            uaModel: values.model,
            uaMobile: data.mobile
        };
    }).catch(function () {
        return {};
    });
});
