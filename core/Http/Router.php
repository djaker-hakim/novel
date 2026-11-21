<?php
namespace Novel\Core;
class Router
{
    public static ?string $currentPath = null;
    private static ?Router $instance = null;

    private array $routes = [];
    private array $aliases = [];
    private array $global = [];
    private string $prefix = '';
    private array $groupMiddleware = [];

    public function __construct()
    {
        self::$instance = $this;
    }

    public static function current(): self
    {
        return self::$instance;
    }

    /** Register a middleware name: $router->alias('auth', AuthMiddleware::class) */
    public function alias(string $name, string $class): void
    {
        $this->aliases[$name] = $class;
    }

    /** Middleware that runs on every route. */
    public function globalMiddleware(array $names): void
    {
        $this->global = $names;
    }

    public function get(string $pattern, $handler, array $middleware = []): void
    {
        $this->add(['GET'], $pattern, $handler, $middleware);
    }

    public function post(string $pattern, $handler, array $middleware = []): void
    {
        $this->add(['POST'], $pattern, $handler, $middleware);
    }

    public function any(string $pattern, $handler, array $middleware = []): void
    {
        $this->add(['GET', 'POST', 'PUT', 'PATCH', 'DELETE'], $pattern, $handler, $middleware);
    }

    /** $router->group('/admin', ['auth'], function ($r) { $r->get('/users', ...); }); */
    public function group(string $prefix, array $middleware, callable $callback): void
    {
        $oldPrefix = $this->prefix;
        $oldMiddleware = $this->groupMiddleware;
        $this->prefix .= $prefix;
        $this->groupMiddleware = array_merge($this->groupMiddleware, $middleware);
        $callback($this);
        $this->prefix = $oldPrefix;
        $this->groupMiddleware = $oldMiddleware;
    }

    private function add(array $methods, string $pattern, $handler, array $middleware): void
    {
        $full = Request::normalize($this->prefix . $pattern);
        $this->routes[] = [
            'methods'    => $methods,
            'pattern'    => $full,
            'regex'      => $this->compile($full),
            'handler'    => $handler,
            'middleware' => array_merge($this->groupMiddleware, $middleware),
        ];
    }

    /** {name} matches one segment, {name:regex} matches a custom pattern. */
    private function compile(string $pattern): string
    {
        $constraints = [];
        $tokenised = preg_replace_callback('/\{(\w+)(?::([^}]+))?\}/', function ($m) use (&$constraints) {
            $constraints[] = [$m[1], $m[2] ?? '[^/]+'];
            return '@@' . (count($constraints) - 1) . '@@';
        }, $pattern);
        $regex = preg_quote($tokenised, '#');
        foreach ($constraints as $i => [$name, $re]) {
            $regex = str_replace('@@' . $i . '@@', '(?P<' . $name . '>' . $re . ')', $regex);
        }
        return '#^' . $regex . '$#u';
    }

    public function routes(): array
    {
        return $this->routes;
    }

    public function handle(Request $request): Response
    {
        self::$currentPath = $request->path;
        try {
            $method = $request->method === 'HEAD' ? 'GET' : $request->method;
            $methodMismatch = false;
            foreach ($this->routes as $route) {
                if (!preg_match($route['regex'], $request->path, $m)) {
                    continue;
                }
                if (!in_array($method, $route['methods'], true)) {
                    $methodMismatch = true;
                    continue;
                }
                foreach ($m as $k => $v) {
                    if (is_string($k)) {
                        $request->params[$k] = $v;
                    }
                }
                return $this->run($route, $request);
            }
            throw new HttpException($methodMismatch ? 405 : 404);
        } catch (HttpException $e) {
            return $this->errorResponse($e->status, $e->getMessage(), $request);
        } catch (\Throwable $e) {
            return $this->errorResponse(500, config('debug') ? $e->getMessage() . ' (' . basename($e->getFile()) . ':' . $e->getLine() . ')' : '', $request);
        }
    }

    private function run(array $route, Request $request): Response
    {
        $handler = $route['handler'];
        $next = function (Request $req) use ($handler): Response {
            return $this->toResponse($this->call($handler, $req));
        };
        foreach (array_reverse(array_merge($this->global, $route['middleware'])) as $spec) {
            $next = $this->wrap($spec, $next);
        }
        return $next($request);
    }

    private function wrap(string $spec, callable $next): callable
    {
        [$name, $args] = array_pad(explode(':', $spec, 2), 2, '');
        if (!isset($this->aliases[$name])) {
            throw new \RuntimeException("Unknown middleware '$name'");
        }
        $instance = new $this->aliases[$name]();
        $args = $args === '' ? [] : explode(',', $args);
        return function (Request $req) use ($instance, $next, $args): Response {
            return $this->toResponse($instance->handle($req, $next, $args));
        };
    }

    private function call($handler, Request $request)
    {
        if (is_array($handler)) {
            [$class, $method] = $handler;
            return (new $class())->$method($request);
        }
        return $handler($request);
    }

    private function toResponse($result): Response
    {
        if ($result instanceof Response) {
            return $result;
        }
        if (is_array($result)) {
            return Response::json($result);
        }
        return new Response((string) $result);
    }

    private function errorResponse(int $status, string $message, Request $request): Response
    {
        $message = $message !== '' ? $message : HttpException::reason($status);
        if ($request->wantsJson()) {
            return Response::json(['error' => $message], $status);
        }
        try {
            $isAdmin = strpos($request->path, '/admin') === 0;
            $custom = VIEWS . "/errors/$status.php";
            if (!$isAdmin && is_file($custom)) {
                return new Response(View::render("errors/$status", ['message' => $message]), $status);
            }
            return new Response(View::core('error', ['status' => $status, 'message' => $message]), $status);
        } catch (\Throwable $e) {
            return new Response('<h1>' . $status . '</h1><p>' . e($message) . '</p>', $status);
        }
    }
}
