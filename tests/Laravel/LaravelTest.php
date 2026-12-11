<?php

namespace PagedPdf\Tests\Laravel;

use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Facades\Storage;
use Orchestra\Testbench\TestCase;
use PagedPdf\Exceptions\AuthenticationException;
use PagedPdf\Exceptions\PagedPdfException;
use PagedPdf\Laravel\Facades\PagedPdf;
use PagedPdf\Laravel\PagedPdfServiceProvider;
use PagedPdf\PagedPdf as Client;
use PHPUnit\Framework\Attributes\Test;

class LaravelTest extends TestCase
{
    protected function getPackageProviders($app): array
    {
        return [PagedPdfServiceProvider::class];
    }

    protected function getPackageAliases($app): array
    {
        return ['PagedPdf' => PagedPdf::class];
    }

    protected function defineEnvironment($app): void
    {
        $app['config']->set('pagedpdf.key', 'laravel_key');
        $app['config']->set('view.paths', [__DIR__.'/../fixtures/views']);
    }

    private function fakePdf(array $headers = []): void
    {
        Http::preventStrayRequests();
        Http::fake([
            'api.pagedpdf.com/v1/pdf' => Http::response('%PDF-1.7 test', 200, $headers + [
                'Content-Type' => 'application/pdf',
                'X-PagedPDF-Pages' => '1',
                'X-PagedPDF-Warnings' => '[]',
                'X-PagedPDF-Warning-Count' => '0',
            ]),
        ]);
    }

    #[Test]
    public function the_facade_and_container_give_the_same_client(): void
    {
        $this->assertInstanceOf(Client::class, PagedPdf::getFacadeRoot());
        $this->assertSame($this->app->make(Client::class), $this->app->make('pagedpdf'));
    }

    #[Test]
    public function it_renders_a_blade_view_through_laravels_http_client(): void
    {
        $this->fakePdf();

        $pdf = PagedPdf::view('invoice', ['id' => 1042, 'customer' => '山田太郎'])
            ->footer('Invoice 1042, page {page} of {pages}')
            ->render();

        $this->assertSame('%PDF-1.7 test', $pdf->content());
        $this->assertSame(1, $pdf->pages());
        Http::assertSent(function (Request $request) {
            return $request->method() === 'POST'
                && $request->url() === 'https://api.pagedpdf.com/v1/pdf'
                && $request->hasHeader('Authorization', 'Bearer laravel_key')
                && str_contains($request['html'], 'Invoice 1042')
                && str_contains($request['html'], '山田太郎')
                && $request['footer'] === 'Invoice 1042, page {page} of {pages}';
        });
    }

    #[Test]
    public function it_returns_the_pdf_from_a_route(): void
    {
        $this->fakePdf();
        Route::get('/invoices/{id}/pdf', fn (string $id) => PagedPdf::view('invoice', ['id' => $id, 'customer' => 'Acme'])
            ->inline("invoice-{$id}.pdf"));

        $this->get('/invoices/1042/pdf')
            ->assertOk()
            ->assertHeader('Content-Type', 'application/pdf')
            ->assertHeader('Content-Disposition', 'inline; filename=invoice-1042.pdf');
    }

    #[Test]
    public function it_stores_the_pdf_on_a_disk(): void
    {
        $this->fakePdf();
        Storage::fake('local');

        PagedPdf::html('<p>x</p>')->store('invoices/1042.pdf', 'local');

        Storage::disk('local')->assertExists('invoices/1042.pdf');
        $this->assertSame('%PDF-1.7 test', Storage::disk('local')->get('invoices/1042.pdf'));
    }

    #[Test]
    public function warnings_are_logged(): void
    {
        $warning = ['code' => 'load_failed', 'url' => 'http://127.0.0.1:8791/logo.png', 'message' => 'The image failed to load (HTTP 403).'];
        $this->fakePdf(['X-PagedPDF-Warnings' => json_encode([$warning]), 'X-PagedPDF-Warning-Count' => '1']);
        Log::shouldReceive('warning')->once()->with('PagedPDF: The image failed to load (HTTP 403).', $warning);

        PagedPdf::html('<img src="http://127.0.0.1:8791/logo.png">')->render();
    }

    #[Test]
    public function warning_logging_can_be_turned_off(): void
    {
        config(['pagedpdf.log_warnings' => false]);
        $this->app->forgetInstance(Client::class);
        PagedPdf::clearResolvedInstances();
        $this->fakePdf(['X-PagedPDF-Warnings' => '[{"code":"load_failed","message":"x"}]']);
        Log::shouldReceive('warning')->never();

        $this->assertTrue(PagedPdf::html('<p>x</p>')->render()->hasWarnings());
    }

    #[Test]
    public function errors_come_back_as_exceptions(): void
    {
        Http::fake(['*' => Http::response(['error' => ['code' => 'unauthorized', 'message' => 'Send your API key as: Authorization: Bearer YOUR_KEY']], 401)]);

        $this->expectException(AuthenticationException::class);
        PagedPdf::render('<p>x</p>');
    }

    #[Test]
    public function usage_goes_through_laravel_too(): void
    {
        Http::fake(['api.pagedpdf.com/v1/usage' => Http::response(['month' => '2026-12', 'used' => 3, 'limit' => 50])]);

        $this->assertSame(47, PagedPdf::usage()->remaining());
        Http::assertSent(fn (Request $request) => $request->method() === 'GET');
    }

    #[Test]
    public function the_guides_services_config_still_works(): void
    {
        config([
            'pagedpdf.key' => null,
            'services.pagedpdf.key' => 'services_key',
            'services.pagedpdf.url' => 'https://api.pagedpdf.com/v1/pdf',
        ]);
        $this->app->forgetInstance(Client::class);
        PagedPdf::clearResolvedInstances();
        $this->fakePdf();

        PagedPdf::render('<p>x</p>');

        Http::assertSent(fn (Request $request) => $request->hasHeader('Authorization', 'Bearer services_key')
            && $request->url() === 'https://api.pagedpdf.com/v1/pdf');
    }

    #[Test]
    public function a_missing_key_fails_at_the_call_not_at_boot(): void
    {
        config(['pagedpdf.key' => null]);
        $this->app->forgetInstance(Client::class);
        PagedPdf::clearResolvedInstances();
        Http::fake();

        $client = $this->app->make(Client::class);
        $this->expectException(PagedPdfException::class);
        $this->expectExceptionMessage('PAGEDPDF_KEY');
        try {
            $client->render('<p>x</p>');
        } finally {
            Http::assertNothingSent();
        }
    }

    #[Test]
    public function the_config_can_be_published(): void
    {
        $this->artisan('vendor:publish', ['--tag' => 'pagedpdf-config'])->assertSuccessful();

        $this->assertFileExists(config_path('pagedpdf.php'));
        unlink(config_path('pagedpdf.php'));
    }
}
