<?php
if (!defined('TIPSTER_ROOT')) exit;

class TipsterRouter {
    private static array $routes = [];

    public static function add(string $method, string $pattern, callable $handler): void {
        self::$routes[] = compact('method', 'pattern', 'handler');
    }

    public static function dispatch(string $method, string $uri): void {
        $uri = '/'.trim(strtok($uri, '?') ?: '/', '/');
        $method = strtoupper($method);
        $pathMatched = false;
        foreach (self::$routes as $route) {
            $pattern = '#^'.preg_replace('/\{(\w+)\}/', '(?P<$1>[^/]+)', $route['pattern']).'$#';
            if (!preg_match($pattern, $uri, $m)) continue;
            $pathMatched = true;
            if (strtoupper($route['method']) !== $method && $route['method'] !== 'ANY') continue;
            $params = array_filter($m, 'is_string', ARRAY_FILTER_USE_KEY);
            call_user_func($route['handler'], $params);
            return;
        }
        if ($pathMatched) { http_response_code(405); header('Allow: GET, POST'); echo 'Method not allowed'; return; }
        if (strpos($uri, '/api/') !== 0 && class_exists('TipsterSeo')) TipsterSeo::on404($uri);
        http_response_code(404);
        if (strpos($uri, '/api/') === 0) { tp_json(['success'=>false,'message'=>'Not found.'], 404); }
        require TIPSTER_ROOT.'/templates/404/index.php';
    }
}
