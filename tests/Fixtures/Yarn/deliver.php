<?php

declare(strict_types=1);

use Loom73\Yarn\AssetDelivery;

require dirname(__DIR__, 3) . '/lib/Yarn/AssetDelivery.php';

$storage = getenv('LOOM73_TEST_STORAGE');
$route = parse_url($_SERVER['REQUEST_URI'], PHP_URL_PATH);

if (!$storage || !in_array($route, ['/inline', '/download', '/missing'], true)):
    http_response_code(404);
    exit;
endif;

$asset = (object) [
    'disk_path' => $route === '/missing' ? 'missing.txt' : 'sample.txt',
    'original_name' => '../notes.txt',
    'mime_type' => 'text/plain',
];

$delivery = new AssetDelivery(['storage_path' => $storage]);

if ($route !== '/missing'):
    ob_start();
    echo 'This buffered output must not reach the response.';
endif;

if ($route === '/download'):
    $delivery->download($asset);
endif;

$delivery->inline($asset);