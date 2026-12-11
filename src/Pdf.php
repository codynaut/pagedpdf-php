<?php

namespace PagedPdf;

use PagedPdf\Exceptions\PagedPdfException;
use PagedPdf\Transport\HttpResponse;
use Symfony\Component\HttpFoundation\Response;

/**
 * A finished PDF, with what the API said about it.
 */
final class Pdf
{
    /**
     * @param  list<array{code?: string, url?: string, message?: string}>  $warnings
     */
    public function __construct(
        private readonly string $content,
        private readonly ?int $pages = null,
        private readonly array $warnings = [],
        private readonly int $warningCount = 0,
        private readonly ?int $used = null,
        private readonly ?int $limit = null,
        private readonly ?int $renderMs = null,
    ) {
    }

    public static function fromResponse(HttpResponse $response): self
    {
        $warnings = json_decode($response->header('X-PagedPDF-Warnings') ?? '[]', true);
        $warnings = is_array($warnings) ? array_values(array_filter($warnings, 'is_array')) : [];
        $count = self::int($response->header('X-PagedPDF-Warning-Count'));

        return new self(
            $response->body,
            self::int($response->header('X-PagedPDF-Pages')),
            $warnings,
            $count ?? count($warnings),
            self::int($response->header('X-PagedPDF-Used')),
            self::int($response->header('X-PagedPDF-Limit')),
            self::int($response->header('X-PagedPDF-Render-Ms')),
        );
    }

    private static function int(?string $value): ?int
    {
        return $value !== null && ctype_digit(trim($value)) ? (int) trim($value) : null;
    }

    /** The PDF's bytes. */
    public function content(): string
    {
        return $this->content;
    }

    public function pages(): ?int
    {
        return $this->pages;
    }

    /**
     * Up to 10 things that didn't load, such as a font or an image. The PDF
     * printed without them, so check this when a document looks wrong.
     *
     * @return list<array{code?: string, url?: string, message?: string}>
     */
    public function warnings(): array
    {
        return $this->warnings;
    }

    /** The total number of warnings, which can be more than the 10 listed. */
    public function warningCount(): int
    {
        return $this->warningCount;
    }

    public function hasWarnings(): bool
    {
        return $this->warningCount > 0 || $this->warnings !== [];
    }

    /** Documents used this month, including this one. */
    public function used(): ?int
    {
        return $this->used;
    }

    /** Your monthly document limit. */
    public function limit(): ?int
    {
        return $this->limit;
    }

    public function renderMs(): ?int
    {
        return $this->renderMs;
    }

    /** Writes the PDF to a file and returns the path. */
    public function save(string $path): string
    {
        if (file_put_contents($path, $this->content) === false) {
            throw new PagedPdfException("Could not write the PDF to {$path}.");
        }

        return $path;
    }

    /**
     * Stores the PDF on a Laravel filesystem disk and returns the path.
     */
    public function store(string $path, ?string $disk = null): string
    {
        if (! class_exists(\Illuminate\Support\Facades\Storage::class)) {
            throw new PagedPdfException('store() needs Laravel. Use save() to write to a file.');
        }

        if (! \Illuminate\Support\Facades\Storage::disk($disk)->put($path, $this->content)) {
            throw new PagedPdfException("Could not store the PDF at {$path}.");
        }

        return $path;
    }

    /** A response that opens the PDF in the browser. */
    public function inline(string $filename = 'document.pdf'): Response
    {
        return $this->response($filename, 'inline');
    }

    /** A response that downloads the PDF. */
    public function download(string $filename = 'document.pdf'): Response
    {
        return $this->response($filename, 'attachment');
    }

    private function response(string $filename, string $disposition): Response
    {
        if (! class_exists(Response::class)) {
            throw new PagedPdfException('inline() and download() need symfony/http-foundation, which Laravel and Symfony include.');
        }

        $response = new Response($this->content, 200, [
            'Content-Type' => 'application/pdf',
            'Content-Length' => (string) strlen($this->content),
        ]);
        $response->headers->set('Content-Disposition', $response->headers->makeDisposition(
            $disposition,
            $filename,
            self::asciiFallback($filename),
        ));

        return $response;
    }

    private static function asciiFallback(string $filename): string
    {
        $ascii = preg_replace('/[^\x20-\x7e]|[\/\\\\%"]/u', '_', $filename);

        return $ascii === null || $ascii === '' ? 'document.pdf' : $ascii;
    }

    public function __toString(): string
    {
        return $this->content;
    }
}
