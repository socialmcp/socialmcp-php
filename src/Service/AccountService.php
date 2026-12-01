<?php

declare(strict_types=1);

namespace SocialMCP\Service;

use SocialMCP\Model\Account;
use SocialMCP\Model\Link;

final class AccountService extends AbstractService
{
    /**
     * Your connected social accounts.
     *
     * @param array{timeout?: float|int, maxRetries?: int} $opts
     *
     * @return list<Account>
     */
    public function list(array $opts = []): array
    {
        $r = $this->client->request('GET', '/accounts', opts: $opts);

        return Account::mapList(\is_array($r['accounts'] ?? null) ? $r['accounts'] : [], Account::class);
    }

    /**
     * Change an account's settings.
     *
     * @param array{xLongPosts?: 'auto'|'on'|'off'} $patch `xLongPosts`: allow posts over 280 characters on X
     * @param array{timeout?: float|int, maxRetries?: int} $opts
     */
    public function update(string $id, array $patch, array $opts = []): Account
    {
        return Account::from($this->client->request('PATCH', '/accounts/'.self::id($id), json: $patch, opts: $opts));
    }

    /**
     * A single-use link (10 minutes) that opens the dashboard to connect an account on this network.
     *
     * @param array{timeout?: float|int, maxRetries?: int} $opts
     */
    public function connect(string $network, array $opts = []): Link
    {
        return Link::from($this->client->request('POST', '/accounts/connect', json: ['network' => $network], opts: $opts));
    }
}
