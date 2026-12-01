<?php

declare(strict_types=1);

namespace SocialMCP\Model;

/**
 * Base for every response object. Known fields are typed readonly properties; every field the API sent,
 * including ones newer than this SDK, stays reachable with array access (`$post['newField']`) and
 * {@see Model::toArray()}.
 *
 * @implements \ArrayAccess<array-key, mixed>
 *
 * @phpstan-consistent-constructor
 */
abstract class Model implements \ArrayAccess, \JsonSerializable
{
    /** @var array<string, mixed> */
    private readonly array $raw;

    /** @param array<string, mixed> $data */
    public function __construct(array $data)
    {
        $this->raw = $data;
    }

    /**
     * @param array<array-key, mixed> $data
     */
    public static function from(array $data): static
    {
        /** @var array<string, mixed> $data */
        return new static($data);
    }

    /** @return array<string, mixed> everything the API sent, as decoded JSON */
    public function toArray(): array
    {
        return $this->raw;
    }

    /** @return array<string, mixed> */
    public function jsonSerialize(): array
    {
        return $this->raw;
    }

    public function offsetExists(mixed $offset): bool
    {
        return \is_string($offset) && \array_key_exists($offset, $this->raw);
    }

    public function offsetGet(mixed $offset): mixed
    {
        return \is_string($offset) ? ($this->raw[$offset] ?? null) : null;
    }

    public function offsetSet(mixed $offset, mixed $value): never
    {
        throw new \LogicException(static::class.' is read-only.');
    }

    public function offsetUnset(mixed $offset): never
    {
        throw new \LogicException(static::class.' is read-only.');
    }

    // Lenient readers: a missing or odd field never breaks parsing.

    /** @param array<string, mixed> $d */
    protected static function str(array $d, string $key): string
    {
        $v = $d[$key] ?? null;

        return \is_scalar($v) ? (string) $v : '';
    }

    /** @param array<string, mixed> $d */
    protected static function strOrNull(array $d, string $key): ?string
    {
        $v = $d[$key] ?? null;

        return \is_scalar($v) ? (string) $v : null;
    }

    /** @param array<string, mixed> $d */
    protected static function int(array $d, string $key): int
    {
        return self::intOrNull($d, $key) ?? 0;
    }

    /** @param array<string, mixed> $d */
    protected static function intOrNull(array $d, string $key): ?int
    {
        $v = $d[$key] ?? null;

        return \is_int($v) || \is_float($v) || (\is_string($v) && is_numeric($v)) ? (int) $v : null;
    }

    /** @param array<string, mixed> $d */
    protected static function floatOrNull(array $d, string $key): ?float
    {
        $v = $d[$key] ?? null;

        return \is_int($v) || \is_float($v) || (\is_string($v) && is_numeric($v)) ? (float) $v : null;
    }

    /** @param array<string, mixed> $d */
    protected static function bool(array $d, string $key): bool
    {
        return (bool) ($d[$key] ?? false);
    }

    /** @param array<string, mixed> $d */
    protected static function boolOrNull(array $d, string $key): ?bool
    {
        $v = $d[$key] ?? null;

        return $v === null ? null : (bool) $v;
    }

    /**
     * @param array<string, mixed> $d
     *
     * @return array<string, mixed>|null
     */
    protected static function arrOrNull(array $d, string $key): ?array
    {
        $v = $d[$key] ?? null;
        if (!\is_array($v)) {
            return null;
        }

        /** @var array<string, mixed> $v */
        return $v;
    }

    /**
     * @param array<string, mixed> $d
     *
     * @return array<string, mixed>
     */
    protected static function arr(array $d, string $key): array
    {
        return self::arrOrNull($d, $key) ?? [];
    }

    /**
     * @param array<string, mixed> $d
     *
     * @return list<string>|null
     */
    protected static function stringsOrNull(array $d, string $key): ?array
    {
        $v = $d[$key] ?? null;
        if (!\is_array($v)) {
            return null;
        }

        return array_values(array_map(static fn ($s): string => \is_scalar($s) ? (string) $s : '', $v));
    }

    /**
     * @param array<string, mixed> $d
     *
     * @return list<string>
     */
    protected static function strings(array $d, string $key): array
    {
        return self::stringsOrNull($d, $key) ?? [];
    }

    /**
     * @template T of Model
     *
     * @param array<string, mixed> $d
     * @param class-string<T>      $class
     *
     * @return list<T>|null
     */
    protected static function listOfOrNull(array $d, string $key, string $class): ?array
    {
        $v = $d[$key] ?? null;
        if (!\is_array($v)) {
            return null;
        }

        return self::mapList($v, $class);
    }

    /**
     * @template T of Model
     *
     * @param array<string, mixed> $d
     * @param class-string<T>      $class
     *
     * @return list<T>
     */
    protected static function listOf(array $d, string $key, string $class): array
    {
        return self::listOfOrNull($d, $key, $class) ?? [];
    }

    /**
     * @template T of Model
     *
     * @param array<array-key, mixed> $items
     * @param class-string<T>         $class
     *
     * @return list<T>
     */
    public static function mapList(array $items, string $class): array
    {
        $out = [];
        foreach ($items as $item) {
            if (\is_array($item)) {
                $out[] = $class::from($item);
            }
        }

        return $out;
    }

    /**
     * @template T of Model
     *
     * @param array<string, mixed> $d
     * @param class-string<T>      $class
     *
     * @return T|null
     */
    protected static function oneOrNull(array $d, string $key, string $class): ?Model
    {
        $v = $d[$key] ?? null;

        return \is_array($v) ? $class::from($v) : null;
    }

    /**
     * @template T of Model
     *
     * @param array<string, mixed> $d
     * @param class-string<T>      $class
     *
     * @return T
     */
    protected static function one(array $d, string $key, string $class): Model
    {
        return self::oneOrNull($d, $key, $class) ?? $class::from([]);
    }
}
