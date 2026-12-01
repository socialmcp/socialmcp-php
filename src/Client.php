<?php

declare(strict_types=1);

namespace SocialMCP;

use GuzzleHttp\Client as GuzzleClient;
use GuzzleHttp\ClientInterface;
use GuzzleHttp\Exception\ConnectException;
use GuzzleHttp\Exception\GuzzleException;
use GuzzleHttp\Exception\RequestException;
use GuzzleHttp\Exception\TransferException;
use GuzzleHttp\Psr7\Request;
use GuzzleHttp\RequestOptions as GuzzleOptions;
use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\StreamInterface;
use SocialMCP\Exception\ApiConnectionException;
use SocialMCP\Exception\ApiException;
use SocialMCP\Exception\ApiTimeoutException;
use SocialMCP\Exception\SocialMCPException;
use SocialMCP\Model\Me;
use SocialMCP\Service\AccountService;
use SocialMCP\Service\LoginLinkService;
use SocialMCP\Service\MediaService;
use SocialMCP\Service\NetworkService;
use SocialMCP\Service\PostingTimeService;
use SocialMCP\Service\PostService;
use SocialMCP\Service\SettingsService;
use SocialMCP\Service\UploadService;

/**
 * The SocialMCP API client.
 *
 * ```php
 * $social = new SocialMCP\Client(); // reads SOCIALMCP_API_KEY
 * $social->posts->create(['text' => 'Shipped dark mode today', 'networks' => ['x', 'linkedin']]);
 * ```
 */
final class Client
{
    public const VERSION = '0.1.0';
    public const DEFAULT_BASE_URL = 'https://getsocialmcp.com/api/v1';
    private const KEYS_URL = 'https://getsocialmcp.com/app/settings?section=developers';
    private const RETRY_STATUSES = [408, 500, 502, 503, 504];
    /** Headers the SDK sets itself: a default header by one of these names (in any case) is dropped. */
    private const OWN_HEADERS = ['authorization', 'user-agent', 'x-socialmcp-client'];

    /** The API root, without a trailing slash. */
    public readonly string $baseUrl;
    /** Seconds before a request is abandoned. */
    public readonly float $timeout;
    /** Retries after a network error, timeout or 5xx. */
    public readonly int $maxRetries;

    public readonly NetworkService $networks;
    public readonly SettingsService $settings;
    public readonly AccountService $accounts;
    public readonly PostingTimeService $postingTimes;
    public readonly LoginLinkService $loginLinks;
    public readonly PostService $posts;
    public readonly MediaService $media;
    public readonly UploadService $uploads;

    /** Not a string property: see {@see Secret}. */
    private readonly Secret $apiKey;
    private readonly ClientInterface $http;
    /** @var array<string, string> */
    private readonly array $defaultHeaders;

    /**
     * @param array{
     *     apiKey?: string|null,
     *     baseUrl?: string|null,
     *     timeout?: float|int,
     *     maxRetries?: int,
     *     httpClient?: ClientInterface,
     *     defaultHeaders?: array<string, string>,
     * } $options `apiKey` (default: SOCIALMCP_API_KEY), `baseUrl` (default: SOCIALMCP_BASE_URL, then
     *            https://getsocialmcp.com/api/v1), `timeout` in seconds (default 60), `maxRetries` (default 2),
     *            `httpClient` (your own Guzzle client, e.g. for a proxy) and `defaultHeaders`
     */
    public function __construct(array $options = [])
    {
        $apiKey = trim($options['apiKey'] ?? self::env('SOCIALMCP_API_KEY') ?? '');
        // A stack trace shows arguments as they are now: drop the key from $options so an exception
        // thrown below never carries it.
        unset($options['apiKey']);
        if ($apiKey === '') {
            throw new SocialMCPException(
                "No API key. Pass ['apiKey' => ...] or set the SOCIALMCP_API_KEY environment variable. Create a key at ".self::KEYS_URL,
            );
        }
        if (preg_match('/[^\x21-\x7E]/', $apiKey) === 1) {
            // Never repeat the key: this message can end up in logs.
            throw new SocialMCPException('The API key has characters an API key never has (spaces, line breaks or non-ASCII). Copy it again from '.self::KEYS_URL);
        }
        $this->apiKey = new Secret($apiKey);
        $this->baseUrl = rtrim($options['baseUrl'] ?? self::env('SOCIALMCP_BASE_URL') ?? self::DEFAULT_BASE_URL, '/');
        $this->timeout = (float) ($options['timeout'] ?? 60);
        $this->maxRetries = $options['maxRetries'] ?? 2;
        $this->http = $options['httpClient'] ?? new GuzzleClient();
        $this->defaultHeaders = array_filter(
            $options['defaultHeaders'] ?? [],
            static fn (string $name): bool => !\in_array(strtolower($name), self::OWN_HEADERS, true),
            \ARRAY_FILTER_USE_KEY,
        );

        $this->networks = new NetworkService($this);
        $this->settings = new SettingsService($this);
        $this->accounts = new AccountService($this);
        $this->postingTimes = new PostingTimeService($this);
        $this->loginLinks = new LoginLinkService($this);
        $this->posts = new PostService($this);
        $this->media = new MediaService($this);
        $this->uploads = new UploadService($this);
    }

    /**
     * Who you are, your settings, connected accounts, and your plan with what you've used.
     *
     * @param array{timeout?: float|int, maxRetries?: int} $opts
     */
    public function me(array $opts = []): Me
    {
        return Me::from($this->request('GET', '/me', opts: $opts));
    }

    /**
     * What var_dump(), print_r() and debuggers show: never the API key.
     *
     * @return array<string, mixed>
     */
    public function __debugInfo(): array
    {
        return ['baseUrl' => $this->baseUrl, 'timeout' => $this->timeout, 'maxRetries' => $this->maxRetries];
    }

    /**
     * Calls the API and returns the decoded JSON body.
     *
     * @internal
     *
     * @param array<string, scalar|null>                    $query
     * @param array<string, mixed>|null                     $json
     * @param array{timeout?: float|int, maxRetries?: int}  $opts
     *
     * @return array<array-key, mixed>
     */
    public function request(string $method, string $path, array $query = [], ?array $json = null, array $opts = []): array
    {
        $url = $this->baseUrl.$path;
        $query = array_filter($query, static fn ($v): bool => $v !== null);
        if ($query !== []) {
            $url .= '?'.http_build_query($query, '', '&', \PHP_QUERY_RFC3986);
        }
        $headers = [];
        $body = null;
        if ($json !== null) {
            $headers['Content-Type'] = 'application/json';
            try {
                $body = json_encode($json === [] ? new \stdClass() : $json, \JSON_THROW_ON_ERROR | \JSON_UNESCAPED_SLASHES | \JSON_UNESCAPED_UNICODE);
            } catch (\JsonException $e) {
                throw new SocialMCPException('Could not send the request as JSON: '.$e->getMessage().'. Text must be UTF-8 (convert it with mb_convert_encoding()).', 0, $e);
            }
        }

        return $this->send($method, $url, $headers, $body, $opts);
    }

    /**
     * Sends a request with retries. `$authed` false sends no API key or client headers (upload links:
     * the link is the permission).
     *
     * @internal
     *
     * @param array<string, string>                         $headers
     * @param array{timeout?: float|int, maxRetries?: int}  $opts
     *
     * @return array<array-key, mixed>
     */
    public function send(string $method, string $url, array $headers, StreamInterface|string|null $body, array $opts = [], bool $authed = true): array
    {
        $maxRetries = $opts['maxRetries'] ?? $this->maxRetries;
        $timeout = (float) ($opts['timeout'] ?? $this->timeout);
        // A new variable, not $headers: a stack trace shows a parameter's current value, and the key
        // must never show up in one.
        $sent = ['Accept' => 'application/json'] + $headers;
        if ($authed) {
            $sent = [
                'User-Agent' => 'socialmcp-php/'.self::VERSION,
                'X-SocialMCP-Client' => 'php/'.self::VERSION,
            ] + $this->defaultHeaders + $sent;
            $sent['Authorization'] = 'Bearer '.$this->apiKey->reveal();
        }

        for ($attempt = 0; ; ++$attempt) {
            if ($body instanceof StreamInterface && $body->isSeekable()) {
                $body->rewind();
            }
            try {
                $response = $this->http->send(new Request($method, $url, $sent, $body), [
                    GuzzleOptions::TIMEOUT => $timeout,
                    GuzzleOptions::HTTP_ERRORS => false,
                ]);
            } catch (TransferException $e) {
                // Guzzle's exception holds the request, Authorization header and all: keep only its message.
                $cause = new \RuntimeException($e::class.': '.$e->getMessage());
                $error = self::isTimeout($e)
                    ? new ApiTimeoutException(\sprintf('Request timed out after %s s.', $timeout), 0, $cause)
                    : new ApiConnectionException('Could not reach SocialMCP: '.$e->getMessage(), 0, $cause);
                if ($attempt < $maxRetries) {
                    self::sleep(self::backoff($attempt));
                    continue;
                }
                throw $error;
            } catch (GuzzleException $e) {
                throw new ApiConnectionException('Could not reach SocialMCP: '.$e->getMessage(), 0, new \RuntimeException($e::class.': '.$e->getMessage()));
            }

            $status = $response->getStatusCode();
            $text = (string) $response->getBody();
            if ($status >= 200 && $status < 300) {
                if (trim($text) === '') {
                    return [];
                }
                try {
                    $data = json_decode($text, true, 512, \JSON_THROW_ON_ERROR);
                } catch (\JsonException $e) {
                    throw new SocialMCPException('SocialMCP sent a response that is not JSON: '.substr($text, 0, 200), 0, $e);
                }

                return \is_array($data) ? $data : [];
            }
            if ($attempt < $maxRetries && \in_array($status, self::RETRY_STATUSES, true)) {
                self::sleep(self::retryAfter($response) ?? self::backoff($attempt));
                continue;
            }
            /** @var array<string, list<string>> $responseHeaders */
            $responseHeaders = $response->getHeaders();
            throw ApiException::fromResponse($status, $text, $responseHeaders);
        }
    }

    /**
     * A date as the API wants it (ISO 8601, UTC). Strings pass through unchanged.
     *
     * @internal
     */
    public static function iso(mixed $value): mixed
    {
        if ($value instanceof \DateTimeInterface) {
            return \DateTimeImmutable::createFromInterface($value)
                ->setTimezone(new \DateTimeZone('UTC'))
                ->format('Y-m-d\TH:i:s.v\Z');
        }

        return $value;
    }

    /** @internal a random UUID v4 */
    public static function uuid4(): string
    {
        $b = random_bytes(16);
        $b[6] = \chr((\ord($b[6]) & 0x0F) | 0x40);
        $b[8] = \chr((\ord($b[8]) & 0x3F) | 0x80);

        return vsprintf('%s%s-%s-%s-%s-%s%s%s', str_split(bin2hex($b), 4));
    }

    private static function env(string $name): ?string
    {
        $value = $_ENV[$name] ?? $_SERVER[$name] ?? getenv($name);

        return \is_string($value) && $value !== '' ? $value : null;
    }

    private static function isTimeout(TransferException $e): bool
    {
        $context = $e instanceof ConnectException || $e instanceof RequestException ? $e->getHandlerContext() : [];
        if (($context['errno'] ?? null) === 28) {
            return true;
        }

        return stripos($e->getMessage(), 'timed out') !== false || stripos($e->getMessage(), 'timeout') !== false;
    }

    /** Seconds: 0.5 × 2^attempt, capped at 8, with jitter. */
    private static function backoff(int $attempt): float
    {
        $base = min(0.5 * 2 ** $attempt, 8.0);

        return $base * (0.75 + mt_rand() / mt_getrandmax() * 0.25);
    }

    /** Seconds from a Retry-After header (seconds or an HTTP date), capped at 60. */
    private static function retryAfter(ResponseInterface $response): ?float
    {
        $value = trim($response->getHeaderLine('Retry-After'));
        if ($value === '') {
            return null;
        }
        if (is_numeric($value)) {
            $seconds = (float) $value;
            if (!is_finite($seconds)) {
                return null; // 1e999 and the like: back off instead
            }
        } else {
            $time = strtotime($value);
            if ($time === false) {
                return null;
            }
            $seconds = $time - microtime(true);
        }

        return min(max($seconds, 0.0), 60.0);
    }

    private static function sleep(float $seconds): void
    {
        if ($seconds > 0) {
            usleep((int) round($seconds * 1_000_000));
        }
    }
}
