<?php

declare(strict_types=1);

namespace SocialMCP\Model;

/** What setting posting slots did. */
final class SetPostingTimesResult extends Model
{
    /** @var list<Account> */
    public readonly array $accounts;
    /** Upcoming posts moved to another slot. */
    public readonly int $moved;
    /** Posts left with no slot that keep their time. */
    public readonly int $kept;

    public function __construct(array $data)
    {
        parent::__construct($data);
        $this->accounts = self::listOf($data, 'accounts', Account::class);
        $this->moved = self::int($data, 'moved');
        $this->kept = self::int($data, 'kept');
    }
}
