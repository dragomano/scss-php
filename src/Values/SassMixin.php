<?php

declare(strict_types=1);

namespace Bugo\SCSS\Values;

use Bugo\SCSS\Runtime\BuiltinMixinBinding;
use Bugo\SCSS\Runtime\CallableDefinition;

final readonly class SassMixin implements SassValue
{
    public function __construct(
        public string $name,
        public ?CallableDefinition $lockedDefinition = null,
        public ?BuiltinMixinBinding $builtinBinding = null,
    ) {}
}
