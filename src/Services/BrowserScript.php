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
        if ( ! isset(self::VERSIONS[$version])) {
            throw new InvalidArgumentException("Unknown @visitor version \"{$version}\", use \"full\" or \"basic\"");
        }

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
            '/* __EL_VISITOR_SECTIONS__ */' => implode("\n", array_map([$this, 'source'], self::VERSIONS[$version])),
        ]);

        $nonce ??= Vite::cspNonce();
        $attributes = $nonce ? ' nonce="' . e($nonce) . '"' : '';

        return "<script{$attributes}>{$script}</script>";
    }

    protected function source(string $file): string
    {
        return file_get_contents(__DIR__ . '/../../resources/js/' . $file);
    }
}
