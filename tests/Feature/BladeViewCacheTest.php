<?php

namespace Tests\Feature;

use Illuminate\Support\Facades\Artisan;
use Tests\TestCase;

class BladeViewCacheTest extends TestCase
{
    public function test_all_blade_views_compile_without_error(): void
    {
        $exitCode = Artisan::call('view:cache');

        $this->assertSame(0, $exitCode, Artisan::output());
    }
}
