<?php

declare(strict_types=1);

namespace App\Pdf;

use App\Entity\OrderCompletion;
use App\Entity\ServiceOrder;
use Twig\Environment;

/**
 * Builds the customer documents (Changes §8 B and C): Twig renders the HTML,
 * Gotenberg turns it into a PDF. The documents are always generated from the
 * stored data, so they can be downloaded again at any time and look the same.
 */
final class DocumentRenderer
{
    public function __construct(
        private readonly Environment $twig,
        private readonly GotenbergClient $gotenberg,
    ) {
    }

    public function orderPdf(ServiceOrder $order): string
    {
        return $this->gotenberg->htmlToPdf($this->orderHtml($order), $this->footerHtml($order->getNumber()));
    }

    public function completionPdf(OrderCompletion $completion): string
    {
        return $this->gotenberg->htmlToPdf($this->completionHtml($completion), $this->footerHtml($completion->getNumber()));
    }

    public function orderHtml(ServiceOrder $order): string
    {
        return $this->twig->render('pdf/order.html.twig', ['order' => $order]);
    }

    public function completionHtml(OrderCompletion $completion): string
    {
        return $this->twig->render('pdf/completion.html.twig', ['completion' => $completion]);
    }

    public static function orderFilename(ServiceOrder $order): string
    {
        return \sprintf('Auftrag_%s.pdf', $order->getNumber());
    }

    public static function completionFilename(OrderCompletion $completion): string
    {
        return \sprintf('Auftragsabschluss_%s.pdf', $completion->getNumber());
    }

    private function footerHtml(string $documentNumber): string
    {
        return $this->twig->render('pdf/_footer.html.twig', ['documentNumber' => $documentNumber]);
    }
}
