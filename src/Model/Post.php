<?php

declare(strict_types=1);

namespace SocialMCP\Model;

/** A post and its result on each network. */
class Post extends Model
{
    public readonly string $id;
    /** `scheduled`, `publishing`, `published`, `partial`, `failed`, `missed` or `canceled` */
    public readonly string $status;
    /** `post`, `thread` or `article` */
    public readonly string $kind;
    /** @var list<Part> */
    public readonly array $parts;
    /** ISO 8601 */
    public readonly string $scheduledAt;
    /** The posting slot this post was put in. Null when the post has a time of its own. */
    public readonly ?string $slotAt;
    /** Set when this post was split off another one because its accounts' posting slots differ. */
    public readonly ?string $splitFrom;
    public readonly ?string $publishedAt;
    /** ISO 8601. The last time anything about the post changed: edited, moved, or a network's result. */
    public readonly string $updatedAt;
    /** `api`, `cli`, `n8n`, `make`, `mcp` or `dashboard` */
    public readonly string $createdVia;
    public readonly ?string $createdByAgent;
    public readonly bool $needsApproval;
    /** @var list<Target> each network's result */
    public readonly array $targets;

    public function __construct(array $data)
    {
        parent::__construct($data);
        $this->id = self::str($data, 'id');
        $this->status = self::str($data, 'status');
        $this->kind = self::str($data, 'kind');
        $this->parts = self::listOf($data, 'parts', Part::class);
        $this->scheduledAt = self::str($data, 'scheduledAt');
        $this->slotAt = self::strOrNull($data, 'slotAt');
        $this->splitFrom = self::strOrNull($data, 'splitFrom');
        $this->publishedAt = self::strOrNull($data, 'publishedAt');
        $this->updatedAt = self::str($data, 'updatedAt');
        $this->createdVia = self::str($data, 'createdVia');
        $this->createdByAgent = self::strOrNull($data, 'createdByAgent');
        $this->needsApproval = self::bool($data, 'needsApproval');
        $this->targets = self::listOf($data, 'targets', Target::class);
    }
}
