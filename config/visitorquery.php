<?php

return [

    /*
     * Master switch. When false the snippet is not rendered, no API call is
     * made for verdicts and the middleware lets everyone through. Handy for
     * local development, where the project's domain does not match.
     */
    'enabled' => env('VISITORQUERY_ENABLED', true),

    /*
     * The Developer API key of your account (profile > Developer API key).
     * Secret: used only from your server.
     */
    'api_key' => env('VISITORQUERY_API_KEY'),

    /*
     * The project's ID, and its public API key. The public key is printed in
     * the page and only works on the project's own domain.
     */
    'project_id' => env('VISITORQUERY_PROJECT_ID'),
    'public_key' => env('VISITORQUERY_PUBLIC_KEY'),

    'base_url' => env('VISITORQUERY_BASE_URL', 'https://app.visitorquery.com/api/v1'),

    /*
     * Check endpoint for the browser script, if you use a custom one.
     * Null means the script's default.
     */
    'endpoint' => env('VISITORQUERY_ENDPOINT'),

    /*
     * Seconds. A verdict can take up to two API calls.
     */
    'timeout' => env('VISITORQUERY_TIMEOUT', 4),
    'connect_timeout' => env('VISITORQUERY_CONNECT_TIMEOUT', 2),

    /*
     * A visitor is flagged when a score (0 to 1) reaches its threshold.
     * Null turns that detection off.
     */
    'thresholds' => [
        'proxy_vpn' => env('VISITORQUERY_THRESHOLD_PROXY_VPN', 0.9),
        'bot' => env('VISITORQUERY_THRESHOLD_BOT', 0.9),
    ],

    /*
     * What to do when there is no verdict: "allow" or "block".
     *
     * on_unavailable: VisitorQuery is down, too slow, or refused the request.
     * on_missing: the visitor was never checked (scripts blocked, or they
     *             acted before the check started).
     */
    'on_unavailable' => env('VISITORQUERY_ON_UNAVAILABLE', 'allow'),
    'on_missing' => env('VISITORQUERY_ON_MISSING', 'allow'),

    /*
     * Webhooks carry the project's private API key as a Bearer token. The
     * route exists only when the key is set.
     */
    'webhook' => [
        'private_key' => env('VISITORQUERY_PRIVATE_KEY'),
        'path' => env('VISITORQUERY_WEBHOOK_PATH', 'visitorquery/webhook'),
    ],

];
