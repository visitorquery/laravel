<?php

namespace VisitorQuery\Laravel;

use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Vite;
use Illuminate\Support\HtmlString;
use Illuminate\Support\Str;
use VisitorQuery\Laravel\Data\DetectionResult;
use VisitorQuery\Laravel\Data\Verdict;
use VisitorQuery\Laravel\Enums\VerdictStatus;
use VisitorQuery\Laravel\Exceptions\ConfigurationException;
use VisitorQuery\Laravel\Exceptions\VisitorQueryException;

class VisitorQuery
{
    private const SCRIPT_URL = 'https://cdn.visitorquery.com/visitorquery.js';

    private const SESSION_KEY = 'visitorquery.session_id';

    private const VERDICT = 'visitorquery.verdict';

    public function __construct(private readonly Client $client) {}

    /** The REST API client. */
    public function api(): Client
    {
        return $this->client;
    }

    /**
     * The visitor's VisitorQuery session ID, created on first use. It is a
     * random value kept in the Laravel session, never the Laravel session ID.
     * Null when the request has no session.
     */
    public function sessionId(): ?string
    {
        if (! request()->hasSession()) {
            return null;
        }

        if (($id = $this->existingSessionId()) === null) {
            request()->session()->put(self::SESSION_KEY, $id = (string) Str::uuid());
        }

        return $id;
    }

    /**
     * What VisitorQuery knows about the current visitor, asked once per
     * request, or about another session ID, asked every time. An API failure is
     * a verdict too (Unavailable); only a configuration mistake throws.
     */
    public function verdict(?string $sessionId = null): Verdict
    {
        if (! config('visitorquery.enabled')) {
            return new Verdict(VerdictStatus::Disabled);
        }

        // Not remembered: a queue worker keeps one request for its whole life,
        // so a later job would get the answer of an earlier one.
        if ($sessionId !== null) {
            return $sessionId === '' ? $this->missing(null) : $this->fetchVerdict($sessionId);
        }

        if (($sessionId = $this->existingSessionId()) === null) {
            return $this->missing(null);
        }

        $verdict = request()->attributes->get(self::VERDICT);

        if (! $verdict instanceof Verdict || $verdict->sessionId !== $sessionId) {
            request()->attributes->set(self::VERDICT, $verdict = $this->fetchVerdict($sessionId));
        }

        return $verdict;
    }

    /** Whether the current visitor's scores reached a threshold. */
    public function isFlagged(): bool
    {
        return $this->verdict()->isFlagged();
    }

    /** The script tags that check the visitor. Also available as @visitorquery. */
    public function snippet(): HtmlString
    {
        if (! config('visitorquery.enabled')) {
            return new HtmlString('');
        }

        // A comment, not an exception: layouts are also used by error pages,
        // which often have no session.
        if (! config('visitorquery.public_key')) {
            return new HtmlString('<!-- VisitorQuery: VISITORQUERY_PUBLIC_KEY is not set -->');
        }

        if (($sessionId = $this->sessionId()) === null) {
            return new HtmlString('<!-- VisitorQuery: this request has no session -->');
        }

        $options = json_encode(array_filter([
            'ApiKey' => config('visitorquery.public_key'),
            'SessionId' => $sessionId,
            'Endpoint' => config('visitorquery.endpoint'),
        ]), JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_THROW_ON_ERROR);

        $nonce = ($value = Vite::cspNonce()) ? ' nonce="'.e($value).'"' : '';
        $src = self::SCRIPT_URL;

        return new HtmlString(<<<HTML
            <script src="{$src}"{$nonce}></script>
            <script{$nonce}>window.addEventListener('load', function () { if (window.VisitorQuery) window.VisitorQuery.run({$options}); });</script>
            HTML);
    }

    private function existingSessionId(): ?string
    {
        $id = request()->hasSession() ? request()->session()->get(self::SESSION_KEY) : null;

        return is_string($id) ? $id : null;
    }

    private function fetchVerdict(string $sessionId): Verdict
    {
        // Read the settings first, so a mistake shows up at once and not only
        // when the service is down.
        $thresholds = [
            'proxy_vpn' => $this->threshold('proxy_vpn'),
            'bot' => $this->threshold('bot'),
        ];
        $blockUnavailable = $this->blocksOn('on_unavailable');
        $this->blocksOn('on_missing');

        try {
            // Not score(): it leaves out most checks, so it reads 0 for a visitor
            // on a known VPN.
            $results = $this->client->results($sessionId);
        } catch (ConfigurationException $e) {
            throw $e;
        } catch (VisitorQueryException $e) {
            Log::warning('VisitorQuery verdict unavailable: '.$e->getMessage(), ['blocked' => $blockUnavailable]);

            return new Verdict(VerdictStatus::Unavailable, $blockUnavailable, $sessionId);
        }

        if ($results === []) {
            return $this->missing($sessionId);
        }

        return $this->classify($results, $thresholds, $sessionId);
    }

    /**
     * @param  non-empty-list<DetectionResult>  $results  one per IP address; the worst one counts
     * @param  array{proxy_vpn: ?float, bot: ?float}  $thresholds
     */
    private function classify(array $results, array $thresholds, string $sessionId): Verdict
    {
        $scoreProxyVpn = max(array_map(fn (DetectionResult $result) => $result->scoreProxyVpn, $results));
        $scoreBot = max(array_map(fn (DetectionResult $result) => $result->scoreBot, $results));
        $reasons = [];

        if ($thresholds['proxy_vpn'] !== null && $scoreProxyVpn >= $thresholds['proxy_vpn']) {
            $reasons[] = 'proxy_vpn';
        }

        if ($thresholds['bot'] !== null && $scoreBot >= $thresholds['bot']) {
            $reasons[] = 'bot';
        }

        return new Verdict(
            $reasons ? VerdictStatus::Flagged : VerdictStatus::Clean,
            $reasons !== [],
            $sessionId,
            $scoreProxyVpn,
            $scoreBot,
            $reasons,
        );
    }

    private function missing(?string $sessionId): Verdict
    {
        return new Verdict(VerdictStatus::Missing, $this->blocksOn('on_missing'), $sessionId);
    }

    private function threshold(string $name): ?float
    {
        $value = config("visitorquery.thresholds.{$name}");

        if ($value === null || $value === '') {
            return null;
        }

        if (! is_numeric($value) || $value <= 0 || $value > 1) {
            throw new ConfigurationException("visitorquery.thresholds.{$name} must be above 0 and at most 1, or null.");
        }

        return (float) $value;
    }

    private function blocksOn(string $setting): bool
    {
        return match (config("visitorquery.{$setting}")) {
            'allow' => false,
            'block' => true,
            default => throw new ConfigurationException("visitorquery.{$setting} must be \"allow\" or \"block\"."),
        };
    }
}
