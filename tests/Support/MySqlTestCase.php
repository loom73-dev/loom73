<?php

declare(strict_types=1);

namespace Loom73\Tests\Support;

use Loom73\Beam\Connection;
use Loom73\Woodframe\Config;
use PDO;
use PHPUnit\Framework\TestCase;
use RuntimeException;

/**
 * Opens an explicitly enabled test connection without loading the application .env.
 * The dedicated database is disposable; credentials never fall back to app settings.
 */
abstract class MySqlTestCase extends TestCase
{
    protected PDO $pdo;

    protected function setUp(): void
    {
        Config::clear();
        Connection::reset();

        $enabled = getenv('LOOM73_TEST_MYSQL');

        if ($enabled === false || $enabled === ''):
            self::markTestSkipped('MySQL integration tests are not enabled.');
        endif;

        if ($enabled !== '1'):
            throw new RuntimeException(
                'LOOM73_TEST_MYSQL must be 1 when enabled.'
            );
        endif;

        $config = [
            'driver' => 'mysql',
            'host' => $this->requiredEnvironment('LOOM73_TEST_DB_HOST'),
            'port' => $this->requiredEnvironment('LOOM73_TEST_DB_PORT'),
            'database' => $this->requiredEnvironment('LOOM73_TEST_DB_NAME'),
            'username' => $this->requiredEnvironment('LOOM73_TEST_DB_USER'),
            'password' => $this->requiredEnvironment(
                'LOOM73_TEST_DB_PASSWORD',
                true
            ),
            'charset' => 'utf8mb4',
            'timezone' => '+00:00',
        ];

        if ($config['database'] !== 'loom73_test'):
            throw new RuntimeException(
                'MySQL tests require the dedicated loom73_test database.'
            );
        endif;

        $this->pdo = Connection::make($config);
    }

    protected function tearDown(): void
    {
        Connection::reset();
        unset($this->pdo);
        Config::clear();
    }

    private function requiredEnvironment(
        string $name,
        bool $allowEmpty = false
    ): string {
        $value = getenv($name);

        if ($value === false || (!$allowEmpty && $value === '')):
            throw new RuntimeException(
                "Missing test environment variable: {$name}"
            );
        endif;

        return $value;
    }
}