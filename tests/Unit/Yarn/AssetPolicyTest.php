<?php

declare(strict_types=1);

namespace Loom73\Tests\Unit\Yarn;

use InvalidArgumentException;
use Loom73\Woodframe\OwnerRegistry;
use Loom73\Yarn\Asset;
use Loom73\Yarn\AssetPolicy;
use Loom73\Yarn\AssetType;
use PHPUnit\Framework\TestCase;

/**
 * Verifies slot defaults, explicit overrides and owner boundaries.
 * The owner registry is real; asset-type lookup uses controlled database-free results.
 */
final class AssetPolicyTest extends TestCase
{
    private OwnerRegistry $owners;

    protected function setUp(): void
    {
        $this->owners = new OwnerRegistry([
            'user' => [
                'assets' => [
                    'avatar' => [
                        'multiple' => false,
                        'replace_existing' => true,
                        'allowed_asset_types' => ['image_avatar', 'image_profile'],
                        'default_asset_type' => 'image_avatar',
                        'default_visibility' => Asset::VISIBILITY_RESTRICTED,
                        'allowed_visibility' => [
                            Asset::VISIBILITY_PRIVATE,
                            Asset::VISIBILITY_RESTRICTED,
                        ],
                    ],
                ],
            ],
        ]);
    }

    public function testOmittedOptionsUseTheSlotDefaults(): void
    {
        $types = $this->createMock(AssetType::class);
        $types->expects(self::once())
            ->method('idFromSlug')
            ->with('image_avatar')
            ->willReturn(7);

        $policy = new AssetPolicy($this->owners, $types);

        self::assertSame([
            'owner_type' => 'user',
            'owner_slot' => 'avatar',
            'asset_type_slug' => 'image_avatar',
            'asset_type_id' => 7,
            'visibility' => Asset::VISIBILITY_RESTRICTED,
            'multiple' => false,
            'replace_existing' => true,
        ], $policy->resolve('user', 'avatar'));
    }

    /**
     * Explicit false must override a slot that normally replaces existing assets.
     */
    public function testExplicitOptionsOverrideTheSlotDefaults(): void
    {
        $types = $this->createMock(AssetType::class);
        $types->expects(self::once())
            ->method('idFromSlug')
            ->with('image_profile')
            ->willReturn(9);

        $policy = new AssetPolicy($this->owners, $types);
        $resolved = $policy->resolve(
            ownerType: 'user',
            ownerSlot: 'avatar',
            assetType: 'image_profile',
            visibility: Asset::VISIBILITY_PRIVATE,
            replaceExisting: false
        );

        self::assertSame('image_profile', $resolved['asset_type_slug']);
        self::assertSame(9, $resolved['asset_type_id']);
        self::assertSame(Asset::VISIBILITY_PRIVATE, $resolved['visibility']);
        self::assertFalse($resolved['replace_existing']);
    }

    public function testUnknownOwnerIsRejectedBeforeAssetTypeLookup(): void
    {
        $types = $this->createMock(AssetType::class);
        $types->expects(self::never())->method('idFromSlug');

        $policy = new AssetPolicy($this->owners, $types);

        $this->expectException(InvalidArgumentException::class);
        $this->expectExceptionMessage('Unknown owner type: missing');

        $policy->resolve('missing', 'avatar');
    }

    public function testUnknownSlotIsRejectedBeforeAssetTypeLookup(): void
    {
        $types = $this->createMock(AssetType::class);
        $types->expects(self::never())->method('idFromSlug');

        $policy = new AssetPolicy($this->owners, $types);

        $this->expectException(InvalidArgumentException::class);
        $this->expectExceptionMessage(
            "Unknown asset slot 'missing' for owner 'user'."
        );

        $policy->resolve('user', 'missing');
    }

    public function testUnknownAssetTypeIsRejected(): void
    {
        $types = $this->createMock(AssetType::class);
        $types->expects(self::once())
            ->method('idFromSlug')
            ->with('missing')
            ->willReturn(null);

        $policy = new AssetPolicy($this->owners, $types);

        $this->expectException(InvalidArgumentException::class);
        $this->expectExceptionMessage('Unknown asset type: missing');

        $policy->resolve('user', 'avatar', assetType: 'missing');
    }

    public function testRegisteredTypeMustAlsoBeAllowedByTheSlot(): void
    {
        $types = $this->createMock(AssetType::class);
        $types->expects(self::once())
            ->method('idFromSlug')
            ->with('document_invoice')
            ->willReturn(11);

        $policy = new AssetPolicy($this->owners, $types);

        $this->expectException(InvalidArgumentException::class);
        $this->expectExceptionMessage(
            "Asset type 'document_invoice' is not allowed for slot 'avatar' on owner 'user'."
        );

        $policy->resolve('user', 'avatar', assetType: 'document_invoice');
    }

    public function testUnsupportedVisibilityIsRejected(): void
    {
        $types = $this->createMock(AssetType::class);
        $types->expects(self::once())
            ->method('idFromSlug')
            ->with('image_avatar')
            ->willReturn(7);

        $policy = new AssetPolicy($this->owners, $types);

        $this->expectException(InvalidArgumentException::class);
        $this->expectExceptionMessage('Unsupported asset visibility: internal');

        $policy->resolve('user', 'avatar', visibility: 'internal');
    }

    public function testSupportedVisibilityMustAlsoBeAllowedByTheSlot(): void
    {
        $types = $this->createMock(AssetType::class);
        $types->expects(self::once())
            ->method('idFromSlug')
            ->with('image_avatar')
            ->willReturn(7);

        $policy = new AssetPolicy($this->owners, $types);

        $this->expectException(InvalidArgumentException::class);
        $this->expectExceptionMessage(
            "Visibility 'public' is not allowed for slot 'avatar' on owner 'user'."
        );

        $policy->resolve('user', 'avatar', visibility: Asset::VISIBILITY_PUBLIC);
    }
}