<?php

declare(strict_types=1);

namespace Loom73\Tests\Unit\Yarn;

use Loom73\Yarn\AssetValidator;
use PHPUnit\Framework\TestCase;

/**
 * Verifies content-based MIME detection, extension matching and size limits.
 * Each test owns a temporary local file and removes it afterward.
 */
final class AssetValidatorTest extends TestCase
{
    private const string CONTENT = "Loom73 asset validation fixture.\n";

    private string $path;

    private AssetValidator $validator;

    protected function setUp(): void
    {
        $path = tempnam(sys_get_temp_dir(), 'loom73-yarn-');

        if ($path === false):
            self::fail('Unable to create the temporary validation fixture.');
        endif;

        $this->path = $path;

        if (file_put_contents($this->path, self::CONTENT) !== strlen(self::CONTENT)):
            self::fail('Unable to write the temporary validation fixture.');
        endif;

        $this->validator = new AssetValidator([
            'max_upload_size' => strlen(self::CONTENT),
            'allowed_mimes' => [
                'text/plain' => ['txt'],
                'image/png' => ['png'],
            ],
        ]);
    }

    protected function tearDown(): void
    {
        if (isset($this->path) && is_file($this->path)):
            unlink($this->path);
        endif;
    }

    public function testValidFileAtTheSizeLimitReturnsDetectedMetadata(): void
    {
        $result = $this->validator->validateLocalFile($this->path, 'notes.TXT');

        self::assertTrue($result->passes());
        self::assertSame([], $result->errors);
        self::assertSame('notes.TXT', $result->originalName);
        self::assertSame('txt', $result->extension);
        self::assertSame('text/plain', $result->mimeType);
        self::assertSame(strlen(self::CONTENT), $result->sizeBytes);
    }

    public function testImageExtensionDoesNotDisguiseTextContent(): void
    {
        $result = $this->validator->validateLocalFile($this->path, 'photo.png');

        self::assertTrue($result->fails());
        self::assertSame('text/plain', $result->mimeType);
        self::assertContains(
            'File extension .png is not allowed for MIME type text/plain.',
            $result->errors
        );
    }

    public function testMimeOutsideTheAllowlistIsRejected(): void
    {
        $validator = new AssetValidator([
            'allowed_mimes' => ['image/png' => ['png']],
        ]);

        $result = $validator->validateLocalFile($this->path, 'notes.txt');

        self::assertTrue($result->fails());
        self::assertContains(
            'File type is not allowed: text/plain.',
            $result->errors
        );
    }

    public function testFileLargerThanTheSizeLimitIsRejected(): void
    {
        $validator = new AssetValidator([
            'max_upload_size' => strlen(self::CONTENT) - 1,
            'allowed_mimes' => ['text/plain' => ['txt']],
        ]);

        $result = $validator->validateLocalFile($this->path, 'notes.txt');

        self::assertTrue($result->fails());
        self::assertSame(strlen(self::CONTENT), $result->sizeBytes);
        self::assertContains(
            'File exceeds the maximum allowed size.',
            $result->errors
        );
    }


    public function testMissingLocalFileReturnsAValidationFailure(): void
    {
        unlink($this->path);

        $result = $this->validator->validateLocalFile($this->path, 'notes.txt');

        self::assertTrue($result->fails());
        self::assertSame(['Local file not found.'], $result->errors);
        self::assertSame('notes.txt', $result->originalName);
    }

    public function testEmptyLocalFileIsRejected(): void
    {
        self::assertSame(0, file_put_contents($this->path, ''));
        clearstatcache(true, $this->path);

        $result = $this->validator->validateLocalFile($this->path, 'notes.txt');

        self::assertTrue($result->fails());
        self::assertSame(0, $result->sizeBytes);
        self::assertContains('File is empty.', $result->errors);
    }

    public function testPartialUploadReportsTheTransportErrorFirst(): void
    {
        $result = $this->validator->validateUploadedFile([
            'name' => 'notes.txt',
            'tmp_name' => $this->path,
            'error' => UPLOAD_ERR_PARTIAL,
            'size' => 42,
        ]);

        self::assertTrue($result->fails());
        self::assertSame(
            ['Uploaded file was only partially uploaded.'],
            $result->errors
        );
        self::assertSame(42, $result->sizeBytes);
    }

    /**
     * Local files cannot impersonate HTTP uploads; metadata is read from disk.
     */
    public function testLocalFileCannotImpersonateAnHttpUpload(): void
    {
        $result = $this->validator->validateUploadedFile([
            'name' => 'notes.txt',
            'type' => 'image/png',
            'tmp_name' => $this->path,
            'error' => UPLOAD_ERR_OK,
            'size' => 1,
        ]);

        self::assertTrue($result->fails());
        self::assertContains(
            'The file was not uploaded through HTTP POST.',
            $result->errors
        );
        self::assertSame('text/plain', $result->mimeType);
        self::assertSame(strlen(self::CONTENT), $result->sizeBytes);
    }
}