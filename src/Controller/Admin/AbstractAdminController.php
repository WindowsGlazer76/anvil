<?php

declare(strict_types=1);

namespace App\Controller\Admin;

use App\Workflow\InvalidTransitionException;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\HeaderUtils;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Exception\AccessDeniedHttpException;
use Symfony\Component\Security\Http\Attribute\IsGranted;

/**
 * Base for the company area under /admin (ADR-006, ADR-010).
 */
#[IsGranted('ROLE_ADMIN')]
abstract class AbstractAdminController extends AbstractController
{
    /**
     * Data-changing actions are POST requests with a CSRF token, never plain links (ADR-010).
     */
    protected function assertCsrf(Request $request, string $tokenId): void
    {
        if (!$this->isCsrfTokenValid($tokenId, $request->getPayload()->getString('_token'))) {
            throw new AccessDeniedHttpException('Invalid CSRF token.');
        }
    }

    /**
     * PDF download with personal data: never cached, always saved as a file.
     */
    protected function pdfResponse(string $pdf, string $filename): Response
    {
        $response = new Response($pdf, Response::HTTP_OK, ['Content-Type' => 'application/pdf']);
        $response->headers->set('Content-Disposition', HeaderUtils::makeDisposition(HeaderUtils::DISPOSITION_ATTACHMENT, $filename));
        $response->headers->set('Cache-Control', 'no-store, private');

        return $response;
    }

    /**
     * Runs a workflow action and turns a rejected transition into an error message.
     *
     * @param callable(): void $action
     */
    protected function runTransition(callable $action, string $successMessage): void
    {
        try {
            $action();
            $this->addFlash('success', $successMessage);
        } catch (InvalidTransitionException $exception) {
            $this->addFlash('error', $exception->getMessage());
        }
    }
}
