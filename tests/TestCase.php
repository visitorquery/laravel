<?php

namespace VisitorQuery\Laravel\Tests;

use Illuminate\Support\Facades\Http;
use Orchestra\Testbench\TestCase as Orchestra;
use VisitorQuery\Laravel\VisitorQueryServiceProvider;

abstract class TestCase extends Orchestra
{
    protected const API = 'https://app.visitorquery.com/api/v1';

    protected function getPackageProviders($app): array
    {
        return [VisitorQueryServiceProvider::class];
    }

    protected function defineEnvironment($app): void
    {
        $app['config']->set('app.key', 'base64:'.base64_encode(str_repeat('k', 32)));
        $app['config']->set('visitorquery.api_key', 'dev-key');
        $app['config']->set('visitorquery.project_id', 'proj-1');
        $app['config']->set('visitorquery.public_key', 'public-key');
        $app['config']->set('visitorquery.webhook.private_key', 'private-key');
    }

    protected function setUp(): void
    {
        parent::setUp();

        // No test may reach the real service.
        Http::preventStrayRequests();
    }

    /** Fakes both result endpoints for session "sid". */
    protected function fakeScores(float $proxyVpn, float $bot, bool $checked = true): void
    {
        Http::fake([
            self::API.'/results/proj-1/*/general' => Http::response(['data' => ['scoreProxyVpn' => $proxyVpn, 'scoreBot' => $bot]]),
            self::API.'/results/proj-1/*' => Http::response(['data' => $checked ? [[
                'scoreProxyVpn' => $proxyVpn,
                'scoreBot' => $bot,
                'ipAddress' => '203.0.113.7',
                'createdAt' => '2026-12-25T10:00:00.000Z',
            ]] : []]),
        ]);
    }
}
