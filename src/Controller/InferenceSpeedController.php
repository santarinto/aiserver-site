<?php

namespace App\Controller;

use App\Dto\SpeedFilter;
use App\Dto\SpeedReport;
use App\Glossary\TerminologyGlossary;
use App\Service\DiskModelsService;
use App\Service\HardwareService;
use App\Service\ServerStatusService;
use App\Service\SpeedService;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;

final class InferenceSpeedController extends AbstractController
{
    public function __construct(
        private readonly SpeedService $speedService,
        private readonly ServerStatusService $serverStatusService,
        private readonly HardwareService $hardwareService,
        private readonly DiskModelsService $diskModelsService,
        private readonly TerminologyGlossary $glossary,
    ) {
    }

    #[Route('/', name: 'app_home', methods: ['GET'])]
    public function page(): Response
    {
        $agentReport = $this->speedService->report(SpeedFilter::Agent);
        $chatReport = $this->speedService->report(SpeedFilter::Chat);

        return $this->render('speed/index.html.twig', [
            'server_status' => $this->serverStatusService->current(),
            'hardware' => $this->hardwareService->current(),
            'disk_models' => $this->diskModelsService->current(),
            'glossary' => $this->glossary->forReports($agentReport, $chatReport),
            'tables' => [
                [
                    'key' => 'agent',
                    'title' => 'Агентская разработка',
                    'report' => $agentReport,
                ],
                [
                    'key' => 'chat',
                    'title' => 'Чат',
                    'report' => $chatReport,
                ],
            ],
            'periods' => SpeedReport::PERIODS,
            'period_labels' => [
                '1h' => '1 час',
                '24h' => '24 часа',
                '30d' => '30 дней',
                'all' => 'Всё время',
            ],
        ]);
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
