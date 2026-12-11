<?php

namespace PagedPdf\Exceptions;

/**
 * 504 render_timeout: the render took over 30 seconds. The message names up to 3 URLs it was still waiting for.
 */
class RenderTimeoutException extends ApiException
{
}
