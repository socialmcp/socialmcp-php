<?php

declare(strict_types=1);

namespace SocialMCP\Model;

/** An uploaded image or video. Pass its id in a part's `mediaIds`. */
final class Media extends Model
{
    public readonly string $id;
    public readonly string $mime;
    public readonly int $size;
    public readonly ?string $alt;
    /** Videos only, like the fields after it. */
    public readonly ?float $durationSeconds;
    public readonly ?int $width;
    public readonly ?int $height;
    public readonly ?float $frameRate;
    /** e.g. avc1 (H.264) or hvc1 (HEVC) */
    public readonly ?string $videoCodec;
    /** e.g. mp4a (AAC); null when the video has no sound */
    public readonly ?string $audioCodec;

    public function __construct(array $data)
    {
        parent::__construct($data);
        $this->id = self::str($data, 'id');
        $this->mime = self::str($data, 'mime');
        $this->size = self::int($data, 'size');
        $this->alt = self::strOrNull($data, 'alt');
        $this->durationSeconds = self::floatOrNull($data, 'durationSeconds');
        $this->width = self::intOrNull($data, 'width');
        $this->height = self::intOrNull($data, 'height');
        $this->frameRate = self::floatOrNull($data, 'frameRate');
        $this->videoCodec = self::strOrNull($data, 'videoCodec');
        $this->audioCodec = self::strOrNull($data, 'audioCodec');
    }
}
