<?php

declare(strict_types=1);

namespace Bugo\SCSS\Runtime;

use Bugo\SCSS\Utils\NameNormalizer;

use function count;

final readonly class ForwardedBuiltinModule
{
    /** @param list<ModuleForwardRule> $rules */
    public function __construct(public string $module, private array $rules = []) {}

    public function forward(ModuleForwardRule $rule): self
    {
        return new self($this->module, [...$this->rules, $rule]);
    }

    public function resolveCallableName(string $name): ?string
    {
        if ($this->rules === []) {
            $name = NameNormalizer::normalize($name);
        }

        for ($index = count($this->rules) - 1; $index >= 0; $index--) {
            if (NameNormalizer::isPrivate($name)) {
                return null;
            }

            $name = $this->rules[$index]->importCallableName($name);

            if ($name === null) {
                return null;
            }
        }

        return NameNormalizer::isPrivate($name) ? null : $name;
    }

    public function exportCallableName(string $name): ?string
    {
        if (NameNormalizer::isPrivate($name)) {
            return null;
        }

        foreach ($this->rules as $rule) {
            if (! $rule->allows($name, false)) {
                return null;
            }

            $name = $rule->exportName($name);

            if (NameNormalizer::isPrivate($name)) {
                return null;
            }
        }

        return NameNormalizer::normalize($name);
    }
}
