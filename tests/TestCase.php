<?php

namespace Tests;

use Illuminate\Foundation\Testing\TestCase as BaseTestCase;

abstract class TestCase extends BaseTestCase
{
    /**
     * Conexiones de base de datos que deben quedar envueltas en la transacción de RefreshDatabase.
     *
     * @var list<string>
     */
    protected array $connectionsToTransact = ['sqlite'];

    protected function setUpTraits()
    {
        if (config('database.default') === 'sqlite') {
            $sqliteConfig = config('database.connections.sqlite');
            config([
                'database.connections.mysql' => $sqliteConfig,
                'database.connections.sucursal' => $sqliteConfig,
            ]);

            $db = $this->app['db'];
            $sqliteConnection = $db->connection('sqlite');

            $db->extend('sqlite_shared', fn () => $sqliteConnection);
            config([
                'database.connections.mysql.driver' => 'sqlite_shared',
                'database.connections.sucursal.driver' => 'sqlite_shared',
            ]);
            $db->purge('mysql');
            $db->purge('sucursal');
        }

        return parent::setUpTraits();
    }

    protected function setUp(): void
    {
        parent::setUp();

        $this->withoutVite();
    }
}