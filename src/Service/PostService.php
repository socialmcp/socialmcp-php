<?php

declare(strict_types=1);

namespace SocialMCP\Service;

use SocialMCP\Client;
use SocialMCP\Model\CreatedPost;
use SocialMCP\Model\DeletedPost;
use SocialMCP\Model\Post;
use SocialMCP\Model\PostPage;

final class PostService extends AbstractService
{
    /**
     * Post now, schedule, or put the post in your next posting slot. Length and limits are checked for every
     * network before it's accepted. Safe to retry: an idempotency key is generated when you don't pass one.
     *
     * @param array{
     *     text?: string,
     *     article?: array{title: string, cover?: string},
     *     parts?: list<array{text: string, mediaIds?: list<string>, article?: array{title: string, cover?: string}}>,
     *     networks?: list<string>,
     *     accounts?: list<string>,
     *     scheduledAt?: string|\DateTimeInterface,
     *     postingTime?: string|\DateTimeInterface,
     *     overrides?: array<string, list<array{text: string, mediaIds?: list<string>, article?: array{title: string, cover?: string}}>>,
     *     idempotencyKey?: string,
     *     tiktok?: array<string, array<string, mixed>>,
     * } $params `text` (one part) or `parts` (a thread); `article` with `text` publishes it as an X Article with
     *          that title (the text is its body in Markdown; `cover` is a media id); `networks` or `accounts` (default: your default
     *          networks); `scheduledAt` (omit to post now) or `postingTime` ('next', or an open slot);
     *          `overrides` (a network's own version); `idempotencyKey`; `tiktok` options by account id
     * @param array{timeout?: float|int, maxRetries?: int} $opts
     */
    public function create(array $params, array $opts = []): CreatedPost
    {
        $body = self::dates($params);
        if (!isset($body['idempotencyKey'])) {
            $body['idempotencyKey'] = Client::uuid4();
        }

        return CreatedPost::from($this->client->request('POST', '/posts', json: $body, opts: $opts));
    }

    /**
     * One page of posts. Newest first; with `from` (a calendar range), earliest first; with `updatedSince`,
     * the least recently changed first.
     *
     * @param array{
     *     from?: string|\DateTimeInterface,
     *     to?: string|\DateTimeInterface,
     *     updatedSince?: string|\DateTimeInterface,
     *     status?: string|list<string>,
     *     limit?: int,
     *     cursor?: string|null,
     * } $params `updatedSince`: only posts changed at or after this time (pass the `updatedAt` of the last post
     *          you saw); `status`: scheduled, publishing, published, partial, failed, missed, canceled; `limit`: 1–500
     * @param array{timeout?: float|int, maxRetries?: int} $opts
     */
    public function list(array $params = [], array $opts = []): PostPage
    {
        $status = $params['status'] ?? null;
        $from = Client::iso($params['from'] ?? null);
        $to = Client::iso($params['to'] ?? null);
        $updatedSince = Client::iso($params['updatedSince'] ?? null);

        $page = $this->client->request('GET', '/posts', [
            'from' => \is_string($from) ? $from : null,
            'to' => \is_string($to) ? $to : null,
            'updatedSince' => \is_string($updatedSince) ? $updatedSince : null,
            'status' => \is_array($status) ? implode(',', $status) : $status,
            'limit' => $params['limit'] ?? null,
            'cursor' => $params['cursor'] ?? null,
        ], opts: $opts);
        self::listIn($page, 'posts');

        return PostPage::from($page);
    }

    /**
     * Every post matching `$params`, fetching pages as you go.
     *
     * ```php
     * foreach ($social->posts->listAll(['status' => 'failed']) as $post) {
     *     echo $post->id, PHP_EOL;
     * }
     * ```
     *
     * @param array{
     *     from?: string|\DateTimeInterface,
     *     to?: string|\DateTimeInterface,
     *     updatedSince?: string|\DateTimeInterface,
     *     status?: string|list<string>,
     *     limit?: int,
     * } $params
     * @param array{timeout?: float|int, maxRetries?: int} $opts
     *
     * @return \Generator<int, Post, mixed, void>
     */
    public function listAll(array $params = [], array $opts = []): \Generator
    {
        $cursor = null;
        do {
            $page = $this->list(['cursor' => $cursor] + $params, $opts);
            foreach ($page->posts as $post) {
                yield $post;
            }
            $cursor = $page->nextCursor;
        } while ($cursor !== null && $cursor !== '');
    }

    /**
     * A post and its result on each network.
     *
     * @param array{timeout?: float|int, maxRetries?: int} $opts
     */
    public function get(string $id, array $opts = []): Post
    {
        return Post::from($this->client->request('GET', '/posts/'.self::id($id), opts: $opts));
    }

    /**
     * Edit or reschedule a post that hasn't gone out.
     *
     * @param array{
     *     text?: string,
     *     parts?: list<array{text: string, mediaIds?: list<string>, article?: array{title: string, cover?: string}}>,
     *     scheduledAt?: string|\DateTimeInterface,
     *     postingTime?: string|\DateTimeInterface,
     *     overrides?: array<string, list<array{text: string, mediaIds?: list<string>, article?: array{title: string, cover?: string}}>>,
     *     tiktok?: array<string, array<string, mixed>>,
     * } $patch `text`: new text (an Article keeps its title and cover; to change those, send `parts` with
     *         `article`)
     * @param array{timeout?: float|int, maxRetries?: int} $opts
     */
    public function update(string $id, array $patch, array $opts = []): Post
    {
        return Post::from($this->client->request('PATCH', '/posts/'.self::id($id), json: self::dates($patch), opts: $opts));
    }

    /**
     * Remove a post from your calendar. With `fromNetworks`, also delete what already went out.
     *
     * @param array{fromNetworks?: bool} $params
     * @param array{timeout?: float|int, maxRetries?: int} $opts
     */
    public function delete(string $id, array $params = [], array $opts = []): DeletedPost
    {
        $fromNetworks = $params['fromNetworks'] ?? null;

        return DeletedPost::from($this->client->request('DELETE', '/posts/'.self::id($id), [
            'fromNetworks' => $fromNetworks === null ? null : ($fromNetworks ? 'true' : 'false'),
        ], opts: $opts));
    }

    /**
     * Cancel what hasn't gone out yet.
     *
     * @param array{timeout?: float|int, maxRetries?: int} $opts
     */
    public function cancel(string $id, array $opts = []): Post
    {
        return Post::from($this->client->request('POST', '/posts/'.self::id($id).'/cancel', opts: $opts));
    }

    /**
     * Post failed or missed networks now.
     *
     * @param array{timeout?: float|int, maxRetries?: int} $opts
     */
    public function retry(string $id, array $opts = []): Post
    {
        return Post::from($this->client->request('POST', '/posts/'.self::id($id).'/retry', opts: $opts));
    }

    /**
     * @param array<string, mixed> $params
     *
     * @return array<string, mixed>
     */
    private static function dates(array $params): array
    {
        foreach (['scheduledAt', 'postingTime'] as $key) {
            if (isset($params[$key])) {
                $params[$key] = Client::iso($params[$key]);
            }
        }

        return $params;
    }
}
