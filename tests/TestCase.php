<?php

namespace Tests;

use Illuminate\Foundation\Testing\TestCase as BaseTestCase;
use Illuminate\Http\Request;
use RuntimeException;

abstract class TestCase extends BaseTestCase
{
    /**
     * A test that acts as production leaves the trusted hosts on the request class, which outlives
     * the application of that test.
     */
    protected function tearDown(): void
    {
        Request::setTrustedHosts([]);

        parent::tearDown();
    }

    /** Runs before RefreshDatabase and DatabaseMigrations touch any database. */
    protected function setUpTraits()
    {
        // Never import from a real old database that .env may point to.
        config(['database.legacy_connection' => null]);
        // Never send real mail, whatever .env or the process environment say.
        config(['mail.default' => 'array']);

        static::assertSafeTestDatabase((array) config('database.connections.'.config('database.default')));

        return parent::setUpTraits();
    }

    /**
     * One test sends several requests to one application. Like a real request, each starts with nothing
     * remembered by the scoped services.
     */
    public function call($method, $uri, $parameters = [], $cookies = [], $files = [], $server = [], $content = null)
    {
        $this->app->forgetScopedInstances();

        return parent::call($method, $uri, $parameters, $cookies, $files, $server, $content);
    }

    /**
     * Tests drop all tables, so only an in-memory or temporary sqlite database, or a database
     * whose name ends in _test on 127.0.0.1, is allowed.
     *
     * @param  array<string, mixed>  $connection
     *
     * @throws RuntimeException
     */
    public static function assertSafeTestDatabase(array $connection): void
    {
        $database = (string) ($connection['database'] ?? '');

        $safe = empty($connection['url']) && ! isset($connection['read']) && ! isset($connection['write']);

        if (($connection['driver'] ?? null) === 'sqlite') {
            $directory = realpath(dirname($database));
            $temp = realpath(sys_get_temp_dir());

            $safe = $safe && ($database === ':memory:'
                || ($directory !== false && $temp !== false && str_starts_with($directory.DIRECTORY_SEPARATOR, $temp.DIRECTORY_SEPARATOR)));
        } else {
            $safe = $safe && ($connection['host'] ?? null) === '127.0.0.1' && str_ends_with($database, '_test');
        }

        if (! $safe) {
            throw new RuntimeException("Refusing to run tests against database [{$database}]: use in-memory sqlite or a *_test database on 127.0.0.1.");
        }
    }
}
