<?php

declare(strict_types=1);

namespace Loom73\Tests\Integration\Beam;

use Loom73\Beam\Model;
use Loom73\Tests\Support\MySqlTestCase;
use PDOException;

require_once ROOT_DIR . '/tests/Support/MySqlTestCase.php';

/**
 * Exercises real CRUD statements, bound values and constraint errors on MySQL.
 * Each test owns a session-local temporary table and an injected model connection.
 */
final class MySqlModelTest extends MySqlTestCase
{
    private Model $model;

    protected function setUp(): void
    {
        parent::setUp();

        $this->pdo->exec(
            'CREATE TEMPORARY TABLE loom73_crud_records (
                id INT UNSIGNED NOT NULL AUTO_INCREMENT,
                slug VARCHAR(80) NOT NULL,
                title VARCHAR(255) NOT NULL,
                quantity INT NOT NULL DEFAULT 0,
                active TINYINT NOT NULL DEFAULT 1,
                note TEXT DEFAULT NULL,
                PRIMARY KEY (id),
                UNIQUE KEY slug_unique (slug)
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4'
        );

        $this->model = new class($this->pdo) extends Model {
            protected string $table = 'loom73_crud_records';
            protected string $pkey = 'id';
        };
    }

    protected function tearDown(): void
    {
        unset($this->model);
        parent::tearDown();
    }

    /**
     * A record survives a complete CRUD cycle with Unicode, integers, booleans and NULL.
     */
    public function testCreateReadUpdateAndDeletePreserveValues(): void
    {
        $created = $this->model->create([
            'slug' => 'first',
            'title' => 'Caffè 🎉',
            'quantity' => 7,
            'active' => true,
            'note' => null,
        ]);

        self::assertTrue($created->passes());
        self::assertSame(1, $created->rows);
        self::assertIsInt($created->insertId);
        self::assertGreaterThan(0, $created->insertId);

        $id = $created->insertId;
        $found = $this->model->getById($id);

        self::assertTrue($found->passes());
        self::assertSame(1, $found->count());

        $row = $found->first();

        self::assertSame($id, $row->id);
        self::assertSame('Caffè 🎉', $row->title);
        self::assertSame(7, $row->quantity);
        self::assertSame(1, $row->active);
        self::assertNull($row->note);

        $updated = $this->model->updateById([
            'title' => 'Changed',
            'quantity' => 8,
            'active' => false,
            'note' => 'Available',
        ], $id);

        self::assertTrue($updated->passes());
        self::assertSame(1, $updated->rows);

        $row = $this->model->getById($id)->first();

        self::assertSame('Changed', $row->title);
        self::assertSame(8, $row->quantity);
        self::assertSame(0, $row->active);
        self::assertSame('Available', $row->note);

        $deleted = $this->model->deleteById($id);

        self::assertTrue($deleted->passes());
        self::assertSame(1, $deleted->rows);

        $missing = $this->model->getById($id);

        self::assertTrue($missing->passes());
        self::assertTrue($missing->isEmpty());
        self::assertNull($missing->first());
    }

    /**
     * SET and WHERE may bind different values for the same column.
     */
    public function testStructuredUpdateChangesOnlyMatchingRows(): void
    {
        $this->pdo->exec(
            "INSERT INTO loom73_crud_records (slug, title, quantity)
             VALUES ('first', 'First', 1),
                    ('second', 'Second', 1),
                    ('third', 'Third', 2)"
        );

        $updated = $this->model->updateWhere(
            ['quantity' => 9],
            ['quantity' => 1]
        );

        self::assertTrue($updated->passes());
        self::assertSame(2, $updated->rows);

        $records = $this->model->all();

        self::assertTrue($records->passes());
        self::assertSame([9, 9, 2], $records->pluck('quantity'));
    }

    /**
     * A duplicate key is reported through QueryResult without damaging existing data.
     */
    public function testDuplicateKeyReturnsFailureAndConnectionRemainsUsable(): void
    {
        $this->pdo->exec(
            "INSERT INTO loom73_crud_records (slug, title)
             VALUES ('unique', 'Original')"
        );

        $duplicate = $this->model->create([
            'slug' => 'unique',
            'title' => 'Duplicate',
        ]);

        self::assertTrue($duplicate->fails());
        self::assertInstanceOf(PDOException::class, $duplicate->exception());
        self::assertSame(1062, $duplicate->databaseErrorCode());

        $records = $this->model->all();

        self::assertTrue($records->passes());
        self::assertSame(1, $records->count());
        self::assertSame('Original', $records->first()->title);

        $created = $this->model->create([
            'slug' => 'another',
            'title' => 'After failure',
        ]);

        self::assertTrue($created->passes());
        self::assertGreaterThan(0, $created->insertId);
    }
}