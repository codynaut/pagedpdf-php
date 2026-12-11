<?php

namespace PagedPdf\Tests\Http;

use Illuminate\Http\Client\Factory;
use PagedPdf\Exceptions\AuthenticationException;
use PagedPdf\Exceptions\InvalidRequestException;
use PagedPdf\Exceptions\TransportException;
use PagedPdf\Laravel\LaravelHttpTransport;
use PagedPdf\PagedPdf;
use PagedPdf\Transport\GuzzleTransport;
use PagedPdf\Transport\Transport;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/**
 * Real HTTP over a socket, against a stand-in API run by PHP's built-in server.
 */
class StubServerTest extends TestCase
{
    /** @var resource|null */
    private static $server = null;

    private static string $url;

    public static function setUpBeforeClass(): void
    {
        $socket = stream_socket_server('tcp://127.0.0.1:0');
        $port = (int) substr(strrchr(stream_socket_get_name($socket, false), ':'), 1);
        fclose($socket);
        self::$url = "http://127.0.0.1:{$port}";

        self::$server = proc_open(
            [PHP_BINARY, '-S', "127.0.0.1:{$port}", dirname(__DIR__).'/fixtures/stub-api.php'],
            [1 => ['file', self::nullDevice(), 'w'], 2 => ['file', self::nullDevice(), 'w']],
            $pipes,
        );

        for ($i = 0; $i < 50; $i++) {
            if (@fsockopen('127.0.0.1', $port)) {
                return;
            }
            usleep(100_000);
        }
        self::fail('The stub API did not start.');
    }

    private static function nullDevice(): string
    {
        return PHP_OS_FAMILY === 'Windows' ? 'NUL' : '/dev/null';
    }

    public static function tearDownAfterClass(): void
    {
        if (self::$server) {
            proc_terminate(self::$server);
            proc_close(self::$server);
        }
    }

    public static function transports(): array
    {
        return [
            'Guzzle' => [fn () => new GuzzleTransport()],
            'Laravel HTTP client' => [fn () => new LaravelHttpTransport(new Factory())],
        ];
    }

    private function client(Transport $transport, string $key = 'good_key', int $retries = 0): PagedPdf
    {
        return (new PagedPdf($key, self::$url, timeout: 10, retries: $retries, transport: $transport))->setSleeper(fn () => null);
    }

    #[DataProvider('transports')]
    public function test_a_pdf_round_trip(\Closure $transport): void
    {
        $pdf = $this->client($transport())
            ->html('<h1>Invoice 1042</h1><p>山田太郎 🎉</p><img src="/logo.png">')
            ->footer('Page {page} of {pages}')
            ->margin(0)
            ->render();

        $this->assertStringStartsWith('%PDF-1.7', $pdf->content());
        $this->assertStringEndsWith("\x00\x01\xfe\xff%%EOF\n", $pdf->content(), 'Binary bytes must arrive unchanged.');
        $echo = json_decode(base64_decode(explode("\n", $pdf->content())[1]), true);
        $this->assertSame(['html' => '<h1>Invoice 1042</h1><p>山田太郎 🎉</p><img src="/logo.png">', 'footer' => 'Page {page} of {pages}', 'margin' => 0], $echo);
        $this->assertSame(2, $pdf->pages());
        $this->assertSame(13, $pdf->used());
        $this->assertSame(321, $pdf->renderMs());
        $this->assertSame('relative_url', $pdf->warnings()[0]['code']);
    }

    #[DataProvider('transports')]
    public function test_errors_and_usage(\Closure $transport): void
    {
        $this->assertSame(38, $this->client($transport())->usage()->remaining());

        try {
            $this->client($transport(), 'wrong_key')->render('<p>x</p>');
            $this->fail('Expected an exception.');
        } catch (AuthenticationException $e) {
            $this->assertSame('unauthorized', $e->getErrorCode());
        }

        $this->expectException(InvalidRequestException::class);
        $this->expectExceptionMessage('Unknown option: oops.');
        $this->client($transport())->render(['html' => '<p>x</p>', 'oops' => true]);
    }

    #[DataProvider('transports')]
    public function test_a_busy_api_is_retried(\Closure $transport): void
    {
        $pdf = $this->client($transport(), retries: 1)->render('<p>busy-once</p>');

        $this->assertSame(2, $pdf->pages());
    }

    #[DataProvider('transports')]
    public function test_an_unreachable_api(\Closure $transport): void
    {
        $this->expectException(TransportException::class);
        (new PagedPdf('good_key', 'http://127.0.0.1:1', timeout: 2, transport: $transport()))->render('<p>x</p>');
    }
}
