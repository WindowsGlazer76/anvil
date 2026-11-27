<?php

declare(strict_types=1);

namespace App\Controller\Admin;

use App\Entity\OrderCompletion;
use App\Enum\StatusFilter;
use App\Pdf\DocumentRenderer;
use App\Pdf\PdfGenerationException;
use App\Repository\OrderCompletionRepository;
use App\Workflow\ServiceWorkflow;
use Symfony\Bridge\Doctrine\Attribute\MapEntity;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Contracts\Translation\TranslatorInterface;

#[Route('/admin/abschluesse')]
final class CompletionController extends AbstractAdminController
{
    public function __construct(
        private readonly ServiceWorkflow $workflow,
        private readonly TranslatorInterface $translator,
    ) {
    }

    #[Route('', name: 'admin_completions', methods: ['GET'])]
    public function index(Request $request, OrderCompletionRepository $repository): Response
    {
        $filter = StatusFilter::fromQuery($request->query->getString('status'));
        // Completions have no open state, the filter bar offers only All / Done / Cancelled.
        if (StatusFilter::Open === $filter) {
            $filter = StatusFilter::All;
        }

        return $this->render('admin/completion/index.html.twig', [
            'completions' => $repository->findByFilter($filter),
            'filter' => $filter,
            'filters' => [StatusFilter::All, StatusFilter::Done, StatusFilter::Cancelled],
        ]);
    }

    #[Route('/{number}', name: 'admin_completion_show', methods: ['GET'])]
    public function show(#[MapEntity(mapping: ['number' => 'number'])] OrderCompletion $completion): Response
    {
        return $this->render('admin/completion/show.html.twig', ['completion' => $completion]);
    }

    /**
     * Completion document for the customer (Changes §8 C).
     */
    #[Route('/{number}/pdf', name: 'admin_completion_pdf', methods: ['GET'])]
    public function pdf(#[MapEntity(mapping: ['number' => 'number'])] OrderCompletion $completion, DocumentRenderer $documents): Response
    {
        try {
            return $this->pdfResponse($documents->completionPdf($completion), DocumentRenderer::completionFilename($completion));
        } catch (PdfGenerationException) {
            $this->addFlash('error', 'pdf.error');

            return $this->redirectToRoute('admin_completion_show', ['number' => $completion->getNumber()]);
        }
    }

    #[Route('/{number}/storno', name: 'admin_completion_cancel', methods: ['POST'])]
    public function cancel(#[MapEntity(mapping: ['number' => 'number'])] OrderCompletion $completion, Request $request): Response
    {
        $this->assertCsrf($request, 'cancel-'.$completion->getNumber());

        $this->runTransition(
            fn () => $this->workflow->cancelCompletion($completion),
            $this->translator->trans('flash.completion_cancelled', ['%number%' => $completion->getNumber()]),
        );

        return $this->redirectToRoute('admin_completion_show', ['number' => $completion->getNumber()]);
    }
}
