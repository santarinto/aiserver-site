<?php

namespace App\Classification;

use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Throwable;

final class EngineLabelResolver
{
    private const array DEFAULTS = [
        'maya' => 'project-maya',
        'llama-server' => 'llama.cpp',
        'llama.cpp' => 'llama.cpp',
        'qwen4' => 'qwen4-fast-sm75',
        'vllm' => 'vLLM',
        'sglang' => 'SGLang',
        'strata' => 'project-strata',
    ];

    /**
     * @var array<string, string>|null
     */
    private ?array $labels = null;

    public function __construct(
        #[Autowire('%env(ENGINE_LABELS_FILE)%')]
        private readonly string $mappingFile = 'config/engine_labels.example.php',
    ) {
    }

    public function label(?string $engine): ?string
    {
        if (null === $engine) {
            return null;
        }

        $slug = trim($engine);
        if ('' === $slug) {
            return null;
        }

        $labels = $this->labels();
        $key = strtolower($slug);
        if (isset($labels[$key])) {
            return $labels[$key];
        }

        return $this->sanitize(strtolower(basename(str_replace('\\', '/', $slug))));
    }

    public function mappingLabel(?string $engine): ?string
    {
        if (null === $engine) {
            return null;
        }

        $slug = trim($engine);
        if ('' === $slug) {
            return null;
        }

        $labels = $this->labels();
        $key = strtolower($slug);
        if (isset($labels[$key])) {
            return $labels[$key];
        }

        return $this->sanitize($slug);
    }

    /**
     * @return array<string, string>
     */
    private function labels(): array
    {
        if (null !== $this->labels) {
            return $this->labels;
        }

        $labels = [];
        foreach (self::DEFAULTS as $slug => $label) {
            $labels[strtolower($slug)] = $label;
        }

        try {
            $path = $this->mappingFile;
            if (!str_starts_with($path, '/')) {
                $path = dirname(__DIR__, 2).'/'.ltrim($path, '/');
            }
            if (is_file($path) && is_readable($path)) {
                $extra = require $path;
                if (is_array($extra)) {
                    foreach ($extra as $slug => $label) {
                        if (!is_string($slug) || '' === trim($slug) || !is_string($label) || '' === trim($label)) {
                            continue;
                        }
                        $labels[strtolower(trim($slug))] = $this->sanitize($label);
                    }
                }
            }
        } catch (Throwable) {
            // A broken local mapping falls back to the built-in labels.
        }

        return $this->labels = $labels;
    }

    private function sanitize(string $raw): string
    {
        $clean = trim((string) preg_replace('/[\x00-\x1F\x7F]+/', ' ', $raw));
        $clean = trim((string) preg_replace('/\s+/', ' ', $clean));
        if (strlen($clean) > 48) {
            return substr($clean, 0, 45).'...';
        }

        return $clean;
    }
}
