<?php

namespace PagedPdf\Transport;

use GuzzleHttp\Client;
use GuzzleHttp\ClientInterface;
use GuzzleHttp\Exception\GuzzleException;
use GuzzleHttp\RequestOptions;
use PagedPdf\Exceptions\TransportException;

final class GuzzleTransport implements Transport
{
    private ClientInterface $client;

    public function __construct(?ClientInterface $client = null)
    {
        $this->client = $client ?? new Client();
    }

    public function send(string $method, string $url, array $headers, ?string $body, float $timeout): HttpResponse
    {
        $options = [
            RequestOptions::HEADERS => $headers,
            RequestOptions::TIMEOUT => $timeout,
            RequestOptions::CONNECT_TIMEOUT => min(10.0, $timeout),
            RequestOptions::HTTP_ERRORS => false,
        ];
        if ($body !== null) {
            $options[RequestOptions::BODY] = $body;
        }

        try {
            $response = $this->client->request($method, $url, $options);
        } catch (GuzzleException $e) {
            throw new TransportException('Could not reach the PagedPDF API: '.$e->getMessage(), 0, $e);
        }

        return new HttpResponse($response->getStatusCode(), $response->getHeaders(), (string) $response->getBody());
    }
}
