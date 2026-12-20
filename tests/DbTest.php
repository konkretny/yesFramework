<?php

declare(strict_types=1);

namespace Tests;

use PHPUnit\Framework\TestCase;
use yesFramework\Core\Classes\DatabaseType;
use yesFramework\Core\Classes\Db;
use yesFramework\Core\Exceptions\DatabaseException;

/**
 * Runs on SQLite in memory (pdo_sqlite is bundled with PHP)
 */
class DbTest extends TestCase
{
    private \PDO $pdo;
    private Db $db;

    protected function setUp(): void
    {
        $this->pdo = new \PDO('sqlite::memory:');
        $this->db = new Db($this->pdo, DatabaseType::SQLite);
        $this->db->unsafeRawQuery('CREATE TABLE users (id INTEGER PRIMARY KEY AUTOINCREMENT, name TEXT UNIQUE, note TEXT)');
        $this->db->unsafeRawQuery('CREATE TABLE posts (id INTEGER PRIMARY KEY AUTOINCREMENT, user_id INTEGER, title TEXT)');
    }

    private function rowsIn(string $table): int
    {
        return (int)$this->db->read("SELECT COUNT(*) AS c FROM {$table}")[0]['c'];
    }

    public function testCrudWithPositionalAndNamedParameters(): void
    {
        $id = $this->db->insert('INSERT INTO users (name) VALUES (?)', ['Zażółć 😀']);
        $this->assertSame(1, $id);

        $this->assertSame(1, $this->db->update('UPDATE users SET note = :note WHERE id = :id', [':note' => 'x', ':id' => $id], true));
        $this->assertSame([['name' => 'Zażółć 😀', 'note' => 'x']], $this->db->readNoNumbers('SELECT name, note FROM users'));
        $this->assertSame(1, $this->db->delete('DELETE FROM users WHERE id = ?', [$id]));
    }

    public function testInjectionAttemptIsTreatedAsData(): void
    {
        $this->db->insert('INSERT INTO users (name) VALUES (?)', ["x'); DROP TABLE users; --"]);

        $this->assertSame(1, $this->rowsIn('users'));
        $this->assertSame([], $this->db->read('SELECT * FROM users WHERE name = ?', ["' OR '1'='1"]));
    }

    public function testArrayParameterIsRejected(): void
    {
        $this->expectException(\InvalidArgumentException::class);
        $this->db->read('SELECT * FROM users WHERE id = ?', [['1']]);
    }

    public function testObjectParameterIsRejected(): void
    {
        $this->expectException(\InvalidArgumentException::class);
        $this->db->insert('INSERT INTO users (name) VALUES (?)', [new \stdClass()]);
    }

    public function testStringableParameterIsAccepted(): void
    {
        $name = new class implements \Stringable {
            public function __toString(): string
            {
                return 'stringable';
            }
        };
        $this->db->insert('INSERT INTO users (name) VALUES (?)', [$name]);

        $this->assertSame('stringable', $this->db->readNoNumbers('SELECT name FROM users')[0]['name']);
    }

    public function testTransactionBindsLastId(): void
    {
        $this->assertTrue($this->db->transaction([
            ['INSERT INTO users (name) VALUES (?)', ['anna']],
            ['INSERT INTO posts (user_id, title) VALUES (?, ?)', [Db::LAST_ID, 'hello']],
        ]));

        $userId = (int)$this->db->read("SELECT id FROM users WHERE name = 'anna'")[0]['id'];
        $this->assertSame($userId, (int)$this->db->read('SELECT user_id FROM posts')[0]['user_id']);
    }

    public function testUserTextLastIdIsStoredAsText(): void
    {
        $this->db->transaction([
            ['INSERT INTO users (name) VALUES (?)', ['first']],
            ['INSERT INTO users (name, note) VALUES (?, ?)', ['second', 'last_id']],
        ]);

        $this->assertSame('last_id', $this->db->readNoNumbers("SELECT note FROM users WHERE name = 'second'")[0]['note']);
    }

    public function testMalformedTransactionExecutesNothing(): void
    {
        try {
            $this->db->transaction([
                ['INSERT INTO users (name) VALUES (?)', ['a']],
                ['INSERT INTO users (name) VALUES (?)', 'not-an-array'],
            ]);
            $this->fail('Expected InvalidArgumentException');
        } catch (\InvalidArgumentException) {
        }

        $this->assertSame(0, $this->rowsIn('users'));
        $this->assertFalse($this->pdo->inTransaction());
    }

    public function testFailingQueryRollsBackWholeTransaction(): void
    {
        try {
            $this->db->transaction([
                ['INSERT INTO users (name) VALUES (?)', ['dup']],
                ['INSERT INTO users (name) VALUES (?)', ['dup']],
            ]);
            $this->fail('Expected DatabaseException');
        } catch (DatabaseException) {
        }

        $this->assertSame(0, $this->rowsIn('users'));
        $this->assertFalse($this->pdo->inTransaction());
    }

    public function testNonDatabaseErrorAlsoRollsBack(): void
    {
        try {
            $this->db->transaction([
                ['INSERT INTO users (name) VALUES (?)', ['a']],
                ['INSERT INTO users (name) VALUES (?)', [['array']]],
            ]);
            $this->fail('Expected InvalidArgumentException');
        } catch (\InvalidArgumentException) {
        }

        $this->assertSame(0, $this->rowsIn('users'));
        $this->assertFalse($this->pdo->inTransaction());
    }

    public function testLastIdOutsideTransactionIsRejected(): void
    {
        $this->expectException(\InvalidArgumentException::class);
        $this->db->insert('INSERT INTO users (name) VALUES (?)', [Db::LAST_ID]);
    }

    public function testIdentifierAllowsOnlyWhitelistedNames(): void
    {
        $this->assertSame('"name"', $this->db->identifier('name', ['name', 'id']));
        $this->assertSame('"users"."name"', $this->db->identifier('users.name', ['users.name']));

        $mysql = new Db(new \PDO('sqlite::memory:'), DatabaseType::MySQL);
        $this->assertSame('`name`', $mysql->identifier('name', ['name']));

        $this->expectException(\InvalidArgumentException::class);
        $this->db->identifier('name; DROP TABLE users', ['name']);
    }
}
