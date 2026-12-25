<?php

namespace VisitorQuery\Laravel\Tests;

use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use InvalidArgumentException;
use PHPUnit\Framework\Attributes\DataProvider;
use VisitorQuery\Laravel\Client;
use VisitorQuery\Laravel\Exceptions\ApiException;
use VisitorQuery\Laravel\Exceptions\ConfigurationException;
use VisitorQuery\Laravel\Exceptions\ConnectionException;
use VisitorQuery\Laravel\Facades\VisitorQuery;

class ClientTest extends TestCase
{
    public function test_score_sends_the_developer_key_and_maps_the_scores(): void
    {
        Http::fake(['*' => Http::response(['data' => ['scoreProxyVpn' => 0.97, 'scoreBot' => 0.03]])]);

        $score = VisitorQuery::api()->score('sid');

        $this->assertSame(0.97, $score->scoreProxyVpn);
        $this->assertSame(0.03, $score->scoreBot);
        Http::assertSent(fn (Request $r) => $r->method() === 'GET'
            && $r->url() === self::API.'/results/proj-1/sid/general'
            && $r->hasHeader('Authorization', 'Bearer dev-key'));
    }

    public function test_timeouts_are_applied_and_redirects_are_not_followed(): void
    {
        config(['visitorquery.timeout' => '3', 'visitorquery.connect_timeout' => '1']);
        $seen = null;
        Http::fake(function (Request $r, array $options) use (&$seen) {
            $seen = $options;

            return Http::response(['data' => ['scoreProxyVpn' => 0, 'scoreBot' => 0]]);
        });

        VisitorQuery::api()->score('sid');

        $this->assertEquals(3, $seen['timeout']);
        $this->assertEquals(1, $seen['connect_timeout']);
        $this->assertFalse($seen['allow_redirects']);
    }

    public function test_a_zero_timeout_is_refused(): void
    {
        config(['visitorquery.timeout' => 0]);

        $this->expectException(ConfigurationException::class);
        VisitorQuery::api();
    }

    public function test_results(): void
    {
        $this->fakeScores(0.5, 1);

        $results = VisitorQuery::api()->results('sid');

        $this->assertCount(1, $results);
        $this->assertSame('203.0.113.7', $results[0]->ipAddress);
        $this->assertSame(0.5, $results[0]->scoreProxyVpn);
        $this->assertSame(1.0, $results[0]->scoreBot);
        $this->assertSame('2026-12-25T10:00:00+00:00', $results[0]->createdAt->toIso8601String());
    }

    public function test_path_segments_are_encoded(): void
    {
        $this->fakeScores(0, 0);

        VisitorQuery::api()->results('a/b?c');

        Http::assertSent(fn (Request $r) => $r->url() === self::API.'/results/proj-1/a%2Fb%3Fc');
    }

    public function test_an_empty_session_id_is_refused(): void
    {
        $this->expectException(InvalidArgumentException::class);
        VisitorQuery::api()->results('');
    }

    public function test_project(): void
    {
        Http::fake([self::API.'/projects/other' => Http::response(['data' => [
            'id' => 'other', 'name' => 'Shop', 'apiKeyPublic' => 'pub', 'apiKeyPrivate' => 'priv',
            'domain' => 'shop.test', 'disabled' => false, 'createdAt' => '2026-01-02T03:04:05.000Z',
        ]])]);

        $project = VisitorQuery::api()->project('other');

        $this->assertSame(['other', 'Shop', 'shop.test', 'pub', 'priv', false], [
            $project->id, $project->name, $project->domain, $project->apiKeyPublic, $project->apiKeyPrivate, $project->disabled,
        ]);
        $this->assertSame(2026, $project->createdAt->year);
    }

    public function test_plan(): void
    {
        Http::fake([self::API.'/plan' => Http::response(['data' => [
            'id' => 'p', 'name' => 'Starter', 'description' => 'd', 'maxRps' => 2.5, 'maxProjects' => 3,
            'maxRequests' => 1000, 'expiresAt' => '2027-01-01T00:00:00.000Z', 'subscribedAt' => '2026-01-01T00:00:00.000Z',
            'unsubscribedAt' => null, 'status' => 'active',
        ]])]);

        $plan = VisitorQuery::api()->plan();

        $this->assertSame(['Starter', 2.5, 3, 1000, 'active', 2027, null], [
            $plan->name, $plan->maxRps, $plan->maxProjects, $plan->maxRequests, $plan->status, $plan->expiresAt->year, $plan->unsubscribedAt,
        ]);
    }

    public function test_no_plan(): void
    {
        Http::fake([self::API.'/plan' => Http::response('{}')]);

        $this->assertNull(VisitorQuery::api()->plan());
    }

    public function test_create_webhook(): void
    {
        Http::fake([self::API.'/projects/proj-1/webhooks' => Http::response(['data' => [
            'id' => 'wh', 'url' => 'https://shop.test/hook', 'type' => 'proxy_vpn_detect',
        ]])]);

        $this->assertSame('wh', VisitorQuery::api()->createWebhook('https://shop.test/hook')->id);
        Http::assertSent(fn (Request $r) => $r->method() === 'POST' && $r->isJson()
            && $r->data() === ['type' => 'proxy_vpn_detect', 'url' => 'https://shop.test/hook']);
    }

    public function test_delete_webhook(): void
    {
        Http::fake([self::API.'/projects/proj-1/webhooks/wh' => Http::response('{}')]);

        VisitorQuery::api()->deleteWebhook('wh');

        Http::assertSent(fn (Request $r) => $r->method() === 'DELETE' && $r->body() === '');
    }

    #[DataProvider('errorStatuses')]
    public function test_error_statuses_throw(int $status): void
    {
        Http::fake(['*' => Http::response(['message' => 'x'], $status)]);

        try {
            VisitorQuery::api()->score('sid');
            $this->fail('No exception.');
        } catch (ApiException $e) {
            $this->assertSame($status, $e->status);
            $this->assertStringNotContainsString('dev-key', (string) $e);
        }
    }

    public static function errorStatuses(): array
    {
        return [[302], [401], [404], [500], [503]];
    }

    #[DataProvider('badBodies')]
    public function test_unexpected_bodies_throw(string $body): void
    {
        Http::fake(['*' => Http::response($body)]);

        $this->expectException(ApiException::class);
        VisitorQuery::api()->score('sid');
    }

    public static function badBodies(): array
    {
        return [['<html>'], ['{}'], ['{"data":{"scoreBot":0}}'], ['{"data":{"scoreBot":"x","scoreProxyVpn":0}}']];
    }

    public function test_connection_failures_throw(): void
    {
        Http::fake(['*' => Http::failedConnection()]);

        $this->expectException(ConnectionException::class);
        VisitorQuery::api()->score('sid');
    }

    #[DataProvider('requiredSettings')]
    public function test_missing_settings_throw_without_a_request(string $setting): void
    {
        config([$setting => null]);
        Http::fake();

        try {
            app(Client::class)->score('sid');
            $this->fail('No exception.');
        } catch (ConfigurationException) {
            Http::assertNothingSent();
        }
    }

    public static function requiredSettings(): array
    {
        return [['visitorquery.api_key'], ['visitorquery.project_id']];
    }
}
