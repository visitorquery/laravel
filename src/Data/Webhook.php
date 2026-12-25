<?php

namespace VisitorQuery\Laravel\Data;

final readonly class Webhook
{
    /** The only webhook type VisitorQuery has. */
    public const PROXY_VPN_DETECT = 'proxy_vpn_detect';

    public function __construct(public string $id, public string $url, public string $type) {}

    public static function fromArray(mixed $data): self
    {
        $data = Payload::from($data);

        return new self($data->string('id'), $data->string('url'), $data->string('type'));
    }
}
