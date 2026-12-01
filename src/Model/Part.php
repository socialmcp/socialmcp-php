<?php

declare(strict_types=1);

namespace SocialMCP\Model;

/** One post of a thread (or the whole post when there is one part). */
final class Part extends Model
{
    public readonly string $text;
    /** @var list<string> */
    public readonly array $mediaIds;

    public function __construct(array $data)
    {
        parent::__construct($data);
        $this->text = self::str($data, 'text');
        $this->mediaIds = self::strings($data, 'mediaIds');
    }
}
