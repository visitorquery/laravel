<?php

namespace VisitorQuery\Laravel\Tests;

use Illuminate\Support\Facades\Route;
use Illuminate\Support\ServiceProvider;
use VisitorQuery\Laravel\Facades\VisitorQuery;
use VisitorQuery\Laravel\VisitorQueryServiceProvider;

class ServiceProviderTest extends TestCase
{
    protected function defineEnvironment($app): void
    {
        // Nothing set: a fresh install.
    }

    public function test_there_is_no_webhook_route_without_a_key(): void
    {
        $this->assertFalse(Route::has('visitorquery.webhook'));
        $this->postJson('/visitorquery/webhook')->assertNotFound();
    }

    public function test_defaults(): void
    {
        $this->assertSame('allow', config('visitorquery.on_unavailable'));
        $this->assertSame('allow', config('visitorquery.on_missing'));
        $this->assertSame(0.9, config('visitorquery.thresholds.bot'));
        $this->assertSame('https://app.visitorquery.com/api/v1', config('visitorquery.base_url'));
    }

    public function test_the_config_is_publishable(): void
    {
        $paths = ServiceProvider::pathsToPublish(VisitorQueryServiceProvider::class, 'visitorquery-config');

        $this->assertSame([config_path('visitorquery.php')], array_values($paths));
        $this->assertFileExists(array_key_first($paths));
    }

    public function test_composer_json_registers_the_provider_and_the_facade(): void
    {
        $laravel = json_decode(file_get_contents(__DIR__.'/../composer.json'), true)['extra']['laravel'];

        $this->assertSame([VisitorQueryServiceProvider::class], $laravel['providers']);
        $this->assertSame(['VisitorQuery' => VisitorQuery::class], $laravel['aliases']);
    }
}
