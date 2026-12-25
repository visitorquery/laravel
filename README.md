# VisitorQuery for Laravel

Detect visitors who hide behind proxies, residential proxies, VPNs or automation, and decide what your Laravel app does about them.

[VisitorQuery](https://visitorquery.com) scores each visitor's connection instead of looking the IP address up in a blocklist. This package adds the browser script to your pages, asks the VisitorQuery API for a verdict when a visitor does something that matters, and receives VisitorQuery's webhooks.

## Requirements

- PHP 8.2 or newer
- Laravel 12 or 13
- A VisitorQuery project whose domain is your site's domain (subdomains work too)

The [full guide](https://docs.visitorquery.com/integrations/laravel) has a longer walkthrough, testing and troubleshooting.

## Installation

```bash
composer require visitorquery/laravel
```

The service provider and the `VisitorQuery` facade are discovered automatically. Add your keys to `.env`:

```dotenv
VISITORQUERY_API_KEY=       # dashboard: profile menu > Developer API key
VISITORQUERY_PROJECT_ID=    # on the project's page, in brackets after its name
VISITORQUERY_PUBLIC_KEY=    # project settings icon > Setup instructions > Public key
```

To change anything else, publish the config file:

```bash
php artisan vendor:publish --tag=visitorquery-config
```

## Quick start

**1. Check visitors.** Put the directive on the page that shows your form, before `</body>`:

```blade
@visitorquery
```

**2. Act on the verdict.** Add the middleware to the routes you want to protect:

```php
Route::post('/register', RegisterController::class)->middleware('visitorquery');
```

A flagged visitor gets a 403. Everyone else passes.

The check runs in the browser after the page loads, so protect the route that handles the form, not the page that shows it. Every page load with the directive runs a new check and counts towards your plan, so add it where you need it rather than to every page.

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
| `Clean` | Every score is under its threshold, or the check has not finished |
| `Flagged` | A score reached its threshold |
| `Missing` | VisitorQuery has no result for this visitor |
| `Unavailable` | VisitorQuery could not be asked |
| `Disabled` | `VISITORQUERY_ENABLED` is false |

`VisitorQuery::isFlagged()` is a shortcut. The current visitor's verdict is fetched once per request, however often you ask.

In a queued job there is no visitor, so pass the session ID you saved earlier. With an ID, every call asks the API again:

```php
$sessionId = VisitorQuery::sessionId();          // in the request
$verdict = VisitorQuery::verdict($sessionId);    // in the job
```

> **An unfinished check looks clean.** A check takes about five seconds, and sometimes up to ten. Until it finishes, the scores are 0. Every page load with the directive starts a new check, so a visitor who was already flagged reads as clean again for a few seconds after a reload. If a wrong pass is expensive, ask again from a job delayed by 15 seconds, or use the webhook.

## When there is no verdict

| Setting | Applies when | Default |
|---|---|---|
| `VISITORQUERY_ON_UNAVAILABLE` | VisitorQuery is down, too slow, rejects your key or answers with an error | `allow` |
| `VISITORQUERY_ON_MISSING` | The visitor was never checked: scripts blocked, or they acted before the check started | `allow` |

Set either to `block` to refuse instead. The middleware then answers 503 for unavailable and 403 for missing. Every unavailable verdict is logged as a warning.

A request waits at most 4 seconds for an answer and 2 for a connection (`VISITORQUERY_TIMEOUT`, `VISITORQUERY_CONNECT_TIMEOUT`). A verdict takes one API call. Nothing is retried.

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

A verdict uses the highest scores among the session's IP addresses.

## Webhooks

VisitorQuery can call your app whenever a check looks suspicious. Set `VISITORQUERY_PRIVATE_KEY` to the **project's private API key** (not the Developer API key) and the package adds `POST /visitorquery/webhook`. Register its public URL in the dashboard, or once from `php artisan tinker`:

```php
VisitorQuery::api()->createWebhook(route('visitorquery.webhook'))->id;
```

Keep the ID: the API can delete a webhook but not list them. A project can have one webhook, so creating a second one fails with a 500. Register it before you go live: VisitorQuery picks up project changes only after about ten minutes without checks, which can take much longer on a busy site.

Then listen for the event:

```php
namespace App\Listeners;

use App\Models\User;
use Illuminate\Contracts\Queue\ShouldQueue;
use VisitorQuery\Laravel\Events\DetectionReceived;

class MarkSignupForReview implements ShouldQueue
{
    public function handle(DetectionReceived $event): void
    {
        if ($event->scoreProxyVpn >= 0.9 || $event->scoreBot >= 0.9) {
            User::where('visitorquery_session', $event->sessionId)
                ->update(['needs_review' => true]);
        }
    }
}
```

`sessionId` is what `VisitorQuery::sessionId()` returned for that visitor. The event also has `id`, `clientSessionId`, `ipAddress` and `scoreBot`.

- Webhooks start at a score of about 0.3, well below the default threshold, so compare the scores yourself.
- VisitorQuery does not retry a failed delivery. Queue your listener so that it can't fail one.
- The dashboard's **Send test request** button does not work with this route: it sends from your browser, and its sample data has a different format. The [guide](https://docs.visitorquery.com/integrations/laravel#webhooks) has a `curl` command instead.
- Requests carry the private key as a Bearer token, which the package verifies. They are not signed. Use HTTPS, and ignore an `id` you have already handled.

To handle webhooks in your own controller, protect the route with `VisitorQuery\Laravel\Http\Middleware\VerifyWebhookToken`.

## API client

`VisitorQuery::api()` covers the [REST API](https://docs.visitorquery.com):

```php
$api = VisitorQuery::api();

$api->results($sessionId);      // list of DetectionResult, one per IP address; what verdict() uses
$api->score($sessionId);        // SessionScore: only the checks that compare a whole session, so 0 for most proxies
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
config([
    'visitorquery.enabled' => true,
    'visitorquery.api_key' => 'test',
    'visitorquery.project_id' => 'test',
]);

Http::fake([
    '*/api/v1/results/*' => Http::response(['data' => [[
        'ipAddress' => '203.0.113.7',
        'scoreProxyVpn' => 0.97,
        'scoreBot' => 0,
        'createdAt' => '2026-01-01T00:00:00Z',
    ]]]),
]);

$this->withSession(['visitorquery.session_id' => 'test'])
    ->post('/register')
    ->assertForbidden();
```

Set `VISITORQUERY_ENABLED=false` in `phpunit.xml` to leave the package out of all other tests.

## Development

The main repository is [gitlab.com/visitorquery/laravel](https://gitlab.com/visitorquery/laravel), mirrored on [GitHub](https://github.com/visitorquery/laravel).

```bash
composer install
composer test
```

Without PHP on your machine: `docker run --rm -v "$PWD":/app -w /app composer:2 sh -c "composer install && composer test"`.

## License

MIT. See [LICENSE](LICENSE).
