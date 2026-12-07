<?php

// The PHP development server otherwise sends static files without cache headers,
// making every page navigation compete with asset downloads on its single worker.
$public = realpath(__DIR__.'/../public');
$path = rawurldecode(parse_url($_SERVER['REQUEST_URI'], PHP_URL_PATH) ?: '/');
$extensions = [
    'css' => 'text/css; charset=UTF-8', 'js' => 'application/javascript; charset=UTF-8',
    'woff2' => 'font/woff2', 'woff' => 'font/woff',
    'png' => 'image/png', 'jpg' => 'image/jpeg', 'jpeg' => 'image/jpeg',
    'gif' => 'image/gif', 'webp' => 'image/webp', 'svg' => 'image/svg+xml', 'ico' => 'image/x-icon',
];
$extension = strtolower(pathinfo($path, PATHINFO_EXTENSION));
$allowed = preg_match('~^/(?:css|js|fonts|images|build/assets)/~', $path)
    && !preg_match('~(?:^|/)\.~', $path) && isset($extensions[$extension]);
$file = $allowed && !str_contains($path, "\0") ? realpath($public.$path) : false;
if (in_array($_SERVER['REQUEST_METHOD'], ['GET', 'HEAD'], true) && $file
    && str_starts_with($file, $public.DIRECTORY_SEPARATOR) && is_file($file)) {
    $modified = filemtime($file);
    $size = filesize($file);
    $etag = '"'.dechex($modified).'-'.dechex($size).'"';
    $versioned = (isset($_GET['v']) && is_string($_GET['v']) && $_GET['v'] === (string) $modified)
        || preg_match('~^/build/assets/[^/]+-[A-Za-z0-9_-]{8,}\.(?:js|css)$~', $path)
        || preg_match('~^/fonts/[^/]+/[^/]+-[a-f0-9]{12}\.woff2$~', $path);
    header('Content-Type: '.$extensions[$extension]);
    header('Cache-Control: public, max-age='.($versioned ? '31536000, immutable' : '30'));
    header('ETag: '.$etag);
    header('Last-Modified: '.gmdate('D, d M Y H:i:s', $modified).' GMT');
    header('X-Content-Type-Options: nosniff');
    if (isset($_SERVER['HTTP_IF_NONE_MATCH']) && trim($_SERVER['HTTP_IF_NONE_MATCH']) === $etag) {
        http_response_code(304);
        return true;
    }
    header('Content-Length: '.$size);
    if ($_SERVER['REQUEST_METHOD'] === 'GET') readfile($file);
    return true;
}

return require __DIR__.'/../vendor/laravel/framework/src/Illuminate/Foundation/resources/server.php';
