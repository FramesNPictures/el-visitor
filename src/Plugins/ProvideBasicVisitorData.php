<?php

namespace FNP\ElVisitor\Plugins;

use FNP\ElVisitor\Interfaces\VisitorPlugin;
use FNP\ElVisitor\Models\Visitor;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cookie;
use Ramsey\Uuid\Uuid;

class ProvideBasicVisitorData implements VisitorPlugin
{
    public function __construct(private Request $request) {}

    public function apply(Visitor $visitor): void
    {
        // Token
        $visitor->new = false;
        $visitorId = $this->request->cookie(config('visitor.cookie'));
        $visitor->visitorId = is_array($visitorId) ? reset($visitorId) : $visitorId;

        if ( ! $visitor->visitorId) {
            $visitor->new = true;
            $visitor->visitorId = Uuid::uuid4()->toString();
        }

        // IP
        $visitor->ip = $_SERVER['REMOTE_ADDR'] ?? $visitor->ip;
        $visitor->ip = $this->forwardedIp() ?? $visitor->ip;

        // URI
        $visitor->uri = $_SERVER['REQUEST_URI'] ?? $visitor->uri;

        // User Agent
        $visitor->userAgent = $_SERVER['HTTP_USER_AGENT'] ?? $visitor->userAgent;

        // Referer
        $visitor->referer = $_SERVER['HTTP_REFERER'] ?? $visitor->referer;

        // RequestId
        $visitor->requestId = Uuid::uuid4()->toString();

        // Store token
        Cookie::queue(config('visitor.cookie'), $visitor->visitorId, 365 * 24 * 60);
    }

    /**
     * The header lists the client first, followed by every proxy, e.g. "client, proxy1, proxy2".
     */
    private function forwardedIp(): ?string
    {
        foreach (explode(',', $_SERVER['HTTP_X_FORWARDED_FOR'] ?? '') as $ip) {
            // Some proxies append the port: 1.2.3.4:80 or [2001:db8::1]:80
            $ip = preg_replace('/^(?:\[(.+)\]|([\d.]+))(?::\d+)?$/', '$1$2', trim($ip));

            if (filter_var($ip, FILTER_VALIDATE_IP)) {
                return $ip;
            }
        }

        return null;
    }
}
