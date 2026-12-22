<?php

declare(strict_types=1);

namespace ListingBridge\Support;

/**
 * Typed access to untyped arrays: database rows and decoded JSON.
 *
 * Anything missing or of the wrong type throws here, at the edge,
 * instead of travelling further into the code as `mixed`.
 */
final readonly class Data
{
    /** @param array<array-key, mixed> $values */
    public function __construct(private array $values)
    {
    }

    /** @throws \UnexpectedValueException when the text is not a JSON object or array */
    public static function fromJson(string $json): self
    {
        $values = json_decode($json, true);

        if (!is_array($values)) {
            throw new \UnexpectedValueException('Expected a JSON object.');
        }

        return new self($values);
    }

    public function has(string $key): bool
    {
        return isset($this->values[$key]);
    }

    public function int(string $key): int
    {
        $value = $this->values[$key] ?? null;

        return is_int($value) ? $value : throw self::unexpected($key, 'an integer');
    }

    public function string(string $key): string
    {
        $value = $this->values[$key] ?? null;

        return is_string($value) ? $value : throw self::unexpected($key, 'a string');
    }

    public function nullableString(string $key): ?string
    {
        return $this->has($key) ? $this->string($key) : null;
    }

    public function object(string $key): self
    {
        $value = $this->values[$key] ?? null;

        return is_array($value) ? new self($value) : throw self::unexpected($key, 'an object');
    }

    /** @return list<self> empty when the key is missing */
    public function objects(string $key): array
    {
        if (!$this->has($key)) {
            return [];
        }

        $objects = [];
        foreach ($this->object($key)->values as $value) {
            $objects[] = is_array($value) ? new self($value) : throw self::unexpected($key, 'a list of objects');
        }

        return $objects;
    }

    private static function unexpected(string $key, string $expected): \UnexpectedValueException
    {
        return new \UnexpectedValueException(sprintf('Expected "%s" to be %s.', $key, $expected));
    }
}
