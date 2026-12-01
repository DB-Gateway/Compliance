<?php

namespace Tests;

use Illuminate\Contracts\Auth\Authenticatable;
use Illuminate\Foundation\Application;
use Illuminate\Foundation\Testing\TestCase as BaseTestCase;
use RuntimeException;

abstract class TestCase extends BaseTestCase
{
    public function createApplication(): Application
    {
        $app = parent::createApplication();
        $connection = $app['db']->connection();
        if ($connection->getDriverName() !== 'sqlite' || $connection->getDatabaseName() !== ':memory:') {
            throw new RuntimeException('GW-CMS tests require an in-memory SQLite connection.');
        }

        return $app;
    }

    public function actingAs(Authenticatable $user, $guard = null)
    {
        parent::actingAs($user, $guard);

        // Switching test accounts simulates a fresh login with its own fingerprint.
        $guard = $guard ?? config('auth.defaults.guard');
        $this->withSession(['password_hash_'.$guard => auth()->guard($guard)->hashPasswordForCookie($user->getAuthPassword())]);

        return $this;
    }
}
