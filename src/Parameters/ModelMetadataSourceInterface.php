<?php

namespace App\Parameters;

interface ModelMetadataSourceInterface
{
    /**
     * @return list<ModelMetadata>
     */
    public function fetchModels(): array;
}
