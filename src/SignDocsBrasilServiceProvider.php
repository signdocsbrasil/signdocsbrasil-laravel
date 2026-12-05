<?php

declare(strict_types=1);

namespace SignDocsBrasil\Laravel;

use Illuminate\Contracts\Container\Container;
use Illuminate\Support\ServiceProvider;
use SignDocsBrasil\Api\SignDocsBrasilClient;
use SignDocsBrasil\Laravel\Console\CheckCommand;
use SignDocsBrasil\Laravel\Console\WebhookListCommand;
use SignDocsBrasil\Laravel\Console\WebhookRegisterCommand;
use SignDocsBrasil\Laravel\Http\Controllers\SignDocsBrasilWebhookController;
use SignDocsBrasil\Laravel\Http\Middleware\VerifySignDocsBrasilWebhookSignature;

final class SignDocsBrasilServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        $this->mergeConfigFrom(__DIR__ . '/../config/signdocsbrasil.php', 'signdocsbrasil');

        $this->app->singleton(SignDocsBrasilFactory::class, fn (Container $app) => new SignDocsBrasilFactory(
            $app,
            (array) $app->make('config')->get('signdocsbrasil', []),
        ));

        $this->app->singleton(
            SignDocsBrasilClient::class,
            fn (Container $app) => $app->make(SignDocsBrasilFactory::class)->make(),
        );

        $this->app->singleton(SignDocsBrasilManager::class, fn (Container $app) => new SignDocsBrasilManager(
            fn () => $app->make(SignDocsBrasilClient::class),
        ));
        $this->app->alias(SignDocsBrasilManager::class, 'signdocsbrasil');
    }

    public function boot(): void
    {
        if ($this->app->runningInConsole()) {
            $this->publishes([
                __DIR__ . '/../config/signdocsbrasil.php' => $this->app->configPath('signdocsbrasil.php'),
            ], 'signdocsbrasil-config');

            $this->commands([
                CheckCommand::class,
                WebhookRegisterCommand::class,
                WebhookListCommand::class,
            ]);
        }

        $this->registerWebhookRoute();
    }

    private function registerWebhookRoute(): void
    {
        $config = $this->app->make('config');

        if (!filter_var($config->get('signdocsbrasil.webhooks.enabled', false), FILTER_VALIDATE_BOOL)) {
            return;
        }

        if ($this->app->routesAreCached()) {
            return;
        }

        $path = '/' . trim((string) $config->get('signdocsbrasil.webhooks.path', 'signdocsbrasil/webhook'), '/');
        $middleware = array_merge(
            (array) $config->get('signdocsbrasil.webhooks.middleware', []),
            [VerifySignDocsBrasilWebhookSignature::class],
        );

        // Registered outside the "web" group: no session, no CSRF token check.
        $this->app->make('router')
            ->post($path, SignDocsBrasilWebhookController::class)
            ->middleware($middleware)
            ->name('signdocsbrasil.webhook');
    }
}
