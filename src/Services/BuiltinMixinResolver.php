<?php

declare(strict_types=1);

namespace Bugo\SCSS\Services;

use Bugo\SCSS\Exceptions\ModuleResolutionException;
use Bugo\SCSS\Runtime\BuiltinMixinBinding;
use Bugo\SCSS\Runtime\ForwardedBuiltinModule;
use Bugo\SCSS\Runtime\ModuleMemberKind;
use Bugo\SCSS\Runtime\Scope;
use Bugo\SCSS\Utils\NameNormalizer;

final class BuiltinMixinResolver
{
    public static function resolve(
        ?Scope $scope,
        string $name,
        ?string $builtinModule = null,
    ): ?BuiltinMixinBinding {
        if ($scope?->findModuleMixin($name) !== null) {
            return null;
        }

        foreach ($scope?->getForwardedBuiltins() ?? [] as $forwarded) {
            if ($forwarded->module !== 'meta') {
                continue;
            }

            $member  = $forwarded->resolveCallableName($name);
            $binding = $member === null ? null : BuiltinMixinBinding::tryFrom($member);

            if ($binding !== null) {
                return $binding;
            }
        }

        return $builtinModule === 'meta'
            ? BuiltinMixinBinding::tryFrom(NameNormalizer::normalize($name))
            : null;
    }

    /**
     * @param list<ForwardedBuiltinModule>|null $forwards
     * @return array<string, BuiltinMixinBinding>
     */
    public static function exports(
        ?Scope $scope,
        ?string $builtinModule = null,
        ?array $forwards = null,
    ): array {
        $bindings = [];

        if ($builtinModule === 'meta') {
            foreach (BuiltinMixinBinding::cases() as $binding) {
                if ($scope?->findModuleMixin($binding->value) === null) {
                    $bindings[$binding->value] = $binding;
                }
            }
        }

        foreach ($forwards ?? $scope?->getForwardedBuiltins() ?? [] as $forwarded) {
            if ($forwarded->module !== 'meta') {
                continue;
            }

            foreach (BuiltinMixinBinding::cases() as $binding) {
                $name = $forwarded->exportCallableName($binding->value);

                if ($name !== null && $scope?->findModuleMixin($name) === null) {
                    if (isset($bindings[$name]) && $bindings[$name] !== $binding) {
                        throw ModuleResolutionException::forwardedMemberConflict(
                            $name,
                            ModuleMemberKind::Mixin,
                        );
                    }

                    $bindings[$name] = $binding;
                }
            }
        }

        return $bindings;
    }
}
