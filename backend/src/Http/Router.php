<?php

declare(strict_types=1);

namespace App\Http;

/**
 * Minimal router: method + path pattern (with {param} placeholders) to a
 * handler, plus optional middleware that runs before the handler.
 * Unknown path => 404, known path with wrong method => 405.
 */
final class Router
{
    /** @var list<array{method: string, regex: string, handler: callable, middleware: list<callable>}> */
    private array $routes = [];

    /** @param list<callable(Request): void> $middleware */
    public function add(string $method, string $pattern, callable $handler, array $middleware = []): void
    {
        $regex = '#^' . preg_replace('#\{(\w+)\}#', '(?P<$1>[0-9]+)', $pattern) . '$#';
        $this->routes[] = [
            'method'     => strtoupper($method),
            'regex'      => $regex,
            'handler'    => $handler,
            'middleware' => $middleware,
        ];
    }

    public function dispatch(Request $request): Response
    {
        $allowed = [];
        foreach ($this->routes as $route) {
            if (preg_match($route['regex'], $request->path, $matches) !== 1) {
                continue;
            }
            if ($route['method'] !== $request->method) {
                $allowed[] = $route['method'];
                continue;
            }
            $request->params = array_filter($matches, 'is_string', ARRAY_FILTER_USE_KEY);
            foreach ($route['middleware'] as $middleware) {
                $middleware($request);
            }
            return ($route['handler'])($request);
        }

        if ($allowed !== []) {
            return Response::json(['error' => ['message' => 'Method not allowed']], 405)
                ->withHeader('Allow', implode(', ', array_unique($allowed)));
        }
        throw HttpException::notFound('Endpoint not found');
    }
}
