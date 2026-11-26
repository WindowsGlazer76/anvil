<?php

declare(strict_types=1);

namespace App\Controller\Admin;

use App\Repository\ContactFormRepository;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;
use Symfony\Component\Routing\Attribute\Route;

/**
 * "Kundendaten": all contact forms, with or without a related request.
 */
#[Route('/admin/kundendaten')]
final class CustomerDataController extends AbstractAdminController
{
    private const FILTERS = [
        ContactFormRepository::FILTER_ALL,
        ContactFormRepository::FILTER_WITHOUT_CONTEXT,
        ContactFormRepository::FILTER_WITH_CONTEXT,
    ];

    #[Route('', name: 'admin_customers', methods: ['GET'])]
    public function index(Request $request, ContactFormRepository $repository): Response
    {
        $filter = $request->query->getString('filter', ContactFormRepository::FILTER_ALL);
        if (!\in_array($filter, self::FILTERS, true)) {
            $filter = ContactFormRepository::FILTER_ALL;
        }

        return $this->render('admin/customer/index.html.twig', [
            'contactForms' => $repository->findByContextFilter($filter),
            'filter' => $filter,
            'filters' => self::FILTERS,
        ]);
    }

    #[Route('/{number}', name: 'admin_customer_show', methods: ['GET'])]
    public function show(string $number, ContactFormRepository $repository): Response
    {
        $contactForm = $repository->findOneByNumber($number) ?? throw new NotFoundHttpException();

        return $this->render('admin/customer/show.html.twig', ['contactForm' => $contactForm]);
    }
}
