<?php

declare(strict_types=1);

namespace App\Controller\Admin;

use App\Workflow\InvalidTransitionException;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\Request;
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
