<?php

declare(strict_types=1);

namespace App\Controller\Admin;

use App\Entity\ContactForm;
use App\Entity\ServiceRequest;
use App\Enum\ContactSource;
use App\Enum\RequestType;
use App\Enum\StatusFilter;
use App\Form\Data\OrderCreationData;
use App\Form\OrderCreationType;
use App\Form\ServiceRequestType;
use App\Numbering\NumberRangeExhaustedException;
use App\Repository\ServiceRequestRepository;
use App\Workflow\InvalidTransitionException;
use App\Workflow\ServiceWorkflow;
use Symfony\Bridge\Doctrine\Attribute\MapEntity;
use Symfony\Component\Form\FormError;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Contracts\Translation\TranslatorInterface;

#[Route('/admin/antraege')]
final class RequestController extends AbstractAdminController
{
    public function __construct(
        private readonly ServiceWorkflow $workflow,
        private readonly TranslatorInterface $translator,
    ) {
    }

    #[Route('', name: 'admin_requests', methods: ['GET'])]
    public function index(Request $request, ServiceRequestRepository $repository): Response
    {
        $filter = StatusFilter::fromQuery($request->query->getString('status'));

        return $this->render('admin/request/index.html.twig', [
            'requests' => $repository->findByFilter($filter),
            'filter' => $filter,
            'filters' => StatusFilter::cases(),
        ]);
    }

    /**
     * "+" button: requests that reach the company through other channels.
     * Same form as for customers, but source MANUAL and no IP (Changes §8).
     */
    #[Route('/neu/{type}', name: 'admin_request_new', requirements: ['type' => 'reparatur|wartung'], methods: ['GET', 'POST'])]
    public function new(string $type, Request $request): Response
    {
        $requestType = RequestType::fromSlug($type);
        $serviceRequest = new ServiceRequest($requestType, new ContactForm());

        $form = $this->createForm(ServiceRequestType::class, $serviceRequest, [
            'request_type' => $requestType,
            'honeypot' => false,
        ]);
        $form->handleRequest($request);

        if ($form->isSubmitted() && $form->isValid()) {
            try {
                $this->workflow->submitRequest($serviceRequest, ContactSource::Manual, null, ServiceRequestType::images($form));
                $this->addFlash('success', $this->translator->trans('flash.request_created', ['%number%' => $serviceRequest->getNumber()]));

                return $this->redirectToRoute('admin_request_show', ['number' => $serviceRequest->getNumber()]);
            } catch (NumberRangeExhaustedException) {
                $form->addError(new FormError($this->translator->trans('form.number_range_exhausted')));
            }
        }

        return $this->render('admin/request/new.html.twig', ['form' => $form, 'type' => $requestType]);
    }

    #[Route('/{number}', name: 'admin_request_show', methods: ['GET'])]
    public function show(#[MapEntity(mapping: ['number' => 'number'])] ServiceRequest $serviceRequest): Response
    {
        return $this->render('admin/request/show.html.twig', ['request' => $serviceRequest]);
    }

    /**
     * Flow B: create an order from an open request (Changes §8 B).
     */
    #[Route('/{number}/auftrag', name: 'admin_request_create_order', methods: ['GET', 'POST'])]
    public function createOrder(#[MapEntity(mapping: ['number' => 'number'])] ServiceRequest $serviceRequest, Request $request): Response
    {
        if (!$serviceRequest->isOpen()) {
            $this->addFlash('error', 'workflow.request_not_open');

            return $this->redirectToRoute('admin_request_show', ['number' => $serviceRequest->getNumber()]);
        }

        $data = new OrderCreationData();
        $form = $this->createForm(OrderCreationType::class, $data);
        $form->handleRequest($request);

        if ($form->isSubmitted() && $form->isValid()) {
            try {
                $order = $this->workflow->createOrder($serviceRequest, $data);
                $this->addFlash('success', $this->translator->trans('flash.order_created', ['%number%' => $order->getNumber()]));

                return $this->redirectToRoute('admin_order_show', ['number' => $order->getNumber()]);
            } catch (InvalidTransitionException $exception) {
                $this->addFlash('error', $exception->getMessage());

                return $this->redirectToRoute('admin_request_show', ['number' => $serviceRequest->getNumber()]);
            } catch (NumberRangeExhaustedException) {
                $form->addError(new FormError($this->translator->trans('form.number_range_exhausted')));
            }
        }

        return $this->render('admin/request/create_order.html.twig', ['request' => $serviceRequest, 'form' => $form]);
    }

    #[Route('/{number}/storno', name: 'admin_request_cancel', methods: ['POST'])]
    public function cancel(#[MapEntity(mapping: ['number' => 'number'])] ServiceRequest $serviceRequest, Request $request): Response
    {
        $this->assertCsrf($request, 'cancel-'.$serviceRequest->getNumber());

        $this->runTransition(
            fn () => $this->workflow->cancelRequest($serviceRequest),
            $this->translator->trans('flash.request_cancelled', ['%number%' => $serviceRequest->getNumber()]),
        );

        return $this->redirectToRoute('admin_request_show', ['number' => $serviceRequest->getNumber()]);
    }
}
