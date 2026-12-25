<?php

namespace VisitorQuery\Laravel\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * VisitorQuery does not sign webhooks: it sends the project's private API key
 * as a Bearer token. Refuses everything while no key is configured.
 */
class VerifyWebhookToken
{
    public function handle(Request $request, Closure $next): Response
    {
        $expected = (string) config('visitorquery.webhook.private_key');

        abort_unless($expected !== '' && hash_equals($expected, (string) $request->bearerToken()), 401);

        return $next($request);
    }
}
