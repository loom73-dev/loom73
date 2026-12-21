<?php

declare(strict_types=1);

namespace Loom73\Tests\Unit\Shuttle;

use Loom73\Shuttle\CommandRegistry;
use PHPUnit\Framework\TestCase;

/**
 * Verifies command discovery and naming without executing command files.
 */
final class CommandRegistryTest extends TestCase
{
    private const array FILES = [
        'loom73.info.php',
        'asset_type.new.php',
        'README.txt',
        'ignored.php.bak',
        'bad-name.php',
    ];

    private string $directory;
    private CommandRegistry $registry;

    protected function setUp(): void
    {
        $this->directory = sys_get_temp_dir()
            . DIRECTORY_SEPARATOR . 'loom73-commands-' . bin2hex(random_bytes(8));

        if (!mkdir($this->directory, 0700)):
            self::fail('Unable to create the command fixture directory.');
        endif;

        foreach (self::FILES as $name):
            $written = file_put_contents(
                $this->directory . DIRECTORY_SEPARATOR . $name,
                '<?php throw new RuntimeException("Discovery must not execute commands.");'
            );

            if ($written === false):
                self::fail('Unable to write the command fixture: ' . $name);
            endif;
        endforeach;

        mkdir($this->directory . DIRECTORY_SEPARATOR . 'directory.php');
        $this->registry = new CommandRegistry($this->directory);
    }

    protected function tearDown(): void
    {
        foreach (self::FILES as $name):
            $path = $this->directory . DIRECTORY_SEPARATOR . $name;

            if (is_file($path)):
                unlink($path);
            endif;
        endforeach;

        rmdir($this->directory . DIRECTORY_SEPARATOR . 'directory.php');
        rmdir($this->directory);
    }

    public function testDottedCommandResolvesItsFileAndClass(): void
    {
        self::assertSame([
            'file' => $this->directory . DIRECTORY_SEPARATOR . 'loom73.info.php',
            'class' => 'Loom73\\Shuttle\\Loom73Info',
        ], $this->registry->resolve('loom73.info'));
    }

    public function testUnderscoresArePreservedInClassNames(): void
    {
        self::assertSame([
            'file' => $this->directory . DIRECTORY_SEPARATOR . 'asset_type.new.php',
            'class' => 'Loom73\\Shuttle\\Asset_typeNew',
        ], $this->registry->resolve('asset_type.new'));
    }

    public function testDiscoveryIgnoresUnrelatedFilesAndDirectories(): void
    {
        self::assertSame(
            ['asset_type.new', 'loom73.info'],
            array_keys($this->registry->all())
        );
    }

    public function testUnknownAndPathLikeCommandsDoNotResolve(): void
    {
        self::assertNull($this->registry->resolve('missing.command'));
        self::assertNull($this->registry->resolve('../loom73.info'));
        self::assertNull($this->registry->resolve('loom73.info.php'));
    }
}