<?php

declare(strict_types=1);

namespace Loom73\Tests\Integration\Shuttle;

use Dotenv\Dotenv;
use Loom73\Tests\Support\MySqlTestCase;
use Loom73\Upgrade\SchemaInspector;
use PDO;

require_once ROOT_DIR . '/tests/Support/MySqlTestCase.php';

/**
 * Installs the committed blueprint in a disposable instance and an empty test DB.
 * CI prepares the instance; the test never reads the application's local .env.
 */
final class InstallationSmokeTest extends MySqlTestCase
{
    private string $instance;
    private array $environment;

    public function testFreshInstallationCreatesSchemaSeedsStorageAndHealthyStatus(): void
    {
        $temporaryRoot = realpath(getenv('RUNNER_TEMP') ?: sys_get_temp_dir());
        $instance = realpath(getenv('LOOM73_TEST_INSTANCE') ?: '');

        if (
            $instance === false
            || $temporaryRoot === false
            || dirname($instance) !== $temporaryRoot
            || !str_starts_with(basename($instance), 'loom73-install-')
        ):
            self::fail('A disposable loom73-install-* instance is required.');
        endif;

        $this->instance = $instance;

        self::assertSame(
            [],
            $this->pdo->query('SHOW TABLES')->fetchAll(PDO::FETCH_COLUMN),
            'Installation smoke requires an empty loom73_test database.'
        );
        self::assertDirectoryDoesNotExist($instance . '/storage');

        $this->prepareEnvironment();

        $installed = $this->command('loom73.install', "y\n");

        self::assertSame(0, $installed['exit'], $installed['output']);
        self::assertDoesNotMatchRegularExpression(
            '/(?:PHP )?(?:Warning|Notice|Deprecated|Fatal error):/',
            $installed['output']
        );

        $tables = $this->pdo->query('SHOW TABLES')->fetchAll(PDO::FETCH_COLUMN);
        sort($tables);

        self::assertSame([
            'asset_types',
            'assets',
            'auth_role',
            'auth_session',
            'auth_user',
            'core_updates',
            'ledger_events',
        ], $tables);

        $schema = SchemaInspector::inspectBaseline62($this->pdo);
        self::assertSame([], $schema['errors'], implode("\n", $schema['errors']));

        self::assertSame(
            [1 => 'admin', 2 => 'editor', 3 => 'user'],
            $this->pdo->query(
                'SELECT idauth_role, role FROM auth_role ORDER BY idauth_role'
            )->fetchAll(PDO::FETCH_KEY_PAIR)
        );
        self::assertSame(
            [['slug' => 'image_avatar', 'is_active' => 1]],
            $this->pdo->query(
                'SELECT slug, is_active FROM asset_types ORDER BY idasset_type'
            )->fetchAll(PDO::FETCH_ASSOC)
        );

        $package = json_decode(
            file_get_contents($instance . '/package.json'),
            true,
            flags: JSON_THROW_ON_ERROR
        );

        self::assertIsString($package['version']);
        self::assertSame(
            [[
                'update_id' => 'baseline',
                'kind' => 'baseline',
                'loom73_version' => $package['version'],
                'checksum_sha256' => null,
            ]],
            $this->pdo->query(
                'SELECT update_id, kind, loom73_version, checksum_sha256
                 FROM core_updates'
            )->fetchAll(PDO::FETCH_ASSOC)
        );

        self::assertSame(
            1,
            (int) $this->pdo->query(
                'SELECT COUNT(*) FROM core_updates
                 WHERE applied_at_utc BETWEEN
                     UTC_TIMESTAMP() - INTERVAL 1 MINUTE AND UTC_TIMESTAMP()'
            )->fetchColumn()
        );

        foreach (['storage', 'storage/uploads', 'storage/logs', 'storage/cache'] as $path):
            self::assertDirectoryExists($instance . '/' . $path);
            self::assertIsWritable($instance . '/' . $path);
        endforeach;

        $health = $this->command('loom73.info');

        self::assertSame(0, $health['exit'], $health['output']);
        self::assertMatchesRegularExpression(
            '/^\s*Status\s+HEALTHY\s*$/m',
            $health['output']
        );
        self::assertDoesNotMatchRegularExpression(
            '/(?:PHP )?(?:Warning|Notice|Deprecated|Fatal error):/',
            $health['output']
        );
    }

    /**
     * Supplies synthetic values through the child process environment.
     * The copied example is only the .env template; no real secrets are copied.
     */
    private function prepareEnvironment(): void
    {
        $example = $this->instance . '/config/example.env';
        $actual = $this->instance . '/config/.env';

        if (file_exists($actual)):
            self::fail('The disposable instance must not contain an existing .env.');
        endif;

        if (!copy($example, $actual)):
            self::fail('Unable to prepare the disposable .env.');
        endif;

        $values = Dotenv::parse(file_get_contents($example));

        foreach ($values as $key => $value):
            if ($value === ''):
                $values[$key] = 'test-value';
            endif;
        endforeach;

        $this->environment = array_replace(getenv(), $values, [
            'APPURL' => 'https://example.com',
            'SYSTEM_STATUS' => 'production',
            'DEBUG' => '0',
            'DBTYPE' => 'mysql',
            'DBHOST' => getenv('LOOM73_TEST_DB_HOST'),
            'DBPORT' => getenv('LOOM73_TEST_DB_PORT'),
            'DBNAME' => 'loom73_test',
            'DBUSER' => getenv('LOOM73_TEST_DB_USER'),
            'DBPASS' => getenv('LOOM73_TEST_DB_PASSWORD'),
            'DB_CONNECTION' => 'mysql',
            'DB_CHARSET' => 'utf8mb4',
            'DB_TIMEZONE' => '+00:00',
            'YARN_STORAGE_PATH' => $this->instance . '/storage',
        ]);
    }

    /**
     * Runs the real Shuttle entry point with a bounded lifetime and captured output.
     *
     * @return array{exit: int, output: string}
     */
    private function command(string $name, string $input = ''): array
    {
        $log = $this->instance . '/' . $name . '.log';
        if (file_put_contents($log, '') === false):
            self::fail('Unable to prepare the Shuttle log.');
        endif;

        $process = proc_open(
            [PHP_BINARY, $this->instance . '/shuttle', $name],
            [
                0 => ['pipe', 'r'],
                1 => ['file', $log, 'a'],
                2 => ['file', $log, 'a'],
            ],
            $pipes,
            $this->instance,
            $this->environment
        );

        if (!is_resource($process)):
            self::fail('Unable to start Shuttle.');
        endif;

        try {
            fwrite($pipes[0], $input);
            fclose($pipes[0]);
            $deadline = microtime(true) + 30;

            do {
                $status = proc_get_status($process);

                if (!$status['running']):
                    break;
                endif;

                if (microtime(true) >= $deadline):
                    self::fail("Shuttle timed out: {$name}\n" . file_get_contents($log));
                endif;

                usleep(100_000);
            } while (true);

            $output = file_get_contents($log);

            return [
                'exit' => $status['exitcode'],
                'output' => preg_replace('/\x1B\[[0-9;]*m/', '', $output),
            ];
        } finally {
            if (is_resource($pipes[0])):
                fclose($pipes[0]);
            endif;

            if (proc_get_status($process)['running']):
                proc_terminate($process);
            endif;

            proc_close($process);
        }
    }
}
