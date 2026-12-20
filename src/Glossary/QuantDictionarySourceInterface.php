<?php

namespace App\Glossary;

interface QuantDictionarySourceInterface
{
    /**
     * @return array<string, string> uppercase quant label => Russian description
     */
    public function fetchQuantDescriptions(): array;
}
