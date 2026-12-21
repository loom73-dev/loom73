<?php

declare(strict_types=1);

namespace Loom73\Tests\Unit\Ledger;

use InvalidArgumentException;
use Loom73\Ledger\LedgerEvent;
use Loom73\Woodframe\Config;
use PDO;
use PDOStatement;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/**
 * Verifies retention query boundaries without executing database deletions.
 * Zero disables age-based cleanup; explicit purge remains independent.
 */
final class LedgerRetentionTest extends TestCase
{
    protected function setUp(): void
    {
        Config::clear();
    }

    protected function tearDown(): void
    {
        Config::clear();
    }

    public function testZeroRetentionDoesNotPrepareADelete(): void
    {
        Config::set('ledger.retention', 0);

        $pdo = $this->createMock(PDO::class);
        $pdo->expects(self::never())->method('prepare');

        $result = (new LedgerEvent($pdo))->deleteByRetentionPolicy();

        self::assertTrue($result->passes());
        self::assertSame(0, $result->rows);
    }

    #[DataProvider('positiveRetentionValues')]
    public function testPositiveRetentionUsesTheConfiguredDays(
        int|string $days
    ): void {
        Config::set('ledger.retention', $days);

        $statement = $this->createMock(PDOStatement::class);
        $statement->expects(self::once())
            ->method('execute')
            ->willReturn(true);
        $statement->method('rowCount')->willReturn(4);
        $statement->method('fetchAll')->willReturn([]);

        $pdo = $this->createMock(PDO::class);
        $pdo->expects(self::once())
            ->method('prepare')
            ->with(
                'DELETE FROM ledger_events'
                . ' WHERE created_at < DATE_SUB( NOW(), INTERVAL 5 DAY)'
            )
            ->willReturn($statement);

        $result = (new LedgerEvent($pdo))->deleteByRetentionPolicy();

        self::assertTrue($result->passes());
        self::assertSame(4, $result->rows);
    }

    public static function positiveRetentionValues(): iterable
    {
        yield 'integer' => [5];
        yield 'numeric string' => ['5'];
    }

    #[DataProvider('invalidRetentionValues')]
    public function testInvalidRetentionIsRejectedBeforePreparingSql(
        mixed $days
    ): void {
        Config::set('ledger.retention', $days);

        $pdo = $this->createMock(PDO::class);
        $pdo->expects(self::never())->method('prepare');

        $event = new LedgerEvent($pdo);

        $this->expectException(InvalidArgumentException::class);
        $this->expectExceptionMessage(
            'Ledger retention must be a non-negative integer number of days.'
        );

        $event->deleteByRetentionPolicy();
    }

    public static function invalidRetentionValues(): iterable
    {
        yield 'negative days' => [-1];
        yield 'non-numeric value' => ['five'];
        yield 'fractional days' => ['1.5'];
        yield 'boolean value' => [true];
    }

    public function testPurgeRemainsAvailableWhenRetentionIsDisabled(): void
    {
        Config::set('ledger.retention', 0);

        $statement = $this->createMock(PDOStatement::class);
        $statement->expects(self::once())
            ->method('execute')
            ->willReturn(true);
        $statement->method('rowCount')->willReturn(9);
        $statement->method('fetchAll')->willReturn([]);

        $pdo = $this->createMock(PDO::class);
        $pdo->expects(self::once())
            ->method('prepare')
            ->with('DELETE FROM ledger_events')
            ->willReturn($statement);

        $result = (new LedgerEvent($pdo))->purge();

        self::assertTrue($result->passes());
        self::assertSame(9, $result->rows);
    }
}