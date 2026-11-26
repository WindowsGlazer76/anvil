<?php

declare(strict_types=1);

namespace App\Controller;

use App\Legal\TermsCatalog;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;

/**
 * Legal pages, placeholders until an operator provides the texts (Changes §12).
 */
final class LegalController extends AbstractController
{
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
    public function terms(TermsCatalog $termsCatalog): Response
    {
        $version = $termsCatalog->currentVersion();

        return $this->render('legal/terms.html.twig', [
            'version' => $version,
            'termsTemplate' => $termsCatalog->templateFor($version),
        ]);
    }
}
