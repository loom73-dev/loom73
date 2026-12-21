<?php

declare(strict_types=1);

namespace Loom73\Tests\Unit\Yarn;

use Loom73\Beam\QueryResult;
use Loom73\Yarn\Asset;
use Loom73\Yarn\AssetPolicy;
use Loom73\Yarn\AssetStorage;
use Loom73\Yarn\AssetUploader;
use Loom73\Yarn\AssetUploadResult;
use Loom73\Yarn\AssetValidationResult;
use Loom73\Yarn\AssetValidator;
use PHPUnit\Framework\TestCase;
use RuntimeException;

/**
 * Verifies replacement ordering and cleanup after registration failure.
 * Dependencies are mocked; a temporary file represents the newly stored asset.
 */
final class AssetUploaderTest extends TestCase
{
    private string $storedPath;

    protected function setUp(): void
    {
        $path = tempnam(sys_get_temp_dir(), 'loom73-stored-');

        if ($path === false):
            self::fail('Unable to create the stored-file fixture.');
        endif;

        $this->storedPath = $path;
    }

    protected function tearDown(): void
    {
        if (isset($this->storedPath) && is_file($this->storedPath)):
            unlink($this->storedPath);
        endif;
    }

    public function testReplacementRegistersFirstAndExcludesTheNewAsset(): void
    {
        $events = [];
        $registered = QueryResult::success(rows: 1, insertId: 123);

        $assets = $this->createMock(Asset::class);
        $assets->expects(self::once())
            ->method('register')
            ->willReturnCallback(
                static function () use (&$events, $registered): QueryResult {
                    $events[] = 'register';

                    return $registered;
                }
            );
        $assets->expects(self::once())
            ->method('deactivateForOwnerSlotExcept')
            ->with('user', '42', 'avatar', 123)
            ->willReturnCallback(
                static function () use (&$events): QueryResult {
                    $events[] = 'deactivate';

                    return QueryResult::success(rows: 1);
                }
            );

        $result = $this->upload($assets, true);

        self::assertSame(['register', 'deactivate'], $events);
        self::assertTrue($result->passes());
        self::assertSame($registered, $result->asset);
        self::assertSame(123, $result->insertId());
        self::assertFileExists($this->storedPath);
    }

    public function testReplacementDisabledKeepsPreviousAssetsActive(): void
    {
        $registered = QueryResult::success(rows: 1, insertId: 123);

        $assets = $this->createMock(Asset::class);
        $assets->expects(self::once())
            ->method('register')
            ->willReturn($registered);
        $assets->expects(self::never())
            ->method('deactivateForOwnerSlotExcept');

        $result = $this->upload($assets, false);

        self::assertTrue($result->passes());
        self::assertSame($registered, $result->asset);
        self::assertFileExists($this->storedPath);
    }

    public function testRegistrationFailurePreservesPreviousAssetsAndRemovesTheNewFile(): void
    {
        $error = new RuntimeException('Registration failed.');
        $failure = QueryResult::failure($error);

        $assets = $this->createMock(Asset::class);
        $assets->expects(self::once())
            ->method('register')
            ->willReturn($failure);
        $assets->expects(self::never())
            ->method('deactivateForOwnerSlotExcept');

        $result = $this->upload($assets, true);

        self::assertTrue($result->fails());
        self::assertSame($failure, $result->asset);
        self::assertSame($error, $result->error);
        self::assertFileDoesNotExist($this->storedPath);
    }

    /**
     * Runs the real uploader with controlled policy, validation and storage results.
     */
    private function upload(
        Asset $assets,
        bool $replaceExisting
    ): AssetUploadResult {
        $file = [
            'name' => 'avatar.png',
            'tmp_name' => 'incoming-upload',
            'error' => UPLOAD_ERR_OK,
        ];
        $validation = new AssetValidationResult(
            valid: true,
            originalName: 'avatar.png',
            extension: 'png',
            mimeType: 'image/png'
        );
        $stored = [
            'absolute_path' => $this->storedPath,
            'relative_path' => 'uploads/new-avatar.png',
            'stored_name' => 'new-avatar.png',
        ];

        $validator = $this->createMock(AssetValidator::class);
        $validator->expects(self::once())
            ->method('validateUploadedFile')
            ->with($file)
            ->willReturn($validation);

        $storage = $this->createMock(AssetStorage::class);
        $storage->expects(self::once())
            ->method('storeUploadedFile')
            ->with('incoming-upload', 'png', 'avatar.png')
            ->willReturn($stored);

        $policy = $this->createMock(AssetPolicy::class);
        $policy->expects(self::once())
            ->method('resolve')
            ->with('user', 'avatar', null, null, $replaceExisting)
            ->willReturn([
                'owner_type' => 'user',
                'owner_slot' => 'avatar',
                'asset_type_slug' => 'image_avatar',
                'asset_type_id' => 7,
                'visibility' => Asset::VISIBILITY_RESTRICTED,
                'multiple' => false,
                'replace_existing' => $replaceExisting,
            ]);

        $uploader = new AssetUploader(
            config: [],
            Validator: $validator,
            Storage: $storage,
            Asset: $assets,
            Policy: $policy
        );

        return $uploader->upload(
            file: $file,
            ownerType: 'user',
            ownerId: '42',
            ownerSlot: 'avatar',
            uploadedBy: 42,
            replaceExisting: $replaceExisting
        );
    }
}