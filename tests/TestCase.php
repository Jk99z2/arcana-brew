<?php

namespace Tests;

use Illuminate\Foundation\Testing\TestCase as BaseTestCase;
use RuntimeException;

abstract class TestCase extends BaseTestCase
{
    /**
     * Safety guard. Runs after the app has booted (so it sees the config Laravel will really
     * use) and before any trait like RefreshDatabase touches the database.
     *
     * Inside the container the real DB_CONNECTION=mysql lives in $_SERVER, which Laravel reads
     * before getenv(); phpunit.xml must override it with <server force="true">. If that ever
     * breaks, this stops the run instead of wiping the live database.
     */
    protected function setUpTraits()
    {
        $connection = config('database.default');
        $database = config("database.connections.{$connection}.database");

        if (! $this->app->runningUnitTests() || $connection !== 'sqlite' || $database !== ':memory:') {
            throw new RuntimeException(sprintf(
                'Refusing to run tests: env=%s, database=%s (%s). Tests must use sqlite :memory: '
                .'— check the <server force="true"> entries in phpunit.xml.',
                $this->app->environment(), $connection, $database,
            ));
        }

        return parent::setUpTraits();
    }
}
