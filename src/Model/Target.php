<?php

declare(strict_types=1);

namespace SocialMCP\Model;

/** A post on one account: its own status, link and error. */
final class Target extends Model
{
    public readonly string $id;
    public readonly string $accountId;
    public readonly string $network;
    /** The account handle. */
    public readonly ?string $account;
    /** `pending`, `publishing`, `published`, `failed`, `missed` or `canceled` */
    public readonly string $status;
    /** @var list<Part> */
    public readonly array $parts;
    /** @var array<string, mixed>|null */
    public readonly ?array $tiktok;
    /** Link to the live post (the first post of a thread). */
    public readonly ?string $url;
    public readonly int $partsPublished;
    /** @var array<string, mixed>|null `code` and `message` */
    public readonly ?array $error;
    public readonly int $attempts;
    public readonly ?string $nextAttemptAt;
    public readonly ?string $publishedAt;

    public function __construct(array $data)
    {
        parent::__construct($data);
        $this->id = self::str($data, 'id');
        $this->accountId = self::str($data, 'accountId');
        $this->network = self::str($data, 'network');
        $this->account = self::strOrNull($data, 'account');
        $this->status = self::str($data, 'status');
        $this->parts = self::listOf($data, 'parts', Part::class);
        $this->tiktok = self::arrOrNull($data, 'tiktok');
        $this->url = self::strOrNull($data, 'url');
        $this->partsPublished = self::int($data, 'partsPublished');
        $this->error = self::arrOrNull($data, 'error');
        $this->attempts = self::int($data, 'attempts');
        $this->nextAttemptAt = self::strOrNull($data, 'nextAttemptAt');
        $this->publishedAt = self::strOrNull($data, 'publishedAt');
    }
}
