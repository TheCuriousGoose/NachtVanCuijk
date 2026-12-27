<?php

namespace Tests\Unit;

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use RuntimeException;
use Tests\TestCase as ApplicationTestCase;

class TestDatabaseGuardTest extends TestCase
{
    #[DataProvider('safeConnections')]
    public function test_it_accepts_test_databases(array $connection): void
    {
        $this->expectNotToPerformAssertions();

        ApplicationTestCase::assertSafeTestDatabase($connection);
    }

    public static function safeConnections(): array
    {
        return [
            'memory' => [['driver' => 'sqlite', 'database' => ':memory:']],
            'temp file' => [['driver' => 'sqlite', 'database' => sys_get_temp_dir().'/nvc.sqlite']],
            'local sqlsrv test database' => [['driver' => 'sqlsrv', 'host' => '127.0.0.1', 'database' => 'nvc_test', 'url' => '']],
        ];
    }

    #[DataProvider('unsafeConnections')]
    public function test_it_refuses_anything_else(array $connection): void
    {
        $this->expectException(RuntimeException::class);

        ApplicationTestCase::assertSafeTestDatabase($connection);
    }

    public static function unsafeConnections(): array
    {
        return [
            'project sqlite file' => [['driver' => 'sqlite', 'database' => __DIR__.'/../../database/database.sqlite']],
            'real database name' => [['driver' => 'sqlsrv', 'host' => '127.0.0.1', 'database' => 'NachtVanCuijk']],
            'remote host' => [['driver' => 'sqlsrv', 'host' => 'db.example.com', 'database' => 'nvc_test']],
            'url override' => [['driver' => 'sqlsrv', 'host' => '127.0.0.1', 'database' => 'nvc_test', 'url' => 'sqlsrv://db.example.com/live']],
            'read write split' => [['driver' => 'mysql', 'host' => '127.0.0.1', 'database' => 'nvc_test', 'write' => ['host' => 'db.example.com']]],
            'nothing configured' => [[]],
        ];
    }
}
