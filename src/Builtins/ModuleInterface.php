<?php

declare(strict_types=1);

namespace Bugo\SCSS\Builtins;

use Bugo\SCSS\Runtime\BuiltinCallContext;
use Bugo\SCSS\Values\SassValue;

interface ModuleInterface
{
    public function getName(): string;

    /**
     * @return array<int, string>
     */
    public function getFunctions(): array;

    /**
     * @return array<string, SassValue>
     */
    public function getVariables(): array;

    /**
     * @return array<string, string>
     */
    public function getGlobalAliases(): array;

    /**
     * @param array<int, SassValue> $positional
     * @param array<array-key, SassValue> $named
     */
    public function call(
        string $name,
        array $positional,
        array $named,
        ?BuiltinCallContext $context,
    ): SassValue;
}
