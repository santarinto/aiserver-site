<?php

namespace App\Controller;

use App\Dto\SpeedFilter;
use App\Service\SpeedService;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\Routing\Attribute\Route;

final class InferenceSpeedController extends AbstractController
{
    public function __construct(
        private readonly SpeedService $speedService,
    ) {
    }

    #[Route('/api/inference/speed', name: 'app_api_inference_speed', methods: ['GET'])]
    public function api(Request $request): JsonResponse
    {
        $rawFilter = $request->query->getString('filter', SpeedFilter::All->value);
        $filter = SpeedFilter::tryFrom($rawFilter);

        if (null === $filter) {
            return new JsonResponse([
                'status' => 'error',
                'filter' => $rawFilter,
                'periods' => [],
                'models' => [],
                'errors' => [[
                    'source' => 'request',
                    'code' => 'invalid_filter',
                    'message' => 'Filter must be all, agent or chat',
                ]],
            ], 400);
        }

        return new JsonResponse($this->speedService->report($filter));
    }
}
