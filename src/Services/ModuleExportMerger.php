<?php

declare(strict_types=1);

namespace Bugo\SCSS\Services;

use Bugo\SCSS\Runtime\CallableDefinition;
use Bugo\SCSS\Runtime\Scope;
use Bugo\SCSS\Utils\NameNormalizer;

use function array_keys;
use function array_unique;
use function in_array;
use function substr;

final readonly class ModuleExportMerger
{
    /**
     * @param array<int, string> $members
     */
    public function merge(
        Scope $from,
        Scope $to,
        ?string $prefix = null,
        ?string $visibility = null,
        array $members = [],
        bool $trackImportedVariables = false,
        bool $rebaseClosures = false,
    ): void {
        $normalizedMembers = $this->normalizeForwardMembers($members);

        foreach (array_keys($from->getVariables()) as $name) {
            if (! $this->shouldForwardMember($name, true, $visibility, $normalizedMembers, $prefix)) {
                continue;
            }

            if ($from->isImportedMember($name)) {
                continue;
            }

            $exportedName = $this->prefixExportName($name, $prefix);

            $to->setVariableLocal($exportedName, $from->getVariable($name));
            $to->trackForwardedVariable($exportedName, $from, $name);

            if ($trackImportedVariables) {
                $to->trackImportedVariable($exportedName, $from, $name);
            }
        }

        foreach ($from->getMixins() as $name => $mixin) {
            if (! $this->shouldForwardMember($name, false, $visibility, $normalizedMembers, $prefix)) {
                continue;
            }

            if ($from->isImportedMember($name)) {
                continue;
            }

            $to->setMixin(
                $this->prefixExportName($name, $prefix),
                $rebaseClosures
                    ? new CallableDefinition($mixin->arguments, $mixin->body, $to, $mixin->line)
                    : $mixin,
            );
        }

        foreach ($from->getFunctions() as $name => $function) {
            if (! $this->shouldForwardMember($name, false, $visibility, $normalizedMembers, $prefix)) {
                continue;
            }

            if ($from->isImportedMember($name)) {
                continue;
            }

            $to->setFunction(
                $this->prefixExportName($name, $prefix),
                $rebaseClosures
                    ? new CallableDefinition($function->arguments, $function->body, $to, $function->line)
                    : $function,
            );
        }
    }

    private function prefixExportName(string $name, ?string $prefix): string
    {
        if ($prefix === null || $prefix === '') {
            return $name;
        }

        return $prefix . $name;
    }

    /**
     * @param array<int, string> $members
     * @return array{variables: array<int, string>, others: array<int, string>}
     */
    private function normalizeForwardMembers(array $members): array
    {
        $variables = [];
        $others    = [];

        foreach ($members as $member) {
            if ($member === '') {
                continue;
            }

            if ($member[0] === '$') {
                $variables[] = NameNormalizer::normalize(substr($member, 1));

                continue;
            }

            $others[] = NameNormalizer::normalize($member);
        }

        return [
            'variables' => array_unique($variables),
            'others'    => array_unique($others),
        ];
    }

    /**
     * @param array{variables: array<int, string>, others: array<int, string>} $members
     */
    private function shouldForwardMember(
        string $name,
        bool $isVariable,
        ?string $visibility,
        array $members,
        ?string $prefix = null,
    ): bool {
        if ($visibility !== 'show' && $visibility !== 'hide') {
            return true;
        }

        $effectiveName  = $this->prefixExportName($name, $prefix);
        $normalizedName = NameNormalizer::normalize($effectiveName);
        $set            = $isVariable ? $members['variables'] : $members['others'];
        $contains       = in_array($normalizedName, $set, true);

        return $visibility === 'show' ? $contains : ! $contains;
    }
}
