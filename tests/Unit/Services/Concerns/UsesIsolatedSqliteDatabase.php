<?php

namespace Tests\Unit\Services\Concerns;

use Illuminate\Support\Facades\DB;

trait UsesIsolatedSqliteDatabase
{
    private ?string $testDatabasePath = null;
    private ?string $activeDatabaseConnection = null;

    protected function setUpIsolatedSqliteDatabase(): void
    {
        $defaultConnection = (string) config('database.default', 'mysql');

        if ($defaultConnection === 'sqlite' && extension_loaded('pdo_sqlite')) {
            $databasePath = tempnam(sys_get_temp_dir(), 'joglo66_test_');
            if ($databasePath === false) {
                throw new \RuntimeException('Unable to create the isolated test database.');
            }
            $this->testDatabasePath = $databasePath;
            $this->activeDatabaseConnection = 'sqlite';

            $sqlite = config('database.connections.sqlite');
            $sqlite['database'] = $this->testDatabasePath;
            $sqlite['url'] = null;
            config([
                'database.default' => 'mysql_joglo66_app',
                'database.connections.sqlite' => $sqlite,
                'database.connections.mysql_joglo66_app' => $sqlite,
            ]);
            DB::purge('sqlite');
            DB::purge('mysql_joglo66_app');

            $this->artisan('migrate:fresh', ['--database' => 'sqlite', '--force' => true])
                ->assertExitCode(0);
            return;
        }

        $this->activeDatabaseConnection = $defaultConnection;
        $connectionConfig = config("database.connections.{$defaultConnection}");
        config([
            'database.default' => 'mysql_joglo66_app',
            'database.connections.mysql_joglo66_app' => $connectionConfig,
        ]);
        DB::purge($defaultConnection);
        DB::purge('mysql_joglo66_app');

        $this->artisan('migrate:fresh', ['--database' => 'mysql_joglo66_app', '--force' => true])
            ->assertExitCode(0);
    }

    protected function tearDownIsolatedSqliteDatabase(): void
    {
        if ($this->activeDatabaseConnection) {
            DB::disconnect($this->activeDatabaseConnection);
        }
        DB::disconnect('mysql_joglo66_app');
        if ($this->testDatabasePath !== null && file_exists($this->testDatabasePath)) {
            unlink($this->testDatabasePath);
        }
        $this->testDatabasePath = null;
    }
}
