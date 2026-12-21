<?php

namespace Loom73\Ledger;

use Loom73\Beam\Model;
use Loom73\Beam\QueryResult;
use Loom73\Woodframe\Config;
use InvalidArgumentException;

class LedgerEvent extends Model
{
    protected string $table = 'ledger_events';
    protected string $pkey = "idledger_event";
    protected bool $dates = false;

    public function deleteByRetentionPolicy(): QueryResult
    {
        $configured = Config::get('ledger.retention', 0);
        $retention = (is_int($configured) || is_string($configured))
            ? filter_var(
                $configured,
                FILTER_VALIDATE_INT,
                ['options' => ['min_range' => 0]]
            )
            : false;

        if ($retention === false):
            throw new InvalidArgumentException(
                'Ledger retention must be a non-negative integer number of days.'
            );
        endif;

        if ($retention === 0):
            return QueryResult::success();
        endif;

        $sql = 'DELETE FROM ' . $this->table
            . ' WHERE created_at < DATE_SUB( NOW(), INTERVAL '
            . $retention . ' DAY)';

        return $this->query($sql);
    }

    public function purge(): QueryResult
    {
        $sql = 'DELETE FROM ' .  $this->table;
        return $this->query($sql);
    }

}