<?php

/*
 * Field mappings shared by the default databases below.
 */
$asnFields = [
    'providerId' => 'autonomous_system_number',
    'providerName' => 'autonomous_system_organization',
];

$cityFields = [
    'city' => 'city',
    'region' => 'state1',
    'extra.subregion' => 'state2',
    'country' => 'country_code',
    'postcode' => 'postcode',
    'timezone' => 'timezone',
    'location' => ['latitude', 'longitude'],
];

$databaseUrl = 'https://github.com/sapics/ip-location-db/releases/download/latest/';

return [
    /*
    |--------------------------------------------------------------------------
    | Visitor Cookie
    |--------------------------------------------------------------------------
    |
    | This is the name of the cookie used to recognise returning visitors. It
    | holds the unique identifier that was assigned to the visitor on their
    | first visit to your application.
    |
    */

    'cookie' => 'APP-V',

    /*
    |--------------------------------------------------------------------------
    | Visitor Plugins
    |--------------------------------------------------------------------------
    |
    | These plugins are run from top to bottom to fill in the details of the
    | visitor, with later plugins generally overwriting earlier values. You may
    | add your own plugins here, or remove the ones you do not need.
    |
    | The browser session plugin compares the timezone of the browser with the
    | country of the IP address, so keep it after the geolocation plugins.
    |
    */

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

    /*
    |--------------------------------------------------------------------------
    | Browser Data
    |--------------------------------------------------------------------------
    |
    | Here you may configure the @visitor Blade directive, which collects
    | details from the browser, and the endpoint that stores them in the
    | session. When disabled, the directive renders nothing and there is no
    | endpoint.
    |
    | The middleware must start the session, so the "api" group will not work.
    | The interval is the number of seconds before the browser sends its data
    | again, counted separately for the basic and the full script.
    |
    */

    'browser' => [
        'enabled' => true,
        'path' => 'api/v1/visitor',
        'middleware' => ['web'],
        'interval' => 300,
        'session_key' => 'el-visitor.browser',
    ],

    /*
    |--------------------------------------------------------------------------
    | Database Path
    |--------------------------------------------------------------------------
    |
    | This is the folder where the "visitor:mmdb" command stores the local IP
    | databases, and where they are read from when resolving a visitor.
    |
    */

    'database_path' => storage_path('app/visitor'),

    /*
    |--------------------------------------------------------------------------
    | IP Databases
    |--------------------------------------------------------------------------
    |
    | Here you may define the MMDB databases used to look up the IP address,
    | keyed by file name. They are consulted from top to bottom, and later
    | values take precedence unless they are empty.
    |
    | url:        where to download the file from, or null to provide it yourself
    | ip_version: 4 or 6, or null when the file covers both
    | fields:     visitor property => path within the record
    |
    | Paths use dot notation, and a list of paths is joined with a comma. You
    | may use "extra.name" for values without a property of their own.
    |
    */

    'databases' => [
        'asn-ipv4.mmdb' => [
            'url' => $databaseUrl . 'origin-asn-ipv4.mmdb',
            'ip_version' => 4,
            'fields' => $asnFields,
        ],
        'asn-ipv6.mmdb' => [
            'url' => $databaseUrl . 'origin-asn-ipv6.mmdb',
            'ip_version' => 6,
            'fields' => $asnFields,
        ],
        'geolite2-city-ipv4.mmdb' => [
            'url' => $databaseUrl . 'geolite2-city-ipv4.mmdb',
            'ip_version' => 4,
            'fields' => $cityFields,
        ],
        'geolite2-city-ipv6.mmdb' => [
            'url' => $databaseUrl . 'geolite2-city-ipv6.mmdb',
            'ip_version' => 6,
            'fields' => $cityFields,
        ],
        'dbip-city-ipv4.mmdb' => [
            'url' => $databaseUrl . 'dbip-city-ipv4.mmdb',
            'ip_version' => 4,
            'fields' => $cityFields,
        ],
        'dbip-city-ipv6.mmdb' => [
            'url' => $databaseUrl . 'dbip-city-ipv6.mmdb',
            'ip_version' => 6,
            'fields' => $cityFields,
        ],
    ],
];
