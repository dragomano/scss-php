<?php

declare(strict_types=1);

namespace Bugo\SCSS\SourceMap;

use function str_ends_with;
use function substr_count;

final readonly class SourceMapEmitter
{
    public function __construct(
        private SourceMapGenerator $generator,
        private bool $includeSources,
        private string $outputFile,
    ) {}

    /**
     * @param array<int, SourceMapMapping> $mappings
     */
    public function emit(string $compiled, string $source, array $mappings, string $sourceFile): string
    {
        $outputLines = substr_count($compiled, "\n") + 1;

        if ($compiled !== '' && str_ends_with($compiled, "\n")) {
            $outputLines--;
        }

        $options = new SourceMapOptions(
            outputLines: $outputLines,
            sourceContent: $this->includeSources ? $source : '',
            includeSources: $this->includeSources,
        );

        return $this->generator->generate(
            $mappings,
            $sourceFile,
            $this->outputFile,
            $options,
        );
    }
}
