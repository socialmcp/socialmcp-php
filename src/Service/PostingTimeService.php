<?php

declare(strict_types=1);

namespace SocialMCP\Service;

use SocialMCP\Client;
use SocialMCP\Model\OpenPostingTime;
use SocialMCP\Model\SetPostingTimesResult;

/**
 * Posting slots: the times you like to post. New posts with `postingTime: 'next'` fill the next free one.
 */
final class PostingTimeService extends AbstractService
{
    /**
     * Set your posting slots on some accounts (all connected accounts when none are given).
     * An empty `times` list turns them off.
     *
     * @param array{times: list<array{time: string, days: list<string>}>, accounts?: list<string>} $params
     * @param array{timeout?: float|int, maxRetries?: int} $opts
     */
    public function set(array $params, array $opts = []): SetPostingTimesResult
    {
        return SetPostingTimesResult::from($this->client->request('PUT', '/posting-times', json: $params, opts: $opts));
    }

    /**
     * Upcoming posting slots with no post yet, each with the accounts it is open on. Up to about two months at a time.
     *
     * @param array{from: string|\DateTimeInterface, to: string|\DateTimeInterface} $params
     * @param array{timeout?: float|int, maxRetries?: int} $opts
     *
     * @return list<OpenPostingTime>
     */
    public function open(array $params, array $opts = []): array
    {
        $r = $this->client->request('GET', '/posting-times/open', [
            'from' => self::scalar(Client::iso($params['from'])),
            'to' => self::scalar(Client::iso($params['to'])),
        ], opts: $opts);

        return OpenPostingTime::mapList(\is_array($r['open'] ?? null) ? $r['open'] : [], OpenPostingTime::class);
    }

    /**
     * The next open slot of each account, as posts->create(['postingTime' => 'next']) would use them. Nothing is saved.
     *
     * @param array{accounts: list<string>, units?: int} $params
     * @param array{timeout?: float|int, maxRetries?: int} $opts
     *
     * @return list<OpenPostingTime>
     */
    public function next(array $params, array $opts = []): array
    {
        $r = $this->client->request('GET', '/posting-times/next', [
            'accounts' => implode(',', $params['accounts']),
            'units' => $params['units'] ?? null,
        ], opts: $opts);

        return OpenPostingTime::mapList(\is_array($r['next'] ?? null) ? $r['next'] : [], OpenPostingTime::class);
    }

    private static function scalar(mixed $v): ?string
    {
        return \is_scalar($v) ? (string) $v : null;
    }
}
