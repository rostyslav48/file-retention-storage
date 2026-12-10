<?php

namespace Tests\Unit;

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/**
 * Laravel tracks migrations by file name. A released migration that is renamed looks new to
 * databases that already ran it, so `migrate` runs it again and fails (e.g. "table already exists").
 */
class MigrationNamesTest extends TestCase
{
    /**
     * @return array<string, array{string}>
     */
    public static function releasedMigrations(): array
    {
        $names = [
            '0001_01_01_000000_create_users_table',
            '0001_01_01_000001_create_cache_table',
            '0001_01_01_000002_create_jobs_table',
            '2026_01_01_000000_create_files_table',
        ];

        return array_combine($names, array_map(fn (string $name) => [$name], $names));
    }

    #[DataProvider('releasedMigrations')]
    public function test_a_released_migration_keeps_its_file_name(string $name): void
    {
        $this->assertFileExists(dirname(__DIR__, 2)."/database/migrations/{$name}.php");
    }
}
