<?php

declare(strict_types=1);

namespace Bugo\SCSS\Values;

use Bugo\SCSS\Runtime\BuiltinFunctionBinding;
use Bugo\SCSS\Runtime\CallableDefinition;
use Bugo\SCSS\Runtime\Scope;

final readonly class SassFunctionRef implements SassValue
{
    public function __construct(
        public string $name,
        public ?string $module = null,
        public ?Scope $capturedScope = null,
        public ?CallableDefinition $lockedDefinition = null,
        public bool $css = false,
        public ?BuiltinFunctionBinding $builtinBinding = null,
    ) {}
}
