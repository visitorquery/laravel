<?php

namespace VisitorQuery\Laravel\Events;

/** VisitorQuery reported a suspicious check through a webhook. */
final readonly class DetectionReceived
{
    /**
     * @param  string  $id  the check's ID; use it to ignore duplicates
     * @param  string  $sessionId  the session ID given to the snippet
     * @param  string  $clientSessionId  the browser tab's session ID
     * @param  float  $scoreProxyVpn  0 when no proxy/VPN check contributed
     * @param  float  $scoreBot  0 when no bot check contributed
     */
    public function __construct(
        public string $id,
        public string $sessionId,
        public string $clientSessionId,
        public string $ipAddress,
        public float $scoreProxyVpn,
        public float $scoreBot,
    ) {}
}
