<?php

namespace PagedPdf\Laravel;

use Illuminate\Contracts\Foundation\Application;
use Illuminate\Http\Client\Factory;
use Illuminate\Support\ServiceProvider;
use PagedPdf\PagedPdf;

class PagedPdfServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        $this->mergeConfigFrom(__DIR__.'/../../config/pagedpdf.php', 'pagedpdf');

        $this->app->singleton(PagedPdf::class, function (Application $app): PagedPdf {
            $config = $app['config'];

            return new PagedPdf(
                key: $config->get('pagedpdf.key') ?: $config->get('services.pagedpdf.key'),
                url: (string) ($config->get('pagedpdf.url') ?: $config->get('services.pagedpdf.url') ?: PagedPdf::DEFAULT_URL),
                timeout: (float) $config->get('pagedpdf.timeout', 90),
                retries: (int) $config->get('pagedpdf.retries', 0),
                retryMaxWait: (int) $config->get('pagedpdf.retry_max_wait', 10),
                transport: new LaravelHttpTransport($app->make(Factory::class)),
                logger: filter_var($config->get('pagedpdf.log_warnings', true), FILTER_VALIDATE_BOOLEAN) ? $app->make('log') : null,
            );
        });

        $this->app->alias(PagedPdf::class, 'pagedpdf');
    }

    public function boot(): void
    {
        if ($this->app->runningInConsole()) {
            $this->publishes([
                __DIR__.'/../../config/pagedpdf.php' => $this->app->configPath('pagedpdf.php'),
            ], 'pagedpdf-config');
        }
    }
}
