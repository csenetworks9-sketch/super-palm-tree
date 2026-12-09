<?php
/**
 * Minimal router.
 *
 *   $router->add('GET', '/events/{id}', [EventController::class, 'show']);
 *
 * Placeholders:  {id}  -> digits only (passed to the handler as int)
 *                {nic} -> letters/digits only (passed as string)
 */
class Router
{
    /** @var array<int, array{0:string,1:string,2:array{0:string,1:string}|callable,3:string[]}> */
    private array $routes = [];

    public function add(string $method, string $pattern, $handler): void
    {
        $names = [];
        $regex = preg_replace_callback('/\{(\w+)\}/', function ($m) use (&$names) {
            $names[] = $m[1];
            return $m[1] === 'id' ? '(\d+)' : '([A-Za-z0-9]+)';
        }, $pattern);

        $this->routes[] = [strtoupper($method), '#^' . $regex . '$#', $handler, $names];
    }

    /**
     * Resolve and run the matching handler. Sends 404 / 405 JSON itself when nothing matches.
     */
    public function dispatch(string $method, string $path): void
    {
        $method = strtoupper($method);
        $path   = '/' . trim($path, '/');
        $allowed = [];

        foreach ($this->routes as [$m, $regex, $handler, $names]) {
            if (!preg_match($regex, $path, $matches)) continue;

            if ($m !== $method) {
                $allowed[$m] = true;
                continue;
            }

            array_shift($matches);
            $args = [];
            foreach ($names as $i => $name) {
                $args[] = $name === 'id' ? (int) $matches[$i] : (string) $matches[$i];
            }

            if (is_array($handler)) {
                [$class, $action] = $handler;
                $handler = [new $class(), $action];   // controller built only when its route matches
            }
            $handler(...$args);
            return;
        }

        if ($allowed) {
            header('Allow: ' . implode(', ', array_keys($allowed)));
            Response::error('Method not allowed', 405);
        }
        Response::error('Not found', 404);
    }

    /**
     * Turn the request URI into the route path, removing the folder the app is
     * installed in (and an optional /api prefix) so it works at a domain root,
     * in a sub-folder, or behind a root .htaccess that forwards to /public.
     */
    public static function resolvePath(string $requestUri, string $scriptName): string
    {
        $path   = parse_url($requestUri, PHP_URL_PATH);
        $path   = is_string($path) ? $path : '/';
        $script = str_replace('\\', '/', $scriptName);

        $bases = array_unique([rtrim(dirname($script), '/'), rtrim(dirname(dirname($script)), '/')]);
        usort($bases, fn($a, $b) => strlen($b) <=> strlen($a));

        foreach ($bases as $base) {
            if ($base !== '' && ($path === $base || str_starts_with($path, $base . '/'))) {
                $path = substr($path, strlen($base));
                break;
            }
        }

        foreach (['/index.php', '/api'] as $prefix) {
            if ($path === $prefix || str_starts_with($path, $prefix . '/')) {
                $path = substr($path, strlen($prefix));
            }
        }

        return '/' . trim($path, '/');
    }
}
