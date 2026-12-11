<?php

return [

    /*
    | Your PagedPDF API key. Get a free one at https://pagedpdf.com/pricing/#free.
    | A key set as services.pagedpdf.key (as in the Laravel guide) is used if this is empty.
    */
    'key' => env('PAGEDPDF_KEY'),

    /*
    | The API's address. Only change it to point at a test server.
    */
    'url' => env('PAGEDPDF_URL', 'https://api.pagedpdf.com'),

    /*
    | Seconds to wait for a PDF. A busy moment adds queue time on top of the
    | 30 second render limit, so keep this at 90 or more.
    */
    'timeout' => env('PAGEDPDF_TIMEOUT', 90),

    /*
    | How many times to retry when the API is busy (503) or you've hit the
    | per-minute limit (429 rate_limited). Neither counts towards your monthly
    | documents. A retry only happens when the Retry-After wait is at most
    | retry_max_wait seconds, so a web request is never held for a minute.
    */
    'retries' => env('PAGEDPDF_RETRIES', 0),

    'retry_max_wait' => env('PAGEDPDF_RETRY_MAX_WAIT', 10),

    /*
    | A PDF can succeed with a font or image missing. When this is on, every
    | warning the API returns is written to your log.
    */
    'log_warnings' => env('PAGEDPDF_LOG_WARNINGS', true),

];
