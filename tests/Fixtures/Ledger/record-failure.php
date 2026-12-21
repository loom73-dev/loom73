<?php

declare(strict_types=1);

use Loom73\Beam\QueryResult;
use Loom73\Ledger\Ledger;
use Loom73\Ledger\LedgerEvent;
use Loom73\Woodframe\Config;
use Loom73\Woodframe\OwnerRegistry;

// Source files belong to the project; runtime files belong to the temporary root.
$sourceRoot = dirname(__DIR__, 3);
define('ROOT_DIR', $argv[2]);

spl_autoload_register(static function (string $class) use ($sourceRoot): void {
    $prefix = 'Loom73\\';

    if (!str_starts_with($class, $prefix)):
        return;
    endif;

    $path = $sourceRoot . '/lib/'
        . str_replace('\\', '/', substr($class, strlen($prefix))) . '.php';

    if (is_file($path)):
        require_once $path;
    endif;
});

$scenario = $argv[1];
Config::set('ledger.enabled', true);

$event = new class($scenario) extends LedgerEvent {
    public int $createCalls = 0;

    public function __construct(private string $scenario) {}

    public function create(array $data): QueryResult
    {
        $this->createCalls++;

        if ($this->scenario === 'persistence-failure'):
            return QueryResult::failure(
                new RuntimeException('Persistence failed.')
            );
        endif;

        if ($this->scenario === 'unexpected-exception'):
            throw new RuntimeException('Unexpected persistence error.');
        endif;

        return QueryResult::success(rows: 1, insertId: 10);
    }
};

$ledger = new class($event) extends Ledger {
    public function __construct(LedgerEvent $event)
    {
        $this->Event = $event;
        $this->Owners = new OwnerRegistry(['user' => []]);
    }
};

$input = [
    'actorId' => 7,
    'action' => 'user.update',
    'ownerType' => 'user',
    'ownerId' => '42',
    'summary' => 'Profile updated',
    'metadata' => [],
];

switch ($scenario):
    case 'invalid-action':
        $input['action'] = 'update';
        break;

    case 'unknown-owner':
        $input['ownerType'] = 'missing';
        break;

    case 'invalid-json':
        $input['metadata'] = ['invalid' => "\xB1\x31"];
        break;

    case 'persistence-failure':
    case 'unexpected-exception':
        break;

    default:
        throw new InvalidArgumentException('Unknown Ledger fixture scenario.');
endswitch;

$recorded = $ledger->record(...$input);

echo json_encode([
    'recorded' => $recorded,
    'create_calls' => $event->createCalls,
], JSON_THROW_ON_ERROR);