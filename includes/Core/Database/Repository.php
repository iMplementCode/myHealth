<?php

/**
 * ============================================================
 *  Repository — Reusable Abstract OOP Database Layer
 * ------------------------------------------------------------
 *  Provides dependency-injected PDO access, atomic transactions
 *  (with savepoint nesting), strict SQL identifier validation,
 *  and bounded whitelisted pagination for domain repositories.
 * ============================================================
 */

declare(strict_types=1);

namespace MyHealth\Core\Database;

use InvalidArgumentException;
use PDO;
use PDOStatement;
use Throwable;

if (PHP_SAPI !== 'cli' && !defined('APP_BOOTSTRAPPED')) {
    http_response_code(404);
    exit;
}

abstract class Repository
{
    protected PDO $pdo;

    public function __construct(?PDO $pdo = null)
    {
        $this->pdo = $pdo ?? \Database::pdo();
    }

    /** Return the primary table name owned by the concrete repository. */
    abstract protected function table(): string;

    /** Return the primary key column name owned by the concrete repository. */
    abstract protected function primaryKey(): string;

    public function pdo(): PDO
    {
        return $this->pdo;
    }

    /**
     * Assert that a dynamic SQL identifier (table or column) is strictly
     * alphanumeric + underscore so it can never introduce SQL injection.
     */
    protected static function assertIdentifier(string $identifier): string
    {
        if (!preg_match('/^[a-z_][a-z0-9_]*$/i', $identifier)) {
            throw new InvalidArgumentException('Invalid SQL identifier: ' . $identifier);
        }
        return $identifier;
    }

    /**
     * Execute a callable inside a database transaction.
     *
     * Supports nested calls transparently using PostgreSQL SAVEPOINTs so
     * service methods composing multiple repositories stay atomic.
     *
     * @template T
     * @param  callable(PDO): T $callback
     * @return T
     */
    public function transaction(callable $callback)
    {
        $nested = $this->pdo->inTransaction();
        $savepoint = null;

        if ($nested) {
            $savepoint = 'sp_' . bin2hex(random_bytes(6));
            $this->pdo->exec('SAVEPOINT ' . $savepoint);
        } else {
            $this->pdo->beginTransaction();
        }

        try {
            $result = $callback($this->pdo);
            if ($nested) {
                $this->pdo->exec('RELEASE SAVEPOINT ' . $savepoint);
            } else {
                $this->pdo->commit();
            }
            return $result;
        } catch (Throwable $e) {
            if ($nested) {
                $this->pdo->exec('ROLLBACK TO SAVEPOINT ' . $savepoint);
            } elseif ($this->pdo->inTransaction()) {
                $this->pdo->rollBack();
            }
            throw $e;
        }
    }

    /** Execute a prepared statement using native PDO parameter binding. */
    protected function execute(string $sql, array $params = []): PDOStatement
    {
        $stmt = $this->pdo->prepare($sql);
        $stmt->execute($params);
        return $stmt;
    }

    /** @return list<array<string, mixed>> */
    protected function fetchAll(string $sql, array $params = []): array
    {
        return $this->execute($sql, $params)->fetchAll();
    }

    /** @return array<string, mixed>|null */
    protected function fetchOne(string $sql, array $params = []): ?array
    {
        $row = $this->execute($sql, $params)->fetch();
        return $row === false ? null : $row;
    }

    /** @return mixed */
    protected function fetchValue(string $sql, array $params = [])
    {
        $val = $this->execute($sql, $params)->fetchColumn();
        return $val === false ? null : $val;
    }

    /** Find a single record by its integer primary key. */
    public function findById(int $id, string $columns = '*'): ?array
    {
        if ($id <= 0) {
            return null;
        }
        $table = self::assertIdentifier($this->table());
        $pk    = self::assertIdentifier($this->primaryKey());
        return $this->fetchOne(
            "SELECT {$columns} FROM {$table} WHERE {$pk} = :id LIMIT 1",
            [':id' => $id]
        );
    }

    /** Count matching rows in the repository table. */
    public function countWhere(string $whereSql = 'TRUE', array $params = []): int
    {
        $table = self::assertIdentifier($this->table());
        return (int) $this->fetchValue(
            "SELECT COUNT(*) FROM {$table} WHERE {$whereSql}",
            $params
        );
    }

    /**
     * Paginate a query with bounded page size and strictly whitelisted ORDER BY.
     *
     * @param  array<string, string> $allowedSorts map of sort key => safe SQL ORDER BY expression
     * @return array{rows:list<array<string,mixed>>, total:int, page:int, per_page:int, pages:int, sort:string}
     */
    protected function paginate(
        string $selectColumns,
        string $fromWhereSql,
        array $params,
        array $allowedSorts,
        string $requestedSort,
        int $page = 1,
        int $perPage = 25,
        int $maxPerPage = 200
    ): array {
        if (!$allowedSorts) {
            throw new InvalidArgumentException('allowedSorts must declare at least one safe ORDER BY.');
        }
        $sortKey = array_key_exists($requestedSort, $allowedSorts)
            ? $requestedSort
            : (string) array_key_first($allowedSorts);
        $orderBy = $allowedSorts[$sortKey];

        $perPage = max(1, min($maxPerPage, $perPage));
        $total   = (int) $this->fetchValue("SELECT COUNT(*) {$fromWhereSql}", $params);
        $pages   = max(1, (int) ceil($total / $perPage));
        $page    = max(1, min($pages, $page));
        $offset  = ($page - 1) * $perPage;

        $rows = $this->fetchAll(
            "SELECT {$selectColumns} {$fromWhereSql} ORDER BY {$orderBy} LIMIT {$perPage} OFFSET {$offset}",
            $params
        );

        return [
            'rows'     => $rows,
            'total'    => $total,
            'page'     => $page,
            'per_page' => $perPage,
            'pages'    => $pages,
            'sort'     => $sortKey,
        ];
    }
}
