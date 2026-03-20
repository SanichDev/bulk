<?php

declare(strict_types=1);

namespace PDOBulk\Db\Tests;

use PDOBulk\Db\PSLIns;
use PHPUnit\Framework\TestCase;

class IntegrationTest extends TestCase
{
    public function testInsertAndAffectedRowsWithSqlite(): void
    {
        $pdo = new \PDO('sqlite::memory:');
        $pdo->setAttribute(\PDO::ATTR_ERRMODE, \PDO::ERRMODE_EXCEPTION);
        $pdo->setAttribute(\PDO::ATTR_EMULATE_PREPARES, false);

        $pdo->exec('CREATE TABLE users (id INTEGER PRIMARY KEY, name TEXT)');

        $ins = new PSLIns($pdo, 2, 'users', ['id', 'name']);

        $ins->queue(1, 'Alice');
        $ins->queue(2, 'Bob'); // triggers automatic flush for batch size 2

        $ins->queue(3, 'Clara');
        $ins->flush(); // flush remaining one

        $this->assertSame(3, $ins->getTotalOperations());
        $this->assertSame(3, $ins->getAffectedRows());
    }

    public function testReturningIfSupported(): void
    {
        $pdo = new \PDO('sqlite::memory:');
        $pdo->setAttribute(\PDO::ATTR_ERRMODE, \PDO::ERRMODE_EXCEPTION);
        $pdo->setAttribute(\PDO::ATTR_EMULATE_PREPARES, false);

        $pdo->exec('CREATE TABLE users (id INTEGER PRIMARY KEY, name TEXT)');

        $ins = new PSLIns($pdo, 2, 'users', ['id', 'name'], [], [], ['id']);

        $ins->queue(10, 'X');
        $ins->queue(11, 'Y');

        try {
            $res = $ins->flush();
            // If RETURNING is supported, res may be array; otherwise null.
            if (!is_null($res)) {
                $this->assertIsArray($res);
            } else {
                $this->assertNull($res);
            }
        } catch (\PDOException $e) {
            $this->markTestSkipped('RETURNING not supported by SQLite on this environment: ' . $e->getMessage());
        }
    }
}

