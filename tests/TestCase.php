<?php

namespace Tests;

use Illuminate\Foundation\Testing\TestCase as BaseTestCase;
use RuntimeException;

abstract class TestCase extends BaseTestCase
{
    /**
     * Refuse to run the suite against anything but the throwaway in-memory database.
     *
     * RefreshDatabase migrates and truncates whichever connection it is handed, and two things
     * can quietly hand it the real one: a cached config file (bootstrap/cache/config.php) is
     * read in place of the environment entirely, and phpunit.xml's <env> entries do not override
     * variables already present in the process environment. On 2026-09-24 a stale config cache
     * pointed the suite at the live Postgres database and a test run wiped it.
     *
     * This hook runs after the application is built but before setUpTraits() boots
     * RefreshDatabase, so a wrong connection is caught while the database is still untouched.
     */
    protected function refreshApplication(): void
    {
        parent::refreshApplication();

        $connection = (string) config('database.default');
        $database = (string) config("database.connections.{$connection}.database");

        if ($connection !== 'sqlite' || $database !== ':memory:') {
            throw new RuntimeException(
                "Refusing to run tests against connection [{$connection}] database [{$database}] — "
                .'the suite expects sqlite/:memory: and RefreshDatabase would wipe whatever it is given. '
                .'A cached config file overrides phpunit.xml: run `php artisan config:clear` and try again.'
            );
        }
    }
}
