<?php

namespace VisitorQuery\Laravel\Data;

/** Session-wide scores, from 0 to 1. See Client::score() for what they leave out. */
final readonly class SessionScore
{
    public function __construct(public float $scoreProxyVpn, public float $scoreBot) {}

    public static function fromArray(mixed $data): self
    {
        $data = Payload::from($data);

        return new self($data->score('scoreProxyVpn'), $data->score('scoreBot'));
    }
}
