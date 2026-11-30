<?php

namespace Tests;

use Illuminate\Foundation\Application;
use Illuminate\Foundation\Testing\TestCase as BaseTestCase;
use RuntimeException;

abstract class TestCase extends BaseTestCase
{
    private const string TEST_DATABASE = 'todo_phpunit';

    public function createApplication(): Application
    {
        $app = parent::createApplication();

        // Предохранитель: RefreshDatabase стирает базу, поэтому прогон останавливается,
        // если phpunit.xml не направил тесты в отдельную тестовую базу.
        $connection = $app['config']->get('database.default');
        $database = $app['config']->get("database.connections.{$connection}.database");

        if ($connection !== 'pgsql' || $database !== self::TEST_DATABASE) {
            throw new RuntimeException(sprintf(
                'Tests must run against the pgsql database "%s", got the %s database "%s".',
                self::TEST_DATABASE,
                $connection,
                $database,
            ));
        }

        return $app;
    }
}
