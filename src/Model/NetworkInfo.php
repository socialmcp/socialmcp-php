<?php

declare(strict_types=1);

namespace SocialMCP\Model;

/** A network you can post to, with its limits. */
final class NetworkInfo extends Model
{
    /** e.g. `x`, `linkedin`, `bluesky` */
    public readonly string $id;
    public readonly string $name;
    /** Characters per post (per part in a thread). */
    public readonly int $characterLimit;
    /** Takes threads: several parts posted as a chain. */
    public readonly bool $threads;
    /** Images per post (per part in a thread). */
    public readonly int $maxImages;

    public function __construct(array $data)
    {
        parent::__construct($data);
        $this->id = self::str($data, 'id');
        $this->name = self::str($data, 'name');
        $this->characterLimit = self::int($data, 'characterLimit');
        $this->threads = self::bool($data, 'threads');
        $this->maxImages = self::int($data, 'maxImages');
    }
}
