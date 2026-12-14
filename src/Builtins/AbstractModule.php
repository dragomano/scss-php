<?php

declare(strict_types=1);

namespace Bugo\SCSS\Builtins;

use Bugo\SCSS\Runtime\BuiltinCallContext;
use Bugo\SCSS\Values\SassValue;
use Override;

use function array_combine;
use function array_merge;
use function str_contains;
use function strtolower;

abstract class AbstractModule implements ModuleInterface
{
    protected ?BuiltinCallContext $activeBuiltinContext = null;

    #[Override]
    abstract public function getName(): string;

    /** @return array<int, string> */
    #[Override]
    public function getFunctions(): array
    {
        return BuiltinFunctionCatalog::for(static::class)->exportedNames();
    }

    /** @return array<string, string> */
    #[Override]
    public function getGlobalAliases(): array
    {
        $catalog = BuiltinFunctionCatalog::for(static::class);

        return $this->globalAliases(
            $catalog->identityGlobalFunctions(),
            $catalog->mappedGlobalAliases(),
        );
    }

    /**
     * @param array<int, SassValue> $positional
     * @param array<array-key, SassValue> $named
     */
    #[Override]
    abstract public function call(
        string $name,
        array $positional,
        array $named,
        ?BuiltinCallContext $context,
    ): SassValue;

    /**
     * @return array<string, SassValue>
     */
    #[Override]
    public function getVariables(): array
    {
        return [];
    }

    /**
     * @param array<int, string> $passthrough
     * @param array<string, string> $mapped
     * @return array<string, string>
     */
    protected function globalAliases(array $passthrough = [], array $mapped = []): array
    {
        if ($passthrough === []) {
            return $mapped;
        }

        $identity = array_combine($passthrough, $passthrough);

        return array_merge($identity, $mapped);
    }

    protected function beginBuiltinCall(
        string $name,
        ?BuiltinCallContext $context,
    ): ?BuiltinCallContext {
        $previous = $this->activeBuiltinContext;

        $this->activeBuiltinContext = $context === null
            ? new BuiltinCallContext(builtinDisplayName: strtolower($name))
            : ($context->builtinDisplayName === null ? $context->withBuiltinDisplayName(
                strtolower($name),
            ) : $context);

        return $previous;
    }

    protected function endBuiltinCall(?BuiltinCallContext $previous): void
    {
        $this->activeBuiltinContext = $previous;
    }

    protected function builtinErrorContext(string $fallback): string
    {
        $displayName = strtolower($this->activeBuiltinContext->builtinDisplayName ?? $fallback);

        if (str_contains($displayName, '.')) {
            return $displayName;
        }

        return $displayName . '() (' . $this->getName() . ' module)';
    }

    protected function builtinCallReference(string $fallback): string
    {
        $context = $this->builtinErrorContext($fallback);

        if (str_contains($context, '()')) {
            return $context;
        }

        return $context . '()';
    }
}
