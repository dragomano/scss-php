<?php

declare(strict_types=1);

namespace Bugo\SCSS;

interface RelativeLoaderInterface extends LoaderInterface
{
    /** Resolve relative URLs against the importing directory before other search paths. */
    public function load(
        string $url,
        bool $fromImport = false,
        ?string $importDirectory = null,
    ): LoadedFile;
}
