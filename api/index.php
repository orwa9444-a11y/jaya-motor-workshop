<?php
declare(strict_types=1);
require __DIR__ . '/lib.php';

startSession();
header('X-Content-Type-Options: nosniff');

try {
    $method = $_SERVER['REQUEST_METHOD'];
    $path = $_SERVER['PATH_INFO'] ?? '';
    if ($path === '') { $u = parse_url($_SERVER['REQUEST_URI'] ?? '', PHP_URL_PATH) ?: ''; $i = strpos($u, 'index.php'); $path = $i === false ? '' : substr($u, $i + 9); }
    $path = trim($path, '/');

    if ($method !== 'GET' && $path !== '') {
        $tok = $_SERVER['HTTP_X_CSRF_TOKEN'] ?? '';
        if (!hash_equals($_SESSION['csrf'], $tok)) fail('Session expired. Reload the page.', 419);
    }

    require __DIR__ . '/routes.php';
    foreach (routes() as [$m, $pattern, $handler]) {
        $re = '#^' . preg_replace('#\{(\w+)\}#', '(?P<$1>[^/]+)', $pattern) . '$#';
        if ($m === $method && preg_match($re, $path, $mm)) {
            $args = array_filter($mm, 'is_string', ARRAY_FILTER_USE_KEY);
            out($handler($args));
        }
    }
    fail('Not found', 404);
} catch (HttpError $e) {
    out(['error' => $e->getMessage()], $e->status);
} catch (Throwable $e) {
    error_log('[cwsts] ' . $e->getMessage() . ' @ ' . $e->getFile() . ':' . $e->getLine());
    out(['error' => 'Server error. Please try again.'], 500);
}
