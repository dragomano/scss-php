<?php

declare(strict_types=1);

namespace Bugo\SCSS\Runtime;

use Bugo\SCSS\Utils\NameNormalizer;

use function str_starts_with;
use function strlen;
use function substr;

final readonly class ModuleForwardRule
{
    private string $prefix;

    private string $normalizedPrefix;

    /** @var array<string, true> */
    private array $variables;

    /** @var array<string, true> */
    private array $callables;

    /** @param array<int, string> $members */
    public function __construct(
        ?string $prefix = null,
        private ?string $visibility = null,
        array $members = [],
    ) {
        $this->prefix           = $prefix ?? '';
        $this->normalizedPrefix = NameNormalizer::normalize($this->prefix);

        $variables = [];
        $callables = [];

        foreach ($members as $member) {
            if ($member === '') {
                continue;
            }

            if ($member[0] === '$') {
                $variables[NameNormalizer::normalize(substr($member, 1))] = true;
            } else {
                $callables[NameNormalizer::normalize($member)] = true;
            }
        }

        $this->variables = $variables;
        $this->callables = $callables;
    }

    public function exportName(string $name): string
    {
        return $this->prefix . $name;
    }

    public function allows(string $name, bool $isVariable): bool
    {
        if ($this->visibility !== 'show' && $this->visibility !== 'hide') {
            return true;
        }

        return $this->allowsExportedName(
            NameNormalizer::normalize($this->exportName($name)),
            $isVariable,
        );
    }

    public function importCallableName(string $name): ?string
    {
        $name         = NameNormalizer::normalize($name);
        $exportedName = $name;

        if (! str_starts_with($name, $this->normalizedPrefix)) {
            return null;
        }

        $name = substr($name, strlen($this->normalizedPrefix));

        return $name !== '' && $this->allowsExportedName($exportedName, false) ? $name : null;
    }

    private function allowsExportedName(string $normalizedName, bool $isVariable): bool
    {
        $contains = $isVariable
            ? isset($this->variables[$normalizedName])
            : isset($this->callables[$normalizedName]);

        return match ($this->visibility) {
            'show'  => $contains,
            'hide'  => ! $contains,
            default => true,
        };
    }
}
