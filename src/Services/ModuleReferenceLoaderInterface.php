<?php

declare(strict_types=1);

namespace Bugo\SCSS\Services;

use Bugo\SCSS\Runtime\VariableEntry;
use Bugo\SCSS\Values\SassModule;

interface ModuleReferenceLoaderInterface
{
    /** @param array<string, VariableEntry> $configuration */
    public function loadModuleReference(
        string $path,
        array $configuration = [],
        ?string $callableDirectory = null,
    ): SassModule;
}
