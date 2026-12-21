<?php

declare(strict_types=1);

/**
 * Adapts the PHP development server to Loom73's url query parameter.
 * Existing public files are served directly by the development server.
 */
$publicRoot = realpath($_SERVER['DOCUMENT_ROOT']);
$path = parse_url($_SERVER['REQUEST_URI'] ?? '/', PHP_URL_PATH);

if ($publicRoot === false || !is_string($path)):
    http_response_code(400);
    return;
endif;

$path = rawurldecode($path);

if (str_contains($path, "\0")):
    http_response_code(400);
    return;
endif;

$file = realpath($publicRoot . '/' . ltrim($path, '/'));

if (
    $file !== false
    && str_starts_with($file, $publicRoot . DIRECTORY_SEPARATOR)
    && is_file($file)
):
    return false;
endif;

$_GET['url'] = ltrim($path, '/');

require $publicRoot . '/index.php';
