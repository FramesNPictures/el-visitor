<?php

use FNP\ElVisitor\Events\VisitorDataCollected;
use FNP\ElVisitor\Models\Visitor;
use FNP\ElVisitor\Services\BrowserDataStore;
use Illuminate\Support\Facades\Event;
use Illuminate\Testing\TestResponse;

const BROWSER_DATA = 'el-visitor.browser.data';

// Sends the data the way a page with the script would: with the token issued to the session
function sendBrowserData(string $version, array $data): TestResponse
{
    $token = app(BrowserDataStore::class)->token(session()->driver(), $version);

    return test()->postJson("/api/v1/visitor?version={$version}", $data, ['X-Visitor-Token' => $token]);
}

it('stores the data in the session as sent', function (): void {
    $data = ['language' => 'en-GB', 'screenWidth' => 'wide', 'custom' => ['nested' => [1, 2]]];

    sendBrowserData('full', $data)
        ->assertOk()
        ->assertExactJson(['stored' => true, 'next' => 300]);

    expect(session(BROWSER_DATA))->toBe($data);
});

it('accepts data once per interval', function (): void {
    $this->freezeTime();
    sendBrowserData('full', ['language' => 'en'])->assertOk();

    $this->travel(100)->seconds();
    sendBrowserData('full', ['language' => 'pl'])
        ->assertExactJson(['stored' => false, 'next' => 200]);
    expect(session(BROWSER_DATA))->toBe(['language' => 'en']);

    $this->travel(200)->seconds();
    sendBrowserData('full', ['language' => 'pl'])->assertJson(['stored' => true]);
    expect(session(BROWSER_DATA))->toBe(['language' => 'pl']);
});

it('keeps a separate interval for each version', function (): void {
    $this->freezeTime();

    sendBrowserData('basic', ['language' => 'en'])->assertJson(['stored' => true]);
    sendBrowserData('full', ['language' => 'en', 'memory' => 8])->assertJson(['stored' => true]);

    sendBrowserData('basic', [])->assertJson(['stored' => false]);
    sendBrowserData('full', [])->assertJson(['stored' => false]);
    sendBrowserData('other', [])->assertJson(['stored' => false]);
});

it('keeps the full details when the basic version runs afterwards', function (): void {
    sendBrowserData('full', ['language' => 'en', 'memory' => 8])->assertOk();
    sendBrowserData('basic', ['language' => 'pl'])->assertOk();

    expect(session(BROWSER_DATA))->toBe(['language' => 'pl', 'memory' => 8]);
});

it('announces the visitor including the data just stored', function (): void {
    Event::fake([VisitorDataCollected::class]);

    sendBrowserData('basic', ['timezone' => 'Europe/Warsaw'])->assertOk();

    Event::assertDispatched(
        VisitorDataCollected::class,
        fn (VisitorDataCollected $event) => $event->version === 'basic'
            && $event->visitor === app(Visitor::class)
            && $event->visitor->browserData === ['timezone' => 'Europe/Warsaw'],
    );
});

it('refreshes a visitor resolved before the data was stored', function (): void {
    Event::fake([VisitorDataCollected::class]);
    $visitor = app(Visitor::class);
    $visitor->country = 'US';
    expect($visitor->browserData)->toBe([]);

    sendBrowserData('full', ['timezone' => 'Europe/Warsaw'])->assertOk();

    Event::assertDispatched(
        VisitorDataCollected::class,
        fn (VisitorDataCollected $event) => $event->visitor === $visitor && $visitor->timezoneMismatch === true,
    );
});

it('does not announce calls within the interval', function (): void {
    Event::fake([VisitorDataCollected::class]);

    sendBrowserData('full', ['language' => 'en'])->assertOk();
    sendBrowserData('full', ['language' => 'en'])->assertOk();

    Event::assertDispatchedTimes(VisitorDataCollected::class, 1);
});

it('refuses calls without the token issued to the session', function (array $headers): void {
    app(BrowserDataStore::class)->token(session()->driver(), 'full');

    $this->postJson('/api/v1/visitor', ['language' => 'en'], $headers)->assertForbidden();

    expect(session(BROWSER_DATA))->toBeNull();
})->with(['missing' => [[]], 'wrong' => [['X-Visitor-Token' => 'guess']]]);

it('refuses calls from a session that was not issued a token', function (): void {
    $this->postJson('/api/v1/visitor', ['language' => 'en'], ['X-Visitor-Token' => 'guess'])->assertForbidden();
});

it('accepts a token once and only for its version', function (): void {
    $headers = ['X-Visitor-Token' => app(BrowserDataStore::class)->token(session()->driver(), 'full')];

    $this->postJson('/api/v1/visitor?version=basic', ['a' => 1], $headers)->assertForbidden();
    $this->postJson('/api/v1/visitor?version=full', ['a' => 1], $headers)->assertOk();

    $this->travel(301)->seconds();
    $this->postJson('/api/v1/visitor?version=full', ['a' => 2], $headers)->assertForbidden();
    expect(session(BROWSER_DATA))->toBe(['a' => 1]);
});
