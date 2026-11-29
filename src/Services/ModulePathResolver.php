<?php

declare(strict_types=1);

namespace Bugo\SCSS\Services;

use Bugo\SCSS\LoadedFile;
use Bugo\SCSS\LoaderInterface;
use Bugo\SCSS\RelativeLoaderInterface;
use Closure;
use Throwable;

final readonly class ModulePathResolver
{
    /**
     * @param LoaderInterface $loader
     * @param Closure(string): ?LoadedFile $prefetchedFile
     * @param (Closure(): ?string)|null $importDirectory
     */
    public function __construct(
        private LoaderInterface $loader,
        private Closure $prefetchedFile,
        private ?Closure $importDirectory = null,
    ) {}

    public function load(
        string $path,
        bool $fromImport = false,
        ?string $callableDirectory = null,
    ): LoadedFile {
        $activeDirectory = $this->importDirectory !== null ? ($this->importDirectory)() : null;
        $directory       = $callableDirectory ?? $activeDirectory;

        if ($directory === '') {
            $directory = null;
        }

        if (! $fromImport && $directory === $activeDirectory) {
            $prefetched = ($this->prefetchedFile)($path);

            if ($prefetched !== null) {
                return $prefetched;
            }
        }

        return self::loadFrom($this->loader, $path, $fromImport, $directory);
    }

    public function resolve(string $path): ?string
    {
        try {
            return $this->load($path)->path;
        } catch (Throwable) {
            return null;
        }
    }

    public static function loadFrom(
        LoaderInterface $loader,
        string $path,
        bool $fromImport,
        ?string $importDirectory,
    ): LoadedFile {
        if ($loader instanceof RelativeLoaderInterface) {
            return $loader->load($path, $fromImport, $importDirectory);
        }

        if ($importDirectory !== null) {
            $loader->addPath($importDirectory);
        }

        return $loader->load($path, $fromImport);
    }
}
