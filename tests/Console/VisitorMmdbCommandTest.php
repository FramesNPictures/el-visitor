<?php

use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Sleep;

beforeEach(function (): void {
    Sleep::fake();
    $this->folder = sys_get_temp_dir() . '/el-visitor-' . uniqid();
    config([
        'visitor.database_path' => $this->folder,
        'visitor.databases' => [
            'custom.mmdb' => ['url' => 'https://example.com/custom.mmdb', 'fields' => []],
            'manual.mmdb' => ['url' => null, 'fields' => []],
        ],
    ]);
});

afterEach(fn () => File::deleteDirectory($this->folder));

// The smallest file the reader accepts: an empty search tree followed by its metadata
function minimalMmdb(): string
{
    $text = fn (string $value): string => chr(0x40 | strlen($value)) . $value;

    return str_repeat("\0", 6 + 16) . "\xab\xcd\xefMaxMind.com" . "\xe9"
        . $text('node_count') . "\xc1\x01"
        . $text('record_size') . "\xa1\x18"
        . $text('ip_version') . "\xa1\x04"
        . $text('database_type') . $text('test')
        . $text('languages') . "\x00\x04"
        . $text('binary_format_major_version') . "\xa1\x02"
        . $text('binary_format_minor_version') . "\xa0"
        . $text('build_epoch') . "\x01\x02\x01"
        . $text('description') . "\xe0";
}

it('downloads the configured databases', function (): void {
    Http::fake(['example.com/*' => Http::response(minimalMmdb())]);

    $this->artisan('visitor:mmdb')->assertSuccessful();

    Http::assertSentCount(1);
    expect(File::get($this->folder . '/custom.mmdb'))->toBe(minimalMmdb())
        ->and(File::files($this->folder))->toHaveCount(1);
});

it('keeps the existing file when the download is unusable', function (string $body, int $status): void {
    File::makeDirectory($this->folder);
    File::put($this->folder . '/custom.mmdb', 'previous');
    Http::fake(['example.com/*' => Http::response($body, $status)]);

    $this->artisan('visitor:mmdb')->assertFailed();

    expect(File::get($this->folder . '/custom.mmdb'))->toBe('previous')
        ->and(File::files($this->folder))->toHaveCount(1);
})->with(['http error' => ['Not found', 404], 'not a database' => ['<html></html>', 200]]);
