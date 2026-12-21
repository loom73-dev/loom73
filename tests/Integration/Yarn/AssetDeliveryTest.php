<?php

declare(strict_types=1);

namespace Loom73\Tests\Integration\Yarn;

use Loom73\Tests\Support\HttpTestCase;

require_once ROOT_DIR . '/tests/Support/HttpTestCase.php';

/**
 * Verifies real HTTP responses through a disposable loopback PHP server.
 * The fixture loads AssetDelivery directly, without sessions or a database.
 */
final class AssetDeliveryTest extends HttpTestCase
{
    private const string CONTENT = "Loom73 delivery fixture.\n";

    protected function router(): string
    {
        return ROOT_DIR . '/tests/Fixtures/Yarn/deliver.php';
    }

    protected function fixtureFiles(): array
    {
        return ['sample.txt' => self::CONTENT];
    }

    protected function serverEnvironment(): array
    {
        return ['LOOM73_TEST_STORAGE' => $this->directory];
    }

    public function testInlineStreamsTheFileWithExpectedHeaders(): void
    {
        $response = $this->request('/inline');

        self::assertSame(200, $response['status']);
        self::assertSame(self::CONTENT, $response['body']);
        self::assertStringStartsWith(
            'text/plain',
            $response['headers']['content-type']
        );
        self::assertSame(
            (string) strlen(self::CONTENT),
            $response['headers']['content-length']
        );
        self::assertSame(
            'inline; filename="notes.txt"',
            $response['headers']['content-disposition']
        );
        self::assertSame(
            'nosniff',
            $response['headers']['x-content-type-options']
        );
    }

    public function testDownloadStreamsTheFileAsAnAttachment(): void
    {
        $response = $this->request('/download');

        self::assertSame(200, $response['status']);
        self::assertSame(self::CONTENT, $response['body']);
        self::assertSame(
            'attachment; filename="notes.txt"',
            $response['headers']['content-disposition']
        );
    }

    public function testMissingFileReturns404WithoutContent(): void
    {
        $response = $this->request('/missing');

        self::assertSame(404, $response['status']);
        self::assertSame('', $response['body']);
    }
}