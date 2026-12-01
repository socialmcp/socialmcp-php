<?php

declare(strict_types=1);

namespace SocialMCP\Model;

/** A copy of a post on a network. */
final class LiveCopy extends Model
{
    public readonly string $network;
    public readonly string $accountId;
    public readonly ?string $url;

    public function __construct(array $data)
    {
        parent::__construct($data);
        $this->network = self::str($data, 'network');
        $this->accountId = self::str($data, 'accountId');
        $this->url = self::strOrNull($data, 'url');
    }
}
