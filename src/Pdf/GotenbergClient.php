<?php

declare(strict_types=1);

namespace App\Pdf;

use Symfony\Component\Mime\Part\DataPart;
use Symfony\Component\Mime\Part\Multipart\FormDataPart;
use Symfony\Contracts\HttpClient\Exception\ExceptionInterface;
use Symfony\Contracts\HttpClient\HttpClientInterface;

/**
 * Converts HTML to PDF with the Gotenberg service (Chromium route), see ADR-016.
 */
final class GotenbergClient
{
    public function __construct(private readonly HttpClientInterface $gotenbergClient)
    {
    }

    /**
     * @param string      $html       complete HTML document, with all CSS inline
     * @param string|null $footerHtml repeated at the bottom of every page; may use the
     *                                Chromium placeholders <span class="pageNumber"> and
     *                                <span class="totalPages">
     *
     * @throws PdfGenerationException
     */
    public function htmlToPdf(string $html, ?string $footerHtml = null): string
    {
        $fields = [
            'files' => [new DataPart($html, 'index.html', 'text/html')],
            // A4 with room for the footer.
            'paperWidth' => '210mm',
            'paperHeight' => '297mm',
            'marginTop' => '16mm',
            'marginBottom' => '20mm',
            'marginLeft' => '18mm',
            'marginRight' => '18mm',
            'printBackground' => 'true',
        ];

        if (null !== $footerHtml) {
            $fields['files'][] = new DataPart($footerHtml, 'footer.html', 'text/html');
        }

        $form = new FormDataPart($fields);

        try {
            $response = $this->gotenbergClient->request('POST', '/forms/chromium/convert/html', [
                'headers' => $form->getPreparedHeaders()->toArray(),
                'body' => $form->bodyToIterable(),
            ]);

            $pdf = $response->getContent();
        } catch (ExceptionInterface $exception) {
            throw new PdfGenerationException('Gotenberg could not render the document: '.$exception->getMessage(), previous: $exception);
        }

        if (!str_starts_with($pdf, '%PDF-')) {
            throw new PdfGenerationException('Gotenberg did not return a PDF document.');
        }

        return $pdf;
    }
}
