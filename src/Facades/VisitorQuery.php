<?php

namespace VisitorQuery\Laravel\Facades;

use Illuminate\Support\Facades\Facade;

/**
 * @method static \VisitorQuery\Laravel\Client api()
 * @method static string|null sessionId()
 * @method static \VisitorQuery\Laravel\Data\Verdict verdict(?string $sessionId = null)
 * @method static bool isFlagged()
 * @method static \Illuminate\Support\HtmlString snippet()
 *
 * @see \VisitorQuery\Laravel\VisitorQuery
 */
class VisitorQuery extends Facade
{
    /** Resolve every time, so config changes at runtime are picked up. */
    protected static $cached = false;

    protected static function getFacadeAccessor(): string
    {
        return \VisitorQuery\Laravel\VisitorQuery::class;
    }
}
