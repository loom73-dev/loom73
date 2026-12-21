<?php

namespace Loom73\Shuttle;

use DirectoryIterator;

/**
 * Discovers command files without loading or executing their code.
 */
class CommandRegistry
{
    /** @var array<string, array{file: string, class: string}> */
    private array $commands = [];

    public function __construct(string $directory)
    {
        foreach (new DirectoryIterator($directory) as $file):
            if (!$file->isFile() || $file->getExtension() !== 'php'):
                continue;
            endif;

            $name = $file->getBasename('.php');

            if (!preg_match(
                '/\A[A-Za-z_][A-Za-z0-9_]*(?:\.[A-Za-z_][A-Za-z0-9_]*)*\z/',
                $name
            )):
                continue;
            endif;

            $class = str_replace(
                ' ',
                '',
                ucwords(str_replace('.', ' ', $name))
            );

            $this->commands[$name] = [
                'file' => $file->getPathname(),
                'class' => 'Loom73\\Shuttle\\' . $class,
            ];
        endforeach;

        ksort($this->commands);
    }

    /** @return array<string, array{file: string, class: string}> */
    public function all(): array
    {
        return $this->commands;
    }

    /** @return array{file: string, class: string}|null */
    public function resolve(string $command): ?array
    {
        return $this->commands[$command] ?? null;
    }
}