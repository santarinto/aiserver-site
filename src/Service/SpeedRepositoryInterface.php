<?php

namespace App\Service;

use App\Dto\SpeedSamplesResult;

interface SpeedRepositoryInterface
{
    public function fetchSamples(): SpeedSamplesResult;
}
