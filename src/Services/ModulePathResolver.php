<?php

declare(strict_types=1);

namespace Bugo\SCSS\Services;

use Bugo\SCSS\LoadedFile;
use Bugo\SCSS\LoaderInterface;
use Closure;
use Throwable;

final readonly class ModulePathResolver
{
    /**
     * @param Closure(string): ?LoadedFile $prefetchedFile
     */
    public function __construct(
        private LoaderInterface $loader,
        private Closure $prefetchedFile,
    ) {}

    public function load(string $path): LoadedFile
    {
        return ($this->prefetchedFile)($path) ?? $this->loader->load($path);
    }

    public function resolve(string $path): ?string
    {
        try {
            return $this->load($path)->path;
        } catch (Throwable) {
            return null;
        }
    }
}
