<?php

declare(strict_types=1);

namespace ListingBridge\Tests\Integration;

use ListingBridge\Database\MigrationRunner;
use ListingBridge\Tests\Support\IntegrationTestCase;

final class MigrationRunnerTest extends IntegrationTestCase
{
    private const string FILE = '9001_create_example.sql';

    private string $directory;

    protected function setUp(): void
    {
        parent::setUp();
        $this->directory = sys_get_temp_dir() . '/migrations_' . bin2hex(random_bytes(4));
        mkdir($this->directory);
        file_put_contents("{$this->directory}/" . self::FILE, 'CREATE TABLE example (id INT)');
    }

    protected function tearDown(): void
    {
        $this->container->database->execute('DROP TABLE IF EXISTS example');
        $this->container->database->execute('DELETE FROM schema_migration WHERE name = ?', self::FILE);
        unlink("{$this->directory}/" . self::FILE);
        rmdir($this->directory);
    }

    public function testAppliesEachFileOnce(): void
    {
        $runner = new MigrationRunner($this->container->database, $this->directory);

        self::assertSame([self::FILE], $runner->run());
        self::assertSame([], $runner->run());
    }

    public function testRefusesAFileThatChangedAfterItWasApplied(): void
    {
        $runner = new MigrationRunner($this->container->database, $this->directory);
        $runner->run();
        file_put_contents("{$this->directory}/" . self::FILE, 'CREATE TABLE example (id BIGINT)');

        $this->expectExceptionMessage('was changed after it was applied');
        $runner->run();
    }
}
