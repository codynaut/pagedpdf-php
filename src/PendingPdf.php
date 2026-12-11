<?php

namespace PagedPdf;

/**
 * Builds the options for one PDF. Nothing is sent until render(), save(),
 * inline() or download().
 *
 * @see https://pagedpdf.com/docs/#options
 */
final class PendingPdf
{
    /** @var array<string, mixed> */
    private array $options;

    public function __construct(private readonly PagedPdf $client, string $html)
    {
        $this->options = ['html' => $html];
    }

    /** Relative URLs for images, CSS and fonts resolve against this. */
    public function baseUrl(string $url): self
    {
        return $this->with('base_url', $url);
    }

    /** A3, A4 (the default), A5, Legal, Letter or Tabloid. A CSS @page size wins. */
    public function format(string $format): self
    {
        return $this->with('format', $format);
    }

    public function landscape(bool $landscape = true): self
    {
        return $this->with('landscape', $landscape);
    }

    /**
     * A length for every side, such as "15mm", "1in" or 0, or an array with
     * any of top, right, bottom and left. Sides you leave out keep the default.
     *
     * @param  string|int|array{top?: string|int, right?: string|int, bottom?: string|int, left?: string|int}  $margin
     */
    public function margin(string|int|array $margin): self
    {
        return $this->with('margin', $margin);
    }

    /** Plain text at the top of each page. {page} and {pages} are filled in. */
    public function header(string $text): self
    {
        return $this->with('header', $text);
    }

    /** Plain text at the bottom of each page. {page} and {pages} are filled in. */
    public function footer(string $text): self
    {
        return $this->with('footer', $text);
    }

    /** Runs the page's scripts first. Off by default. */
    public function javascript(bool $enabled = true): self
    {
        return $this->with('javascript', $enabled);
    }

    /** Keeps rows whole and repeats table headers. On by default. */
    public function tableFixes(bool $enabled = true): self
    {
        return $this->with('table_fixes', $enabled);
    }

    /**
     * Sets any options by their API names, for options this class has no method for yet.
     *
     * @param  array<string, mixed>  $options
     */
    public function options(array $options): self
    {
        $this->options = array_merge($this->options, $options);

        return $this;
    }

    /**
     * @return array<string, mixed> The JSON body that will be sent.
     */
    public function toArray(): array
    {
        return $this->options;
    }

    public function render(): Pdf
    {
        return $this->client->render($this->options);
    }

    /** Renders and writes the PDF to a file, returning the Pdf. */
    public function save(string $path): Pdf
    {
        $pdf = $this->render();
        $pdf->save($path);

        return $pdf;
    }

    /** Renders and stores the PDF on a Laravel disk, returning the Pdf. */
    public function store(string $path, ?string $disk = null): Pdf
    {
        $pdf = $this->render();
        $pdf->store($path, $disk);

        return $pdf;
    }

    /** Renders and returns a response that opens the PDF in the browser. */
    public function inline(string $filename = 'document.pdf'): \Symfony\Component\HttpFoundation\Response
    {
        return $this->render()->inline($filename);
    }

    /** Renders and returns a response that downloads the PDF. */
    public function download(string $filename = 'document.pdf'): \Symfony\Component\HttpFoundation\Response
    {
        return $this->render()->download($filename);
    }

    private function with(string $name, mixed $value): self
    {
        $this->options[$name] = $value;

        return $this;
    }
}
