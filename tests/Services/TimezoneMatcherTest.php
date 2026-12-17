<?php

use FNP\ElVisitor\Services\TimezoneMatcher;

it('compares a timezone with a country', function (?string $timezone, ?string $country, ?bool $expected): void {
    expect((new TimezoneMatcher())->differs($timezone, $country))->toBe($expected);
})->with([
    ['Europe/London', 'GB', false],
    ['America/Los_Angeles', 'US', false],
    ['America/Los_Angeles', 'us', false],
    ['Asia/Tokyo', 'US', true],
    ['UTC', 'DE', true],
    [null, 'US', null],
    ['Europe/London', null, null],
    ['Europe/London', 'XX', null],
    ['Europe/London', 'T1', null],
]);

it('recognises legacy timezone names', function (string $timezone, string $country): void {
    expect((new TimezoneMatcher())->differs($timezone, $country))->toBeFalse();
})->with([
    ['Asia/Calcutta', 'IN'],
    ['Europe/Kiev', 'UA'],
    ['America/Buenos_Aires', 'AR'],
])->skip( ! class_exists(IntlTimeZone::class), 'Requires the intl extension');
