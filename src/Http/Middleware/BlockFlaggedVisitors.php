<?php

namespace VisitorQuery\Laravel\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;
use VisitorQuery\Laravel\Enums\VerdictStatus;
use VisitorQuery\Laravel\VisitorQuery;

/** Registered as "visitorquery". Answers 403, or 503 when VisitorQuery is unavailable. */
class BlockFlaggedVisitors
{
    public function __construct(private readonly VisitorQuery $visitorQuery) {}

    public function handle(Request $request, Closure $next): Response
    {
        $verdict = $this->visitorQuery->verdict();

        if ($verdict->shouldBlock) {
            $verdict->status === VerdictStatus::Unavailable
                ? abort(503, 'We could not verify your connection. Please try again in a moment.')
                : abort(403, 'We could not verify your connection. If you are using a VPN or proxy, please turn it off and try again.');
        }

        return $next($request);
    }
}
