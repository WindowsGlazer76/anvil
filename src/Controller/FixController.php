<?php

declare(strict_types=1);

namespace App\Controller;

use App\Entity\ContactForm;
use App\Entity\ServiceRequest;
use App\Enum\ContactSource;
use App\Enum\RequestType;
use App\Form\ServiceRequestType;
use App\Numbering\NumberRangeExhaustedException;
use App\Workflow\ServiceWorkflow;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\Form\FormError;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpFoundation\Session\FlashBagAwareSessionInterface;
use Symfony\Component\RateLimiter\RateLimiterFactoryInterface;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Contracts\Translation\TranslatorInterface;

/**
 * Customer area "Fix!" (default entry point).
 */
final class FixController extends AbstractController
{
    public const FLASH_SUBMISSION = 'submission';

    public function __construct(
        private readonly ServiceWorkflow $workflow,
        private readonly RateLimiterFactoryInterface $publicFormLimiter,
        private readonly TranslatorInterface $translator,
    ) {
    }

    #[Route('/', name: 'home', methods: ['GET'])]
    public function home(): Response
    {
        return $this->redirectToRoute('fix');
    }

    #[Route('/fix', name: 'fix', methods: ['GET'])]
    public function index(): Response
    {
        return $this->render('fix/index.html.twig');
    }

    #[Route('/fix/{type}', name: 'fix_request', requirements: ['type' => 'reparatur|wartung'], methods: ['GET', 'POST'])]
    public function request(string $type, Request $request): Response
    {
        $requestType = RequestType::fromSlug($type);
        $serviceRequest = new ServiceRequest($requestType, new ContactForm());

        $form = $this->createForm(ServiceRequestType::class, $serviceRequest, ['request_type' => $requestType]);
        $form->handleRequest($request);

        if ($form->isSubmitted() && !$this->publicFormLimiter->create((string) $request->getClientIp())->consume()->isAccepted()) {
            $form->addError(new FormError($this->translator->trans('form.rate_limited')));
        }

        if ($form->isSubmitted() && $form->isValid()) {
            try {
                $this->workflow->submitRequest($serviceRequest, ContactSource::Web, $request->getClientIp(), ServiceRequestType::images($form));
            } catch (NumberRangeExhaustedException) {
                $form->addError(new FormError($this->translator->trans('form.number_range_exhausted')));

                return $this->render('fix/request.html.twig', ['form' => $form, 'type' => $requestType], new Response(status: 503));
            }

            $this->addFlash(self::FLASH_SUBMISSION, [
                'kind' => 'request',
                'type' => $requestType->value,
                'requestNumber' => $serviceRequest->getNumber(),
                'contactFormNumber' => $serviceRequest->getContactForm()->getNumber(),
            ]);

            return $this->redirectToRoute('confirmation');
        }

        return $this->render('fix/request.html.twig', ['form' => $form, 'type' => $requestType]);
    }

    /**
     * Post/Redirect/Get target. The numbers are passed via a one-time flash message,
     * so they are not visible in the URL.
     */
    #[Route('/bestaetigung', name: 'confirmation', methods: ['GET'])]
    public function confirmation(Request $request): Response
    {
        $session = $request->getSession();
        $submission = $session instanceof FlashBagAwareSessionInterface
            ? ($session->getFlashBag()->get(self::FLASH_SUBMISSION)[0] ?? null)
            : null;

        if (!\is_array($submission)) {
            return $this->redirectToRoute('fix');
        }

        return $this->render('fix/confirmation.html.twig', ['submission' => $submission]);
    }
}
