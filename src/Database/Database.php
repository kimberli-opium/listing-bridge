<?php

declare(strict_types=1);

namespace ListingBridge\Database;

use ListingBridge\Support\Data;

/** A thin layer over mysqli: every value is bound, and every error is an exception. */
final class Database
{
    private const string DATE_FORMAT = 'Y-m-d H:i:s';

    private function __construct(private readonly \mysqli $connection)
    {
    }

    public static function connect(string $host, int $port, string $user, string $password, string $name): self
    {
        mysqli_report(MYSQLI_REPORT_ERROR | MYSQLI_REPORT_STRICT);

        $connection = new \mysqli($host, $user, $password, $name, $port);
        $connection->set_charset('utf8mb4');
        $connection->query("SET time_zone = '+00:00', sql_mode = 'TRADITIONAL,ONLY_FULL_GROUP_BY'");
        // Workers lock only the jobs they take, not the gaps between them.
        $connection->query('SET SESSION TRANSACTION ISOLATION LEVEL READ COMMITTED');

        return new self($connection);
    }

    /** @return list<Data> */
    public function fetchAll(string $sql, int|string|\DateTimeImmutable|null ...$params): array
    {
        $result = $this->run($sql, array_values($params))->get_result();
        $rows = $result === false ? [] : $result->fetch_all(MYSQLI_ASSOC);

        return array_map(static fn(array $row): Data => new Data($row), $rows);
    }

    public function fetchOne(string $sql, int|string|\DateTimeImmutable|null ...$params): ?Data
    {
        return $this->fetchAll($sql, ...$params)[0] ?? null;
    }

    /** @return int number of rows changed */
    public function execute(string $sql, int|string|\DateTimeImmutable|null ...$params): int
    {
        return (int) $this->run($sql, array_values($params))->affected_rows;
    }

    /** @return int the generated ID */
    public function insert(string $sql, int|string|\DateTimeImmutable|null ...$params): int
    {
        return (int) $this->run($sql, array_values($params))->insert_id;
    }

    /**
     * @template T
     * @param callable(): T $work
     * @return T
     */
    public function transaction(callable $work): mixed
    {
        $this->connection->begin_transaction();

        try {
            $result = $work();
            $this->connection->commit();

            return $result;
        } catch (\Throwable $error) {
            $this->connection->rollback();

            throw $error;
        }
    }

    /** @param list<int|string|\DateTimeImmutable|null> $params */
    private function run(string $sql, array $params): \mysqli_stmt
    {
        $statement = $this->connection->prepare($sql);
        assert($statement instanceof \mysqli_stmt); // Strict mode throws instead of returning false.

        if ($params !== []) {
            $types = '';
            $values = [];
            foreach ($params as $param) {
                $types .= is_int($param) ? 'i' : 's';
                $values[] = $param instanceof \DateTimeImmutable ? $param->format(self::DATE_FORMAT) : $param;
            }
            $statement->bind_param($types, ...$values);
        }

        $statement->execute();

        return $statement;
    }
}
