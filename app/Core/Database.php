<?php

declare(strict_types=1);

namespace App\Core;

use PDO;
use PDOException;
use PDOStatement;
use RuntimeException;

/**
 * Thin PDO wrapper.
 *
 * - Single connection per request (lazy-initialized).
 * - All queries use prepared statements.
 * - Transaction helpers: begin / commit / rollback.
 * - Never exposes credentials; config is injected at construction.
 */
final class Database
{
    private static ?self $instance = null;
    private PDO $pdo;

    private function __construct(array $config)
    {
        $dsn = sprintf(
            'mysql:host=%s;port=%s;dbname=%s;charset=utf8mb4',
            $config['host'],
            $config['port'],
            $config['name']
        );

        try {
            $this->pdo = new PDO(
                $dsn,
                $config['user'],
                $config['password'],
                $config['options']
            );
        } catch (PDOException $e) {
            // Never expose credentials or server details to the caller.
            throw new RuntimeException('Database connection failed.', 0, $e);
        }
    }

    public static function getInstance(array $config = []): self
    {
        if (self::$instance === null) {
            if (empty($config)) {
                throw new RuntimeException('Database config required on first call.');
            }
            self::$instance = new self($config);
        }
        return self::$instance;
    }

    // -----------------------------------------------------------
    // Query helpers
    // -----------------------------------------------------------

    /**
     * Prepare and execute a statement.
     */
    public function run(string $sql, array $params = []): PDOStatement
    {
        $stmt = $this->pdo->prepare($sql);
        $positionalIndex = 1;
        foreach ($params as $key => $value) {
            $type = is_int($value) ? PDO::PARAM_INT : (is_bool($value) ? PDO::PARAM_BOOL : (is_null($value) ? PDO::PARAM_NULL : PDO::PARAM_STR));
            if (is_int($key)) {
                $stmt->bindValue($positionalIndex++, $value, $type);
            } else {
                $paramName = str_starts_with($key, ':') ? $key : ":$key";
                $stmt->bindValue($paramName, $value, $type);
            }
        }
        $stmt->execute();
        return $stmt;
    }

    /**
     * Fetch a single row or null.
     */
    public function row(string $sql, array $params = []): ?array
    {
        $row = $this->run($sql, $params)->fetch();
        return $row !== false ? $row : null;
    }

    /**
     * Fetch all rows.
     */
    public function rows(string $sql, array $params = []): array
    {
        return $this->run($sql, $params)->fetchAll();
    }

    /**
     * Fetch a single column value or null.
     */
    public function value(string $sql, array $params = []): mixed
    {
        $val = $this->run($sql, $params)->fetchColumn();
        return $val !== false ? $val : null;
    }

    /**
     * Execute a statement and return the number of affected rows.
     */
    public function execute(string $sql, array $params = []): int
    {
        return $this->run($sql, $params)->rowCount();
    }

    /**
     * Insert a row and return the new primary key.
     */
    public function insert(string $sql, array $params = []): int
    {
        $this->run($sql, $params);
        return (int) $this->pdo->lastInsertId();
    }

    // -----------------------------------------------------------
    // Transaction helpers
    // -----------------------------------------------------------

    public function begin(): void
    {
        $this->pdo->beginTransaction();
    }

    public function commit(): void
    {
        $this->pdo->commit();
    }

    public function rollback(): void
    {
        if ($this->pdo->inTransaction()) {
            $this->pdo->rollBack();
        }
    }

    /**
     * Run a callable inside a transaction.
     * Rolls back automatically on any exception.
     */
    public function transaction(callable $callback): mixed
    {
        $this->begin();
        try {
            $result = $callback($this);
            $this->commit();
            return $result;
        } catch (\Throwable $e) {
            $this->rollback();
            throw $e;
        }
    }
}
