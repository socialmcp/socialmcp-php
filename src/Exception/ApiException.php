<?php

declare(strict_types=1);

namespace SocialMCP\Exception;

/**
 * The API answered with an error. Branch on {@see ApiException::$errorCode}: it is stable
 * (e.g. `too_long`, `account_not_connected`).
 *
 * `getCode()` returns the HTTP status, as PHP exception codes must be integers.
 */
class ApiException extends SocialMCPException
{
    /**
     * @param string                       $errorCode the stable error code from the API, or `unknown`
     * @param array<string, mixed>|null    $details   extra facts about the error, when the API gives them
     * @param array<string, list<string>>  $headers   the response headers
     */
    final public function __construct(
        public readonly int $status,
        public readonly string $errorCode,
        string $message,
        public readonly ?array $details = null,
        public readonly array $headers = [],
    ) {
        parent::__construct($message, $status);
    }

    /**
     * @internal builds the right subclass from an HTTP status and response body
     *
     * @param array<string, list<string>> $headers
     */
    public static function fromResponse(int $status, string $body, array $headers = []): self
    {
        $code = 'unknown';
        $message = $body !== '' ? $body : "HTTP {$status}";
        $details = null;
        $decoded = json_decode($body, true);
        if (\is_array($decoded) && \is_array($decoded['error'] ?? null) && \is_string($decoded['error']['code'] ?? null)) {
            $error = $decoded['error'];
            $code = $error['code'];
            if (\is_string($error['message'] ?? null)) {
                $message = $error['message'];
            }
            if (\is_array($error['details'] ?? null)) {
                /** @var array<string, mixed> $d */
                $d = $error['details'];
                $details = $d;
            }
        }

        $class = match (true) {
            $status === 400 => BadRequestException::class,
            $status === 401 => AuthenticationException::class,
            $status === 403 => PermissionDeniedException::class,
            $status === 404 => NotFoundException::class,
            $status === 409 => ConflictException::class,
            $status === 410 => GoneException::class,
            $status === 413 => PayloadTooLargeException::class,
            $status === 415 => UnsupportedMediaTypeException::class,
            $status === 422 => UnprocessableEntityException::class,
            $status === 429 => RateLimitException::class,
            $status >= 500 => InternalServerException::class,
            default => self::class,
        };

        return new $class($status, $code, $message, $details, $headers);
    }

    public function getStatus(): int
    {
        return $this->status;
    }

    /** The stable error code, e.g. `too_long`. `unknown` when the body wasn't the expected JSON. */
    public function getErrorCode(): string
    {
        return $this->errorCode;
    }

    /** @return array<string, mixed>|null */
    public function getDetails(): ?array
    {
        return $this->details;
    }

    /** @return array<string, list<string>> */
    public function getHeaders(): array
    {
        return $this->headers;
    }

    /** One response header (case-insensitive), or null. */
    public function getHeader(string $name): ?string
    {
        foreach ($this->headers as $key => $values) {
            if (strcasecmp($key, $name) === 0) {
                return $values[0] ?? null;
            }
        }

        return null;
    }
}
