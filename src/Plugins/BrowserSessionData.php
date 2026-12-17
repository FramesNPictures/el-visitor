<?php

namespace FNP\ElVisitor\Plugins;

use FNP\ElVisitor\Interfaces\VisitorPlugin;
use FNP\ElVisitor\Models\Visitor;
use FNP\ElVisitor\Services\BrowserDataStore;
use FNP\ElVisitor\Services\TimezoneMatcher;
use Illuminate\Http\Request;

/**
 * Provides the data collected in the browser by the @visitor directive.
 */
class BrowserSessionData implements VisitorPlugin
{
    public function __construct(
        protected Request $request,
        protected BrowserDataStore $store,
        protected TimezoneMatcher $timezones,
    ) {}

    public function apply(Visitor $visitor): void
    {
        // No session on stateless routes, or before the session middleware has run
        if ( ! $this->request->hasSession()) {
            return;
        }

        $data = $this->store->get($this->request->session());

        if ( ! $data) {
            return;
        }

        $visitor->browserData = $data;
        $visitor->browserLanguage = $this->text($data, 'language') ?? $visitor->browserLanguage;
        $visitor->browserTimezone = $this->text($data, 'timezone') ?? $visitor->browserTimezone;

        // Compared on every request, as the IP may change while the session lives on
        $visitor->timezoneMismatch = $this->timezones->differs($visitor->browserTimezone, $visitor->country);
    }

    /**
     * The endpoint stores whatever it receives, so the type cannot be relied on.
     */
    protected function text(array $data, string $key): ?string
    {
        return is_string($data[$key] ?? null) ? $data[$key] : null;
    }
}
