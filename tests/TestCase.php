<?php

namespace Tests;

use Illuminate\Contracts\Auth\Authenticatable;
use Illuminate\Foundation\Testing\TestCase as BaseTestCase;

abstract class TestCase extends BaseTestCase
{
    public function actingAs(Authenticatable $user, $guard = null)
    {
        parent::actingAs($user, $guard);

        // Switching test accounts simulates a fresh login with its own fingerprint.
        $guard = $guard ?? config('auth.defaults.guard');
        $this->withSession(['password_hash_'.$guard => auth()->guard($guard)->hashPasswordForCookie($user->getAuthPassword())]);

        return $this;
    }
}
