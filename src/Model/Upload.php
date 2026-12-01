<?php

declare(strict_types=1);

namespace SocialMCP\Model;

/** A started upload. Most people use media->upload(), which does the whole thing. */
final class Upload extends Model
{
    public readonly string $id;
    /** The id the media will have once the upload is complete. */
    public readonly string $mediaId;
    public readonly int $size;
    public readonly int $partSize;
    public readonly int $parts;
    /** PUT each part to {uploadUrl}/parts/{n}, then POST {uploadUrl}/complete. No API key needed. */
    public readonly string $uploadUrl;
    public readonly string $expiresAt;

    public function __construct(array $data)
    {
        parent::__construct($data);
        $this->id = self::str($data, 'id');
        $this->mediaId = self::str($data, 'mediaId');
        $this->size = self::int($data, 'size');
        $this->partSize = self::int($data, 'partSize');
        $this->parts = self::int($data, 'parts');
        $this->uploadUrl = self::str($data, 'uploadUrl');
        $this->expiresAt = self::str($data, 'expiresAt');
    }

    /**
     * What var_dump(), print_r() and debuggers show: never the upload link (whoever has it can upload).
     *
     * @return array<string, mixed>
     */
    public function __debugInfo(): array
    {
        return [
            'id' => $this->id,
            'mediaId' => $this->mediaId,
            'size' => $this->size,
            'partSize' => $this->partSize,
            'parts' => $this->parts,
            'uploadUrl' => '(hidden)',
            'expiresAt' => $this->expiresAt,
        ];
    }
}
