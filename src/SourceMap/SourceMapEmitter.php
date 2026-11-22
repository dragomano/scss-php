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
     * @param list<string> $sources
     * @param list<string> $contents
     */
    public function emit(
        string $compiled,
        string $source,
        array $mappings,
        string $sourceFile,
        array $sources = [],
        array $contents = [],
    ): string {
        $outputLines = substr_count($compiled, "\n") + 1;

        if ($compiled !== '' && str_ends_with($compiled, "\n")) {
            $outputLines--;
        }

        $options = new SourceMapOptions(
            outputLines: $outputLines,
            sourceContent: $this->includeSources ? $source : '',
            includeSources: $this->includeSources,
            sources: $sources,
            sourcesContent: $contents,
        );

        return $this->generator->generate(
            $mappings,
            $sourceFile,
            $this->outputFile,
            $options,
        );
    }
}
