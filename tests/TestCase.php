<?php

namespace Tests;

use Illuminate\Foundation\Testing\DatabaseTruncation;
use Illuminate\Foundation\Testing\TestCase as BaseTestCase;
use Illuminate\Support\Facades\DB;

abstract class TestCase extends BaseTestCase
{
    use DatabaseTruncation;

    /**
     * Semua test memakai database MySQL khusus testing (db_joglo66_test),
     * bukan database aplikasi/dev (db_joglo66).
     */
    protected function refreshApplication()
    {
        parent::refreshApplication();

        $testDatabase = env('DB_DATABASE', 'db_joglo66_test');

        config([
            'database.default' => 'mysql',
            'database.connections.mysql.database' => $testDatabase,
            'database.connections.mysql_joglo66_app.database' => $testDatabase,
            'logging.default' => 'null',
        ]);

        DB::purge('mysql');
        DB::purge('mysql_joglo66_app');
    }
}
