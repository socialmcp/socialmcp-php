<?php

declare(strict_types=1);

namespace SocialMCP\Model;

/** An open posting slot and the accounts it is open on. */
final class OpenPostingTime extends Model
{
    /** The posting slot (ISO 8601). */
    public readonly string $at;
    /** @var list<string> */
    public readonly array $accountIds;

    public function __construct(array $data)
    {
        parent::__construct($data);
        $this->at = self::str($data, 'at');
        $this->accountIds = self::strings($data, 'accountIds');
    }
}
