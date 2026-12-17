<?php

namespace FNP\ElVisitor\Tests;

use FNP\ElVisitor\ElVisitorServiceProvider;
use Illuminate\Contracts\Config\Repository;
use Orchestra\Testbench\TestCase as OrchestraTestCase;

abstract class TestCase extends OrchestraTestCase
{
    protected function getPackageProviders($app): array
    {
        return [ElVisitorServiceProvider::class];
    }

    protected function defineEnvironment($app): void
    {
        tap($app['config'], function (Repository $config): void {
            $config->set('app.key', 'base64:' . base64_encode(str_repeat('x', 32)));
            $config->set('visitor', require __DIR__ . '/../config/visitor.php');
            $config->set('visitor.database_path', __DIR__ . '/../storage/app/visitor');
        });
    }
}
