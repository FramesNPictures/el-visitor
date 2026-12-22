<?php

namespace FNP\ElVisitor\Services;

use Illuminate\Support\Facades\Vite;
use InvalidArgumentException;

/**
 * Renders the script tag behind the @visitor Blade directive.
 */
class BrowserScript
{
    /**
     * Files with the data sections each version of the script collects.
     */
    protected const VERSIONS = [
        'full' => ['basic.js', 'extended.js'],
        'basic' => ['basic.js'],
    ];

    public function __construct(protected BrowserDataStore $store) {}

    public function render(string $version = 'full', ?string $nonce = null): string
    {
        // Checked before the session, so that a typo shows up on every page
        $collector = $this->collector($version);

        // Without a session there is neither a token to issue nor a place for the data
        if ( ! config('visitor.browser.enabled', true) || ! request()->hasSession()) {
            return '';
        }

        $config = json_encode([
            // Relative to the host, so it also works behind a proxy that terminates TLS
            'url' => request()->getBaseUrl() . route('visitor.browser', ['version' => $version], false),
            'version' => $version,
            'csrfToken' => csrf_token(),
            'token' => $this->store->token(request()->session(), $version),
            'interval' => $this->store->interval(),
        ], JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_THROW_ON_ERROR);

        $script = strtr($this->source('visitor.js'), [
            '__EL_VISITOR_CONFIG__' => $config,
            '__EL_VISITOR_COLLECTOR__' => $collector,
        ]);

        $nonce ??= Vite::cspNonce();
        $attributes = $nonce ? ' nonce="' . e($nonce) . '"' : '';

        return "<script{$attributes}>{$script}</script>";
    }

    /**
     * A JavaScript expression giving a function that collects what the browser knows, the same data as the
     * given version of @visitor, as a promise of one object. For pages sending the data elsewhere:
     *
     *     const collect = {!! app(BrowserScript::class)->collector() !!};
     *     collect().then(data => ...);
     */
    public function collector(string $version = 'full'): string
    {
        if ( ! isset(self::VERSIONS[$version])) {
            throw new InvalidArgumentException("Unknown @visitor version \"{$version}\", use \"full\" or \"basic\"");
        }

        return strtr($this->source('collector.js'), [
            '/* __EL_VISITOR_SECTIONS__ */' => implode("\n", array_map([$this, 'source'], self::VERSIONS[$version])),
        ]);
    }

    /**
     * A JavaScript expression giving trackStay(options), which measures how long the page is visible and
     * reports it when the page has been shown and each time it is hidden (resources/js/stay.js):
     *
     *     const trackStay = {!! app(BrowserScript::class)->stayTracker() !!};
     *     trackStay({ shown: seconds => ..., hidden: seconds => navigator.sendBeacon(url, ...) });
     */
    public function stayTracker(): string
    {
        return $this->source('stay.js');
    }

    protected function source(string $file): string
    {
        return file_get_contents(__DIR__ . '/../../resources/js/' . $file);
    }
}
