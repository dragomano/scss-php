<?php

declare(strict_types=1);

namespace Bugo\SCSS\Services;

use Bugo\SCSS\Values\SassModule;
use Bugo\SCSS\Values\SassValue;

interface ModuleReferenceLoaderInterface
{
    /** @param array<string, SassValue> $configuration */
    public function loadModuleReference(string $path, array $configuration = []): SassModule;
}
