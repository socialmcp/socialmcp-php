<?php

/*
 * A real HTTP server standing in for the SocialMCP API in the unit tests.
 *
 *     php fake-api.php <state-dir>
 *
 * Listens on a free port on 127.0.0.1 and prints it. Answers from <state-dir>/routes.json (written by the
 * test; first matching route wins, `times` counts down) and logs every request to <state-dir>/seen.jsonl.
 * A route's `action` can be `drop` (close the connection without answering), `hang` (never answer) or
 * `stall` (send the headers and half the body, then nothing more). `delay` (seconds) waits before answering.
 */

declare(strict_types=1);

$dir = $argv[1] ?? exit("usage: php fake-api.php <state-dir>\n");
$server = stream_socket_server('tcp://127.0.0.1:0', $errno, $errstr) ?: exit("listen failed: {$errstr}\n");
$name = (string) stream_socket_get_name($server, false);
fwrite(STDOUT, substr($name, strrpos($name, ':') + 1)."\n");
fflush(STDOUT);

/** @var list<resource> $hanging */
$hanging = [];

while (true) {
    $conn = @stream_socket_accept($server, -1);
    if ($conn === false) {
        continue;
    }
    stream_set_timeout($conn, 10);
    $request = readRequest($conn);
    if ($request === null) {
        fclose($conn);
        continue;
    }
    file_put_contents("{$dir}/seen.jsonl", json_encode([
        'method' => $request['method'],
        'path' => $request['path'],
        'query' => $request['query'],
        'headers' => $request['headers'],
        'body' => base64_encode($request['body']),
    ])."\n", FILE_APPEND);

    $route = takeRoute($dir, $request);
    if ($route === null) {
        respond($conn, 404, ['content-type' => 'application/json'], json_encode(['error' => ['code' => 'no_route', 'message' => "{$request['method']} {$request['path']}"]]));
        continue;
    }
    $action = $route['action'] ?? null;
    if ($action === 'drop') {
        fclose($conn);
        continue;
    }
    if ($action === 'hang') {
        $hanging[] = $conn;
        continue;
    }
    if (isset($route['delay'])) {
        usleep((int) ((float) $route['delay'] * 1_000_000));
    }
    $headers = array_change_key_case($route['headers'] ?? [], CASE_LOWER);
    if (array_key_exists('raw', $route)) {
        $body = (string) $route['raw'];
        $headers += ['content-type' => 'text/plain'];
    } else {
        $body = json_encode($route['json'] ?? new stdClass(), JSON_UNESCAPED_SLASHES);
        $headers += ['content-type' => 'application/json'];
    }
    if ($action === 'stall') {
        $out = "HTTP/1.1 200 Status\r\ncontent-type: application/json\r\ncontent-length: ".strlen($body)."\r\n\r\n";
        @fwrite($conn, $out.substr($body, 0, intdiv(strlen($body), 2)));
        $hanging[] = $conn;
        continue;
    }
    respond($conn, (int) ($route['status'] ?? 200), $headers, (string) $body);
}

/**
 * @param resource $conn
 *
 * @return array{method: string, path: string, query: string, headers: array<string, string>, body: string}|null
 */
function readRequest($conn): ?array
{
    $line = fgets($conn);
    if ($line === false || trim($line) === '') {
        return null;
    }
    [$method, $target] = explode(' ', trim($line)) + [1 => '/'];
    $headers = [];
    while (($h = fgets($conn)) !== false && trim($h) !== '') {
        [$k, $v] = explode(':', $h, 2) + [1 => ''];
        $k = strtolower(trim($k));
        // A header sent twice reads as one, its values joined, as real servers read it.
        $headers[$k] = isset($headers[$k]) ? $headers[$k].', '.trim($v) : trim($v);
    }
    if (strtolower($headers['expect'] ?? '') === '100-continue') {
        fwrite($conn, "HTTP/1.1 100 Continue\r\n\r\n");
    }
    $body = '';
    if (isset($headers['content-length'])) {
        $body = readBytes($conn, (int) $headers['content-length']);
    } elseif (strtolower($headers['transfer-encoding'] ?? '') === 'chunked') {
        while (($size = fgets($conn)) !== false) {
            $n = hexdec(trim(explode(';', $size)[0]));
            if ($n === 0) {
                fgets($conn);
                break;
            }
            $body .= readBytes($conn, (int) $n);
            fgets($conn);
        }
    }
    $path = parse_url($target, PHP_URL_PATH) ?: '/';
    $query = parse_url($target, PHP_URL_QUERY) ?: '';

    return ['method' => $method, 'path' => $path, 'query' => $query, 'headers' => $headers, 'body' => $body];
}

/** @param resource $conn */
function readBytes($conn, int $n): string
{
    $out = '';
    while (strlen($out) < $n && !feof($conn)) {
        $chunk = fread($conn, min(65536, $n - strlen($out)));
        if ($chunk === false) {
            break;
        }
        $out .= $chunk;
    }

    return $out;
}

/**
 * @param array{method: string, path: string, query: string} $request
 *
 * @return array<string, mixed>|null
 */
function takeRoute(string $dir, array $request): ?array
{
    $file = "{$dir}/routes.json";
    $routes = is_file($file) ? json_decode((string) file_get_contents($file), true) : [];
    parse_str($request['query'], $query);
    foreach ($routes as $i => $route) {
        if ($route['method'] !== $request['method']) {
            continue;
        }
        if (isset($route['path']) && $route['path'] !== $request['path']) {
            continue;
        }
        if (isset($route['pathRegex']) && !preg_match($route['pathRegex'], $request['path'])) {
            continue;
        }
        foreach ($route['query'] ?? [] as $k => $v) {
            if (($query[$k] ?? null) !== $v) {
                continue 2;
            }
        }
        if (isset($route['times'])) {
            if (--$routes[$i]['times'] <= 0) {
                array_splice($routes, $i, 1);
            }
            file_put_contents($file, json_encode($routes));
        }

        return $route;
    }

    return null;
}

/**
 * @param resource              $conn
 * @param array<string, string> $headers
 */
function respond($conn, int $status, array $headers, string $body): void
{
    $out = "HTTP/1.1 {$status} Status\r\n";
    foreach ($headers + ['content-length' => (string) strlen($body), 'connection' => 'close'] as $k => $v) {
        $out .= "{$k}: {$v}\r\n";
    }
    @fwrite($conn, $out."\r\n".$body);
    fclose($conn);
}
