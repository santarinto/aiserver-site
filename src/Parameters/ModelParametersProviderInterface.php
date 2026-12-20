<?php

namespace App\Parameters;

interface ModelParametersProviderInterface
{
    /**
     * @param list<string> $models
     *
     * @return array<string, ?float>
     */
    public function findForModels(array $models): array;
}
