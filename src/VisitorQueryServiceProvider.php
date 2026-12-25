<?php

namespace VisitorQuery\Laravel;

use Illuminate\Routing\Router;
use Illuminate\Support\Facades\Blade;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\ServiceProvider;
use VisitorQuery\Laravel\Http\Controllers\WebhookController;
use VisitorQuery\Laravel\Http\Middleware\BlockFlaggedVisitors;
use VisitorQuery\Laravel\Http\Middleware\VerifyWebhookToken;

class VisitorQueryServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        $this->mergeConfigFrom(__DIR__.'/../config/visitorquery.php', 'visitorquery');

        $this->app->bind(Client::class, fn () => new Client(
            config('visitorquery.api_key'),
            config('visitorquery.project_id'),
            config('visitorquery.base_url'),
            (float) config('visitorquery.timeout'),
            (float) config('visitorquery.connect_timeout'),
        ));
    }

    public function boot(Router $router): void
    {
        $this->publishes([
            __DIR__.'/../config/visitorquery.php' => config_path('visitorquery.php'),
        ], 'visitorquery-config');

        $router->aliasMiddleware('visitorquery', BlockFlaggedVisitors::class);

        Blade::directive('visitorquery', fn () => '<?php echo app(\\'.VisitorQuery::class.'::class)->snippet(); ?>');

        if (config('visitorquery.webhook.private_key') && ! $this->app->routesAreCached()) {
            Route::post(config('visitorquery.webhook.path'), WebhookController::class)
                ->middleware(VerifyWebhookToken::class)
                ->name('visitorquery.webhook');
        }
    }
}
