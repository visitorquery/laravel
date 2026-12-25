<?php

namespace VisitorQuery\Laravel;

use GuzzleHttp\Exception\TransferException;
use Illuminate\Http\Client\ConnectionException as HttpConnectionException;
use Illuminate\Support\Facades\Http;
use UnexpectedValueException;
use VisitorQuery\Laravel\Data\DetectionResult;
use VisitorQuery\Laravel\Data\Plan;
use VisitorQuery\Laravel\Data\Project;
use VisitorQuery\Laravel\Data\SessionScore;
use VisitorQuery\Laravel\Data\Webhook;
use VisitorQuery\Laravel\Exceptions\ApiException;
use VisitorQuery\Laravel\Exceptions\ConfigurationException;
use VisitorQuery\Laravel\Exceptions\ConnectionException;

/**
 * The VisitorQuery REST API (https://docs.visitorquery.com). Every method
 * throws a VisitorQueryException when it can't return a real answer.
 */
class Client
{
    public function __construct(
        #[\SensitiveParameter] private readonly ?string $apiKey,
        private readonly ?string $projectId,
        private readonly string $baseUrl,
        private readonly float $timeout,
        private readonly float $connectTimeout,
    ) {
        // Guzzle reads 0 as "wait forever".
        if ($timeout <= 0 || $connectTimeout <= 0) {
            throw new ConfigurationException('visitorquery.timeout and visitorquery.connect_timeout must be above 0.');
        }
    }

    /**
     * The session-wide scores (the API's "general" endpoint). They cover only
     * the checks that compare a whole session, such as an IP address changing
     * country, and are 0 for a session VisitorQuery has never seen. To judge a
     * visitor use results(), as VisitorQuery::verdict() does.
     */
    public function score(string $sessionId): SessionScore
    {
        return $this->read(
            $this->get($this->sessionPath($sessionId).'/general'),
            SessionScore::fromArray(...),
        );
    }

    /**
     * The results of the session's latest browser tab, one per IP address with
     * the lowest scores seen for it. Empty when the visitor was never checked.
     * A check that is still running already has a result, with scores of 0.
     *
     * @return list<DetectionResult>
     */
    public function results(string $sessionId): array
    {
        return $this->read(
            $this->get($this->sessionPath($sessionId)),
            fn (mixed $data) => is_array($data)
                ? array_map(DetectionResult::fromArray(...), array_values($data))
                : throw new UnexpectedValueException('Expected a list.'),
        );
    }

    /** The configured project, or another one of the same account. */
    public function project(?string $projectId = null): Project
    {
        return $this->read($this->get($this->projectPath($projectId)), Project::fromArray(...));
    }

    /** The account's plan, or null when it has none. */
    public function plan(): ?Plan
    {
        $data = $this->get('plan');

        return $data === null ? null : $this->read($data, Plan::fromArray(...));
    }

    /**
     * Registers a webhook for the configured project. The API has no way to
     * list webhooks, so keep the returned ID if you may want to delete it.
     */
    public function createWebhook(string $url, string $type = Webhook::PROXY_VPN_DETECT): Webhook
    {
        return $this->read(
            $this->send('POST', $this->projectPath().'/webhooks', ['type' => $type, 'url' => $url]),
            Webhook::fromArray(...),
        );
    }

    /** Succeeds even when the webhook does not exist: the API doesn't say. */
    public function deleteWebhook(string $webhookId): void
    {
        $this->send('DELETE', $this->projectPath().'/webhooks/'.$this->segment($webhookId, 'webhook ID'));
    }

    private function sessionPath(string $sessionId): string
    {
        return 'results/'.$this->segment($this->configuredProject(), 'project ID')
            .'/'.$this->segment($sessionId, 'session ID');
    }

    private function projectPath(?string $projectId = null): string
    {
        return 'projects/'.$this->segment($projectId ?? $this->configuredProject(), 'project ID');
    }

    private function configuredProject(): string
    {
        return $this->projectId ?: throw new ConfigurationException('Set VISITORQUERY_PROJECT_ID to your project\'s ID.');
    }

    private function segment(string $value, string $name): string
    {
        if (in_array($value, ['', '.', '..'], true)) {
            throw new \InvalidArgumentException("Invalid {$name}.");
        }

        return rawurlencode($value);
    }

    private function get(string $path): mixed
    {
        return $this->send('GET', $path);
    }

    /**
     * @param  array<string, string>  $json
     * @return mixed the response's "data" member
     */
    private function send(string $method, string $path, array $json = []): mixed
    {
        if (! $this->apiKey) {
            throw new ConfigurationException('Set VISITORQUERY_API_KEY to your Developer API key.');
        }

        try {
            $response = Http::withToken($this->apiKey)
                ->acceptJson()
                ->withUserAgent('VisitorQuery-Laravel')
                ->timeout($this->timeout)
                ->connectTimeout($this->connectTimeout)
                ->withoutRedirecting()
                ->send($method, rtrim($this->baseUrl, '/').'/'.$path, $json ? ['json' => $json] : []);
        } catch (HttpConnectionException|TransferException $e) {
            throw new ConnectionException('Could not reach the VisitorQuery API.', previous: $e);
        }

        if ($response->status() !== 200) {
            throw new ApiException(match ($response->status()) {
                401 => 'VisitorQuery rejected the Developer API key.',
                404 => 'VisitorQuery could not find that project for this Developer API key.',
                default => "The VisitorQuery API answered with status {$response->status()}.",
            }, $response->status());
        }

        $body = $response->json();

        return is_array($body)
            ? $body['data'] ?? null
            : throw new ApiException('The VisitorQuery API did not answer with JSON.', 200);
    }

    /**
     * @template T
     *
     * @param  callable(mixed): T  $map
     * @return T
     */
    private function read(#[\SensitiveParameter] mixed $data, callable $map): mixed
    {
        try {
            return $map($data);
        } catch (UnexpectedValueException $e) {
            throw new ApiException('Unexpected VisitorQuery API response: '.$e->getMessage(), 200);
        }
    }
}
