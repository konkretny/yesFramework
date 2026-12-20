<?php

declare(strict_types=1);

namespace yesFramework\Core\Classes;

use yesFramework\Core\Exceptions\DatabaseException;

interface DbInterface
{
	public function insert(string $query, array $var = [], bool $key = false): int|array;
	public function update(string $query, array $var = [], bool $key = false): int;
	public function unsafeRawQuery(string $query): bool;
	public function read(string $query, array $var = [], bool $key = false): array;
	public function readNoNumbers(string $query, array $var = [], bool $key = false): array;
	public function delete(string $query, array $var = [], bool $key = false): int;
	public function transaction(array $query = [], bool $key = false): bool;
	public function identifier(string $name, array $allowed): string;
}

/**
 * Database support class with PDO
 *
 * Security notes:
 * - All queries use prepared statements with parameter binding (SQL injection safe for values)
 * - Table and column names cannot be bound: build them with identifier() and a whitelist
 * - XSS protection should be applied at the OUTPUT layer (views, e()), not here
 * - The unsafeRawQuery() method executes raw SQL — never pass user input to it
 */
class Db implements DbInterface
{
	/**
	 * Use as a parameter value in transaction() to bind the ID returned by the previous query:
	 *   [['INSERT INTO orders (user) VALUES (?)', [$user]],
	 *    ['INSERT INTO items (order_id, name) VALUES (?, ?)', [Db::LAST_ID, $name]]]
	 */
	public const LAST_ID = DbPlaceholder::LastId;

	private \PDO $pdo;
	private readonly DatabaseType $databaseType;

	public function __construct(\PDO $pdo, DatabaseType $databaseType)
	{
		$this->pdo = $pdo;
		$this->databaseType = $databaseType;
		// The error handling below relies on exceptions
		$this->pdo->setAttribute(\PDO::ATTR_ERRMODE, \PDO::ERRMODE_EXCEPTION);
	}

	/**
	 * Bind parameters to a prepared statement
	 *
	 * Automatically detects the correct PDO type for each value:
	 * - int → PDO::PARAM_INT
	 * - bool → PDO::PARAM_BOOL
	 * - null → PDO::PARAM_NULL
	 * - everything else → PDO::PARAM_STR
	 *
	 * @param \PDOStatement $stmt
	 * @param array $var Parameters to bind
	 * @param bool $key If true, bind by named keys (:name). If false, bind by position (1, 2, 3...)
	 *
	 * @throws \InvalidArgumentException When a value is an array or another non-scalar (e.g. ?id[]=1 from the URL)
	 */
	private function bindParams(\PDOStatement $stmt, array $var, bool $key): void
	{
		$i = 1;
		foreach ($var as $name => $value) {
			$value = $this->normalizeValue($value, $key ? $name : $i);
			$stmt->bindValue($key ? $name : $i, $value, $this->detectParamType($value));
			$i++;
		}
	}

	/**
	 * Accept only values a database column can hold
	 */
	private function normalizeValue(mixed $value, int|string $name): string|int|float|bool|null
	{
		if ($value === null || is_scalar($value)) {
			return $value;
		}
		if ($value instanceof \BackedEnum) {
			return $value->value;
		}
		if ($value instanceof \Stringable) {
			return (string)$value;
		}
		throw new \InvalidArgumentException(
			"Query parameter {$name} must be a scalar or null, " . get_debug_type($value) . ' given'
		);
	}

	/**
	 * Detect the appropriate PDO parameter type for a value
	 */
	private function detectParamType(mixed $value): int
	{
		return match (true) {
			is_int($value) => \PDO::PARAM_INT,
			is_bool($value) => \PDO::PARAM_BOOL,
			is_null($value) => \PDO::PARAM_NULL,
			default => \PDO::PARAM_STR,
		};
	}

	/**
	 * Execute an INSERT query
	 *
	 * @param string $query SQL query with placeholders
	 * @param mixed[] $var Parameters to bind
	 * @param bool $key Use named parameters (:name) instead of positional (?)
	 * @return int|array Last insert ID (int for MySQL/SQLite; for PostgreSQL the RETURNING row, or 0 without RETURNING)
	 *
	 * @throws DatabaseException
	 */
	public function insert(string $query, array $var = [], bool $key = false): int|array
	{
		$last_id = 0;
		try {
			$stmt = $this->pdo->prepare($query);
			$this->bindParams($stmt, $var, $key);
			$stmt->execute();

			if ($stmt->rowCount() > 0) {
				$last_id = match ($this->databaseType) {
					DatabaseType::MySQL, DatabaseType::SQLite => (int)$this->pdo->lastInsertId(),
					DatabaseType::PostgreSQL => $stmt->columnCount() > 0 ? ($stmt->fetch(\PDO::FETCH_ASSOC) ?: 0) : 0,
				};
			}
			$stmt->closeCursor();
		} catch (\PDOException $e) {
			throw new DatabaseException('Insert query failed: ' . $e->getMessage(), 500, $e);
		}
		return $last_id;
	}

	/**
	 * Execute an UPDATE query
	 *
	 * @param string $query SQL query with placeholders
	 * @param mixed[] $var Parameters to bind
	 * @param bool $key Use named parameters (:name) instead of positional (?)
	 * @return int Number of affected rows
	 *
	 * @throws DatabaseException
	 */
	public function update(string $query, array $var = [], bool $key = false): int
	{
		try {
			$stmt = $this->pdo->prepare($query);
			$this->bindParams($stmt, $var, $key);
			$stmt->execute();
			$result = $stmt->rowCount();
			$stmt->closeCursor();
		} catch (\PDOException $e) {
			throw new DatabaseException('Update query failed: ' . $e->getMessage(), 500, $e);
		}
		return $result;
	}

	/**
	 * Execute a raw SQL query (no parameter binding)
	 *
	 * WARNING: Never pass user input directly to this method.
	 * Use insert(), update(), read(), or delete() with bound parameters instead.
	 *
	 * @param string $query SQL query
	 * @return bool True on success
	 *
	 * @throws DatabaseException
	 */
	public function unsafeRawQuery(string $query): bool
	{
		try {
			$stmt = $this->pdo->prepare($query);
			$result = $stmt->execute();
			$stmt->closeCursor();
		} catch (\PDOException $e) {
			throw new DatabaseException('Query failed: ' . $e->getMessage(), 500, $e);
		}
		return $result;
	}

	/**
	 * Execute a SELECT query (returns both numeric and associative indices)
	 *
	 * @param string $query SQL query with placeholders
	 * @param mixed[] $var Parameters to bind
	 * @param bool $key Use named parameters (:name) instead of positional (?)
	 * @return array Result rows
	 *
	 * @throws DatabaseException
	 */
	public function read(string $query, array $var = [], bool $key = false): array
	{
		try {
			$stmt = $this->pdo->prepare($query);
			$this->bindParams($stmt, $var, $key);
			$stmt->execute();
			$result = $stmt->fetchAll();
			$stmt->closeCursor();
		} catch (\PDOException $e) {
			throw new DatabaseException('Read query failed: ' . $e->getMessage(), 500, $e);
		}
		return $result;
	}

	/**
	 * Execute a SELECT query (returns associative array only, no numeric indices)
	 *
	 * @param string $query SQL query with placeholders
	 * @param mixed[] $var Parameters to bind
	 * @param bool $key Use named parameters (:name) instead of positional (?)
	 * @return array Result rows as associative arrays
	 *
	 * @throws DatabaseException
	 */
	public function readNoNumbers(string $query, array $var = [], bool $key = false): array
	{
		try {
			$stmt = $this->pdo->prepare($query);
			$this->bindParams($stmt, $var, $key);
			$stmt->execute();
			$result = $stmt->fetchAll(\PDO::FETCH_ASSOC);
			$stmt->closeCursor();
		} catch (\PDOException $e) {
			throw new DatabaseException('Read query failed: ' . $e->getMessage(), 500, $e);
		}
		return $result;
	}

	/**
	 * Execute a DELETE query
	 *
	 * @param string $query SQL query with placeholders
	 * @param mixed[] $var Parameters to bind
	 * @param bool $key Use named parameters (:name) instead of positional (?)
	 * @return int Number of deleted rows
	 *
	 * @throws DatabaseException
	 */
	public function delete(string $query, array $var = [], bool $key = false): int
	{
		try {
			$stmt = $this->pdo->prepare($query);
			$this->bindParams($stmt, $var, $key);
			$stmt->execute();
			$result = $stmt->rowCount();
			$stmt->closeCursor();
		} catch (\PDOException $e) {
			throw new DatabaseException('Delete query failed: ' . $e->getMessage(), 500, $e);
		}
		return $result;
	}

	/**
	 * Execute multiple queries in a database transaction
	 *
	 * All queries succeed together or are rolled back together.
	 * Use Db::LAST_ID as a parameter value to bind the ID produced by the previous query
	 * (lastInsertId() on MySQL/SQLite, the first RETURNING column on PostgreSQL).
	 *
	 * @param array $query List of [string $sql, array $params] pairs
	 * @param bool $key Use named parameters (:name) instead of positional (?)
	 * @return bool True if all queries committed successfully
	 *
	 * @throws \InvalidArgumentException When an entry is malformed (nothing is executed then)
	 * @throws DatabaseException
	 */
	public function transaction(array $query = [], bool $key = false): bool
	{
		// Validate the whole batch first, so a malformed entry never leaves half the work committed
		foreach ($query as $index => $value) {
			if (!is_array($value) || !isset($value[0]) || !is_string($value[0])) {
				throw new \InvalidArgumentException("Transaction entry {$index} must be [string \$sql, array \$params]");
			}
			if (array_key_exists(1, $value) && !is_array($value[1])) {
				throw new \InvalidArgumentException("Parameters of transaction entry {$index} must be an array");
			}
		}

		try {
			$this->pdo->beginTransaction();
		} catch (\PDOException $e) {
			throw new DatabaseException('Could not start transaction: ' . $e->getMessage(), 500, $e);
		}

		$last_id = null;
		try {
			foreach ($query as $value) {
				$stmt = $this->pdo->prepare($value[0]);

				$params = [];
				foreach ($value[1] ?? [] as $paramKey => $bindvalue) {
					$params[$paramKey] = ($bindvalue === self::LAST_ID) ? $last_id : $bindvalue;
				}

				$this->bindParams($stmt, $params, $key);
				$stmt->execute();
				$last_id = $this->idAfter($stmt, $last_id);
				$stmt->closeCursor();
			}

			$this->pdo->commit();
			return true;
		} catch (\Throwable $e) {
			// Any failure, not only database errors, must undo the whole batch
			if ($this->pdo->inTransaction()) {
				$this->pdo->rollBack();
			}
			if ($e instanceof \PDOException) {
				throw new DatabaseException('Transaction failed: ' . $e->getMessage(), 500, $e);
			}
			throw $e;
		}
	}

	/**
	 * ID produced by an executed statement inside a transaction, or the previous one if it produced none
	 */
	private function idAfter(\PDOStatement $stmt, int|string|null $previous): int|string|null
	{
		// INSERT ... RETURNING id (PostgreSQL, SQLite 3.35+)
		if ($stmt->columnCount() > 0) {
			$row = $stmt->fetch(\PDO::FETCH_NUM);
			return is_array($row) && isset($row[0]) ? $row[0] : $previous;
		}

		// PostgreSQL has no connection-wide last insert ID without a sequence name
		if ($this->databaseType === DatabaseType::PostgreSQL) {
			return $previous;
		}

		$id = $this->pdo->lastInsertId();
		return ($id === false || $id === '0') ? $previous : (int)$id;
	}

	/**
	 * Safely quote a table or column name taken from user input (e.g. a sort column)
	 *
	 * Names cannot be bound as parameters, so they are checked against a whitelist:
	 *   $col = $db->identifier($_GET['sort'] ?? 'name', ['name', 'created_at']);
	 *   $db->read("SELECT * FROM users ORDER BY {$col}");
	 *
	 * @param string $name Name to use, may be "table.column"
	 * @param string[] $allowed Exact names that are allowed
	 *
	 * @throws \InvalidArgumentException When the name is not on the whitelist
	 */
	public function identifier(string $name, array $allowed): string
	{
		if (!in_array($name, $allowed, true)) {
			throw new \InvalidArgumentException('Table or column name is not allowed');
		}

		$quote = $this->databaseType === DatabaseType::MySQL ? '`' : '"';
		$parts = array_map(
			fn(string $part): string => $quote . str_replace($quote, $quote . $quote, $part) . $quote,
			explode('.', $name)
		);
		return implode('.', $parts);
	}
}
