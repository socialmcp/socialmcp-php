<?php

declare(strict_types=1);

namespace SocialMCP\Model;

/** One page of posts. */
final class PostPage extends Model
{
    /** @var list<Post> */
    public readonly array $posts;
    /** Pass as `cursor` for the next page; null on the last page. */
    public readonly ?string $nextCursor;

    public function __construct(array $data)
    {
        parent::__construct($data);
        $this->posts = self::listOf($data, 'posts', Post::class);
        $this->nextCursor = self::strOrNull($data, 'nextCursor');
    }
}
