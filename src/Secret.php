<?php

declare(strict_types=1);

namespace SocialMCP;

/**
 * Holds the API key where no dump can reach it. The object itself has no properties: the value lives
 * in a static WeakMap, which var_dump(), print_r(), var_export(), (array) casts and json_encode() of
 * the client never show. Clones of the client share this object, so they keep working.
 *
 * @internal
 */
final class Secret
{
    /** @var \WeakMap<self, string>|null */
    private static ?\WeakMap $values = null;

    public function __construct(string $value)
    {
        self::$values ??= new \WeakMap();
        self::$values[$this] = $value;
    }

    public function reveal(): string
    {
        return self::$values[$this] ?? '';
    }
}
