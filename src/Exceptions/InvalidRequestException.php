<?php

namespace PagedPdf\Exceptions;

/**
 * 400, 413 or 422: the request can't succeed as sent. The message says what to change.
 */
class InvalidRequestException extends ApiException
{
}
