<?php

namespace FNP\ElVisitor\Services;

use Illuminate\Contracts\Session\Session;
use Illuminate\Support\Str;

/**
 * Keeps the data sent by the browser in the session.
 */
class BrowserDataStore
{
    /**
     * Token allowing one call from this version of the script. Pages rendered before it is used share
     * it, so that opening several of them does not invalidate the earlier ones.
     */
    public function token(Session $session, string $version): string
    {
        $key = $this->key() . '.token.' . $version;

        if ( ! $session->has($key)) {
            $session->put($key, Str::random(40));
        }

        return $session->get($key);
    }

    /**
     * Whether the token is the one issued to this session. A valid token cannot be used again.
     */
    public function redeemToken(Session $session, string $version, ?string $token): bool
    {
        $key = $this->key() . '.token.' . $version;
        $issued = $session->get($key);

        if ( ! $issued || ! $token || ! hash_equals($issued, $token)) {
            return false;
        }

        $session->forget($key);

        return true;
    }

    /**
     * Adds to what is already known, so that the basic version does not discard the details of the full one.
     */
    public function put(Session $session, string $version, array $data): void
    {
        $session->put($this->key() . '.data', array_merge($this->get($session), $data));
        $session->put($this->key() . '.collectedAt.' . $version, now()->getTimestamp());
    }

    public function get(Session $session): array
    {
        return $session->get($this->key() . '.data', []);
    }

    /**
     * Seconds until new data is accepted from this version of the script, 0 when it is due.
     */
    public function secondsUntilDue(Session $session, string $version): int
    {
        $collectedAt = $session->get($this->key() . '.collectedAt.' . $version);

        if (is_null($collectedAt)) {
            return 0;
        }

        return max(0, $collectedAt + $this->interval() - now()->getTimestamp());
    }

    public function interval(): int
    {
        return (int) config('visitor.browser.interval', 300);
    }

    protected function key(): string
    {
        return config('visitor.browser.session_key', 'el-visitor.browser');
    }
}
