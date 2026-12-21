<?php

declare(strict_types=1);

namespace Loom73\Tests\Support;

use PHPUnit\Framework\TestCase;
use Throwable;

/**
 * Runs HTTP fixtures on a disposable PHP server bound to the loopback interface.
 * Subclasses provide the router, optional flat files and environment overrides.
 */
abstract class HttpTestCase extends TestCase
{
    protected string $directory;

    private string $baseUrl;
    private mixed $process = null;

    abstract protected function router(): string;

    protected function fixtureFiles(): array
    {
        return [];
    }

    protected function serverEnvironment(): array
    {
        return [];
    }

    protected function setUp(): void
    {
        $this->directory = sys_get_temp_dir()
            . DIRECTORY_SEPARATOR . 'loom73-http-' . bin2hex(random_bytes(8));

        try {
            if (!mkdir($this->directory, 0700)):
                self::fail('Unable to create the HTTP fixture directory.');
            endif;

            foreach ($this->fixtureFiles() as $name => $contents):
                if (
                    file_put_contents($this->directory . '/' . $name, $contents)
                    !== strlen($contents)
                ):
                    self::fail('Unable to write the HTTP fixture: ' . $name);
                endif;
            endforeach;

            $socket = stream_socket_server('tcp://127.0.0.1:0', $code, $error);

            if ($socket === false):
                self::fail("Unable to reserve a local port: {$error}");
            endif;

            $address = stream_socket_get_name($socket, false);
            fclose($socket);
            $this->baseUrl = 'http://' . $address;

            $environment = array_replace(getenv(), $this->serverEnvironment());
            $log = $this->directory . '/server.log';

            $this->process = proc_open(
                [PHP_BINARY, '-n', '-S', $address, $this->router()],
                [
                    0 => ['pipe', 'r'],
                    1 => ['file', $log, 'a'],
                    2 => ['file', $log, 'a'],
                ],
                $pipes,
                ROOT_DIR,
                $environment
            );

            if (!is_resource($this->process)):
                self::fail('Unable to start the HTTP fixture server.');
            endif;

            fclose($pipes[0]);

            for ($attempt = 0; $attempt < 50; $attempt++):
                $client = @stream_socket_client(
                    'tcp://' . $address,
                    $code,
                    $error,
                    0.1
                );

                if (is_resource($client)):
                    fclose($client);
                    return;
                endif;

                if (!proc_get_status($this->process)['running']):
                    break;
                endif;

                usleep(100_000);
            endfor;

            self::fail('HTTP server did not start: ' . file_get_contents($log));
        } catch (Throwable $error) {
            $this->cleanup();
            throw $error;
        }
    }

    protected function tearDown(): void
    {
        $this->cleanup();
    }

    protected function request(string $path, string $method = 'GET'): array
    {
        $context = stream_context_create([
            'http' => [
                'method' => $method,
                'ignore_errors' => true,
                'follow_location' => 0,
                'timeout' => 5,
            ],
        ]);
        $stream = fopen($this->baseUrl . $path, 'rb', false, $context);

        if ($stream === false):
            self::fail('Unable to request the HTTP fixture.');
        endif;

        $metadata = stream_get_meta_data($stream);
        $body = stream_get_contents($stream);
        fclose($stream);

        $lines = $metadata['wrapper_data'];
        preg_match('/^HTTP\/\S+\s+(\d{3})/', $lines[0], $matches);
        $headers = [];

        foreach (array_slice($lines, 1) as $line):
            if (str_contains($line, ':')):
                [$name, $value] = explode(':', $line, 2);
                $headers[strtolower($name)] = trim($value);
            endif;
        endforeach;

        return [
            'status' => (int) ($matches[1] ?? 0),
            'headers' => $headers,
            'body' => $body,
        ];
    }

    private function cleanup(): void
    {
        if (is_resource($this->process)):
            proc_terminate($this->process);
            proc_close($this->process);
            $this->process = null;
        endif;

        if (isset($this->directory) && is_dir($this->directory)):
            foreach (glob($this->directory . '/*') ?: [] as $path):
                if (is_file($path)):
                    unlink($path);
                endif;
            endforeach;

            rmdir($this->directory);
        endif;
    }
}