<?php

namespace VisitorQuery\Laravel\Data;

use Carbon\CarbonImmutable;

/** Holds the project's private key: do not log or serialize it. */
final readonly class Project
{
    public function __construct(
        public string $id,
        public string $name,
        public string $domain,
        public string $apiKeyPublic,
        #[\SensitiveParameter] public string $apiKeyPrivate,
        public bool $disabled,
        public CarbonImmutable $createdAt,
    ) {}

    public static function fromArray(#[\SensitiveParameter] mixed $data): self
    {
        $data = Payload::from($data);

        return new self(
            $data->string('id'),
            $data->string('name'),
            $data->string('domain'),
            $data->string('apiKeyPublic'),
            $data->string('apiKeyPrivate'),
            $data->bool('disabled'),
            $data->date('createdAt'),
        );
    }
}
