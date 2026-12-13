<?php

declare(strict_types=1);

namespace SocialMCP\Model;

/**
 * Makes a part an X Article: a long-form post with a title, for X accounts with an X subscription. The part's
 * text is the body in Markdown: # and ## headings, **bold**, *italic*, ~~strikethrough~~, links, lists,
 * > quotes, --- dividers, code blocks, tables, $$ LaTeX $$, an uploaded image as ![description](mediaId "caption")
 * on its own line, and a link to a post on X on its own line to embed it. An Article is a single part. Other
 * networks have no Articles: leave them out, or give them their own version in overrides.
 */
final class Article extends Model
{
    /** Up to 300 characters. */
    public readonly string $title;
    /** The cover image: an id from media->create() / media->upload(). Null when there is none. */
    public readonly ?string $cover;

    public function __construct(array $data)
    {
        parent::__construct($data);
        $this->title = self::str($data, 'title');
        $this->cover = self::strOrNull($data, 'cover');
    }
}
