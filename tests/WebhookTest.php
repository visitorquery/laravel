<?php

namespace VisitorQuery\Laravel\Tests;

use Illuminate\Support\Facades\Event;
use Illuminate\Testing\TestResponse;
use PHPUnit\Framework\Attributes\DataProvider;
use VisitorQuery\Laravel\Events\DetectionReceived;

class WebhookTest extends TestCase
{
    // The body lenses sends (lenses/lib/webhooks.go).
    private const PAYLOAD = [
        'type' => 'proxy_vpn_detect',
        'data' => [
            'id' => 'check-1',
            'client_session_id' => 'tab-1',
            'backend_session_id' => 'sid',
            'ip_address' => '203.0.113.7',
            'confidence' => ['bot' => 0, 'proxy_vpn' => 0.95],
        ],
    ];

    /** Like lenses: JSON body, no Accept header. */
    private function deliver(array $payload, ?string $token = 'private-key'): TestResponse
    {
        return $this->call('POST', '/visitorquery/webhook', server: array_filter([
            'CONTENT_TYPE' => 'application/json',
            'HTTP_AUTHORIZATION' => $token === null ? null : 'Bearer '.$token,
        ]), content: json_encode($payload));
    }

    protected function setUp(): void
    {
        parent::setUp();
        Event::fake([DetectionReceived::class]);
    }

    public function test_a_detection_becomes_an_event(): void
    {
        $this->deliver(self::PAYLOAD)->assertStatus(200);

        Event::assertDispatched(DetectionReceived::class, fn (DetectionReceived $e) => $e->id === 'check-1'
            && $e->sessionId === 'sid' && $e->clientSessionId === 'tab-1' && $e->ipAddress === '203.0.113.7'
            && $e->scoreProxyVpn === 0.95 && $e->scoreBot === 0.0);
    }

    public function test_a_score_may_be_left_out(): void
    {
        $payload = self::PAYLOAD;
        $payload['data']['confidence'] = ['bot' => 1];

        $this->deliver($payload)->assertStatus(200);

        Event::assertDispatched(DetectionReceived::class, fn ($e) => $e->scoreProxyVpn === 0.0 && $e->scoreBot === 1.0);
    }

    #[DataProvider('badTokens')]
    public function test_wrong_tokens_are_refused(?string $token): void
    {
        $this->deliver(self::PAYLOAD, $token)->assertUnauthorized();

        Event::assertNotDispatched(DetectionReceived::class);
    }

    public static function badTokens(): array
    {
        return [[null], ['wrong'], ['dev-key'], ['']];
    }

    public function test_the_middleware_refuses_everything_without_a_configured_key(): void
    {
        config(['visitorquery.webhook.private_key' => '']);

        $this->deliver(self::PAYLOAD, '')->assertUnauthorized();
        $this->deliver(self::PAYLOAD, null)->assertUnauthorized();
    }

    public function test_malformed_payloads_are_refused_without_a_redirect(): void
    {
        $this->deliver(['type' => 'proxy_vpn_detect'])->assertStatus(422);

        Event::assertNotDispatched(DetectionReceived::class);
    }

    public function test_unknown_types_are_acknowledged_and_ignored(): void
    {
        $this->deliver(['type' => 'something_new'])->assertStatus(200);

        Event::assertNotDispatched(DetectionReceived::class);
    }
}
