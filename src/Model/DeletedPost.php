<?php

declare(strict_types=1);

namespace SocialMCP\Model;

/** What deleting a post did. */
final class DeletedPost extends Model
{
    public readonly bool $deleted;
    /** @var list<LiveCopy> removed from the networks */
    public readonly array $deletedFrom;
    /** @var list<LiveCopy> still live (not asked to remove, or the network refused) */
    public readonly array $stillLive;

    public function __construct(array $data)
    {
        parent::__construct($data);
        $this->deleted = self::bool($data, 'deleted');
        $this->deletedFrom = self::listOf($data, 'deletedFrom', LiveCopy::class);
        $this->stillLive = self::listOf($data, 'stillLive', LiveCopy::class);
    }
}
