<?php

declare(strict_types=1);

namespace Loom73\Tests\Unit\Ledger;

use Loom73\Beam\QueryResult;
use Loom73\Ledger\Ledger;
use Loom73\Ledger\LedgerEvent;
use Loom73\Woodframe\Config;
use Loom73\Woodframe\OwnerRegistry;
use PHPUnit\Framework\TestCase;

/**
 * Verifies event normalization and persistence input without database access.
 * Configuration and request context are isolated for each test.
 */
final class LedgerTest extends TestCase
{
    private array $server;

    protected function setUp(): void
    {
        Config::clear();
        Config::set('ledger.enabled', true);

        $this->server = $_SERVER;
        unset($_SERVER['REMOTE_ADDR'], $_SERVER['HTTP_USER_AGENT']);
    }

    protected function tearDown(): void
    {
        $_SERVER = $this->server;
        Config::clear();
    }

    public function testDisabledLedgerDoesNotPersistEvents(): void
    {
        Config::set('ledger.enabled', false);

        $event = $this->createMock(LedgerEvent::class);
        $event->expects(self::never())->method('create');

        $ledger = $this->ledger($event);

        self::assertFalse($ledger->record(
            actorId: 7,
            action: 'user.update',
            ownerType: 'user',
            ownerId: '42',
            summary: 'Profile updated'
        ));
    }

    public function testValidEventNormalizesTextAndSerializesMetadata(): void
    {
        $_SERVER['REMOTE_ADDR'] = '192.0.2.10';
        $_SERVER['HTTP_USER_AGENT'] = 'Loom73Test/1.0';

        $metadata = [
            'field' => 'display_name',
            'url' => 'https://example.com/users/42',
            'label' => 'Caffè',
        ];
        $saved = [];

        $event = $this->createMock(LedgerEvent::class);
        $event->expects(self::once())
            ->method('create')
            ->willReturnCallback(
                static function (array $data) use (&$saved): QueryResult {
                    $saved = $data;

                    return QueryResult::success(rows: 1, insertId: 10);
                }
            );

        $ledger = $this->ledger($event);

        self::assertTrue($ledger->record(
            actorId: 7,
            action: ' user.update ',
            ownerType: ' user ',
            ownerId: ' 42 ',
            summary: ' Profile updated ',
            metadata: $metadata
        ));
        self::assertSame(
            $metadata,
            json_decode($saved['metadata'], true, 512, JSON_THROW_ON_ERROR)
        );

        unset($saved['metadata']);

        self::assertSame([
            'actor_user' => 7,
            'action' => 'user.update',
            'owner_type' => 'user',
            'owner_id' => '42',
            'summary' => 'Profile updated',
            'ip_address' => '192.0.2.10',
            'user_agent' => 'Loom73Test/1.0',
        ], $saved);
    }

    public function testAnonymousEventStoresNullActorAndEmptyMetadata(): void
    {
        $event = $this->createMock(LedgerEvent::class);
        $event->expects(self::once())
            ->method('create')
            ->with([
                'actor_user' => null,
                'action' => 'auth.recover',
                'owner_type' => 'user',
                'owner_id' => '42',
                'summary' => 'Recovery requested',
                'metadata' => null,
                'ip_address' => null,
                'user_agent' => null,
            ])
            ->willReturn(QueryResult::success(rows: 1, insertId: 10));

        self::assertTrue($this->ledger($event)->record(
            actorId: null,
            action: 'auth.recover',
            ownerType: 'user',
            ownerId: '42',
            summary: 'Recovery requested'
        ));
    }

    private function ledger(LedgerEvent $event): Ledger
    {
        return new class($event) extends Ledger {
            public function __construct(LedgerEvent $event)
            {
                $this->Event = $event;
                $this->Owners = new OwnerRegistry(['user' => []]);
            }
        };
    }
}