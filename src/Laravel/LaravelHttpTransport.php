<?php

namespace PagedPdf\Laravel;

use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\Factory;
use PagedPdf\Exceptions\TransportException;
use PagedPdf\Transport\HttpResponse;
use PagedPdf\Transport\Transport;

/**
 * Sends requests through Laravel's HTTP client, so Http::fake() and
 * Http::preventStrayRequests() cover PagedPDF calls in your tests.
 */
final class LaravelHttpTransport implements Transport
{
    public function __construct(private readonly Factory $http)
    {
    }

    public function send(string $method, string $url, array $headers, ?string $body, float $timeout): HttpResponse
    {
        $request = $this->http->withHeaders($headers)
            ->timeout((int) ceil($timeout))
            ->connectTimeout((int) ceil(min(10.0, $timeout)));

        if ($body !== null) {
            $request = $request->withBody($body, $headers['Content-Type'] ?? 'application/json');
        }

        try {
            $response = $request->send($method, $url);
        } catch (ConnectionException $e) {
            throw new TransportException('Could not reach the PagedPDF API: '.$e->getMessage(), 0, $e);
        }

        return new HttpResponse($response->status(), $response->headers(), $response->body());
    }
}
