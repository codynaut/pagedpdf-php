<?php

namespace PagedPdf;

use Closure;
use PagedPdf\Exceptions\ApiException;
use PagedPdf\Exceptions\PagedPdfException;
use PagedPdf\Exceptions\RateLimitedException;
use PagedPdf\Exceptions\ServiceUnavailableException;
use PagedPdf\Transport\GuzzleTransport;
use PagedPdf\Transport\HttpResponse;
use PagedPdf\Transport\Transport;
use Psr\Log\LoggerInterface;

/**
 * The PagedPDF API client.
 *
 *     $pdf = (new PagedPdf(getenv('PAGEDPDF_KEY')))
 *         ->html('<h1>Invoice 1042</h1>')
 *         ->footer('Page {page} of {pages}')
 *         ->save('invoice.pdf');
 */
class PagedPdf
{
    public const VERSION = '0.1.0';

    public const DEFAULT_URL = 'https://api.pagedpdf.com';

    private readonly string $url;

    private readonly Transport $transport;

    /** @var Closure(int): void */
    private Closure $sleep;

    /**
     * @param  string|null  $key  Your API key. Requests fail with a clear message if it's empty.
     * @param  string  $url  The API's address. Only change it to point at a test server.
     * @param  float  $timeout  Seconds to wait for a PDF. Keep it at 90 or more.
     * @param  int  $retries  Retries after a 503 or a 429 rate_limited. Neither counts towards your limit.
     * @param  int  $retryMaxWait  Only retry when the API asks to wait this many seconds or fewer.
     * @param  LoggerInterface|null  $logger  When given, each warning the API returns is logged.
     */
    public function __construct(
        private readonly ?string $key,
        string $url = self::DEFAULT_URL,
        private readonly float $timeout = 90,
        private readonly int $retries = 0,
        private readonly int $retryMaxWait = 10,
        ?Transport $transport = null,
        private readonly ?LoggerInterface $logger = null,
    ) {
        $this->url = self::normalizeUrl($url);
        $this->transport = $transport ?? new GuzzleTransport();
        $this->sleep = static function (int $seconds): void {
            sleep($seconds);
        };
    }

    /**
     * Accepts the API root or, as in the Laravel guide's config, the full /v1/pdf address.
     */
    private static function normalizeUrl(string $url): string
    {
        $url = rtrim(trim($url), '/');
        $url = (string) preg_replace('#/v1(/pdf)?$#', '', $url);

        return $url === '' ? self::DEFAULT_URL : $url;
    }

    /** Starts a PDF from HTML. */
    public function html(string $html): PendingPdf
    {
        return new PendingPdf($this, $html);
    }

    /**
     * Starts a PDF from a Laravel Blade view.
     *
     * @param  array<string, mixed>  $data
     */
    public function view(string $view, array $data = []): PendingPdf
    {
        if (! function_exists('view')) {
            throw new PagedPdfException('view() needs Laravel. Render your template yourself and use html().');
        }

        return $this->html(view($view, $data)->render());
    }

    /**
     * Makes a PDF. Pass the HTML, or every option by its API name.
     *
     * @param  string|array<string, mixed>  $htmlOrOptions
     *
     * @throws ApiException when the API returns an error.
     * @throws PagedPdfException when there's no key or the API can't be reached.
     */
    public function render(string|array $htmlOrOptions): Pdf
    {
        $options = is_string($htmlOrOptions) ? ['html' => $htmlOrOptions] : $htmlOrOptions;
        if (! isset($options['html']) || ! is_string($options['html']) || trim($options['html']) === '') {
            throw new PagedPdfException('html is required and must be non-empty text.');
        }

        $body = json_encode($options, JSON_THROW_ON_ERROR | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
        $pdf = Pdf::fromResponse($this->request('POST', '/v1/pdf', $body));

        if ($this->logger !== null) {
            foreach ($pdf->warnings() as $warning) {
                $this->logger->warning('PagedPDF: '.($warning['message'] ?? 'Something did not load.'), $warning);
            }
            if ($pdf->warningCount() > count($pdf->warnings())) {
                $this->logger->warning(sprintf('PagedPDF: %d more warnings were not listed.', $pdf->warningCount() - count($pdf->warnings())));
            }
        }

        return $pdf;
    }

    /**
     * This month's usage for your key. It doesn't count a document, so it's
     * also a quick way to check that a key works.
     */
    public function usage(): Usage
    {
        $response = $this->request('GET', '/v1/usage', null);
        $data = json_decode($response->body, true);

        if (! is_array($data) || ! isset($data['month'], $data['used'], $data['limit'])) {
            throw new PagedPdfException('The PagedPDF API returned an unexpected usage response.');
        }

        return new Usage((string) $data['month'], (int) $data['used'], (int) $data['limit']);
    }

    /**
     * Replaces how the client waits between retries. For tests.
     *
     * @param  Closure(int): void  $sleep
     */
    public function setSleeper(Closure $sleep): static
    {
        $this->sleep = $sleep;

        return $this;
    }

    private function request(string $method, string $path, ?string $body): HttpResponse
    {
        if ($this->key === null || trim($this->key) === '') {
            throw new PagedPdfException('No PagedPDF API key. Set PAGEDPDF_KEY, or get a free key at https://pagedpdf.com/pricing/#free.');
        }

        $headers = [
            'Authorization' => 'Bearer '.trim($this->key),
            'Accept' => $method === 'POST' ? 'application/pdf, application/json' : 'application/json',
            'User-Agent' => 'pagedpdf-php/'.self::VERSION,
        ];
        if ($body !== null) {
            $headers['Content-Type'] = 'application/json';
        }

        for ($attempt = 0; ; $attempt++) {
            $response = $this->transport->send($method, $this->url.$path, $headers, $body, $this->timeout);
            if ($response->status >= 200 && $response->status < 300) {
                return $response;
            }

            $error = ApiException::fromResponse($response);
            $retryable = $error instanceof ServiceUnavailableException || $error instanceof RateLimitedException;
            $wait = $error->getRetryAfter() ?? 1;

            if (! $retryable || $attempt >= $this->retries || $wait > $this->retryMaxWait) {
                throw $error;
            }

            ($this->sleep)($wait);
        }
    }
}
