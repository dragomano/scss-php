<?php

declare(strict_types=1);

namespace Bugo\SCSS\Cache;

use Bugo\SCSS\LoadedFile;
use Bugo\SCSS\LoaderInterface;
use Bugo\SCSS\RelativeLoaderInterface;
use Bugo\SCSS\Services\ModulePathResolver;
use Override;

use function filemtime;
use function is_int;

final class TrackingLoader implements RelativeLoaderInterface
{
    /** @var array<string, int> */
    private array $loadedFiles = [];

    public function __construct(private readonly LoaderInterface $inner) {}

    #[Override]
    public function addPath(string $path): void
    {
        $this->inner->addPath($path);
    }

    #[Override]
    public function load(
        string $url,
        bool $fromImport = false,
        ?string $importDirectory = null,
    ): LoadedFile {
        $result = ModulePathResolver::loadFrom(
            $this->inner,
            $url,
            $fromImport,
            $importDirectory,
        );
        $mtime  = filemtime($result->path);

        if (is_int($mtime)) {
            $this->loadedFiles[$result->path] = $mtime;
        }

        return $result;
    }

    /**
     * @return array<string, int>
     */
    public function getLoadedFiles(): array
    {
        return $this->loadedFiles;
    }

    public function reset(): void
    {
        $this->loadedFiles = [];
    }
}
