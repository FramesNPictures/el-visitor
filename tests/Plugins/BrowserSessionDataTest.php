<?php

use FNP\ElVisitor\Models\Visitor;
use FNP\ElVisitor\Plugins\BrowserSessionData;
use FNP\ElVisitor\Services\BrowserDataStore;
use Illuminate\Http\Request;

function applyBrowserSessionData(Visitor $visitor, ?array $data): void
{
    $request = Request::create('/');

    if ( ! is_null($data)) {
        $request->setLaravelSession(app('session.store'));
        app(BrowserDataStore::class)->put($request->session(), 'full', $data);
    }

    app(BrowserSessionData::class, ['request' => $request])->apply($visitor);
}

it('provides the browser data from the session', function (): void {
    $visitor = new Visitor();
    $visitor->country = 'PL';
    $data = ['language' => 'pl-PL', 'timezone' => 'Europe/Warsaw', 'screenWidth' => 1920];

    applyBrowserSessionData($visitor, $data);

    expect($visitor->browserLanguage)->toBe('pl-PL')
        ->and($visitor->browserTimezone)->toBe('Europe/Warsaw')
        ->and($visitor->timezoneMismatch)->toBeFalse()
        ->and($visitor->browserData)->toBe($data);
});

it('flags a timezone foreign to the ip country', function (): void {
    $visitor = new Visitor();
    $visitor->country = 'US';

    applyBrowserSessionData($visitor, ['timezone' => 'Europe/Warsaw']);

    expect($visitor->timezoneMismatch)->toBeTrue();
});

it('does nothing without browser data', function (?array $data): void {
    $visitor = new Visitor();
    $visitor->country = 'US';

    applyBrowserSessionData($visitor, $data);

    expect($visitor)->toEqual(tap(new Visitor(), fn (Visitor $v) => $v->country = 'US'));
})->with(['no session' => [null], 'empty session' => [[]]]);

it('copes with values of an unexpected type', function (): void {
    $visitor = new Visitor();
    $visitor->country = 'US';

    applyBrowserSessionData($visitor, ['language' => ['en'], 'timezone' => 5]);

    expect($visitor->browserLanguage)->toBeNull()
        ->and($visitor->browserTimezone)->toBeNull()
        ->and($visitor->timezoneMismatch)->toBeNull();
});
