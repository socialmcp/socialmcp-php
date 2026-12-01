<?php

declare(strict_types=1);

namespace SocialMCP\Tests\Support;

/**
 * Shaped like Symfony's (and so Laravel's) UploadedFile: the file sits at a temporary path with no
 * extension, and the name it had on the user's computer comes from getClientOriginalName().
 */
final class ClientUploadedFile extends \SplFileInfo
{
    public function __construct(string $path, private readonly string $originalName)
    {
        parent::__construct($path);
    }

    public function getClientOriginalName(): string
    {
        return $this->originalName;
    }
}
