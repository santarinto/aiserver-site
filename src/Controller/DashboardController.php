<?php

namespace App\Controller;

use App\Service\SnapshotProvider;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\Routing\Attribute\Route;

final class DashboardController extends AbstractController
{
    public function __construct(
        private readonly SnapshotProvider $snapshotProvider,
    ) {
    }

    #[Route('/api/dashboard/snapshot', name: 'app_api_dashboard_snapshot', methods: ['GET'])]
    public function snapshot(): JsonResponse
    {
        return new JsonResponse($this->snapshotProvider->current()->jsonSerialize());
    }
}
