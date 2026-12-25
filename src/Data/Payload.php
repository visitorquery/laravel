<?php

namespace VisitorQuery\Laravel\Data;

use Carbon\CarbonImmutable;
use Throwable;
use UnexpectedValueException;

/**
 * Reads typed values out of decoded JSON, so a changed response fails with the
 * name of the field instead of a TypeError somewhere else.
 *
 * @internal
 */
final class Payload
{
    /** @param array<array-key, mixed> $data */
    private function __construct(private readonly array $data) {}

    public static function from(mixed $data): self
    {
        return is_array($data) ? new self($data) : throw new UnexpectedValueException('Expected an object.');
    }

    public function string(string $key): string
    {
        $value = $this->data[$key] ?? null;

        return is_string($value) ? $value : throw $this->invalid($key);
    }

    public function number(string $key): float
    {
        $value = $this->data[$key] ?? null;

        return is_int($value) || is_float($value) ? (float) $value : throw $this->invalid($key);
    }

    public function score(string $key): float
    {
        return max(0.0, min(1.0, $this->number($key)));
    }

    public function bool(string $key): bool
    {
        $value = $this->data[$key] ?? null;

        return is_bool($value) ? $value : throw $this->invalid($key);
    }

    public function date(string $key): CarbonImmutable
    {
        try {
            return CarbonImmutable::parse($this->string($key));
        } catch (Throwable) {
            throw $this->invalid($key);
        }
    }

    public function nullableDate(string $key): ?CarbonImmutable
    {
        return isset($this->data[$key]) ? $this->date($key) : null;
    }

    private function invalid(string $key): UnexpectedValueException
    {
        return new UnexpectedValueException("Missing or invalid field [{$key}].");
    }
}
