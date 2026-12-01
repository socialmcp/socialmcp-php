<?php

declare(strict_types=1);

namespace SocialMCP\Tests\Support;

/**
 * Starts tests/Support/fake-api.php (a real HTTP server on a socket) and programs its answers.
 */
final class FakeApi
{
    public readonly string $origin;
    public readonly string $url;

    /** @var resource */
    private $process;
    private readonly string $dir;

    public function __construct()
    {
        $this->dir = sys_get_temp_dir().'/socialmcp-php-'.bin2hex(random_bytes(6));
        mkdir($this->dir);
        $process = proc_open(
            [\PHP_BINARY, __DIR__.'/fake-api.php', $this->dir],
            [1 => ['pipe', 'w'], 2 => ['file', $this->dir.'/server.log', 'a']],
            $pipes,
        );
        if (!\is_resource($process)) {
            throw new \RuntimeException('Could not start the fake API.');
        }
        $this->process = $process;
        $port = trim((string) fgets($pipes[1]));
        if (!ctype_digit($port)) {
            throw new \RuntimeException('The fake API did not start: '.$port);
        }
        $this->origin = "http://127.0.0.1:{$port}";
        $this->url = $this->origin.'/api/v1';
        $this->reset();
    }

    public function __destruct()
    {
        $this->stop();
    }

    public function stop(): void
    {
        if (\is_resource($this->process)) {
            proc_terminate($this->process);
            proc_close($this->process);
        }
        foreach (glob($this->dir.'/*') ?: [] as $f) {
            unlink($f);
        }
        if (is_dir($this->dir)) {
            rmdir($this->dir);
        }
    }

    public function reset(): void
    {
        file_put_contents($this->dir.'/routes.json', '[]');
        file_put_contents($this->dir.'/seen.jsonl', '');
    }

    /**
     * Answer requests to method + path (an exact path, or a regex starting with #).
     *
     * @param array{status?: int, json?: mixed, raw?: string, headers?: array<string, string>, action?: 'drop'|'hang'|'stall', delay?: float, query?: array<string, string|null>} $answer
     * @param int|null $times how many requests this answers (default: all of them)
     */
    public function on(string $method, string $path, array $answer = [], ?int $times = null): void
    {
        /** @var list<array<string, mixed>> $routes */
        $routes = json_decode((string) file_get_contents($this->dir.'/routes.json'), true);
        $route = ['method' => $method] + ($path[0] === '#' ? ['pathRegex' => $path] : ['path' => $path]) + $answer;
        if ($times !== null) {
            $route['times'] = $times;
        }
        $routes[] = $route;
        file_put_contents($this->dir.'/routes.json', json_encode($routes, \JSON_UNESCAPED_SLASHES));
    }

    /**
     * Every request the server got, in order.
     *
     * @return list<SeenRequest>
     */
    public function seen(): array
    {
        $out = [];
        foreach (file($this->dir.'/seen.jsonl', \FILE_IGNORE_NEW_LINES | \FILE_SKIP_EMPTY_LINES) ?: [] as $line) {
            /** @var array{method: string, path: string, query: string, headers: array<string, string>, body: string} $r */
            $r = json_decode($line, true);
            $out[] = new SeenRequest($r['method'], $r['path'], $r['query'], $r['headers'], (string) base64_decode($r['body'], true));
        }

        return $out;
    }
}
