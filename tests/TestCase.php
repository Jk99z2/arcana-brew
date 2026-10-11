<?php

namespace Tests;

use Illuminate\Foundation\Testing\TestCase as BaseTestCase;
use RuntimeException;

abstract class TestCase extends BaseTestCase
{
    /** The only MySQL target the suite may ever run on (phpunit.mysql.xml). */
    private const MYSQL_TEST_HOST = 'mysql-test';

    private const MYSQL_TEST_DATABASE = 'arcana_test';

    /**
     * Safety guard. Runs after the app has booted (so it sees the config Laravel will really
     * use) and before any trait like RefreshDatabase touches the database.
     *
     * Inside the container the real DB_CONNECTION=mysql lives in $_SERVER, which Laravel reads
     * before getenv(); phpunit.xml must override it with <server force="true">. If that ever
     * breaks, this stops the run instead of wiping the live database.
     *
     * Allowed:
     * - the default run (phpunit.xml): sqlite :memory:, nothing else;
     * - the MySQL run (phpunit.mysql.xml): only with ARCANA_TEST_DB=mysql, and only the
     *   throwaway server mysql-test / database arcana_test, never the production db service.
     */
    protected function setUpTraits()
    {
        $connection = config('database.default');
        $database = config("database.connections.{$connection}.database");
        $host = config("database.connections.{$connection}.host");

        $sqliteRun = $connection === 'sqlite' && $database === ':memory:';
        $mysqlRun = env('ARCANA_TEST_DB') === 'mysql'
            && $connection === 'mysql'
            && $host === self::MYSQL_TEST_HOST
            && $database === self::MYSQL_TEST_DATABASE;

        if (! $this->app->runningUnitTests() || ! ($sqliteRun || $mysqlRun)) {
            throw new RuntimeException(sprintf(
                'Refusing to run tests: env=%s, connection=%s, host=%s, database=%s. Tests run on sqlite :memory: '
                .'(phpunit.xml) or, with phpunit.mysql.xml, only on %s/%s.',
                $this->app->environment(), $connection, $host ?? '-', $database,
                self::MYSQL_TEST_HOST, self::MYSQL_TEST_DATABASE,
            ));
        }

        return parent::setUpTraits();
    }
}
