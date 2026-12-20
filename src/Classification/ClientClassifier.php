<?php

namespace App\Classification;

use InvalidArgumentException;
use Symfony\Component\DependencyInjection\Attribute\Autowire;

final class ClientClassifier
{
    /**
     * @var array{ignore: list<string>, chat: list<string>, chat_sources: list<string>}
     */
    private readonly array $rules;

    /**
     * @param array{ignore?: list<string>, chat?: list<string>, chat_sources?: list<string>}|string $rules
     */
    public function __construct(
        #[Autowire('%env(CLIENT_RULES_FILE)%')]
        array|string $rules,
    ) {
        if (is_string($rules)) {
            $rules = self::loadFile($rules);
        }

        $this->rules = self::validate($rules);
    }

    public function classify(?string $client, string $source): TrafficClass
    {
        $value = null === $client ? '' : trim($client);
        if ('' === $value) {
            return TrafficClass::Ignore;
        }

        foreach ($this->rules['ignore'] as $pattern) {
            if ($this->matches($pattern, $value)) {
                return TrafficClass::Ignore;
            }
        }

        foreach ($this->rules['chat'] as $pattern) {
            if ($this->matches($pattern, $value)) {
                return TrafficClass::Chat;
            }
        }

        if (in_array($source, $this->rules['chat_sources'], true)) {
            return TrafficClass::Chat;
        }

        return TrafficClass::Agent;
    }

    private function matches(string $pattern, string $value): bool
    {
        return fnmatch($pattern, $value, FNM_CASEFOLD);
    }

    /**
     * @return array{ignore?: list<string>, chat?: list<string>, chat_sources?: list<string>}
     */
    private static function loadFile(string $path): array
    {
        if (!str_starts_with($path, '/')) {
            $path = dirname(__DIR__, 2).'/'.ltrim($path, '/');
        }

        if (!is_file($path) || !is_readable($path)) {
            throw new InvalidArgumentException('Client rules file is not readable.');
        }

        $rules = require $path;
        if (!is_array($rules)) {
            throw new InvalidArgumentException('Client rules file must return an array.');
        }

        return $rules;
    }

    /**
     * @param array<string, mixed> $rules
     *
     * @return array{ignore: list<string>, chat: list<string>, chat_sources: list<string>}
     */
    private static function validate(array $rules): array
    {
        $normalized = [];
        foreach (['ignore', 'chat', 'chat_sources'] as $key) {
            $value = $rules[$key] ?? [];
            if (!is_array($value)) {
                throw new InvalidArgumentException(sprintf('Client rules "%s" must be a list.', $key));
            }
            foreach ($value as $item) {
                if (!is_string($item) || '' === $item) {
                    throw new InvalidArgumentException(sprintf('Client rules "%s" must contain non-empty strings.', $key));
                }
            }
            $normalized[$key] = array_values($value);
        }

        if ([] === $normalized['chat_sources']) {
            $normalized['chat_sources'] = ['chat_history'];
        }

        return [
            'ignore' => $normalized['ignore'],
            'chat' => $normalized['chat'],
            'chat_sources' => $normalized['chat_sources'],
        ];
    }
}
