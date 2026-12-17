<?php

use FNP\ElVisitor\Models\Visitor;
use FNP\ElVisitor\Plugins\Services\DataByLocalDatabase;
use Illuminate\Support\Facades\Log;

// The MMDB databases are not committed - they are downloaded on demand. Skip rather
// than fail when they are missing, so a fresh checkout still has a green suite.
$databasesMissing = fn (): bool => ! file_exists(__DIR__ . '/../../storage/app/visitor/asn-ipv4.mmdb');

$skipReason = 'Local IP databases are not present. Run: composer update-databases';

it('resolves data from the local database for ipv4', function (): void {
    $visitor = new Visitor();
    $visitor->ip = '1.1.1.1';
    $visitor->ipVersion = 4;

    (new DataByLocalDatabase())->apply($visitor);

    // Based on 1.1.1.1, we expect Cloudflare
    expect($visitor->providerId)->toBe(13335)
        ->and($visitor->providerName)->toBe('Cloudflare, Inc.')
        ->and($visitor->country)->toBe('AU')
        ->and($visitor->region)->toBe('New South Wales');
})->skip($databasesMissing, $skipReason);

it('resolves data from the local database for ipv6', function (): void {
    $visitor = new Visitor();
    $visitor->ip = '2606:4700:4700::1111';
    $visitor->ipVersion = 6;

    (new DataByLocalDatabase())->apply($visitor);

    expect($visitor->providerId)->toBe(13335)
        ->and($visitor->providerName)->toBe('Cloudflare, Inc.')
        ->and($visitor->country)->toBe('CA')
        ->and($visitor->region)->toBe('Quebec');
})->skip($databasesMissing, $skipReason);

it('maps the remaining city fields', function (): void {
    $visitor = new Visitor();
    $visitor->ip = '81.2.69.142';
    $visitor->ipVersion = 4;

    (new DataByLocalDatabase())->apply($visitor);

    expect($visitor->timezone)->toBe('Europe/London')
        ->and($visitor->location)->toMatch('/^-?\d+\.\d+,-?\d+\.\d+$/');
})->skip($databasesMissing, $skipReason);

it('reads additional databases with their own field mapping', function (): void {
    config(['visitor.databases' => [
        'asn-ipv4.mmdb' => [
            'ip_version' => null,
            'fields' => [
                'providerType' => 'missing.path',
                'extra.network.owner' => 'autonomous_system_organization',
                'location' => ['autonomous_system_number', 'autonomous_system_organization'],
            ],
        ],
    ]]);

    $visitor = new Visitor();
    $visitor->ip = '1.1.1.1';
    $visitor->ipVersion = 4;
    $visitor->providerType = 'known';

    (new DataByLocalDatabase())->apply($visitor);

    expect($visitor->extra)->toBe(['network' => ['owner' => 'Cloudflare, Inc.']])
        ->and($visitor->location)->toBe('13335,Cloudflare, Inc.')
        ->and($visitor->providerType)->toBe('known')
        ->and($visitor->providerId)->toBeNull();
})->skip($databasesMissing, $skipReason);

it('logs an unknown property and carries on with the next database', function (): void {
    config(['visitor.databases' => [
        'asn-ipv4.mmdb' => ['ip_version' => 4, 'fields' => ['nonsense' => 'autonomous_system_number']],
        'dbip-city-ipv4.mmdb' => ['ip_version' => 4, 'fields' => ['country' => 'country_code']],
    ]]);
    Log::shouldReceive('warning')->once();

    $visitor = new Visitor();
    $visitor->ip = '8.8.8.8';
    $visitor->ipVersion = 4;

    (new DataByLocalDatabase())->apply($visitor);

    expect($visitor->country)->toBe('US');
})->skip($databasesMissing, $skipReason);

it('does nothing when the databases are missing', function (): void {
    config(['visitor.database_path' => '/nonexistent']);

    $visitor = new Visitor();
    $visitor->ip = '8.8.8.8';
    $visitor->ipVersion = 4;

    (new DataByLocalDatabase())->apply($visitor);

    expect($visitor->country)->toBeNull();
});
