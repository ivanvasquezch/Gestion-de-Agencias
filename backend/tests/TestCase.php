<?php

namespace Tests;

use Illuminate\Foundation\Application;
use Illuminate\Foundation\Testing\TestCase as BaseTestCase;
use LogicException;

abstract class TestCase extends BaseTestCase
{
    public function createApplication(): Application
    {
        $app = parent::createApplication();
        $connection = $app['config']->get('database.connections.'.$app['config']->get('database.default'));

        if (! $app->environment('testing') || $app['config']->get('database.default') !== 'mariadb'
            || $connection['database'] !== 'ga_pruebas' || $connection['username'] !== 'ga_test'
            || $connection['host'] !== '127.0.0.1' || (int) $connection['port'] !== 3307) {
            throw new LogicException('La suite solo puede usar ga_pruebas con ga_test en 127.0.0.1:3307.');
        }

        return $app;
    }
}
