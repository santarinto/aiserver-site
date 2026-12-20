<?php

namespace App\ModelFamilies;

interface ModelFamilyDictionarySourceInterface
{
    /**
     * @return array<string, array<string, array{family: string, label: ?string}>> source => source_id => match
     */
    public function fetchAliases(): array;
}
