<?php

namespace App\ModelFamilies;

interface ModelFamilyResolverInterface
{
    /**
     * @param array<string, list<string>> $sourcesByModel model id => sample source keys
     *
     * @return array<string, ?ModelFamilyMatch> model id => family and optional short label
     */
    public function resolveModelFamilies(array $sourcesByModel): array;
}
