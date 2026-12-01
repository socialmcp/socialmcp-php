<?php

declare(strict_types=1);

namespace SocialMCP\Model;

/** The post you just created. */
final class CreatedPost extends Post
{
    /** @var list<Post> with postingTime "next": posts split off for accounts whose next slots differ */
    public readonly array $alsoCreated;

    public function __construct(array $data)
    {
        parent::__construct($data);
        $this->alsoCreated = self::listOf($data, 'alsoCreated', Post::class);
    }
}
