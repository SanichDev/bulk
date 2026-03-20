<?php

declare(strict_types=1);

namespace PDOBulk\Db\Tests;

use PDOBulk\Db\PSLIns;
use PDOBulk\Db\PSLInsNth;
use PDOBulk\Db\PSLInsUpd;
use PDOBulk\Db\PSLDel;
use PDOBulk\Db\MSLIns;
use PDOBulk\Db\MSLInsNth;
use PDOBulk\Db\MSLInsUpd;
use PDOBulk\Db\MSLDel;
use PHPUnit\Framework\TestCase;

class QueryGenerationTest extends TestCase
{
    private \PDO $pdo;

    protected function setUp(): void
    {
	$this->pdo = $this->createMock(\PDO::class);
	$stmt = $this->createMock(\PDOStatement::class);
	$this->pdo->method('prepare')->willReturn($stmt);
    }

    private function getQuery(object $instance, int $numRecords): string
    {
	$ref = new \ReflectionMethod($instance, 'getQuery');
	$ref->setAccessible(true);
	return $ref->invoke($instance, $numRecords);
    }

    // --- PostgreSQL INSERT ---

    public function testPSLInsQuery(): void
    {
	$ins = new PSLIns($this->pdo, 2, 'users', ['id', 'name']);
	$query = $this->getQuery($ins, 1);
	$this->assertSame('INSERT INTO "users" ("id", "name") VALUES (?, ?)', $query);
    }

    public function testPSLInsQueryBatch(): void
    {
	$ins = new PSLIns($this->pdo, 3, 'users', ['id', 'name']);
	$query = $this->getQuery($ins, 3);
	$this->assertSame('INSERT INTO "users" ("id", "name") VALUES (?, ?), (?, ?), (?, ?)', $query);
    }

    public function testPSLInsReturning(): void
    {
	$ins = new PSLIns($this->pdo, 2, 'users', ['id', 'name'], [], [], ['id']);
	$query = $this->getQuery($ins, 1);
	$this->assertSame('INSERT INTO "users" ("id", "name") VALUES (?, ?) RETURNING "id"', $query);
    }

    // --- PostgreSQL INSERT ON CONFLICT DO NOTHING ---

    public function testPSLInsNthQuery(): void
    {
	$ins = new PSLInsNth($this->pdo, 2, 'users', ['id', 'name']);
	$query = $this->getQuery($ins, 1);
	$this->assertSame('INSERT INTO "users" ("id", "name") VALUES (?, ?) ON CONFLICT DO NOTHING', $query);
    }

    // --- PostgreSQL INSERT ON CONFLICT DO UPDATE ---

    public function testPSLInsUpdQuery(): void
    {
	$ins = new PSLInsUpd($this->pdo, 2, 'users', ['id', 'name', 'age'], ['id'], ['name', 'age']);
	$query = $this->getQuery($ins, 1);
	$this->assertSame(
	    'INSERT INTO "users" ("id", "name", "age") VALUES (?, ?, ?) ON CONFLICT ("id") DO UPDATE SET "name" = EXCLUDED."name", "age" = EXCLUDED."age"',
	    $query
	);
    }

    public function testPSLInsUpdMathOperator(): void
    {
	$ins = new PSLInsUpd($this->pdo, 2, 'users', ['id', 'weight'], ['id'], ['weight+weight']);
	$query = $this->getQuery($ins, 1);
	$this->assertSame(
	    'INSERT INTO "users" ("id", "weight") VALUES (?, ?) ON CONFLICT ("id") DO UPDATE SET "weight" = EXCLUDED."weight" + "users"."weight"',
	    $query
	);
    }

    // --- PostgreSQL DELETE ---

    public function testPSLDelQuery(): void
    {
	$ins = new PSLDel($this->pdo, 2, 'users', ['id', 'name']);
	$query = $this->getQuery($ins, 2);
	$this->assertSame(
	    'DELETE FROM "users" WHERE ("id" = ? AND "name" = ?) OR ("id" = ? AND "name" = ?)',
	    $query
	);
    }

    // --- MySQL INSERT ---

    public function testMSLInsQuery(): void
    {
	$ins = new MSLIns($this->pdo, 2, 'users', ['id', 'name']);
	$query = $this->getQuery($ins, 1);
	$this->assertSame('INSERT INTO `users` (`id`, `name`) VALUES (?, ?)', $query);
    }

    // --- MySQL INSERT IGNORE ---

    public function testMSLInsNthQuery(): void
    {
	$ins = new MSLInsNth($this->pdo, 2, 'users', ['id', 'name']);
	$query = $this->getQuery($ins, 1);
	$this->assertSame('INSERT IGNORE INTO `users` (`id`, `name`) VALUES (?, ?)', $query);
    }

    // --- MySQL INSERT ON DUPLICATE KEY UPDATE (AS new) ---

    public function testMSLInsUpdQueryNewAlias(): void
    {
	$ins = new MSLInsUpd($this->pdo, 2, 'users', ['id', 'name'], ['id'], ['name']);
	$query = $this->getQuery($ins, 1);
	$this->assertSame(
	    'INSERT INTO `users` (`id`, `name`) VALUES (?, ?) AS new ON DUPLICATE KEY UPDATE `name` = new.`name`',
	    $query
	);
    }

    // --- MySQL DELETE ---

    public function testMSLDelQuery(): void
    {
	$ins = new MSLDel($this->pdo, 2, 'users', ['id']);
	$query = $this->getQuery($ins, 2);
	$this->assertSame(
	    'DELETE FROM `users` WHERE (`id` = ?) OR (`id` = ?)',
	    $query
	);
    }

    // --- Quoting / Escaping ---

    public function testPSLQuotesEscaping(): void
    {
	$ins = new PSLIns($this->pdo, 1, 'my"table', ['col"name']);
	$query = $this->getQuery($ins, 1);
	$this->assertStringContainsString('"my""table"', $query);
	$this->assertStringContainsString('"col""name"', $query);
    }

    public function testMSLQuotesEscaping(): void
    {
	$ins = new MSLIns($this->pdo, 1, 'my`table', ['col`name']);
	$query = $this->getQuery($ins, 1);
	$this->assertStringContainsString('`my``table`', $query);
	$this->assertStringContainsString('`col``name`', $query);
    }

    public function testRawFieldBypass(): void
    {
	$ins = new PSLInsUpd($this->pdo, 1, 'users', ['id', 'name'], ['id', 'COALESCE(name, \'test\'):IS_RAW'], ['name']);
	$query = $this->getQuery($ins, 1);
	$this->assertStringContainsString('COALESCE(name, \'test\')', $query);
	$this->assertStringNotContainsString(':IS_RAW', $query);
    }

    // --- Validation ---

    public function testEmptyFieldsThrows(): void
    {
	$this->expectException(\InvalidArgumentException::class);
	new PSLIns($this->pdo, 1, 'users', []);
    }

    public function testZeroOperationsThrows(): void
    {
	$this->expectException(\InvalidArgumentException::class);
	new PSLIns($this->pdo, 0, 'users', ['id']);
    }

    // --- Concatenation ---

    public function testConcatOperator(): void
    {
	$ins = new PSLInsUpd($this->pdo, 1, 'users', ['id', 'class'], ['id'], ['class|class|;']);
	$query = $this->getQuery($ins, 1);
	$this->assertStringContainsString("CONCAT_WS(';'", $query);
    }

    public function testConcatDelimiterEscaping(): void
    {
	$ins = new PSLInsUpd($this->pdo, 1, 'users', ['id', 'class'], ['id'], ["class|class|'"]);
	$query = $this->getQuery($ins, 1);
	$this->assertStringContainsString("CONCAT_WS(''''", $query);
    }
}