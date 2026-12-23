<?php

declare(strict_types=1);

namespace SlotNorth\Core;

use LogicException;
use PDO;
use PDOStatement;
use Throwable;

/** Thin PDO wrapper. Every value is bound; SQL text never contains input. Connects on first use. */
final class Db
{
    private ?PDO $pdo = null;

    /** @var list<callable(): void> */
    private array $afterTransaction = [];

    public function __construct(
        private readonly string $host,
        private readonly string $name,
        private readonly string $user,
        #[\SensitiveParameter] private readonly string $password,
    ) {
    }

    /** @param array<string, mixed> $params */
    public function run(string $sql, array $params = []): PDOStatement
    {
        $statement = $this->pdo()->prepare($sql);
        foreach ($params as $name => $value) {
            $type = match (true) {
                is_int($value), is_bool($value) => PDO::PARAM_INT,
                $value === null => PDO::PARAM_NULL,
                default => PDO::PARAM_STR,
            };
            $statement->bindValue(':' . $name, is_bool($value) ? (int) $value : $value, $type);
        }
        $statement->execute();

        return $statement;
    }

    /**
     * @param array<string, mixed> $params
     * @return array<string, mixed>|null
     */
    public function row(string $sql, array $params = []): ?array
    {
        $statement = $this->run($sql, $params);
        $row = $statement->fetch();
        $statement->closeCursor();

        return $row === false ? null : $row;
    }

    /**
     * @param array<string, mixed> $params
     * @return list<array<string, mixed>>
     */
    public function all(string $sql, array $params = []): array
    {
        return $this->run($sql, $params)->fetchAll();
    }

    /** @param array<string, mixed> $params */
    public function value(string $sql, array $params = []): mixed
    {
        $row = $this->row($sql, $params);

        return $row === null ? null : reset($row);
    }

    /**
     * Table and column names come from code, never from input, and are checked here as well.
     *
     * @param array<string, mixed> $values
     */
    public function insert(string $table, array $values): int
    {
        $columns = array_keys($values);
        foreach ([$table, ...$columns] as $identifier) {
            if (preg_match('/^[a-z_]+$/', $identifier) !== 1) {
                throw new LogicException('Unsafe SQL identifier.');
            }
        }
        $this->run(
            'INSERT INTO ' . $table . ' (' . implode(', ', $columns) . ') VALUES (:' . implode(', :', $columns) . ')',
            $values,
        );

        return (int) $this->pdo()->lastInsertId();
    }

    /**
     * @param array<string, mixed> $values
     * @param string $where SQL written in the code, with named values
     * @param array<string, mixed> $params
     */
    public function update(string $table, array $values, string $where, array $params): int
    {
        $sets = [];
        foreach ($values as $column => $value) {
            if (preg_match('/^[a-z_]+$/', $column) !== 1) {
                throw new LogicException('Unsafe SQL identifier.');
            }
            $sets[] = "{$column} = :set_{$column}";
            $params['set_' . $column] = $value;
        }
        if (preg_match('/^[a-z_]+$/', $table) !== 1) {
            throw new LogicException('Unsafe SQL identifier.');
        }

        return $this->run("UPDATE {$table} SET " . implode(', ', $sets) . " WHERE {$where}", $params)->rowCount();
    }

    /**
     * Runs $work in one transaction. A call inside another joins it.
     *
     * @template T
     * @param callable(): T $work
     * @return T
     */
    public function transaction(callable $work): mixed
    {
        $pdo = $this->pdo();
        if ($pdo->inTransaction()) {
            return $work();
        }
        $pdo->beginTransaction();
        try {
            $result = $work();
            $pdo->commit();

            return $result;
        } catch (Throwable $error) {
            if ($pdo->inTransaction()) {
                $pdo->rollBack();
            }
            throw $error;
        } finally {
            $callbacks = $this->afterTransaction;
            $this->afterTransaction = [];
            foreach ($callbacks as $callback) {
                $callback();
            }
        }
    }

    public function inTransaction(): bool
    {
        return $this->pdo !== null && $this->pdo->inTransaction();
    }

    /** Runs once the current transaction has ended, whether it was committed or rolled back. */
    public function afterTransaction(callable $callback): void
    {
        $this->afterTransaction[] = $callback;
    }

    public function lock(string $name, int $seconds): bool
    {
        return (int) $this->value('SELECT GET_LOCK(:name, :seconds) AS got', ['name' => $name, 'seconds' => $seconds]) === 1;
    }

    public function unlock(string $name): void
    {
        $this->value('SELECT RELEASE_LOCK(:name) AS released', ['name' => $name]);
    }

    public function databaseName(): string
    {
        return $this->name;
    }

    public function pdo(): PDO
    {
        return $this->pdo ??= new PDO(
            "mysql:host={$this->host};dbname={$this->name};charset=utf8mb4",
            $this->user,
            $this->password,
            [
                PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
                PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
                PDO::ATTR_EMULATE_PREPARES => false,
                PDO::ATTR_STRINGIFY_FETCHES => false,
                PDO::MYSQL_ATTR_INIT_COMMAND => "SET time_zone = '+00:00', sql_mode = 'STRICT_ALL_TABLES,NO_ZERO_DATE,NO_ZERO_IN_DATE,ERROR_FOR_DIVISION_BY_ZERO,NO_ENGINE_SUBSTITUTION'",
            ],
        );
    }
}
