<?php

namespace Tests\Unit;

use App\Providers\AppServiceProvider;
use Illuminate\Database\Eloquent\Model;
use Tests\TestCase;

class LazyLoadingTest extends TestCase
{
    public function test_lazy_loading_is_prevented(): void
    {
        $this->assertTrue(Model::preventsLazyLoading());
    }

    public function test_lazy_loading_is_prevented_in_production_too(): void
    {
        Model::preventLazyLoading(false);
        $this->app->detectEnvironment(fn (): string => 'production');

        (new AppServiceProvider($this->app))->boot();

        $this->assertTrue(Model::preventsLazyLoading());
    }
}
