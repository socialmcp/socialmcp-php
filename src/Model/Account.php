<?php

declare(strict_types=1);

namespace SocialMCP\Model;

/** A connected social account. */
final class Account extends Model
{
    public readonly string $id;
    public readonly string $network;
    public readonly ?string $username;
    public readonly ?string $displayName;
    public readonly ?string $avatarUrl;
    /** `active`, `expiring`, `expired`, `revoked`, `error` or `disconnected` */
    public readonly string $status;
    public readonly ?string $tokenExpiresAt;
    public readonly string $connectedAt;
    /**
     * @var array<string, mixed>|null X only: `subscription`, `longPosts`, `allowsLongPosts`, and `allowsArticles`
     *                                (whether the account can publish X Articles: it has an X subscription)
     */
    public readonly ?array $x;
    /** @var list<PostingTime>|null when you usually post here; null: not set up yet, empty: none */
    public readonly ?array $postingTimes;

    public function __construct(array $data)
    {
        parent::__construct($data);
        $this->id = self::str($data, 'id');
        $this->network = self::str($data, 'network');
        $this->username = self::strOrNull($data, 'username');
        $this->displayName = self::strOrNull($data, 'displayName');
        $this->avatarUrl = self::strOrNull($data, 'avatarUrl');
        $this->status = self::str($data, 'status');
        $this->tokenExpiresAt = self::strOrNull($data, 'tokenExpiresAt');
        $this->connectedAt = self::str($data, 'connectedAt');
        $this->x = self::arrOrNull($data, 'x');
        $this->postingTimes = self::listOfOrNull($data, 'postingTimes', PostingTime::class);
    }
}
