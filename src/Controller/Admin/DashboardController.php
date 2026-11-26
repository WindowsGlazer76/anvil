<?php

declare(strict_types=1);

namespace App\Controller\Admin;

use App\Repository\ContactFormRepository;
use App\Repository\OrderCompletionRepository;
use App\Repository\ServiceOrderRepository;
use App\Repository\ServiceRequestRepository;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;

final class DashboardController extends AbstractAdminController
{
    #[Route('/admin', name: 'admin_home', methods: ['GET'])]
    public function index(
        ServiceRequestRepository $requests,
        ServiceOrderRepository $orders,
        OrderCompletionRepository $completions,
        ContactFormRepository $contactForms,
    ): Response {
        return $this->render('admin/dashboard.html.twig', [
            'requestCounts' => $requests->countByStatus(),
            'orderCounts' => $orders->countByStatus(),
            'completionCounts' => $completions->countByStatus(),
            'contactCounts' => $contactForms->countByContext(),
        ]);
    }
}
