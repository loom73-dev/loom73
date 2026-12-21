<?php

declare(strict_types=1);

use Loom73\Weave\Controllers\Core\ApiCtrl;

$sourceRoot = dirname(__DIR__, 3);
require $sourceRoot . '/lib/Woodframe/Ctrl.php';
require $sourceRoot . '/lib/Weave/Controllers/Core/ApiCtrl.php';

/**
 * Skips application bootstrapping while retaining the real response and guard methods.
 */
final class FixtureApiCtrl extends ApiCtrl
{
    public function __construct(bool $authenticated = false)
    {
        $this->isAuthenticated = $authenticated;
    }

    public function payload(): void
    {
        if (!$this->requireGet()):
            return;
        endif;

        $this->json([
            'data' => [
                'label' => 'Caffè',
                'url' => 'https://example.com/resource',
            ],
        ]);
    }

    public function failure(string $code, string $message, int $status): void
    {
        $this->jsonError($code, $message, $status);
    }
}

$route = parse_url($_SERVER['REQUEST_URI'], PHP_URL_PATH);

if (!in_array($route, [
    '/payload',
    '/not-found',
    '/query-failed',
    '/guest-users',
    '/authenticated-users',
], true)):
    http_response_code(404);
    exit;
endif;

$api = new FixtureApiCtrl($route === '/authenticated-users');

switch ($route):
    case '/payload':
        $api->payload();
        break;

    case '/not-found':
        $api->failure('not_found', 'Resource not found.', 404);
        break;

    case '/query-failed':
        $api->failure('query_failed', 'Unable to retrieve resource.', 500);
        break;

    case '/guest-users':
    case '/authenticated-users':
        $api->users();
        break;
endswitch;