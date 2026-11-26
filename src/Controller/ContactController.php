<?php

declare(strict_types=1);

namespace App\Controller;

use App\Entity\ContactForm;
use App\Form\ContactPageType;
use App\Numbering\NumberRangeExhaustedException;
use App\Workflow\ServiceWorkflow;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\Form\FormError;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\RateLimiter\RateLimiterFactoryInterface;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Contracts\Translation\TranslatorInterface;

final class ContactController extends AbstractController
{
    public function __construct(
        private readonly ServiceWorkflow $workflow,
        private readonly RateLimiterFactoryInterface $publicFormLimiter,
        private readonly TranslatorInterface $translator,
    ) {
    }

    #[Route('/kontakt', name: 'contact', methods: ['GET', 'POST'])]
    public function index(Request $request): Response
    {
        $contactForm = new ContactForm();
        $form = $this->createForm(ContactPageType::class, $contactForm);
        $form->handleRequest($request);

        if ($form->isSubmitted() && !$this->publicFormLimiter->create((string) $request->getClientIp())->consume()->isAccepted()) {
            $form->addError(new FormError($this->translator->trans('form.rate_limited')));
        }

        if ($form->isSubmitted() && $form->isValid()) {
            try {
                $this->workflow->submitContactForm($contactForm, $request->getClientIp());
            } catch (NumberRangeExhaustedException) {
                $form->addError(new FormError($this->translator->trans('form.number_range_exhausted')));

                return $this->render('contact/index.html.twig', ['form' => $form], new Response(status: 503));
            }

            $this->addFlash(FixController::FLASH_SUBMISSION, [
                'kind' => 'contact',
                'contactFormNumber' => $contactForm->getNumber(),
            ]);

            return $this->redirectToRoute('confirmation');
        }

        return $this->render('contact/index.html.twig', ['form' => $form]);
    }
}
