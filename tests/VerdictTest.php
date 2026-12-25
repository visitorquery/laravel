<?php

namespace VisitorQuery\Laravel\Tests;

use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Route;
use PHPUnit\Framework\Attributes\DataProvider;
use VisitorQuery\Laravel\Enums\VerdictStatus;
use VisitorQuery\Laravel\Exceptions\ConfigurationException;
use VisitorQuery\Laravel\Facades\VisitorQuery;

class VerdictTest extends TestCase
{
    private const SESSION = ['visitorquery.session_id' => 'sid'];

    protected function defineRoutes($router): void
    {
        Route::middleware(['web', 'visitorquery'])->post('/checkout', fn () => 'ordered');
    }

    #[DataProvider('scores')]
    public function test_scores_are_compared_with_the_thresholds(float $proxy, float $bot, VerdictStatus $status, array $reasons): void
    {
        $this->fakeScores($proxy, $bot);

        $verdict = VisitorQuery::verdict('sid');

        $this->assertSame($status, $verdict->status);
        $this->assertSame($reasons, $verdict->reasons);
        $this->assertSame($reasons !== [], $verdict->isFlagged());
        $this->assertSame($reasons !== [], $verdict->shouldBlock);
        $this->assertSame([$proxy, $bot], [$verdict->scoreProxyVpn, $verdict->scoreBot]);
    }

    public static function scores(): array
    {
        return [
            'clean' => [0.89, 0.2, VerdictStatus::Clean, []],
            'proxy at threshold' => [0.9, 0.0, VerdictStatus::Flagged, ['proxy_vpn']],
            'bot at threshold' => [0.0, 0.9, VerdictStatus::Flagged, ['bot']],
            'both' => [1.0, 1.0, VerdictStatus::Flagged, ['proxy_vpn', 'bot']],
            'checked, zero' => [0.0, 0.0, VerdictStatus::Clean, []],
        ];
    }

    public function test_a_null_threshold_turns_a_detection_off(): void
    {
        config(['visitorquery.thresholds.bot' => null]);
        $this->fakeScores(0, 1);

        $this->assertSame(VerdictStatus::Clean, VisitorQuery::verdict('sid')->status);
    }

    public function test_zero_scores_without_results_mean_the_visitor_was_not_checked(): void
    {
        $this->fakeScores(0, 0, checked: false);

        $verdict = VisitorQuery::verdict('sid');

        $this->assertSame(VerdictStatus::Missing, $verdict->status);
        $this->assertFalse($verdict->shouldBlock);
        $this->assertNull($verdict->scoreBot);
    }

    public function test_the_verdict_is_fetched_once_per_request(): void
    {
        $this->fakeScores(0.95, 0);
        Route::middleware('web')->get('/twice', fn () => [
            VisitorQuery::verdict()->status, VisitorQuery::isFlagged(),
        ]);

        $this->withSession(self::SESSION)->get('/twice')->assertJson(['flagged', true]);
        Http::assertSentCount(1);

        $this->withSession(self::SESSION)->get('/twice');
        Http::assertSentCount(2);
    }

    public function test_a_verdict_for_a_given_session_id_is_always_fresh(): void
    {
        // A queue worker keeps the same request object for its whole life.
        Http::fake(['*' => Http::sequence()
            ->push(['data' => []])
            ->push(['data' => [['scoreBot' => 0, 'scoreProxyVpn' => 1, 'ipAddress' => '203.0.113.7', 'createdAt' => '2026-12-25T10:00:00.000Z']]]),
        ]);

        $this->assertSame(VerdictStatus::Missing, VisitorQuery::verdict('sid')->status);
        $this->assertSame(VerdictStatus::Flagged, VisitorQuery::verdict('sid')->status);
    }

    #[DataProvider('invalidSettings')]
    public function test_invalid_settings_throw(string $key, mixed $value): void
    {
        config([$key => $value]);
        $this->fakeScores(0.5, 0.5);

        $this->expectException(ConfigurationException::class);
        VisitorQuery::verdict('sid');
    }

    public static function invalidSettings(): array
    {
        return [
            ['visitorquery.thresholds.bot', 'high'],
            ['visitorquery.thresholds.bot', 90],
            ['visitorquery.on_unavailable', 'alow'],
            ['visitorquery.on_missing', null],
            ['visitorquery.api_key', null],
        ];
    }

    public function test_middleware_lets_clean_visitors_through(): void
    {
        $this->fakeScores(0.1, 0.1);

        $this->withSession(self::SESSION)->post('/checkout')->assertOk()->assertSee('ordered');
        Http::assertSent(fn ($r) => $r->url() === self::API.'/results/proj-1/sid');
    }

    public function test_middleware_blocks_flagged_visitors(): void
    {
        $this->fakeScores(0.95, 0);

        $this->withSession(self::SESSION)->post('/checkout')->assertForbidden();
        $this->withSession(self::SESSION)->postJson('/checkout')->assertForbidden()->assertJsonStructure(['message']);
    }

    public function test_a_visitor_without_a_session_id_is_missing_and_costs_no_request(): void
    {
        Http::fake();

        $this->post('/checkout')->assertOk();
        config(['visitorquery.on_missing' => 'block']);
        $this->post('/checkout')->assertForbidden();

        Http::assertNothingSent();
    }

    #[DataProvider('outages')]
    public function test_outages_follow_the_configured_policy(\Closure $response): void
    {
        Http::fake(['*' => $response]);
        Log::spy();

        $this->withSession(self::SESSION)->post('/checkout')->assertOk();
        config(['visitorquery.on_unavailable' => 'block']);
        $this->withSession(self::SESSION)->post('/checkout')->assertStatus(503);

        Log::shouldHaveReceived('warning')->twice();
        $this->assertSame(VerdictStatus::Unavailable, VisitorQuery::verdict('sid')->status);
    }

    public static function outages(): array
    {
        return [
            'timeout' => [fn ($request) => Http::failedConnection()($request)],
            'server error' => [fn () => Http::response('', 500)],
            'rejected key' => [fn () => Http::response(['message' => 'Unauthorised'], 401)],
            'not JSON' => [fn () => Http::response('<html>')],
        ];
    }

    public function test_every_ip_address_of_the_session_counts(): void
    {
        $this->fakeResults([['203.0.113.7', 0.1, 0.95], ['203.0.113.8', 0.97, 0], ['203.0.113.9', 0, 0]]);

        $verdict = VisitorQuery::verdict('sid');

        $this->assertSame([0.97, 0.95], [$verdict->scoreProxyVpn, $verdict->scoreBot]);
        $this->assertSame(['proxy_vpn', 'bot'], $verdict->reasons);
    }

    public function test_disabled(): void
    {
        config(['visitorquery.enabled' => false, 'visitorquery.api_key' => null, 'visitorquery.on_missing' => 'block']);
        Http::fake();

        $this->withSession(self::SESSION)->post('/checkout')->assertOk();
        $this->assertSame(VerdictStatus::Disabled, VisitorQuery::verdict()->status);
        Http::assertNothingSent();
    }
}
