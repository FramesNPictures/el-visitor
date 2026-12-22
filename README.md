# El Visitor

A Laravel package that resolves the current request into a single, richly populated `Visitor`
object — IP address and version, geolocation, network/ASN owner, device, browser, platform,
languages, bot detection and abuse reputation. An optional script adds what only the browser knows,
such as its timezone and screen size.

Everything is produced by a **plugin pipeline**. Each plugin receives the same `Visitor` instance
and fills in the fields it knows about, so you can add, remove or reorder sources without touching
application code. Geolocation and ASN lookups are served from local MaxMind-format (MMDB)
databases downloaded to your storage folder, so the default pipeline performs **no outbound HTTP
requests**.

## Requirements

- PHP 8.0+
- Laravel (the package is registered through Laravel's package auto-discovery)

## Installation

```bash
composer require framesnpictures/el-visitor
```

The service provider `FNP\ElVisitor\ElVisitorServiceProvider` is auto-discovered — no manual registration
is needed.

To customise the plugin pipeline, the databases or the browser script, publish the config:

```bash
php artisan vendor:publish --provider="FNP\ElVisitor\ElVisitorServiceProvider" --tag=config
```

This creates `config/visitor.php`.

Finally, download the local IP databases. They are **not shipped with the package**, so this step
is required for geolocation and ASN lookups to return anything:

```bash
php artisan visitor:mmdb
```

See [Local IP databases](#local-ip-databases) for how to wire this into a deployment.

To collect data from the browser as well, add `@visitor` to your layout, as described in
[Browser data](#browser-data).

## Usage

The package registers two singletons, so you can resolve either the service or the resolved
visitor directly:

```php
use FNP\ElVisitor\Models\Visitor;
use FNP\ElVisitor\Services\VisitorService;

// Inject the resolved visitor anywhere in your app
public function index(Visitor $visitor)
{
    return $visitor->country;   // 'US'
}

// Or go through the service
$visitor = app(VisitorService::class)->visitor();
```

The pipeline runs once, when `VisitorService` is first resolved, and the result is reused for the
rest of the request.

### Persisting the visitor cookie

Returning visitors are recognised by a cookie (`APP-V` by default) holding their UUID. On routes in
the `web` middleware group it is issued automatically for a year, as soon as the visitor has been
resolved.

Elsewhere, hand the response to `storeToken()`, typically from middleware. This sets the cookie for
400 days:

```php
app(VisitorService::class)->storeToken($response);
```

Until the cookie is issued, every request is treated as a new visitor (`$visitor->new === true`).

### Client IP address

Behind a proxy, the address is the first valid IP in `X-Forwarded-For`, or the one Cloudflare
provides. Clients can send these headers themselves, so do not base access control on
`$visitor->ip` unless your proxy overwrites them.

### Available data

| Property | Type | Description |
|---|---|---|
| `visitorId` | `?string` | UUID from the visitor cookie, or a freshly generated one |
| `requestId` | `?string` | Per-request identifier (Cloudflare Ray ID when available) |
| `new` | `?bool` | `true` when no visitor cookie was present |
| `ip` | `?string` | Client IP address |
| `ipVersion` | `?int` | `4` or `6` |
| `userAgent` | `?string` | Raw user agent string |
| `browser` / `device` / `platform` | `?string` | Detected client details |
| `languages` | `array` | Accepted languages, e.g. `['en-us']` |
| `uri` / `referer` | `?string` | Requested path and referring URL |
| `city` / `region` / `country` / `postcode` | `?string` | Geolocation (`country` is an ISO code) |
| `location` / `timezone` | `?string` | Coordinates and timezone |
| `providerId` / `providerName` | `?int` / `?string` | ASN number and owning organisation |
| `organisation` | `?string` | Convenience string, e.g. `AS13335 Cloudflare, Inc.` |
| `providerType` | `?string` | Network type, when known |
| `isRobot` / `isMobile` | `?bool` | Bot and mobile detection |
| `isTor` / `isDataCenter` | `?bool` | Populated by AbuseIPDB |
| `abuseScore` / `abuseReports` | `int` | AbuseIPDB confidence score and report count |
| `browserLanguage` / `browserTimezone` | `?string` | Reported by the browser, see [Browser data](#browser-data) |
| `timezoneMismatch` | `?bool` | `true` when the browser timezone is not used in the IP's country; `null` when unknown |
| `browserData` | `array` | Everything the browser reported |
| `extra` | `array` | Additional source-specific values |

## Browser data

Add the directive to your layout to collect details only the browser knows:

```blade
@visitor
</body>
```

It injects an inline script that posts the data to `POST /api/v1/visitor`, which stores it in the
session as sent. The `BrowserSessionData` plugin makes it available **from the next request
on**:

```php
$visitor->browserTimezone;             // 'Europe/Warsaw'
$visitor->timezoneMismatch;            // true for a US IP address
$visitor->browserData['screenWidth'];  // 1920
```

### Basic and full version

| Directive | Collects |
|---|---|
| `@visitor` | Everything listed [below](#collected-data) |
| `@visitor('basic')` | `language`, `languages`, `timezone`, `timezoneOffset`, `screenWidth`, `screenHeight`, `viewportWidth`, `viewportHeight`, `platform`, `cookiesEnabled` |

Reading device details may require the visitor's consent. Each version has its own interval, so you
can start with the basic one and switch to the full one on the first page rendered after the visitor
agrees:

```blade
@if($hasConsent)
    @visitor
@else
    @visitor('basic')
@endif
```

New values are merged into the stored ones, so a later basic call keeps the details of the full one.
They also stay in the session after consent is withdrawn, until you remove them:

```php
session()->forget(config('visitor.browser.session_key'));
```

### Collected data

| Group | Keys in `browserData` |
|---|---|
| Locale | `language`, `languages`, `locale`, `calendar`, `numberingSystem`, `hourCycle`, `timezone`, `timezoneOffset` (minutes ahead of UTC) |
| Screen | `screenWidth`, `screenHeight`, `availableWidth`, `availableHeight`, `viewportWidth`, `viewportHeight`, `colorDepth`, `pixelRatio`, `orientation`, `colorGamut`, `hdr` |
| Hardware | `cpuCores`, `memory` (GB), `maxTouchPoints`, `gpuVendor`, `gpuRenderer` |
| Browser | `platform`, `vendor`, `cookiesEnabled`, `pdfViewer`, `automated`, `doNotTrack`, `globalPrivacyControl`, `displayMode` |
| Preferences | `colorScheme`, `contrast`, `reducedMotion`, `forcedColors`, `pointer`, `hover` |
| Connection | `connectionType`, `connectionDownlink`, `connectionRtt`, `saveData` |
| Client hints | `uaBrands`, `uaPlatform`, `uaPlatformVersion`, `uaArchitecture`, `uaBitness`, `uaModel`, `uaMobile` |

Browsers differ in what they support, so treat every key as optional. The endpoint does not validate
the values and clients can forge them: escape them on output, do not rely on their type, and use
them as hints, not as proof.

### Reacting to the first visit

The first page is rendered before the browser has sent anything, so its `browserData` is empty. Two
events tell you as soon as the data has arrived. Both fire only when data is stored, so at most once
per interval for each version.

On the server, `VisitorDataCollected` carries the `Visitor` with the new data already included:

```php
use FNP\ElVisitor\Events\VisitorDataCollected;
use Illuminate\Support\Facades\Event;

Event::listen(function (VisitorDataCollected $event) {
    $event->version;                     // 'basic' or 'full'
    $event->visitor->timezoneMismatch;
    $event->visitor->browserData;
});
```

Listeners run during the call to the endpoint, so `$event->visitor->uri` is the endpoint itself and
`referer` the page the visitor is on.

In the browser, `visitor:collected` is dispatched on `document` once the server has stored the data.
Use it to load a part of the page that depends on it:

```js
document.addEventListener('visitor:collected', function (event) {
    event.detail.version;        // 'basic' or 'full'
    event.detail.data.timezone;  // the data as sent
});
```

### Sending the data elsewhere

`@visitor` keeps the data in the session, once per interval. To send it somewhere else instead, e.g.
with each page view to your own endpoint, or from pages without a session, use the parts of the
script on their own. Both are JavaScript expressions to put in your own script:

```blade
<script>
    const collect = {!! app(\FNP\ElVisitor\Services\BrowserScript::class)->collector() !!};
    const trackStay = {!! app(\FNP\ElVisitor\Services\BrowserScript::class)->stayTracker() !!};

    trackStay({
        delay: 2000,
        shown: seconds => collect().then(data => navigator.sendBeacon('/my-endpoint', JSON.stringify({ seconds, data }))),
        hidden: seconds => navigator.sendBeacon('/my-endpoint', JSON.stringify({ seconds })),
    });
</script>
```

| Expression | Gives |
|---|---|
| `collector('full')` / `collector('basic')` | `collect()`, returning a promise of the same data as `@visitor` or `@visitor('basic')` |
| `stayTracker()` | `trackStay(options)`, measuring how long the page is visible |

`trackStay` counts only the time the page is visible, not a background tab or a minimised window.
It calls `shown` once the page has been visible for `delay` milliseconds (2000 by default), and
`hidden` each time it is hidden after that, including when the visitor leaves. Both receive the
seconds visible so far. As `hidden` may be the last moment the page runs, send from it with
`navigator.sendBeacon`. It returns `{ seconds }`, a function giving the seconds visible so far.

Neither needs a session, a token or the endpoint. If they are all you use, you can set
`browser.enabled` to `false` to remove the endpoint. The data is the same as in
[Collected data](#collected-data), so the same caution applies: clients can forge it.

### Settings

The `browser` section of the config controls the feature:

| Key | Default | Description |
|---|---|---|
| `enabled` | `true` | `false` removes the endpoint and makes the directive render nothing |
| `path` | `api/v1/visitor` | Endpoint URL |
| `middleware` | `['web']` | Must start the session, which the `api` group does not |
| `interval` | `300` | Seconds before the browser sends its data again, counted separately for each version |
| `session_key` | `el-visitor.browser` | Where the data is stored in the session |

### The endpoint

The script calls `POST /api/v1/visitor?version=basic` or `?version=full` with the data as JSON. Data
is stored once per interval for each version; earlier calls succeed but leave the session unchanged.
`next` is the number of seconds until new data is accepted:

```json
{"stored": true, "next": 300}
```

Every call needs a one-time token, sent as `X-Visitor-Token`. `@visitor` issues it to the session when
the page is rendered, one for each version, and it is used up once data is stored. Calls without a
valid token are refused with a 403, so data is only accepted from a session that has loaded one of
your pages. It does not prove that the data is genuine, as a bot can load the page as well.

The script remembers `next` in `localStorage` and does not call the endpoint before it is due.

Despite its path, the endpoint belongs to the `web` group, because it needs the session. CSRF
protection therefore applies, which the script takes care of. There is no limit on the size of the
data other than that of your server; add e.g. `throttle:30,1` to `middleware` to limit the number of
calls per IP address.

### Good to know

- **Full-page caching:** do not cache pages with `@visitor` for several visitors (Cloudflare, Varnish,
  response caches). They would all get the token of the first one, and their data would be refused.
- **Routes without a session:** the directive renders nothing there.
- **Content Security Policy:** the nonce from `Vite::useCspNonce()` is applied automatically. Pass
  your own with `@visitor(nonce: $nonce)`.
- **Timezones:** install the `intl` extension, so that legacy names such as `Asia/Calcutta` are
  matched to their country. A browser reporting `UTC` counts as a mismatch.
- **Session driver:** the data takes 1-2 KB, which can exceed the 4 KB limit of the `cookie` driver.
- **Discarded sessions:** when the session is invalidated, e.g. on logout, the data is missing until
  the interval has passed in the browser.
- **Early resolution:** a `Visitor` resolved before the session has started, e.g. in global
  middleware, has no browser data for that request.

## Configuration

`config/visitor.php` holds the cookie name, the [browser data](#browser-data) settings, the
[databases](#local-ip-databases) and the ordered plugin pipeline:

```php
return [
    'cookie'  => 'APP-V',

    'plugins' => [
        FNP\ElVisitor\Plugins\ProvideBasicVisitorData::class,
        FNP\ElVisitor\Plugins\RecogniseIPVersion::class,
        FNP\ElVisitor\Plugins\MobileBrowserDetection::class,
        FNP\ElVisitor\Plugins\BotCrowlerDetection::class,
        FNP\ElVisitor\Plugins\ProvideCloudFlareIPData::class,
        FNP\ElVisitor\Plugins\JenssegersAgentDetection::class,
        FNP\ElVisitor\Plugins\ClientHintsDetection::class,
        FNP\ElVisitor\Plugins\Services\DataByLocalDatabase::class,
        FNP\ElVisitor\Plugins\BrowserSessionData::class,
    ],

    // ...
];
```

Order matters: plugins run top to bottom, and later plugins generally overwrite values set by
earlier ones. Keep `BrowserSessionData` after the geolocation plugins, as it compares the browser
timezone with the country they find.

### Upgrading

- The service provider is now `FNP\ElVisitor\ElVisitorServiceProvider` instead of `ElVisitorModule`.
  Auto-discovery picks it up; update it only where you have registered it yourself.
- `app:visitor:update` is now `visitor:mmdb`. Update your deployment scripts and schedule.
- Databases are now read from `storage/app/visitor` instead of the package's `data/` folder. Run
  `php artisan visitor:mmdb` once to download them there.
- If you have published the config, add `FNP\ElVisitor\Plugins\BrowserSessionData::class` to your
  `plugins`. The other new sections use the package defaults until you add them.

### Enabled by default

| Plugin | Fills in |
|---|---|
| `ProvideBasicVisitorData` | `visitorId`, `requestId`, `new`, `ip`, `uri`, `userAgent`, `referer` |
| `RecogniseIPVersion` | `ipVersion` |
| `MobileBrowserDetection` | `isMobile` |
| `BotCrowlerDetection` | `isRobot` |
| `ProvideCloudFlareIPData` | `ip`, `country`, `requestId` from `CF-*` headers |
| `JenssegersAgentDetection` | `browser`, `device`, `platform`, `languages`, `isRobot` |
| `ClientHintsDetection` | `platform`, `isMobile` from `Sec-CH-UA-*` headers |
| `Services\DataByLocalDatabase` | `providerId`, `providerName`, `organisation`, `city`, `region`, `country`, `postcode`, `timezone`, `location`, `extra.subregion` |
| `BrowserSessionData` | `browserLanguage`, `browserTimezone`, `timezoneMismatch`, `browserData` |

### Optional API-backed plugins

These are **not enabled by default** because they require an API token and make outbound HTTP
requests. Responses are cached for 7 days, and private/non-routable IPs are skipped.

| Plugin | Service | Fills in |
|---|---|---|
| `Services\DataByAbuseIPDB` | [AbuseIPDB](https://www.abuseipdb.com/) | `abuseScore`, `abuseReports`, `isTor`, `isDataCenter`, `country`, `organisation`, `providerName`, `providerType`, `extra` |
| `Services\LocationByIpinfoIO` | [ipinfo.io](https://ipinfo.io/) | `ip`, `city`, `region`, `country`, `postcode`, `location`, `timezone`, `organisation` |
| `Services\LocationByDbIpCom` | [db-ip.com](https://db-ip.com/) | `city`, `region`, `country` |

Plugins that take constructor arguments are configured using the class name as the **key** and the
arguments as the **value**:

```php
'plugins' => [
    // ...
    FNP\ElVisitor\Plugins\Services\DataByAbuseIPDB::class => [
        'token' => env('ABUSEIPDB_TOKEN'),
    ],
    FNP\ElVisitor\Plugins\Services\LocationByIpinfoIO::class => [
        'token' => env('IPINFO_IO_TOKEN'),
    ],
],
```

If a token is `null`, the plugin returns immediately and does nothing. Network and API failures are
caught and logged rather than thrown, so a failing lookup never breaks the request.

### Writing your own plugin

Implement `VisitorPlugin` and add the class to the pipeline. Plugins are resolved from the
container, so dependencies are injected automatically.

```php
namespace App\Visitor;

use FNP\ElVisitor\Interfaces\VisitorPlugin;
use FNP\ElVisitor\Models\Visitor;

class MyPlugin implements VisitorPlugin
{
    public function apply(Visitor $visitor): void
    {
        $visitor->extra['internal'] = true;
    }
}
```

## Local IP databases

The MMDB files listed under `databases` in the config back the `DataByLocalDatabase` plugin. They
are **not distributed with this package**: together they are close to 200 MB and are rebuilt
upstream daily to monthly. Download them instead:

```bash
php artisan visitor:mmdb
```

The command downloads every configured file into `database_path` (`storage/app/visitor` by
default), verifies it before replacing the previous one, and exits non-zero if any download fails.

### Adding your own databases

Each entry is keyed by file name and describes where the file comes from and how its records map
to the visitor:

```php
'databases' => [
    // ... the defaults

    'proxies.mmdb' => [
        'url'        => 'https://example.com/proxies.mmdb',
        'ip_version' => null,
        'fields'     => [
            'isTor'           => 'traits.is_tor',
            'providerType'    => 'traits.usage_type',
            'location'        => ['location.latitude', 'location.longitude'],
            'extra.proxyType' => 'traits.proxy_type',
        ],
    ],
],
```

| Key | Description |
|---|---|
| `url` | Direct link to the uncompressed `.mmdb` file. Use `null` for a file you put in place yourself |
| `ip_version` | `4` or `6`, or `null` when the file covers both |
| `fields` | `Visitor` property => path within the record, in dot notation |

Prefix a property with `extra.` to store a value that has no property of its own in
`$visitor->extra`. A list of paths is joined with a comma, and skipped unless all of them have a
value.

Databases are consulted top to bottom and **later non-empty values win, field by field**. With the
defaults, the city comes from DB-IP while the postcode and timezone come from GeoLite2, so they can
disagree for the same address. Reorder or remove entries if you prefer a single source.

### Deploying

Run the command as a deployment step and schedule it to keep the data fresh:

```php
Schedule::command('visitor:mmdb')->weekly();
```

If `storage/` is shared between releases, as it usually is, the files survive deployments.
Otherwise, download them on every deploy.

If the files are absent, every lookup is skipped and the geolocation and ASN fields stay `null`.
Nothing throws, so treat a non-zero exit from `visitor:mmdb` as a deployment failure.

## IP data credits

The default databases are **not produced by this package**. They are compiled and
published by [**sapics/ip-location-db**](https://github.com/sapics/ip-location-db), which converts
several freely available IP datasets into MMDB format. Full credit for this data goes to that
project and to the upstream data providers below.

| Files | Upstream dataset | Original source | License |
|---|---|---|---|
| `geolite2-city-ipv4.mmdb`, `geolite2-city-ipv6.mmdb` | [`geolite2-city`](https://github.com/sapics/ip-location-db/tree/main/geolite2-city) | GeoLite2 by [MaxMind](https://www.maxmind.com/) | [CC BY-SA 4.0](https://creativecommons.org/licenses/by-sa/4.0/) |
| `dbip-city-ipv4.mmdb`, `dbip-city-ipv6.mmdb` | [`dbip-city`](https://github.com/sapics/ip-location-db/tree/main/dbip-city) | DB-IP Lite by [DB-IP](https://db-ip.com/) | [CC BY 4.0](https://creativecommons.org/licenses/by/4.0/) |
| `asn-ipv4.mmdb`, `asn-ipv6.mmdb` | [`origin-asn`](https://github.com/sapics/ip-location-db/tree/main/origin-asn) | RIR / NRO delegation data | [PDDL 1.0](https://opendatacommons.org/licenses/pddl/1-0/) |

> **Why `origin-asn`?** Upstream publishes four ASN builds, and `origin-asn` is the only one that
> populates `autonomous_system_organization` — `iptoasn-asn`, `dbip-asn` and `geolite2-asn` all
> return the AS number with an empty organisation name, which would leave `providerName` and
> `organisation` blank. PDDL is a public-domain dedication, so these files need no attribution.

### Required attribution

Both city databases carry attribution requirements. If you redistribute this package or expose the
data it produces, include the following notices:

> This product includes GeoLite2 data created by MaxMind, available from
> [https://www.maxmind.com](https://www.maxmind.com)

> IP Geolocation by [DB-IP](https://db-ip.com)

GeoLite2 is additionally governed by MaxMind's
[GeoLite2 End User Licence Agreement](https://www.maxmind.com/en/geolite2/eula), and the CC BY-SA
4.0 share-alike terms apply to derivative datasets. Review both before redistributing.

## Development

```bash
composer update-databases  # download the IP databases (needed once, before testing)
composer test              # run the Pest test suite
composer lint              # fix formatting with Laravel Pint
```

The `DataByLocalDatabase` tests assert against real database lookups. They are skipped rather
than failed when the databases have not been downloaded, so the suite is green on a fresh
checkout — run `composer update-databases` to exercise them.
