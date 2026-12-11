<?php

namespace PagedPdf\Exceptions;

/**
 * 429 rate_limited: more than 120 requests a minute. getRetryAfter() says how long to wait.
 */
class RateLimitedException extends ApiException
{
}
