<?php

namespace VisitorQuery\Laravel\Data;

use Carbon\CarbonImmutable;

/** The result for one IP address seen in a session. */
final readonly class DetectionResult
{
    public function __construct(
        public string $ipAddress,
        public float $scoreProxyVpn,
        public float $scoreBot,
        public CarbonImmutable $createdAt,
    ) {}

    public static function fromArray(mixed $data): self
    {
        $data = Payload::from($data);

        return new self(
            $data->string('ipAddress'),
            $data->score('scoreProxyVpn'),
            $data->score('scoreBot'),
            $data->date('createdAt'),
        );
    }
}
