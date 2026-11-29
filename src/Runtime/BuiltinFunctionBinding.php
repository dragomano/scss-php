<?php

declare(strict_types=1);

namespace Bugo\SCSS\Runtime;

final readonly class BuiltinFunctionBinding
{
    public function __construct(
        public string $module,
        public string $name,
        public ?string $globalName = null,
    ) {}
}
