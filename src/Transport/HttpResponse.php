<?php

namespace PagedPdf\Transport;

/**
 * A raw HTTP response, as any transport returns it.
 */
final class HttpResponse
{
    /** @var array<string, string> Header names in lower case. */
    private array $headers = [];

    /**
     * @param  array<string, string|string[]>  $headers
     */
    public function __construct(
        public readonly int $status,
        array $headers,
        public readonly string $body,
    ) {
        foreach ($headers as $name => $value) {
            $this->headers[strtolower((string) $name)] = is_array($value) ? implode(', ', $value) : (string) $value;
        }
    }

    public function header(string $name): ?string
    {
        return $this->headers[strtolower($name)] ?? null;
    }

    /**
     * @return array<string, string>
     */
    public function headers(): array
    {
        return $this->headers;
    }
}
