<?php
declare(strict_types=1);

$path = rawurldecode(parse_url($_SERVER['REQUEST_URI'] ?? '/', PHP_URL_PATH) ?: '/');
if (preg_match('~(?:^|/)\.[^/]+(?:/|$)|^/wp-content/database(?:/|$)~', $path)) {
    http_response_code(404);
    return true;
}
$root = realpath($_SERVER['DOCUMENT_ROOT']);
$file = realpath($root . $path);
if ($file && str_starts_with($file, $root . DIRECTORY_SEPARATOR)
    && (is_file($file) || ($path === '/wp-admin/' && is_dir($file)))) {
    return false;
}
require $root . '/index.php';
