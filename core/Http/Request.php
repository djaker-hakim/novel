<?php
namespace Novel\Core;
class Request
{
    public array $params = [];   // route parameters ({lang}, {id}...)

    public function __construct(
        public string $method = 'GET',
        public string $path = '/',
        public array $query = [],
        public array $post = [],
        public array $files = [],
        public array $headers = []
    ) {
        $this->method = strtoupper($method);
    }

    /** Build the request from PHP's globals. */
    public static function capture(): self
    {
        $uri = parse_url($_SERVER['REQUEST_URI'] ?? '/', PHP_URL_PATH) ?: '/';
        $uri = rawurldecode($uri);
        $base = base_url();
        if ($base !== '' && strpos($uri, $base) === 0) {
            $uri = substr($uri, strlen($base));
        }
        // when the app is reached through index.php directly
        $uri = preg_replace('#^/(public/)?index\.php#', '', $uri);

        $headers = [];
        foreach ($_SERVER as $k => $v) {
            if (strpos($k, 'HTTP_') === 0) {
                $headers[strtolower(str_replace('_', '-', substr($k, 5)))] = $v;
            }
        }
        if (isset($_SERVER['CONTENT_TYPE'])) {
            $headers['content-type'] = $_SERVER['CONTENT_TYPE'];
        }

        $post = $_POST;
        if (stripos($headers['content-type'] ?? '', 'application/json') !== false) {
            $decoded = json_decode((string) file_get_contents('php://input'), true);
            $post = is_array($decoded) ? $decoded : [];
        }

        return new self($_SERVER['REQUEST_METHOD'] ?? 'GET', self::normalize($uri), $_GET, $post, $_FILES, $headers);
    }

    public static function normalize(string $path): string
    {
        $path = '/' . trim($path, '/');
        return $path === '' ? '/' : $path;
    }

    public function input(string $key, $default = null)
    {
        return $this->post[$key] ?? $this->query[$key] ?? $default;
    }

    public function param(string $key, $default = null)
    {
        return $this->params[$key] ?? $default;
    }

    public function header(string $name, $default = null)
    {
        return $this->headers[strtolower($name)] ?? $default;
    }

    public function wantsJson(): bool
    {
        return stripos($this->header('accept', ''), 'application/json') !== false
            || stripos($this->header('content-type', ''), 'application/json') !== false
            || strpos($this->path, '/api/') !== false;
    }

    public function isUnsafe(): bool
    {
        return in_array($this->method, ['POST', 'PUT', 'PATCH', 'DELETE'], true);
    }

    public function ip(): string
    {
        return $_SERVER['REMOTE_ADDR'] ?? '0.0.0.0';
    }
}
