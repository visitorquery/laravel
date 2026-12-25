<?php

namespace VisitorQuery\Laravel\Data;

use Carbon\CarbonImmutable;

final readonly class Plan
{
    public function __construct(
        public string $id,
        public string $name,
        public string $description,
        public float $maxRps,
        public int $maxProjects,
        public int $maxRequests,
        /** trialing, active, canceled, past_due or paused */
        public string $status,
        public CarbonImmutable $subscribedAt,
        public CarbonImmutable $expiresAt,
        public ?CarbonImmutable $unsubscribedAt,
    ) {}

    public static function fromArray(mixed $data): self
    {
        $data = Payload::from($data);

        return new self(
            $data->string('id'),
            $data->string('name'),
            $data->string('description'),
            $data->number('maxRps'),
            (int) $data->number('maxProjects'),
            (int) $data->number('maxRequests'),
            $data->string('status'),
            $data->date('subscribedAt'),
            $data->date('expiresAt'),
            $data->nullableDate('unsubscribedAt'),
        );
    }
}
