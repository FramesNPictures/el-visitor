<?php

namespace FNP\ElVisitor\Http\Controllers;

use FNP\ElVisitor\Events\VisitorDataCollected;
use FNP\ElVisitor\Models\Visitor;
use FNP\ElVisitor\Plugins\BrowserSessionData;
use FNP\ElVisitor\Services\BrowserDataStore;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class BrowserDataController
{
    /**
     * Stores the browser data as sent, once per interval for each version of the script.
     * "next" tells the browser when to call again.
     */
    public function __invoke(Request $request, BrowserDataStore $store): JsonResponse
    {
        $session = $request->session();

        // Only the known versions, as any other would come with an interval of its own
        $version = $request->query('version') === 'basic' ? 'basic' : 'full';
        $wait = $store->secondsUntilDue($session, $version);

        if ($wait > 0) {
            return new JsonResponse(['stored' => false, 'next' => $wait]);
        }

        if ( ! $store->redeemToken($session, $version, $request->header('X-Visitor-Token'))) {
            return new JsonResponse(['message' => 'Invalid visitor token.'], 403);
        }

        $store->put($session, $version, $request->json()->all());

        event(new VisitorDataCollected($this->visitor(), $version));

        return new JsonResponse(['stored' => true, 'next' => $store->interval()]);
    }

    protected function visitor(): Visitor
    {
        $visitor = app(Visitor::class);

        // Middleware may have resolved the visitor before the data was stored
        app(BrowserSessionData::class)->apply($visitor);

        return $visitor;
    }
}
