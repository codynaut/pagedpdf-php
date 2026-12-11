<?php

namespace PagedPdf\Laravel\Facades;

use Illuminate\Support\Facades\Facade;
use PagedPdf\PagedPdf as Client;

/**
 * @method static \PagedPdf\PendingPdf html(string $html)
 * @method static \PagedPdf\PendingPdf view(string $view, array $data = [])
 * @method static \PagedPdf\Pdf render(string|array $htmlOrOptions)
 * @method static \PagedPdf\Usage usage()
 *
 * @see \PagedPdf\PagedPdf
 */
class PagedPdf extends Facade
{
    protected static function getFacadeAccessor(): string
    {
        return Client::class;
    }
}
