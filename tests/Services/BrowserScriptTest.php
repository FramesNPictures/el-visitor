<?php

use FNP\ElVisitor\Services\BrowserDataStore;
use FNP\ElVisitor\Services\BrowserScript;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Blade;
use Illuminate\Support\Str;

beforeEach(fn () => request()->setLaravelSession(session()->driver()));

it('injects the configured script', function (): void {
    config(['visitor.browser.interval' => 120]);

    $html = Blade::render('@visitor');

    expect($html)->toStartWith('<script>')
        ->toContain('"interval":120', '\/api\/v1\/visitor')
        ->toContain('timeZone', 'WEBGL_debug_renderer_info')
        ->not->toContain('__EL_VISITOR');
});

it('accepts a csp nonce', function (): void {
    expect(Blade::render('@visitor(nonce: $nonce)', ['nonce' => 'a"b']))->toStartWith('<script nonce="a&quot;b">');
});

it('renders nothing when disabled', function (): void {
    config(['visitor.browser.enabled' => false]);

    expect(Blade::render('@visitor'))->toBe('');
});

it('offers a basic version', function (): void {
    expect(Blade::render("@visitor('basic')"))
        ->toContain('timeZone')
        ->not->toContain('WEBGL_debug_renderer_info', 'userAgentData', '__EL_VISITOR');
});

it('refuses an unknown version', function (): void {
    app(BrowserScript::class)->render('tiny');
})->throws(InvalidArgumentException::class);

it('issues one token per version until it is used', function (): void {
    $token = fn (string $version) => Str::match('/"token":"(\w{40})"/', app(BrowserScript::class)->render($version));
    $first = $token('full');

    expect($first)->not->toBeEmpty()
        ->and($token('full'))->toBe($first)
        ->and($token('basic'))->not->toBe($first);

    app(BrowserDataStore::class)->redeemToken(session()->driver(), 'full', $first);

    expect($token('full'))->not->toBe($first);
});

it('renders nothing without a session', function (): void {
    app()->instance('request', Request::create('/'));

    expect(Blade::render('@visitor'))->toBe('');
});

it('offers the collector on its own, without a session', function (): void {
    app()->instance('request', Request::create('/'));

    $script = app(BrowserScript::class);

    expect($script->collector())->toStartWith('//')
        ->toContain('return function collect()', 'timeZone', 'WEBGL_debug_renderer_info')
        ->not->toContain('__EL_VISITOR', 'X-Visitor-Token')
        ->and($script->collector('basic'))->toContain('timeZone')
        ->not->toContain('WEBGL_debug_renderer_info');
});

it('refuses an unknown collector version', function (): void {
    app(BrowserScript::class)->collector('tiny');
})->throws(InvalidArgumentException::class);

it('offers the stay tracker', function (): void {
    expect(app(BrowserScript::class)->stayTracker())
        ->toContain('return function trackStay(options)', 'visibilitychange', 'pagehide');
});
