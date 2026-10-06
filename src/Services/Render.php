<?php

declare(strict_types=1);

namespace Bugo\SCSS\Services;

use Bugo\SCSS\CompilerOptions;
use Bugo\SCSS\Nodes\AstNode;
use Bugo\SCSS\Output\DeferredChunk;
use Bugo\SCSS\Output\GroupStartChunk;
use Bugo\SCSS\Output\OutputChunk;
use Bugo\SCSS\Output\OutputOptimizer;
use Bugo\SCSS\Output\OutputRenderer;
use Bugo\SCSS\Runtime\Environment;
use Bugo\SCSS\SourceMap\SourceMapBuilder;
use Bugo\SCSS\SourceMap\SourceMapGenerator;
use Bugo\SCSS\SourceMap\SourceMapOptions;
use Bugo\SCSS\SourceMap\SourceMapPosition;
use Bugo\SCSS\States\OutputState;
use Bugo\SCSS\States\SourceMapState;
use Closure;

use function array_slice;
use function array_splice;
use function count;
use function explode;
use function get_object_vars;
use function implode;
use function is_int;
use function rtrim;
use function str_ends_with;
use function str_repeat;
use function strlen;
use function strrpos;
use function substr_count;

final readonly class Render
{
    public const CONTINUATION_MARK = "\x00";

    /**
     * @param Closure(): OutputState $outputState
     * @param Closure(): SourceMapState $sourceMapState
     * @param Closure(): string $sourceFile
     */
    public function __construct(
        private CompilerOptions $options,
        private AstValueFormatterInterface $valueFormatter,
        private OutputRenderer $renderer,
        private OutputOptimizer $optimizer,
        private SourceMapGenerator $sourceMapGenerator,
        private Closure $outputState,
        private Closure $sourceMapState,
        private Closure $sourceFile,
        private SourceMapBuilder $sourceMapping = new SourceMapBuilder(),
    ) {}

    public function indentPrefix(int $indent): string
    {
        return $this->renderer->indentCache[$indent] ??= str_repeat('  ', $indent);
    }

    public function format(AstNode $node, Environment $env): string
    {
        return $this->valueFormatter->format($node, $env);
    }

    public function optimizeBody(string $compiled): string
    {
        return $this->optimizer->optimizeBody($compiled, $this->options);
    }

    public function prependCharset(string $css): string
    {
        $prefix = $this->optimizer->charsetPrefix($css);

        if ($prefix === '') {
            return $css;
        }

        $this->shiftMappingsByPrefix($prefix);

        return $prefix . $css;
    }

    public function remapMappingsAfterOptimization(string $before, string $after): void
    {
        $sourceMapState = ($this->sourceMapState)();

        if (! $this->sourceMapping->shouldRemapMappingsAfterOptimization(
            $this->options->sourceMapFile,
            count($sourceMapState->mappings),
            $before,
            $after,
        )) {
            return;
        }

        $sourceMapState->mappings = $this->sourceMapping->remapMappingsAfterOptimization(
            $sourceMapState->mappings,
            $before,
            $after,
        );
    }

    public function shiftMappingsByPrefix(string $prefix): void
    {
        $sourceMapState = ($this->sourceMapState)();

        $sourceMapState->mappings = $this->sourceMapping->shiftMappingsByPrefix(
            $sourceMapState->mappings,
            $prefix,
        );
    }

    public function appendChunk(string &$output, string $chunk, ?AstNode $origin = null): void
    {
        if ($chunk === '') {
            return;
        }

        $sourceMapState  = ($this->sourceMapState)();
        $collectMappings = $sourceMapState->collectMappings;

        if (! $collectMappings) {
            $output .= $chunk;

            return;
        }

        if ($origin !== null) {
            $indent = 0;
            while ($indent < strlen($chunk) && $chunk[$indent] === ' ') {
                $indent++;
            }

            $baseColumn = $sourceMapState->generatedColumn;

            $sourceMapState->generatedColumn = $baseColumn + $indent;

            $originData   = get_object_vars($origin);
            $originLine   = isset($originData['line']) && is_int($originData['line']) ? $originData['line'] : null;
            $originColumn = isset($originData['column']) && is_int($originData['column']) ? $originData['column'] : null;

            $this->sourceMapping->appendMapping(
                $sourceMapState->mappings,
                $sourceMapState->generatedLine,
                $sourceMapState->generatedColumn,
                $originLine,
                $originColumn,
            );

            if ($sourceMapState->pendingValueMappings !== []) {
                $remaining = [];

                foreach ($sourceMapState->pendingValueMappings as $pending) {
                    if ($pending['owner'] === $origin) {
                        $sourceMapState->generatedColumn = $baseColumn + $pending['offset'];

                        $this->sourceMapping->appendRawMapping(
                            $sourceMapState->mappings,
                            $sourceMapState->generatedLine,
                            $sourceMapState->generatedColumn,
                            $pending['line'],
                            $pending['column'],
                        );
                    } else {
                        $remaining[] = $pending;
                    }
                }

                $sourceMapState->pendingValueMappings = $remaining;
            }

            $sourceMapState->generatedColumn = $baseColumn;
        }

        $output .= $chunk;

        $length       = strlen($chunk);
        $newLineCount = substr_count($chunk, "\n");

        if ($newLineCount === 0) {
            $sourceMapState->generatedColumn += $length;

            return;
        }

        $sourceMapState->generatedLine += $newLineCount;

        $sourceMapState->generatedColumn = $length - (int) strrpos($chunk, "\n") - 1;
    }

    public function outputState(): OutputState
    {
        return ($this->outputState)();
    }

    public function trimTrailingNewlines(string $value): string
    {
        $length = strlen($value);

        if ($length === 0 || $value[$length - 1] !== "\n") {
            return $value;
        }

        return rtrim($value, "\n");
    }

    public function trimAndAdjustState(string $value): string
    {
        $trimmed = $this->trimTrailingNewlines($value);

        if ($trimmed === $value) {
            return $trimmed;
        }

        $state = ($this->sourceMapState)();

        if (! $state->collectMappings) {
            return $trimmed;
        }

        $removed = strlen($value) - strlen($trimmed);

        $state->generatedLine -= $removed;

        $lastNl = strrpos($trimmed, "\n");

        $state->generatedColumn = $lastNl === false
            ? strlen($trimmed)
            : strlen($trimmed) - $lastNl - 1;

        return $trimmed;
    }

    public function indentLines(string $text, string $prefix): string
    {
        if ($text === '' || $prefix === '') {
            return $text;
        }

        $lines = explode("\n", $text);

        foreach ($lines as $index => $line) {
            if ($line === '') {
                continue;
            }

            $lines[$index] = $prefix . $line;
        }

        return implode("\n", $lines);
    }

    public function outputSeparator(): string
    {
        return $this->renderer->separator;
    }

    public function collectSourceMappings(): bool
    {
        return ($this->sourceMapState)()->collectMappings;
    }

    /**
     * @return array{0: int, 1: int, 2: int}
     */
    public function savePosition(): array
    {
        $state = ($this->sourceMapState)();

        return [$state->generatedLine, $state->generatedColumn, count($state->mappings)];
    }

    /**
     * @param array{0: int, 1: int, 2: int} $saved
     */
    public function restorePosition(array $saved): void
    {
        $state = ($this->sourceMapState)();

        $state->generatedLine   = $saved[0];
        $state->generatedColumn = $saved[1];

        if (count($state->mappings) > $saved[2]) {
            array_splice($state->mappings, $saved[2]);
        }
    }

    public function addPendingValueMapping(int $offset, int $sourceLine, int $sourceColumn, object $owner): void
    {
        $state = ($this->sourceMapState)();

        if (! $state->collectMappings) {
            return;
        }

        $state->pendingValueMappings[] = [
            'offset' => $offset,
            'line'   => $sourceLine,
            'column' => $sourceColumn,
            'owner'  => $owner,
        ];
    }

    /**
     * @param array{0: int, 1: int, 2: int} $saved
     */
    public function createDeferredChunk(string $chunk, array $saved): DeferredChunk
    {
        return new DeferredChunk(
            $chunk,
            $saved[0],
            $saved[1],
            array_slice(($this->sourceMapState)()->mappings, $saved[2]),
        );
    }

    public function appendDeferredChunk(string &$output, DeferredChunk $deferred): void
    {
        $state       = ($this->sourceMapState)();
        $startLine   = $state->generatedLine;
        $startColumn = $state->generatedColumn;

        $this->appendChunk($output, $deferred->content());

        if (! $state->collectMappings || $deferred->mappings === []) {
            return;
        }

        foreach ($deferred->mappings as $mapping) {
            $generated = $mapping->generated;
            $lineDelta = $generated->line - $deferred->baseLine;
            $column    = $lineDelta === 0
                ? $startColumn + ($generated->column - $deferred->baseColumn)
                : $generated->column;

            $state->mappings[] = $mapping->withGeneratedPosition(
                new SourceMapPosition($startLine + $lineDelta, $column),
            );
        }
    }

    public function appendOutputChunk(string &$output, OutputChunk $chunk): void
    {
        if ($chunk instanceof GroupStartChunk) {
            $this->appendOutputChunk($output, $chunk->inner());

            return;
        }

        if ($chunk instanceof DeferredChunk) {
            $this->appendDeferredChunk($output, $chunk);

            return;
        }

        $this->appendChunk($output, $chunk->content());
    }

    public function buildSourceMap(string $compiled, string $source): string
    {
        $mappings    = ($this->sourceMapState)()->mappings;
        $outputLines = substr_count($compiled, "\n") + 1;

        if ($compiled !== '' && str_ends_with($compiled, "\n")) {
            $outputLines--;
        }

        $options = new SourceMapOptions(
            outputLines: $outputLines,
            sourceContent: $this->options->includeSources ? $source : '',
            includeSources: $this->options->includeSources,
        );

        return $this->sourceMapGenerator->generate(
            $mappings,
            ($this->sourceFile)(),
            $this->options->outputFile,
            $options,
        );
    }
}
