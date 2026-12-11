<?php

namespace PagedPdf\Exceptions;

/**
 * 429 quota_exceeded: this month's documents are used up. Upgrade, or wait until the 1st (UTC).
 */
class QuotaExceededException extends ApiException
{
}
