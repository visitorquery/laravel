# VisitorQuery for Laravel

Detect visitors who hide behind proxies, residential proxies, VPNs or automation, and decide what your Laravel app does about them.

[VisitorQuery](https://visitorquery.com) scores each visitor's connection instead of looking the IP address up in a blocklist. This package adds the browser script to your pages, asks the VisitorQuery API for a verdict when a visitor does something that matters, and receives VisitorQuery's webhooks.

## Requirements

- PHP 8.2 or newer
- Laravel 12 or 13
- A VisitorQuery project whose domain is your site's domain

## Installation

```bash
composer require visitorquery/laravel
```

The service provider and the `VisitorQuery` facade are discovered automatically. Add your keys to `.env`:

```dotenv
VISITORQUERY_API_KEY=       # Developer API key, from your profile in the dashboard
VISITORQUERY_PROJECT_ID=    # from the project's page
VISITORQUERY_PUBLIC_KEY=    # the project's public API key
```

To change anything else, publish the config file:

```bash
php artisan vendor:publish --tag=visitorquery-config
```

## Quick start

**1. Check visitors.** Put the directive in your layout, before `</body>`:

```blade
@visitorquery
```

**2. Act on the verdict.** Add the middleware to the routes you want to protect:

```php
Route::post('/register', RegisterController::class)->middleware('visitorquery');
```

A flagged visitor gets a 403. Everyone else passes.

The check runs in the browser and takes a few seconds, so the directive must be on a page the visitor sees *before* the protected request, such as the page with the form. Protect the route that handles the form, not the page that shows it.

## Using the verdict yourself

Refusing isn't always right: some honest customers use a VPN. Read the verdict to decide case by case:

```php
use VisitorQuery\Laravel\Facades\VisitorQuery;

$verdict = VisitorQuery::verdict();

$order->update([
    'needs_review' => $verdict->isFlagged(),
    'proxy_score' => $verdict->scoreProxyVpn,
]);
```

| Property | Meaning |
|---|---|
| `status` | A `VerdictStatus`, see below |
| `scoreProxyVpn`, `scoreBot` | 0 to 1, or `null` when there are no scores |
| `reasons` | `proxy_vpn` and/or `bot` when flagged, otherwise empty |
| `shouldBlock` | What the middleware acts on: flagged, or no verdict while your config says `block` |
| `sessionId` | The VisitorQuery session ID |

| Status | Meaning |
|---|---|
| `Clean` | Every score is under its threshold |
| `Flagged` | A score reached its threshold |
| `Missing` | VisitorQuery has no result for this visitor |
| `Unavailable` | VisitorQuery could not be asked |
| `Disabled` | `VISITORQUERY_ENABLED` is false |

`VisitorQuery::isFlagged()` is a shortcut. The verdict is fetched once per request, however often you ask.

In a queued job there is no visitor, so pass the session ID you saved earlier:

```php
$sessionId = VisitorQuery::sessionId();          // in the request
$verdict = VisitorQuery::verdict($sessionId);    // in the job
```

> **A check still in progress looks clean.** For up to about ten seconds after the page loads, the API can report scores of 0 for a visitor whose check has not finished. If a wrong pass is expensive, look again later from a delayed job, or use the webhook.

## When there is no verdict

| Setting | Applies when | Default |
|---|---|---|
| `VISITORQUERY_ON_UNAVAILABLE` | VisitorQuery is down, too slow, rejects your key or answers with an error | `allow` |
| `VISITORQUERY_ON_MISSING` | The visitor was never checked: scripts blocked, or they acted before the check started | `allow` |

Set either to `block` to refuse instead. The middleware then answers 503 for unavailable and 403 for missing. Every unavailable verdict is logged as a warning.

A request waits at most 4 seconds for an answer and 2 for a connection (`VISITORQUERY_TIMEOUT`, `VISITORQUERY_CONNECT_TIMEOUT`). A verdict needs one API call, or two when both scores are 0, because the API gives the same answer for a clean visitor and an unknown one. Nothing is retried.

A missing key or an invalid setting is a mistake, not an outage: it throws a `ConfigurationException`, whatever these settings say.

## Settings

| Variable | Default | |
|---|---|---|
| `VISITORQUERY_ENABLED` | `true` | `false` turns off the script, verdicts and blocking. Webhooks are still received. |
| `VISITORQUERY_THRESHOLD_PROXY_VPN` | `0.9` | Flag at or above this score. `null` ignores it. |
| `VISITORQUERY_THRESHOLD_BOT` | `0.9` | Same, for bots |
| `VISITORQUERY_ENDPOINT` | | Your custom check endpoint, if you have one |
| `VISITORQUERY_BASE_URL` | `https://app.visitorquery.com/api/v1` | API address |
| `VISITORQUERY_PRIVATE_KEY` | | The project's private key; turns the webhook route on |
| `VISITORQUERY_WEBHOOK_PATH` | `visitorquery/webhook` | |

Checks only run on the project's own domain, so set `VISITORQUERY_ENABLED=false` for local development.

## Webhooks

VisitorQuery can call your app whenever a check looks suspicious. Set `VISITORQUERY_PRIVATE_KEY` to the **project's private API key** (not the Developer API key) and the package adds `POST /visitorquery/webhook`. Register its public URL in the dashboard, or once from `php artisan tinker`:

```php
VisitorQuery::api()->createWebhook(route('visitorquery.webhook'))->id;
```

Keep the ID: the API can delete a webhook but not list them. A project can have one webhook, so creating a second one fails with a 500.

Then listen for the event:

```php
use Illuminate\Contracts\Queue\ShouldQueue;
use VisitorQuery\Laravel\Events\DetectionReceived;

class FlagSuspiciousOrders implements ShouldQueue
{
    public function handle(DetectionReceived $event): void
    {
        if ($event->scoreProxyVpn >= 0.9) {
            Order::where('visitorquery_session', $event->sessionId)->update(['needs_review' => true]);
        }
    }
}
```

`sessionId` is what `VisitorQuery::sessionId()` returned for that visitor. The event also has `id`, `clientSessionId`, `ipAddress` and `scoreBot`.

- Webhooks start at a score of about 0.3, well below the default threshold, so compare the scores yourself.
- VisitorQuery does not retry a failed delivery. Queue your listener so that it can't fail one.
- Requests carry the private key as a Bearer token, which the package verifies. They are not signed. Use HTTPS, and ignore an `id` you have already handled.

To handle webhooks in your own controller, protect the route with `VisitorQuery\Laravel\Http\Middleware\VerifyWebhookToken`.

## API client

`VisitorQuery::api()` covers the [REST API](https://docs.visitorquery.com):

```php
$api = VisitorQuery::api();

$api->score($sessionId);        // SessionScore: scoreProxyVpn, scoreBot
$api->results($sessionId);      // list of DetectionResult, one per IP address
$api->project();                // Project, including its private key: don't log it
$api->plan();                   // Plan, or null
$api->createWebhook($url);      // Webhook: id, url, type
$api->deleteWebhook($id);
```

Unlike `verdict()`, these throw when something goes wrong: `ConnectionException` when the API can't be reached, `ApiException` (with a `status`) when it answers with an error, and `ConfigurationException`. All extend `VisitorQuery\Laravel\Exceptions\VisitorQueryException`.

## Good to know

- **Session ID.** The package keeps a random UUID in the Laravel session and gives that to VisitorQuery, never your Laravel session ID. It survives login and changes when you invalidate the session. Routes without a session (such as `routes/api.php`) have no visitor to look up, so `verdict()` is `Missing` there unless you pass an ID.
- **Full-page caching.** A cached page would hand one visitor's ID to everybody. Don't cache pages that contain `@visitorquery`.
- **Content security policy.** Allow scripts from `cdn.visitorquery.com` and connections to `*.visitorquery.com`. The nonce from `Vite::useCspNonce()` is added to both script tags.
- **Referrer policy.** The public key is tied to your domain through the `Referer` header, so `Referrer-Policy: no-referrer` stops the checks.
- **Nobody is flagged?** View the page source. If the script can't run, the directive leaves an HTML comment that says why.

## Testing your app

The package uses Laravel's HTTP client, so `Http::fake()` works:

```php
Http::fake([
    '*/results/*/general' => Http::response(['data' => ['scoreProxyVpn' => 0.97, 'scoreBot' => 0]]),
]);

$this->withSession(['visitorquery.session_id' => 'test'])
    ->post('/register')
    ->assertForbidden();
```

Or set `VISITORQUERY_ENABLED=false` in `phpunit.xml` to leave it out.

## Development

```bash
composer install
composer test
```

Without PHP on your machine: `docker run --rm -v "$PWD":/app -w /app composer:2 sh -c "composer install && composer test"`.

## License

MIT. See [LICENSE](LICENSE).
