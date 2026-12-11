<?php

namespace PagedPdf\Tests;

use GuzzleHttp\Client;
use GuzzleHttp\Exception\ConnectException;
use GuzzleHttp\Handler\MockHandler;
use GuzzleHttp\HandlerStack;
use GuzzleHttp\Middleware;
use GuzzleHttp\Psr7\Request;
use GuzzleHttp\Psr7\Response;
use PagedPdf\Exceptions\ApiException;
use PagedPdf\Exceptions\AuthenticationException;
use PagedPdf\Exceptions\InvalidRequestException;
use PagedPdf\Exceptions\PagedPdfException;
use PagedPdf\Exceptions\QuotaExceededException;
use PagedPdf\Exceptions\RateLimitedException;
use PagedPdf\Exceptions\RenderTimeoutException;
use PagedPdf\Exceptions\ServiceUnavailableException;
use PagedPdf\Exceptions\TransportException;
use PagedPdf\PagedPdf;
use PagedPdf\Transport\GuzzleTransport;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Psr\Log\AbstractLogger;

class ClientTest extends TestCase
{
    /** @var list<array{request: Request}> */
    private array $history = [];

    private MockHandler $mock;

    private function client(array $responses, array $options = []): PagedPdf
    {
        $this->history = [];
        $this->mock = new MockHandler($responses);
        $stack = HandlerStack::create($this->mock);
        $stack->push(Middleware::history($this->history));

        return new PagedPdf(
            key: $options['key'] ?? 'test_key',
            url: $options['url'] ?? PagedPdf::DEFAULT_URL,
            retries: $options['retries'] ?? 0,
            retryMaxWait: $options['retryMaxWait'] ?? 10,
            transport: new GuzzleTransport(new Client(['handler' => $stack])),
            logger: $options['logger'] ?? null,
        );
    }

    private static function pdfResponse(array $headers = []): Response
    {
        return new Response(200, $headers + [
            'Content-Type' => 'application/pdf',
            'X-PagedPDF-Pages' => '2',
            'X-PagedPDF-Used' => '13',
            'X-PagedPDF-Limit' => '50',
            'X-PagedPDF-Warnings' => '[]',
            'X-PagedPDF-Warning-Count' => '0',
            'X-PagedPDF-Render-Ms' => '842',
        ], "%PDF-1.7\n\x00\xff binary");
    }

    private static function error(int $status, string $code, string $message = 'Something is wrong.', array $headers = []): Response
    {
        return new Response($status, $headers + ['Content-Type' => 'application/json'], json_encode(['error' => ['code' => $code, 'message' => $message]]));
    }

    private function lastRequest(): Request
    {
        return end($this->history)['request'];
    }

    public function test_it_sends_the_options_and_reads_the_pdf(): void
    {
        $pdf = $this->client([self::pdfResponse()])
            ->html('<h1>Invoice 1042</h1>')
            ->format('Letter')
            ->landscape()
            ->margin(['top' => '1in', 'left' => '20mm'])
            ->header('Acme Ltd')
            ->footer('Page {page} of {pages}')
            ->baseUrl('https://www.example.com/')
            ->javascript()
            ->tableFixes(false)
            ->render();

        $request = $this->lastRequest();
        $this->assertSame('POST', $request->getMethod());
        $this->assertSame('https://api.pagedpdf.com/v1/pdf', (string) $request->getUri());
        $this->assertSame('Bearer test_key', $request->getHeaderLine('Authorization'));
        $this->assertSame('application/json', $request->getHeaderLine('Content-Type'));
        $this->assertStringStartsWith('pagedpdf-php/', $request->getHeaderLine('User-Agent'));
        $this->assertSame([
            'html' => '<h1>Invoice 1042</h1>',
            'format' => 'Letter',
            'landscape' => true,
            'margin' => ['top' => '1in', 'left' => '20mm'],
            'header' => 'Acme Ltd',
            'footer' => 'Page {page} of {pages}',
            'base_url' => 'https://www.example.com/',
            'javascript' => true,
            'table_fixes' => false,
        ], json_decode((string) $request->getBody(), true));
        // {page} must reach the API untouched, and slashes stay unescaped.
        $this->assertStringContainsString('"footer":"Page {page} of {pages}"', (string) $request->getBody());

        $this->assertSame("%PDF-1.7\n\x00\xff binary", $pdf->content());
        $this->assertSame(2, $pdf->pages());
        $this->assertSame(13, $pdf->used());
        $this->assertSame(50, $pdf->limit());
        $this->assertSame(842, $pdf->renderMs());
        $this->assertSame([], $pdf->warnings());
        $this->assertFalse($pdf->hasWarnings());
    }

    public function test_render_takes_plain_html_or_an_options_array(): void
    {
        $client = $this->client([self::pdfResponse(), self::pdfResponse()]);

        $client->render('<p>Hi</p>');
        $this->assertSame(['html' => '<p>Hi</p>'], json_decode((string) $this->lastRequest()->getBody(), true));

        $client->render(['html' => '<p>Hi</p>', 'margin' => 0]);
        $this->assertSame(['html' => '<p>Hi</p>', 'margin' => 0], json_decode((string) $this->lastRequest()->getBody(), true));
    }

    public function test_unicode_html_is_sent_as_is(): void
    {
        $this->client([self::pdfResponse()])->render('<p>山田太郎 🎉</p>');

        $this->assertStringContainsString('山田太郎 🎉', (string) $this->lastRequest()->getBody());
    }

    public function test_it_reads_warnings(): void
    {
        $warnings = [['code' => 'load_failed', 'url' => 'http://127.0.0.1/logo.png', 'message' => 'The image failed to load (HTTP 403).']];
        $pdf = $this->client([self::pdfResponse(['X-PagedPDF-Warnings' => json_encode($warnings), 'X-PagedPDF-Warning-Count' => '12'])])
            ->render('<img src="http://127.0.0.1/logo.png">');

        $this->assertSame($warnings, $pdf->warnings());
        $this->assertSame(12, $pdf->warningCount());
        $this->assertTrue($pdf->hasWarnings());
    }

    public function test_a_broken_warnings_header_does_not_fail_the_pdf(): void
    {
        $pdf = $this->client([new Response(200, ['X-PagedPDF-Warnings' => 'not json'], '%PDF')])->render('<p>x</p>');

        $this->assertSame([], $pdf->warnings());
        $this->assertNull($pdf->pages());
    }

    public function test_warnings_go_to_the_logger(): void
    {
        $logger = new class extends AbstractLogger {
            public array $logs = [];

            public function log($level, \Stringable|string $message, array $context = []): void
            {
                $this->logs[] = [$level, (string) $message, $context];
            }
        };
        $warning = ['code' => 'font_failed', 'url' => 'https://fonts.example/x.woff2', 'message' => 'A web font could not be used.'];

        $this->client([self::pdfResponse(['X-PagedPDF-Warnings' => json_encode([$warning]), 'X-PagedPDF-Warning-Count' => '1'])], ['logger' => $logger])
            ->render('<p>x</p>');

        $this->assertSame([['warning', 'PagedPDF: A web font could not be used.', $warning]], $logger->logs);
    }

    public function test_the_guide_style_url_with_the_endpoint_still_works(): void
    {
        $client = $this->client([self::pdfResponse(), self::pdfResponse()], ['url' => 'https://api.pagedpdf.com/v1/pdf']);
        $client->render('<p>x</p>');
        $this->assertSame('https://api.pagedpdf.com/v1/pdf', (string) $this->lastRequest()->getUri());

        $client = $this->client([self::pdfResponse()], ['url' => 'http://127.0.0.1:8799/']);
        $client->render('<p>x</p>');
        $this->assertSame('http://127.0.0.1:8799/v1/pdf', (string) $this->lastRequest()->getUri());
    }

    public function test_it_needs_a_key_and_sends_nothing_without_one(): void
    {
        $client = $this->client([self::pdfResponse()], ['key' => '']);

        try {
            $client->render('<p>x</p>');
            $this->fail('Expected an exception.');
        } catch (PagedPdfException $e) {
            $this->assertStringContainsString('PAGEDPDF_KEY', $e->getMessage());
        }
        $this->assertSame([], $this->history);
    }

    public function test_it_needs_html(): void
    {
        $this->expectException(PagedPdfException::class);
        $this->client([])->render('   ');
    }

    public static function errors(): array
    {
        return [
            'invalid request' => [400, 'invalid_request', InvalidRequestException::class],
            'invalid json' => [400, 'invalid_json', InvalidRequestException::class],
            'bad key' => [401, 'unauthorized', AuthenticationException::class],
            'too large' => [413, 'body_too_large', InvalidRequestException::class],
            'pdf too large' => [422, 'pdf_too_large', InvalidRequestException::class],
            'quota' => [429, 'quota_exceeded', QuotaExceededException::class],
            'rate limit' => [429, 'rate_limited', RateLimitedException::class],
            'busy' => [503, 'busy', ServiceUnavailableException::class],
            'render down' => [503, 'render_unavailable', ServiceUnavailableException::class],
            'timeout' => [504, 'render_timeout', RenderTimeoutException::class],
            'unknown' => [500, 'internal', ApiException::class],
        ];
    }

    #[DataProvider('errors')]
    public function test_errors_become_typed_exceptions(int $status, string $code, string $class): void
    {
        try {
            $this->client([self::error($status, $code, 'The message.', ['Retry-After' => '7'])])->render('<p>x</p>');
            $this->fail('Expected an exception.');
        } catch (ApiException $e) {
            $this->assertSame($class, $e::class);
            $this->assertSame($status, $e->getStatus());
            $this->assertSame($code, $e->getErrorCode());
            $this->assertSame('The message.', $e->getMessage());
            $this->assertSame(7, $e->getRetryAfter());
        }
    }

    public function test_an_error_without_json_still_explains_itself(): void
    {
        try {
            $this->client([new Response(502, [], '<html>Bad gateway</html>')])->render('<p>x</p>');
            $this->fail('Expected an exception.');
        } catch (ApiException $e) {
            $this->assertSame('http_502', $e->getErrorCode());
            $this->assertSame('The PagedPDF API returned HTTP 502.', $e->getMessage());
            $this->assertNull($e->getRetryAfter());
        }
    }

    public function test_it_retries_when_busy_and_waits_as_asked(): void
    {
        $waits = [];
        $client = $this->client([
            self::error(503, 'busy', 'Busy.', ['Retry-After' => '2']),
            self::error(429, 'rate_limited', 'Slow down.', ['Retry-After' => '3']),
            self::pdfResponse(),
        ], ['retries' => 2])->setSleeper(function (int $seconds) use (&$waits) {
            $waits[] = $seconds;
        });

        $pdf = $client->render('<p>x</p>');

        $this->assertSame(2, $pdf->pages());
        $this->assertSame([2, 3], $waits);
        $this->assertCount(3, $this->history);
    }

    public function test_it_gives_up_after_the_retries(): void
    {
        $client = $this->client([
            self::error(503, 'busy', 'Busy.', ['Retry-After' => '1']),
            self::error(503, 'busy', 'Busy.', ['Retry-After' => '1']),
        ], ['retries' => 1])->setSleeper(fn () => null);

        $this->expectException(ServiceUnavailableException::class);
        $client->render('<p>x</p>');
    }

    public function test_it_does_not_hold_a_request_for_a_long_wait(): void
    {
        $client = $this->client([self::error(429, 'rate_limited', 'Slow down.', ['Retry-After' => '60'])], ['retries' => 3])
            ->setSleeper(fn () => $this->fail('Should not wait 60 seconds.'));

        $this->expectException(RateLimitedException::class);
        $client->render('<p>x</p>');
    }

    public function test_it_never_retries_a_used_up_month(): void
    {
        $client = $this->client([self::error(429, 'quota_exceeded', 'All used.', ['Retry-After' => '1'])], ['retries' => 3])
            ->setSleeper(fn () => $this->fail('Should not retry.'));

        $this->expectException(QuotaExceededException::class);
        $client->render('<p>x</p>');
    }

    public function test_no_retries_by_default(): void
    {
        $client = $this->client([self::error(503, 'busy', 'Busy.', ['Retry-After' => '1']), self::pdfResponse()]);

        try {
            $client->render('<p>x</p>');
            $this->fail('Expected an exception.');
        } catch (ServiceUnavailableException) {
            $this->assertCount(1, $this->history);
        }
    }

    public function test_network_errors_become_transport_exceptions(): void
    {
        $client = $this->client([new ConnectException('Connection refused', new Request('POST', '/'))]);

        $this->expectException(TransportException::class);
        $client->render('<p>x</p>');
    }

    public function test_usage(): void
    {
        $usage = $this->client([new Response(200, ['Content-Type' => 'application/json'], '{"month":"2026-12","used":12,"limit":50}')])->usage();

        $this->assertSame('GET', $this->lastRequest()->getMethod());
        $this->assertSame('https://api.pagedpdf.com/v1/usage', (string) $this->lastRequest()->getUri());
        $this->assertSame('', (string) $this->lastRequest()->getBody());
        $this->assertSame('2026-12', $usage->month);
        $this->assertSame(12, $usage->used);
        $this->assertSame(50, $usage->limit);
        $this->assertSame(38, $usage->remaining());
    }

    public function test_usage_with_a_bad_key(): void
    {
        $this->expectException(AuthenticationException::class);
        $this->client([self::error(401, 'unauthorized')])->usage();
    }

    public function test_save_and_responses(): void
    {
        $path = tempnam(sys_get_temp_dir(), 'pdf');
        $pdf = $this->client([self::pdfResponse()])->html('<p>x</p>')->save($path);
        $this->assertSame($pdf->content(), file_get_contents($path));
        unlink($path);

        $inline = $pdf->inline('invoice-1042.pdf');
        $this->assertSame('application/pdf', $inline->headers->get('Content-Type'));
        $this->assertSame('inline; filename=invoice-1042.pdf', $inline->headers->get('Content-Disposition'));
        $this->assertSame($pdf->content(), $inline->getContent());

        $download = $pdf->download('Rechnung für März.pdf');
        $this->assertStringStartsWith('attachment; filename="Rechnung f_r M_rz.pdf"; filename*=utf-8\'\'', $download->headers->get('Content-Disposition'));
    }
}
