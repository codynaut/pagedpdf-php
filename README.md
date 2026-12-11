# PagedPDF for PHP and Laravel

Send HTML, get a PDF back. This is the PHP client for the [PagedPDF](https://pagedpdf.com) API, which prints with current Chrome on its own servers, so your server needs no Chrome, Node or wkhtmltopdf. Table rows stay whole, table headers repeat on every page, page numbers take one option, and every PDF tells you which fonts or images didn't load.

Works with PHP 8.1 or later, with or without Laravel (10 to 13).

```bash
composer require pagedpdf/pagedpdf-php
```

You need an API key. [Get a free one](https://pagedpdf.com/pricing/#free): 50 PDFs a month, no card, no watermark.

## Laravel

Add your key to `.env`:

```dotenv
PAGEDPDF_KEY=your_key
```

Then render a Blade view and return it:

```php
use PagedPdf\Laravel\Facades\PagedPdf;

Route::get('/invoices/{invoice}/pdf', function (Invoice $invoice) {
    return PagedPdf::view('invoices.show', ['invoice' => $invoice])
        ->footer("Invoice {$invoice->number}, page {page} of {pages}")
        ->inline("invoice-{$invoice->number}.pdf");
});
```

Use `download()` instead of `inline()` to download the file. In a double-quoted PHP string, `{page}` and `{pages}` stay as they are, because PHP only fills in `{$...}`. The API replaces them with the page number and the total.

To keep the PDF instead, for an email attachment or a copy:

```php
PagedPdf::view('invoices.show', ['invoice' => $invoice])->store("invoices/{$invoice->number}.pdf");       // default disk
PagedPdf::view('invoices.show', ['invoice' => $invoice])->store("invoices/{$invoice->number}.pdf", 's3');

$pdf = PagedPdf::view('invoices.show', ['invoice' => $invoice])->render();
Mail::to($customer)->send(new InvoiceMail($invoice, $pdf->content()));
```

The package registers itself. To change the defaults, publish the config file:

```bash
php artisan vendor:publish --tag=pagedpdf-config
```

| Setting | `.env` | Default | |
|---|---|---|---|
| `key` | `PAGEDPDF_KEY` | none | A key in `config('services.pagedpdf.key')`, as in the [Laravel guide](https://pagedpdf.com/guides/laravel-pdf-without-chrome/), works too. |
| `timeout` | `PAGEDPDF_TIMEOUT` | `90` | Seconds. A busy moment adds queue time to the 30 second render limit. |
| `retries` | `PAGEDPDF_RETRIES` | `0` | Retries after `503` or `429 rate_limited`, waiting as long as the API asks. |
| `retry_max_wait` | `PAGEDPDF_RETRY_MAX_WAIT` | `10` | Only retry when that wait is this many seconds or fewer. |
| `log_warnings` | `PAGEDPDF_LOG_WARNINGS` | `true` | Writes each warning (a missing font or image) to your log. |

### Images and CSS

The PDF is printed on PagedPDF's servers, so `asset()` URLs that point at your own computer won't load while you develop. Put CSS in a `<style>` block, embed small images as `data:` URIs, or set a `baseUrl()` that's reachable from the internet. Anything that fails to load is logged, and listed in `$pdf->warnings()`.

### Testing

Requests go through Laravel's HTTP client, so `Http::fake()` keeps your tests offline:

```php
use Illuminate\Support\Facades\Http;

Http::fake([
    'api.pagedpdf.com/*' => Http::response('%PDF-1.7 test', 200, ['Content-Type' => 'application/pdf']),
]);

$this->get('/invoices/1042/pdf')->assertOk()->assertHeader('Content-Type', 'application/pdf');

Http::assertSent(fn ($request) => str_contains($request['html'], 'Invoice 1042'));
```

## Plain PHP

```php
use PagedPdf\PagedPdf;

$pagedpdf = new PagedPdf(getenv('PAGEDPDF_KEY'));

$pdf = $pagedpdf->html('<h1>Invoice 1042</h1>')
    ->footer('Page {page} of {pages}')
    ->save('invoice.pdf');

echo $pdf->pages(); // 1
```

The constructor also takes `timeout`, `retries`, `retryMaxWait`, a PSR-3 `logger` for warnings, and a `transport` if you want to send the requests yourself.

## Options

Each method sets one [API option](https://pagedpdf.com/docs/#options). Only the HTML is required.

| Method | API option | Default |
|---|---|---|
| `baseUrl('https://www.example.com/')` | `base_url` | none. Relative URLs resolve against it. |
| `format('Letter')` | `format` | `A4`. Also `A3`, `A5`, `Legal`, `Tabloid`. A CSS `@page` size wins. |
| `landscape()` | `landscape` | `false` |
| `margin('20mm')` or `margin(['top' => '1in'])` | `margin` | 15mm top and bottom, 12mm sides. `margin(0)` removes them. |
| `header('Acme Ltd')`, `footer('Page {page} of {pages}')` | `header`, `footer` | none. Plain text, up to 500 characters. |
| `javascript()` | `javascript` | `false`. Scripts are off, so a page built with JavaScript prints blank without it. |
| `tableFixes(false)` | `table_fixes` | `true` |
| `options([...])` | any | Sets options by their API names. |

`render()` also takes the options as an array: `$pagedpdf->render(['html' => $html, 'format' => 'Letter'])`.

## The result

`render()` returns a `PagedPdf\Pdf`:

| Method | |
|---|---|
| `content()` | The PDF's bytes. |
| `pages()` | Page count. |
| `warnings()`, `warningCount()`, `hasWarnings()` | Up to 10 things that didn't load, and the total. |
| `used()`, `limit()` | Documents used this month, including this one, and your monthly limit. |
| `renderMs()` | Render time. |
| `save($path)` | Writes a file. |
| `store($path, $disk)` | Stores it on a Laravel disk. |
| `inline($filename)`, `download($filename)` | A response with the PDF. |

## Usage

`usage()` reads this month's numbers without making a PDF or counting a document, so it's also a quick way to check a key:

```php
$usage = PagedPdf::usage();
$usage->used;        // 12
$usage->limit;       // 50
$usage->remaining(); // 38
```

## Errors

Every exception extends `PagedPdf\Exceptions\PagedPdfException`. An error from the API is an `ApiException` with `getStatus()`, `getErrorCode()` (the API's code, such as `quota_exceeded`), `getMessage()` (what to fix) and `getRetryAfter()`.

| Exception | When |
|---|---|
| `AuthenticationException` | `401`: the key is missing, wrong or revoked. |
| `InvalidRequestException` | `400`, `413` or `422`: fix the request. The message says what's wrong. |
| `QuotaExceededException` | `429 quota_exceeded`: this month's documents are used up. |
| `RateLimitedException` | `429 rate_limited`: over 120 requests a minute. |
| `ServiceUnavailableException` | `503`: try again after `getRetryAfter()` seconds. |
| `RenderTimeoutException` | `504`: the render took over 30 seconds. The message names the URLs it was waiting for. |
| `TransportException` | No response came back. |

Only successful PDFs count towards your monthly limit. The [API docs](https://pagedpdf.com/docs/#errors) list every code.

## License

MIT
