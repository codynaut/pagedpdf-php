<?php

namespace PagedPdf\Transport;

use PagedPdf\Exceptions\TransportException;

/**
 * Sends one HTTP request. The package ships one on Guzzle and, in Laravel,
 * one on Laravel's HTTP client so that Http::fake() works in your tests.
 */
interface Transport
{
    /**
     * @param  array<string, string>  $headers
     *
     * @throws TransportException when no response came back.
     */
    public function send(string $method, string $url, array $headers, ?string $body, float $timeout): HttpResponse;
}
