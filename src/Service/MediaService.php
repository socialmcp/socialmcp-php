<?php

declare(strict_types=1);

namespace SocialMCP\Service;

use GuzzleHttp\Psr7\LimitStream;
use GuzzleHttp\Psr7\MultipartStream;
use GuzzleHttp\Psr7\Utils;
use Psr\Http\Message\StreamInterface;
use SocialMCP\Exception\SocialMCPException;
use SocialMCP\Model\Media;
use SocialMCP\Model\Upload;

final class MediaService extends AbstractService
{
    /** Images up to this size go straight to POST /media; anything bigger goes through an upload link. */
    public const IMAGE_LIMIT = 5 * 1024 * 1024;

    private const TYPES = [
        'jpg' => 'image/jpeg',
        'jpeg' => 'image/jpeg',
        'png' => 'image/png',
        'webp' => 'image/webp',
        'gif' => 'image/gif',
        'mp4' => 'video/mp4',
        'm4v' => 'video/mp4',
        'mov' => 'video/quicktime',
    ];

    /** Each video part (and complete) gets this long, or the client's timeout if longer, unless the upload has its own. */
    public const PART_TIMEOUT = 600;

    /** Types that say nothing about the file. */
    private const GENERIC_TYPES = ['', 'application/octet-stream', 'binary/octet-stream'];

    /**
     * Add an image or video from a public https link (Dropbox and Google Drive share links work too).
     *
     * @param array{url: string, alt?: string} $params
     * @param array{timeout?: float|int, maxRetries?: int} $opts
     */
    public function create(array $params, array $opts = []): Media
    {
        return Media::from($this->client->request('POST', '/media', json: $params, opts: $opts));
    }

    /**
     * Upload an image (JPG, PNG, WebP, GIF up to 5 MB) or a video (MP4 or MOV up to 1 GB) and get its media
     * id for posts->create(). Videos are sent in parts straight from disk, so large files never sit in memory.
     *
     * ```php
     * $video = $social->media->upload('demo.mp4', ['alt' => 'A 30-second demo of dark mode']);
     * $social->posts->create(['parts' => [['text' => 'Dark mode is here', 'mediaIds' => [$video->id]]]]);
     * ```
     *
     * @param string|resource|StreamInterface|\SplFileInfo $file a file path, an open stream (fopen) or a
     *                                                           PSR-7 stream; for bytes in memory use
     *                                                           \GuzzleHttp\Psr7\Utils::streamFor($bytes)
     * @param array{
     *     alt?: string|null,
     *     filename?: string,
     *     contentType?: string,
     *     timeout?: float|int,
     *     maxRetries?: int,
     * } $options `alt`: what the image or video shows, for people who can't see it; `filename` (default:
     *           the file's name) and `contentType` (default, or when generic like application/octet-stream: from the file name)
     */
    public function upload(mixed $file, array $options = []): Media
    {
        $wrapped = \is_resource($file);
        [$source, $name, $opened] = self::open($file, $options['filename'] ?? null);
        $stream = $source;
        $spool = null;
        $opts = array_intersect_key($options, ['timeout' => true, 'maxRetries' => true]);
        $alt = $options['alt'] ?? null;

        try {
            $size = $stream->getSize();
            if ($size === null || !$stream->isSeekable()) {
                // Spool a pipe or socket to a temporary file so its size is known and parts can be resent.
                $spool = Utils::streamFor(Utils::tryFopen('php://temp', 'w+b'));
                Utils::copyToStream($source, $spool);
                $stream = $spool;
                $size = (int) $spool->getSize();
            }
            if ($size === 0) {
                throw new SocialMCPException("{$name} is empty (0 bytes): there is nothing to upload.");
            }
            // A generic type says nothing (browsers send application/octet-stream for .mov often
            // enough): then the file name decides, so a video is sent as a video.
            $type = strtolower(trim($options['contentType'] ?? ''));
            if (\in_array($type, self::GENERIC_TYPES, true)) {
                $type = self::typeFor($name);
            }

            if (!str_starts_with($type, 'video/') && $size <= self::IMAGE_LIMIT) {
                $fields = [['name' => 'file', 'contents' => $stream, 'filename' => $name]];
                if ($type !== '') {
                    $fields[0]['headers'] = ['Content-Type' => $type];
                }
                if ($alt !== null) {
                    $fields[] = ['name' => 'alt', 'contents' => $alt];
                }
                $form = new MultipartStream($fields);

                return Media::from($this->client->send('POST', $this->client->baseUrl.'/media', [
                    'Content-Type' => 'multipart/form-data; boundary='.$form->getBoundary(),
                ], $form, $opts));
            }

            $upload = $this->client->uploads->create(['size' => $size, 'alt' => $alt], $opts);
            self::checkUpload($upload, $size);
            // Sending a part takes as long as the connection needs: unless you set a timeout for this upload,
            // each part (and complete, which puts the video together) gets 10 minutes, or the client's timeout if longer.
            $opts['timeout'] ??= max($this->client->timeout, self::PART_TIMEOUT);
            for ($n = 1; $n <= $upload->parts; ++$n) {
                $offset = ($n - 1) * $upload->partSize;
                $part = new LimitStream($stream, min($upload->partSize, $size - $offset), $offset);
                $this->client->send('PUT', $upload->uploadUrl.'/parts/'.$n, [
                    'Content-Type' => 'application/octet-stream',
                ], $part, $opts, authed: false);
            }

            return Media::from($this->client->send('POST', $upload->uploadUrl.'/complete', [], null, $opts, authed: false));
        } finally {
            $spool?->close();
            if ($opened) {
                $source->close(); // a file we opened from its path
            } elseif ($wrapped) {
                $source->detach(); // the caller's own resource: let go of it without closing it
            }
        }
    }

    /**
     * @return array{StreamInterface, string, bool} the stream, its file name, and whether we opened it
     */
    private static function open(mixed $file, ?string $filename): array
    {
        if ($file instanceof \SplFileInfo) {
            // Laravel's and Symfony's UploadedFile sit at a temporary path with no extension: name them
            // as the user's file was named, so a video is sent as a video.
            if ($filename === null && method_exists($file, 'getClientOriginalName')) {
                $original = $file->getClientOriginalName();
                $filename = \is_string($original) && $original !== '' ? $original : null;
            }
            $file = $file->getPathname();
        }
        if (\is_string($file)) {
            if (!is_file($file) || !is_readable($file)) {
                throw new SocialMCPException("Can't read a file at {$file}.");
            }

            return [Utils::streamFor(Utils::tryFopen($file, 'rb')), $filename ?? basename($file), true];
        }
        if (\is_resource($file)) {
            $file = Utils::streamFor($file);
        }
        if (!$file instanceof StreamInterface) {
            throw new SocialMCPException('media->upload() takes a file path, a stream resource, a PSR-7 stream or an SplFileInfo.');
        }
        $uri = $file->getMetadata('uri');
        $name = \is_string($uri) && !str_contains($uri, '://') ? basename($uri) : 'file';

        return [$file, $filename ?? $name, false];
    }

    /** The upload link must be for this file: its parts have to cover it exactly, or the video would be cut or padded. */
    private static function checkUpload(Upload $upload, int $size): void
    {
        $ok = $upload->size === $size
            && $upload->partSize > 0
            && $upload->parts === intdiv($size + $upload->partSize - 1, $upload->partSize);
        if (!$ok) {
            throw new SocialMCPException(\sprintf(
                "The upload link doesn't fit this file (%d bytes): it is for %d bytes in %d parts of %d. Nothing was sent.",
                $size,
                $upload->size,
                $upload->parts,
                $upload->partSize,
            ));
        }
    }

    private static function typeFor(string $name): string
    {
        $ext = strtolower(pathinfo($name, \PATHINFO_EXTENSION));

        return self::TYPES[$ext] ?? '';
    }
}
