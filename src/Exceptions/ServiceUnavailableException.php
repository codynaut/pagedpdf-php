<?php

namespace PagedPdf\Exceptions;

/**
 * 503 busy or render_unavailable: try again after getRetryAfter() seconds.
 */
class ServiceUnavailableException extends ApiException
{
}
