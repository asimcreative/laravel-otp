<?php

declare(strict_types=1);

namespace AsimCreative\Otp;

use AsimCreative\Otp\Console\PruneCommand;
use Illuminate\Cache\RateLimiter;
use Illuminate\Contracts\Config\Repository as Config;
use Illuminate\Contracts\Events\Dispatcher;
use Illuminate\Contracts\Foundation\Application;
use Illuminate\Support\ServiceProvider;

final class OtpServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        $this->mergeConfigFrom(__DIR__.'/../config/otp.php', 'otp');

        $this->app->singleton(OtpHasher::class, static function (Application $app): OtpHasher {
            $config = $app->make(Config::class);

            return new OtpHasher((string) ($config->get('otp.hash_key') ?: $config->get('app.key')));
        });

        $this->app->singleton(OtpService::class, static function (Application $app): OtpService {
            $config = $app->make(Config::class);

            return new OtpService(
                $app->make(OtpHasher::class),
                new CodeGenerator(),
                (int) $config->get('otp.length', 6),
                CodeType::from((string) $config->get('otp.type', CodeType::Numeric->value)),
                (int) $config->get('otp.expiry_minutes', 10),
                (bool) $config->get('otp.normalize_identifiers', true),
                (int) $config->get('otp.max_attempts', 5),
                (int) $config->get('otp.lockout_minutes', 15),
                new RateLimiter($app->make('cache')->store($config->get('otp.rate_limit.cache_store'))),
                (int) $config->get('otp.rate_limit.max_codes', 3),
                (int) $config->get('otp.rate_limit.per_minutes', 10),
                $app->make(Dispatcher::class),
                (int) $config->get('otp.rate_limit.max_codes_per_day', 10),
            );
        });
    }

    public function boot(): void
    {
        $this->loadTranslationsFrom(__DIR__.'/../lang', 'otp');

        if (! $this->app->runningInConsole()) {
            return;
        }

        $this->publishes([
            __DIR__.'/../config/otp.php' => $this->app->configPath('otp.php'),
        ], 'otp-config');

        $this->publishes([
            __DIR__.'/../lang' => $this->app->langPath('vendor/otp'),
        ], 'otp-translations');

        $this->publishesMigrations([
            __DIR__.'/../database/migrations' => $this->app->databasePath('migrations'),
        ], 'otp-migrations');

        $this->commands([PruneCommand::class]);

        if ((bool) $this->app->make(Config::class)->get('otp.load_migrations', true)) {
            $this->loadMigrationsFrom(__DIR__.'/../database/migrations');
        }
    }
}
