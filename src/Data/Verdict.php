<?php

namespace VisitorQuery\Laravel\Data;

use VisitorQuery\Laravel\Enums\VerdictStatus;

final readonly class Verdict
{
    /**
     * @param  list<string>  $reasons  "proxy_vpn" and/or "bot" when flagged
     * @param  bool  $shouldBlock  flagged, or no verdict while the config says "block"
     */
    public function __construct(
        public VerdictStatus $status,
        public bool $shouldBlock = false,
        public ?string $sessionId = null,
        public ?float $scoreProxyVpn = null,
        public ?float $scoreBot = null,
        public array $reasons = [],
    ) {}

    public function isFlagged(): bool
    {
        return $this->status === VerdictStatus::Flagged;
    }
}
