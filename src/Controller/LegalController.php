<?php

declare(strict_types=1);

namespace App\Controller;

use App\Legal\TermsCatalog;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;
use Symfony\Component\Routing\Attribute\Route;

/**
 * Legal pages, placeholders until an operator provides the texts (Changes §12).
 */
final class LegalController extends AbstractController
{
    public function __construct(private readonly TermsCatalog $termsCatalog)
    {
    }

    #[Route('/impressum', name: 'legal_imprint', methods: ['GET'])]
    public function imprint(): Response
    {
        return $this->render('legal/imprint.html.twig');
    }

    #[Route('/datenschutz', name: 'legal_privacy', methods: ['GET'])]
    public function privacy(): Response
    {
        return $this->render('legal/privacy.html.twig');
    }

    #[Route('/agb', name: 'legal_terms', methods: ['GET'])]
    public function terms(): Response
    {
        return $this->renderTerms($this->termsCatalog->currentVersion());
    }

    /**
     * A specific version, linked from order documents (ADR-009): the customer always
     * reads exactly the text that applied when the order was created.
     */
    #[Route('/agb/{version}', name: 'legal_terms_version', requirements: ['version' => '\d{4}-\d{2}-\d{2}'], methods: ['GET'])]
    public function termsVersion(string $version): Response
    {
        if (!$this->termsCatalog->exists($version)) {
            throw new NotFoundHttpException();
        }

        return $this->renderTerms($version);
    }

    private function renderTerms(string $version): Response
    {
        return $this->render('legal/terms.html.twig', [
            'version' => $version,
            'isCurrent' => $version === $this->termsCatalog->currentVersion(),
            'termsTemplate' => $this->termsCatalog->templateFor($version),
        ]);
    }
}
