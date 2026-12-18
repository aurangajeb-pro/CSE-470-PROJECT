<?php

namespace Tests;

use Illuminate\Foundation\Application;
use RuntimeException;

trait EnsuresIsolatedDatabase
{
    public function createApplication(): Application
    {
        $app = parent::createApplication();
        $message = 'Database tests require an uncached .env.testing and PostgreSQL jhutledgerbd_test on 127.0.0.1:5432.';
        $config = $app['config'];
        $database = $config->get('database.connections.pgsql');

        if (! $app->environment('testing') || $app->environmentFile() !== '.env.testing'
            || $app->configurationIsCached() || $config->get('database.default') !== 'pgsql'
            || $database['driver'] !== 'pgsql' || $database['host'] !== '127.0.0.1'
            || (string) $database['port'] !== '5432' || $database['database'] !== 'jhutledgerbd_test'
            || ! empty($database['url']) || isset($database['read']) || isset($database['write'])) {
            throw new RuntimeException($message);
        }

        try {
            $actualDatabase = $app['db']->connection()->getPdo()->query('SELECT current_database()')->fetchColumn();
        } catch (\PDOException) {
            throw new RuntimeException($message);
        }

        if ($actualDatabase !== 'jhutledgerbd_test') {
            throw new RuntimeException($message);
        }

        return $app;
    }
}
