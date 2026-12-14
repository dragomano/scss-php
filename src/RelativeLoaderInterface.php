<?php

declare(strict_types=1);

namespace Bugo\SCSS;

use Override;

interface RelativeLoaderInterface extends LoaderInterface
{
    /** Resolve relative URLs against the importing directory before other search paths. */
    #[Override]
    public function load(
        string $url,
        bool $fromImport = false,
        ?string $importDirectory = null,
    ): LoadedFile;
}
