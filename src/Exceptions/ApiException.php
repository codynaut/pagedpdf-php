<?php

namespace PagedPdf\Exceptions;

use PagedPdf\Transport\HttpResponse;
use Throwable;

/**
 * The API answered with an error. getErrorCode() is the API's own code,
 * such as "quota_exceeded", and getMessage() says what to fix.
 *
 * @see https://pagedpdf.com/docs/#errors
 */
class ApiException extends PagedPdfException
{
    public function __construct(
        string $message,
        private readonly int $status,
        private readonly string $errorCode,
        private readonly ?int $retryAfter = null,
        private readonly ?HttpResponse $response = null,
        ?Throwable $previous = null,
    ) {
        parent::__construct($message, $status, $previous);
    }

    public static function fromResponse(HttpResponse $response): self
    {
        $error = json_decode($response->body, true)['error'] ?? null;
        $code = is_array($error) && is_string($error['code'] ?? null) ? $error['code'] : 'http_'.$response->status;
        $message = is_array($error) && is_string($error['message'] ?? null)
            ? $error['message']
            : "The PagedPDF API returned HTTP {$response->status}.";

        $retryAfter = $response->header('Retry-After');
        $retryAfter = $retryAfter !== null && ctype_digit(trim($retryAfter)) ? (int) trim($retryAfter) : null;

        $class = match (true) {
            $response->status === 401 => AuthenticationException::class,
            $code === 'quota_exceeded' => QuotaExceededException::class,
            $code === 'rate_limited' => RateLimitedException::class,
            $response->status === 504 => RenderTimeoutException::class,
            $response->status === 503 => ServiceUnavailableException::class,
            in_array($response->status, [400, 413, 422], true) => InvalidRequestException::class,
            default => self::class,
        };

        return new $class($message, $response->status, $code, $retryAfter, $response);
    }

    /** The HTTP status, such as 429. */
    public function getStatus(): int
    {
        return $this->status;
    }

    /** The API's error code, such as "quota_exceeded" or "invalid_request". */
    public function getErrorCode(): string
    {
        return $this->errorCode;
    }

    /** Seconds the API asked you to wait before retrying, when it said. */
    public function getRetryAfter(): ?int
    {
        return $this->retryAfter;
    }

    public function getResponse(): ?HttpResponse
    {
        return $this->response;
    }
}
