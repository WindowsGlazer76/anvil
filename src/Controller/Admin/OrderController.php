<?php

declare(strict_types=1);

namespace App\Controller\Admin;

use App\Entity\ServiceOrder;
use App\Enum\StatusFilter;
use App\Form\Data\OrderCompletionData;
use App\Form\OrderCompletionType;
use App\Numbering\NumberRangeExhaustedException;
use App\Pdf\DocumentRenderer;
use App\Pdf\PdfGenerationException;
use App\Repository\ServiceOrderRepository;
use App\Workflow\InvalidTransitionException;
use App\Workflow\ServiceWorkflow;
use Symfony\Bridge\Doctrine\Attribute\MapEntity;
use Symfony\Component\Form\FormError;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Contracts\Translation\TranslatorInterface;

#[Route('/admin/auftraege')]
final class OrderController extends AbstractAdminController
{
    public function __construct(
        private readonly ServiceWorkflow $workflow,
        private readonly TranslatorInterface $translator,
    ) {
    }

    #[Route('', name: 'admin_orders', methods: ['GET'])]
    public function index(Request $request, ServiceOrderRepository $repository): Response
    {
        $filter = StatusFilter::fromQuery($request->query->getString('status'));

        return $this->render('admin/order/index.html.twig', [
            'orders' => $repository->findByFilter($filter),
            'filter' => $filter,
            'filters' => StatusFilter::cases(),
        ]);
    }

    #[Route('/{number}', name: 'admin_order_show', methods: ['GET'])]
    public function show(#[MapEntity(mapping: ['number' => 'number'])] ServiceOrder $order): Response
    {
        return $this->render('admin/order/show.html.twig', ['order' => $order]);
    }

    /**
     * Order document for the customer (Changes §8 B), generated from the stored data,
     * so it can be downloaded again at any time.
     */
    #[Route('/{number}/pdf', name: 'admin_order_pdf', methods: ['GET'])]
    public function pdf(#[MapEntity(mapping: ['number' => 'number'])] ServiceOrder $order, DocumentRenderer $documents): Response
    {
        try {
            return $this->pdfResponse($documents->orderPdf($order), DocumentRenderer::orderFilename($order));
        } catch (PdfGenerationException) {
            $this->addFlash('error', 'pdf.error');

            return $this->redirectToRoute('admin_order_show', ['number' => $order->getNumber()]);
        }
    }

    /**
     * Flow C: complete an open order (Changes §8 C).
     */
    #[Route('/{number}/abschluss', name: 'admin_order_complete', methods: ['GET', 'POST'])]
    public function complete(#[MapEntity(mapping: ['number' => 'number'])] ServiceOrder $order, Request $request): Response
    {
        if (!$order->isOpen()) {
            $this->addFlash('error', 'workflow.order_not_open');

            return $this->redirectToRoute('admin_order_show', ['number' => $order->getNumber()]);
        }

        $data = new OrderCompletionData();
        $form = $this->createForm(OrderCompletionType::class, $data);
        $form->handleRequest($request);

        if ($form->isSubmitted() && $form->isValid()) {
            try {
                $completion = $this->workflow->completeOrder($order, $data);
                $this->addFlash('success', $this->translator->trans('flash.completion_created', ['%number%' => $completion->getNumber()]));

                return $this->redirectToRoute('admin_completion_show', ['number' => $completion->getNumber()]);
            } catch (InvalidTransitionException $exception) {
                $this->addFlash('error', $exception->getMessage());

                return $this->redirectToRoute('admin_order_show', ['number' => $order->getNumber()]);
            } catch (NumberRangeExhaustedException) {
                $form->addError(new FormError($this->translator->trans('form.number_range_exhausted')));
            }
        }

        return $this->render('admin/order/complete.html.twig', ['order' => $order, 'form' => $form]);
    }

    #[Route('/{number}/storno', name: 'admin_order_cancel', methods: ['POST'])]
    public function cancel(#[MapEntity(mapping: ['number' => 'number'])] ServiceOrder $order, Request $request): Response
    {
        $this->assertCsrf($request, 'cancel-'.$order->getNumber());

        $this->runTransition(
            fn () => $this->workflow->cancelOrder($order),
            $this->translator->trans('flash.order_cancelled', ['%number%' => $order->getNumber()]),
        );

        return $this->redirectToRoute('admin_order_show', ['number' => $order->getNumber()]);
    }
}
