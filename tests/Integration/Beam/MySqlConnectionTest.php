<?php

declare(strict_types=1);

namespace Loom73\Tests\Integration\Beam;

use Loom73\Beam\Connection;
use Loom73\Tests\Support\MySqlTestCase;
use PDO;

require_once ROOT_DIR . '/tests/Support/MySqlTestCase.php';

/**
 * Exercises the real PDO factory and health query against a dedicated MySQL server.
 * These checks do not create or modify any tables.
 */
final class MySqlConnectionTest extends MySqlTestCase
{
    public function testFactoryAppliesTheExpectedDriverOptionsAndSessionSettings(): void
    {
        self::assertSame(
            'mysql',
            $this->pdo->getAttribute(PDO::ATTR_DRIVER_NAME)
        );
        self::assertFalse(
            (bool) $this->pdo->getAttribute(PDO::ATTR_EMULATE_PREPARES)
        );
        self::assertSame(
            PDO::ERRMODE_EXCEPTION,
            $this->pdo->getAttribute(PDO::ATTR_ERRMODE)
        );
        self::assertSame(
            PDO::FETCH_OBJ,
            $this->pdo->getAttribute(PDO::ATTR_DEFAULT_FETCH_MODE)
        );

        $statement = $this->pdo->prepare(
            'SELECT DATABASE() AS db_name,
                    @@character_set_connection AS charset_name,
                    @@session.time_zone AS timezone_name'
        );
        $statement->execute();
        $row = $statement->fetch();
        $statement->closeCursor();

        self::assertSame('loom73_test', $row->db_name);
        self::assertSame('utf8mb4', $row->charset_name);
        self::assertSame('+00:00', $row->timezone_name);
    }

    public function testNativePreparedStatementsAndPingReuseTheConnection(): void
    {
        $message = 'Caffè 🎉';
        $statement = $this->pdo->prepare('SELECT :message AS message');
        $statement->execute([':message' => $message]);

        self::assertSame($message, $statement->fetch()->message);
        $statement->closeCursor();

        Connection::set($this->pdo);

        self::assertSame($this->pdo, Connection::pdo());
        self::assertTrue(Connection::ping());

        $statement = $this->pdo->prepare('SELECT 1');
        $statement->execute();

        self::assertSame(1, (int) $statement->fetchColumn());
        $statement->closeCursor();
    }
}