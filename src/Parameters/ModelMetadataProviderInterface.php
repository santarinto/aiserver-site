<?php

namespace App\Parameters;

interface ModelMetadataProviderInterface
{
    /**
     * @param list<string> $models
     *
     * @return array<string, ?ModelMetadata>
     */
    public function findMetadataForModels(array $models): array;
}
