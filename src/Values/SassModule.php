<?php

declare(strict_types=1);

namespace Bugo\SCSS\Values;

use Bugo\SCSS\Runtime\Scope;

final readonly class SassModule implements SassValue
{
    public function __construct(
        public ?Scope $scope = null,
        public ?string $builtinName = null,
    ) {}
}
