<?php

declare(strict_types=1);

namespace Bugo\SCSS\Services;

use Bugo\SCSS\Builtins\FunctionRegistry;
use Bugo\SCSS\Exceptions\ModuleResolutionException;
use Bugo\SCSS\Runtime\ModuleForwardRule;
use Bugo\SCSS\Runtime\ModuleMemberKind;
use Bugo\SCSS\Runtime\Scope;
use Bugo\SCSS\Utils\NameNormalizer;

final readonly class ModuleForwardValidator
{
    public function __construct(private FunctionRegistry $functions) {}

    public function validate(Scope $from, Scope $to, ModuleForwardRule $rule): void
    {
        $this->functions->validateFunctionForward($from, $to, $rule);
        $this->validateVariables($from, $to, $rule);
        $this->validateMixins($from, $to, $rule);
    }

    private function validateVariables(Scope $from, Scope $to, ModuleForwardRule $rule): void
    {
        foreach ($from->getModuleVariableOrigins() as $name => $origin) {
            if (! $rule->allows($name, true)) {
                continue;
            }

            $name     = NameNormalizer::normalize($rule->exportName($name));
            $previous = $to->findForwardedVariableOrigin($name);
            $existing = $previous !== null
                ? $previous['scope']->findModuleVariableOrigin($previous['name'])
                : null;

            if ($existing !== null && $existing !== $origin) {
                throw ModuleResolutionException::forwardedMemberConflict(
                    $name,
                    ModuleMemberKind::Variable,
                );
            }
        }
    }

    private function validateMixins(Scope $from, Scope $to, ModuleForwardRule $rule): void
    {
        $mixins           = $from->getModuleMixins() + BuiltinMixinResolver::exports($from);
        $previousBuiltins = null;

        foreach ($mixins as $name => $mixin) {
            if (! $rule->allows($name, false)) {
                continue;
            }

            $name     = NameNormalizer::normalize($rule->exportName($name));
            $existing = $to->findForwardedMixin($name);

            if ($existing === null) {
                $previousBuiltins ??= BuiltinMixinResolver::exports(
                    null,
                    forwards: $to->getForwardedBuiltins(),
                );

                $existing = $previousBuiltins[$name] ?? null;
            }

            if ($existing !== null && $existing !== $mixin) {
                throw ModuleResolutionException::forwardedMemberConflict(
                    $name,
                    ModuleMemberKind::Mixin,
                );
            }
        }
    }
}
