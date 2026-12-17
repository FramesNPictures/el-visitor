// Data every browser provides without looking into the device or the preferences of its user.

sections.push(function () {
    return {
        language: navigator.language,
        languages: Array.prototype.slice.call(navigator.languages || [], 0, 20),
        timezone: Intl.DateTimeFormat().resolvedOptions().timeZone,
        // Minutes ahead of UTC
        timezoneOffset: -new Date().getTimezoneOffset()
    };
});

sections.push(function () {
    return {
        screenWidth: screen.width,
        screenHeight: screen.height,
        viewportWidth: window.innerWidth,
        viewportHeight: window.innerHeight,
        platform: navigator.platform,
        cookiesEnabled: navigator.cookieEnabled
    };
});
