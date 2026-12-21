<?php

declare(strict_types=1);

namespace Loom73\Tests\Integration\Ledger;

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/**
 * Verifies failure handling using real Ledger and Logger code.
 * Each scenario runs with its own temporary runtime root and diagnostic log.
 */
final class LedgerFailureTest extends TestCase
{
    private string $directory;

    protected function setUp(): void
    {
        $this->directory = sys_get_temp_dir()
            . DIRECTORY_SEPARATOR . 'loom73-ledger-' . bin2hex(random_bytes(8));

        if (!mkdir($this->directory . '/storage/logs', 0700, true)):
            self::fail('Unable to create the temporary Ledger runtime.');
        endif;
    }

    protected function tearDown(): void
    {
        $log = $this->directory . '/storage/logs/loom73.log';

        if (is_file($log)):
            unlink($log);
        endif;

        rmdir($this->directory . '/storage/logs');
        rmdir($this->directory . '/storage');
        rmdir($this->directory);
    }

    #[DataProvider('failureScenarios')]
    public function testFailuresReturnFalseAndWriteDiagnostics(
        string $scenario,
        int $expectedCreateCalls,
        string $expectedMessage
    ): void {
        $result = $this->runScenario($scenario);

        self::assertSame([
            'recorded' => false,
            'create_calls' => $expectedCreateCalls,
        ], $result['result']);
        self::assertStringContainsString(
            $expectedMessage,
            $result['log']
        );
    }

    public static function failureScenarios(): iterable
    {
        yield 'action requires dotted segments' => [
            'invalid-action', 0, 'Event validation failed',
        ];

        yield 'owner must be registered' => [
            'unknown-owner', 0, 'Event validation failed',
        ];

        yield 'metadata must be JSON serializable' => [
            'invalid-json', 0, 'Failed to serialize event metadata',
        ];

        yield 'failed persistence result' => [
            'persistence-failure', 1, 'Failed to persist event',
        ];

        yield 'unexpected persistence exception' => [
            'unexpected-exception', 1, 'Unexpected error while recording event',
        ];
    }

    private function runScenario(string $scenario): array
    {
        $process = proc_open(
            [
                PHP_BINARY,
                '-n',
                ROOT_DIR . '/tests/Fixtures/Ledger/record-failure.php',
                $scenario,
                $this->directory,
            ],
            [
                0 => ['pipe', 'r'],
                1 => ['pipe', 'w'],
                2 => ['pipe', 'w'],
            ],
            $pipes,
            ROOT_DIR
        );

        if (!is_resource($process)):
            self::fail('Unable to start the Ledger failure fixture.');
        endif;

        fclose($pipes[0]);
        $output = stream_get_contents($pipes[1]);
        $error = stream_get_contents($pipes[2]);
        fclose($pipes[1]);
        fclose($pipes[2]);

        self::assertSame(0, proc_close($process), $error);

        $log = $this->directory . '/storage/logs/loom73.log';

        if (!is_file($log)):
            self::fail(
                'Ledger did not write the expected diagnostic log. ' . $error
            );
        endif;

        return [
            'result' => json_decode($output, true, 512, JSON_THROW_ON_ERROR),
            'log' => file_get_contents($log),
        ];
    }
}