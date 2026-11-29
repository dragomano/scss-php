<?php

declare(strict_types=1);

namespace Bugo\SCSS\Services;

use Bugo\SCSS\Runtime\CallableDefinition;
use Bugo\SCSS\Runtime\ModuleForwardRule;
use Bugo\SCSS\Runtime\ModuleMemberKind;
use Bugo\SCSS\Runtime\Scope;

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
        $rule      = new ModuleForwardRule($prefix, $visibility, $members);
        $variables = $from->getModuleVariables();
        $mixins    = $from->getModuleMixins();
        $functions = $from->getModuleFunctions();

        if ($rebaseClosures) {
            $variables = $this->mergeImportMembers(
                $from,
                $from->getVariables(),
                $variables,
                ModuleMemberKind::Variable,
            );

            $mixins = $this->mergeImportMembers(
                $from,
                $from->getMixins(),
                $mixins,
                ModuleMemberKind::Mixin,
            );

            $functions = $this->mergeImportMembers(
                $from,
                $from->getFunctions(),
                $functions,
                ModuleMemberKind::Function,
            );
        }

        foreach ($variables as $name => $value) {
            if (! $rule->allows($name, true)) {
                continue;
            }

            $exportedName = $rule->exportName($name);

            $to->trackForwardedVariable($exportedName, $from, $name);

            if (
                $trackImportedVariables
                && (
                    ! $from->isBuiltinModuleScope()
                    || ! $to->hasVariable($exportedName)
                )
            ) {
                $entry = $from->findModuleVariableEntry($name)
                    ?? $from->findVariableEntry($name);

                $position = $entry?->valuePosition;

                if ($to->isImportedMember($exportedName, ModuleMemberKind::Variable)) {
                    $to->setVariableLocal($exportedName, $value, valuePosition: $position);
                }

                $to->trackImportedVariable($exportedName, $from, $name);
                $to->setVariableLocal($exportedName, $value, valuePosition: $position);
            }
        }

        foreach ($mixins as $name => $mixin) {
            if (! $rule->allows($name, false)) {
                continue;
            }

            $exportedName = $rule->exportName($name);

            $to->trackForwardedMixin($exportedName, $from, $name);

            if ($trackImportedVariables || $rebaseClosures) {
                $to->setMixin(
                    $exportedName,
                    $rebaseClosures
                        ? $this->rebaseCallable($mixin, $to)
                        : $mixin,
                );
            }
        }

        foreach ($functions as $name => $function) {
            if (! $rule->allows($name, false)) {
                continue;
            }

            $exportedName = $rule->exportName($name);

            $to->trackForwardedFunction($exportedName, $from, $name);

            if ($trackImportedVariables || $rebaseClosures) {
                $to->setFunction(
                    $exportedName,
                    $rebaseClosures
                        ? $this->rebaseCallable($function, $to)
                        : $function,
                );
            }
        }

        foreach ($from->getForwardedBuiltins() as $forwarded) {
            $to->addForwardedBuiltin($forwarded->forward($rule));
        }
    }

    /**
     * @template T
     * @param iterable<string, T> $local
     * @param array<string, T> $exports
     * @return array<string, T>
     */
    private function mergeImportMembers(
        Scope $scope,
        iterable $local,
        array $exports,
        ModuleMemberKind $kind,
    ): array {
        foreach ($local as $name => $value) {
            if (! $scope->isImportedMember($name, $kind)) {
                $exports[$name] = $value;
            }
        }

        return $exports;
    }

    private function rebaseCallable(
        CallableDefinition $definition,
        Scope $target,
    ): CallableDefinition {
        $target = $definition->closureScope->captureCallableImports($target);

        return new CallableDefinition(
            $definition->arguments,
            $definition->body,
            $target,
            $definition->line,
            $definition->importDirectory,
        );
    }
}
