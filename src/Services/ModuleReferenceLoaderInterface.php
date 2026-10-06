<?php

declare(strict_types=1);

namespace Bugo\SCSS\Services;

use Bugo\SCSS\Nodes\AstNode;
use Bugo\SCSS\Runtime\ModuleReference;

interface ModuleReferenceLoaderInterface
{
    /** @param array<string, AstNode> $configuration */
    public function loadModuleReference(string $path, array $configuration = []): ModuleReference;
}
