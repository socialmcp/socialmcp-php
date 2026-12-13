<?php

declare(strict_types=1);

namespace SocialMCP\Model;

/** One post of a thread (or the whole post when there is one part). */
final class Part extends Model
{
    /** For an Article, its body in Markdown. */
    public readonly string $text;
    /** @var list<string> ids of its images, or one video; for an Article, its cover and the images in its text */
    public readonly array $mediaIds;
    /** Set when this part is an X Article: its title and cover. */
    public readonly ?Article $article;

    public function __construct(array $data)
    {
        parent::__construct($data);
        $this->text = self::str($data, 'text');
        $this->mediaIds = self::strings($data, 'mediaIds');
        $this->article = self::oneOrNull($data, 'article', Article::class);
    }
}
