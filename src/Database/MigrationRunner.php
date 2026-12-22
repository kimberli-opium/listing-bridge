<?php

declare(strict_types=1);

namespace ListingBridge\Database;

/**
 * Applies numbered SQL files once each, in order.
 *
 * MariaDB commits every CREATE or ALTER immediately, so a failed migration cannot be
 * rolled back. Each file therefore holds a single statement, and fixes go forward
 * in a new file.
 */
final readonly class MigrationRunner
{
    private const string LOCK = 'listing_bridge_migrations';
    private const int LOCK_WAIT_SECONDS = 30;

    public function __construct(private Database $database, private string $directory)
    {
    }

    /** @return list<string> names of the files applied by this run */
    public function run(): array
    {
        $lock = $this->database->fetchOne('SELECT GET_LOCK(?, ?) AS acquired', self::LOCK, self::LOCK_WAIT_SECONDS);
        if ($lock === null || !$lock->has('acquired') || $lock->int('acquired') !== 1) {
            throw new \RuntimeException('Another migration is still running.');
        }

        try {
            return $this->applyPending();
        } finally {
            $this->database->fetchOne('SELECT RELEASE_LOCK(?)', self::LOCK);
        }
    }

    /** @return list<string> */
    private function applyPending(): array
    {
        $this->database->execute(
            'CREATE TABLE IF NOT EXISTS schema_migration (
                name VARCHAR(100) NOT NULL PRIMARY KEY,
                checksum CHAR(64) NOT NULL,
                applied_at DATETIME NOT NULL
            ) ENGINE = InnoDB DEFAULT CHARSET = utf8mb4',
        );

        $applied = [];
        foreach ($this->database->fetchAll('SELECT name, checksum FROM schema_migration') as $row) {
            $applied[$row->string('name')] = $row->string('checksum');
        }

        $pending = [];
        foreach ($this->files() as $name => $sql) {
            $checksum = hash('sha256', $sql);
            if (!isset($applied[$name])) {
                $pending[$name] = $sql;
            } elseif ($applied[$name] !== $checksum) {
                throw new \RuntimeException("Migration $name was changed after it was applied. Add a new file instead.");
            }
        }

        foreach ($pending as $name => $sql) {
            $this->database->execute($sql);
            $this->database->execute(
                'INSERT INTO schema_migration (name, checksum, applied_at) VALUES (?, ?, UTC_TIMESTAMP())',
                $name,
                hash('sha256', $sql),
            );
        }

        return array_keys($pending);
    }

    /** @return array<string, string> SQL by file name, in order */
    private function files(): array
    {
        $paths = glob($this->directory . '/*.sql');
        if ($paths === false || $paths === []) {
            throw new \RuntimeException("No migrations found in {$this->directory}.");
        }

        $files = [];
        foreach ($paths as $path) {
            $sql = file_get_contents($path);
            $files[basename($path)] = $sql !== false ? $sql : throw new \RuntimeException("Cannot read $path.");
        }

        return $files;
    }
}
