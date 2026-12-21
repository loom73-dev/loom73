<?php

declare(strict_types=1);

namespace Loom73\Tests\Integration\Api;

use Loom73\Tests\Support\HttpTestCase;
use PHPUnit\Framework\Attributes\DataProvider;

require_once ROOT_DIR . '/tests/Support/HttpTestCase.php';

/**
 * Verifies real API response helpers, GET restrictions and the guest users guard.
 * Fixture endpoints return controlled data without connecting to a database.
 */
final class ApiResponseTest extends HttpTestCase
{
    protected function router(): string
    {
        return ROOT_DIR . '/tests/Fixtures/Api/response.php';
    }

    public function testGetReturnsJsonWithoutEscapingUnicodeOrSlashes(): void
    {
        $response = $this->request('/payload');

        self::assertSame(200, $response['status']);
        self::assertSame(
            'application/json; charset=utf-8',
            $response['headers']['content-type']
        );
        self::assertSame([
            'data' => [
                'label' => 'Caffè',
                'url' => 'https://example.com/resource',
            ],
        ], json_decode($response['body'], true, 512, JSON_THROW_ON_ERROR));
        self::assertStringContainsString('Caffè', $response['body']);
        self::assertStringContainsString(
            'https://example.com/resource',
            $response['body']
        );
    }

    #[DataProvider('errorResponses')]
    public function testErrorsUseTheExpectedStatusAndEnvelope(
        string $path,
        int $status,
        string $code,
        string $message
    ): void {
        $response = $this->request($path);

        self::assertSame($status, $response['status']);
        self::assertSame(
            'application/json; charset=utf-8',
            $response['headers']['content-type']
        );
        self::assertSame([
            'error' => [
                'code' => $code,
                'message' => $message,
            ],
        ], json_decode($response['body'], true, 512, JSON_THROW_ON_ERROR));
    }

    public static function errorResponses(): iterable
    {
        yield 'not found' => [
            '/not-found', 404, 'not_found', 'Resource not found.',
        ];

        yield 'query failure' => [
            '/query-failed', 500, 'query_failed', 'Unable to retrieve resource.',
        ];
    }

    #[DataProvider('unsupportedMethods')]
    public function testNonGetMethodsReturn405AndAdvertiseGet(string $method): void
    {
        $response = $this->request('/authenticated-users', $method);

        self::assertSame(405, $response['status']);
        self::assertSame('GET', $response['headers']['allow']);
        self::assertSame(
            'application/json; charset=utf-8',
            $response['headers']['content-type']
        );
        self::assertSame([
            'error' => [
                'code' => 'method_not_allowed',
                'message' => 'This API is read-only',
            ],
        ], json_decode($response['body'], true, 512, JSON_THROW_ON_ERROR));
    }

    public static function unsupportedMethods(): iterable
    {
        yield 'POST' => ['POST'];
        yield 'PUT' => ['PUT'];
        yield 'PATCH' => ['PATCH'];
        yield 'DELETE' => ['DELETE'];
        yield 'OPTIONS' => ['OPTIONS'];
    }

    #[DataProvider('guestMethods')]
    public function testUsersRequireAuthenticationBeforeMethodChecks(
        string $method
    ): void {
        $response = $this->request('/guest-users', $method);

        self::assertSame(302, $response['status']);
        self::assertSame('/user/login', $response['headers']['location']);
        self::assertSame('', $response['body']);
    }

    public static function guestMethods(): iterable
    {
        yield 'GET' => ['GET'];
        yield 'POST' => ['POST'];
    }
}