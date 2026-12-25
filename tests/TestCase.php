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

    /**
     * Fakes both result endpoints the way the service answers: the session's
     * results carry the scores, while /general covers only the session-wide
     * checks and stays at 0 for most proxies and bots.
     */
    protected function fakeScores(float $proxyVpn, float $bot, bool $checked = true): void
    {
        $this->fakeResults($checked ? [['203.0.113.7', $proxyVpn, $bot]] : []);
    }

    /** @param list<array{string, float|int, float|int}> $results IP address, proxy/VPN score, bot score */
    protected function fakeResults(array $results): void
    {
        Http::fake([
            self::API.'/results/proj-1/*/general' => Http::response(['data' => ['scoreBot' => 0, 'scoreProxyVpn' => 0]]),
            self::API.'/results/proj-1/*' => Http::response(['data' => array_map(fn (array $result) => [
                'scoreBot' => $result[2],
                'scoreProxyVpn' => $result[1],
                'ipAddress' => $result[0],
                'createdAt' => '2026-12-25T10:00:00.000Z',
            ], $results)]),
        ]);
    }
}
