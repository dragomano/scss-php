<?php

declare(strict_types=1);

namespace Bugo\SCSS\Services;

use Bugo\SCSS\CompilerOptions;
use Bugo\SCSS\Nodes\AstNode;
use Bugo\SCSS\Output\DeferredChunk;
use Bugo\SCSS\Output\GroupStartChunk;
use Bugo\SCSS\Output\OpaqueCssFragment;
use Bugo\SCSS\Output\OutputChunk;
use Bugo\SCSS\Output\OutputOptimizer;
use Bugo\SCSS\Output\OutputRenderer;
use Bugo\SCSS\Output\RawChunk;
use Bugo\SCSS\Output\ValueSerializer;
use Bugo\SCSS\Output\ValueSerializerInterface;
use Bugo\SCSS\SourceMap\SourceMapBuilder;
use Bugo\SCSS\SourceMap\SourceMapOrigin;
use Bugo\SCSS\SourceMap\SourceMapPosition;
use Bugo\SCSS\States\OutputState;
use Bugo\SCSS\States\SourceMapState;
use Bugo\SCSS\Values\SassNull;
use Bugo\SCSS\Values\SassValue;
use Closure;

use function array_slice;
use function array_splice;
use function count;
use function explode;
use function implode;
use function rtrim;
use function str_repeat;
use function strlen;
use function strrpos;
use function substr_count;

final readonly class Render
{
    public const string CONTINUATION_MARK = "\x00";

    /**
     * @param Closure(): OutputState $outputState
     * @param Closure(): SourceMapState $sourceMapState
     */
    public function __construct(
        private CompilerOptions $options,
        private OutputRenderer $renderer,
        private OutputOptimizer $optimizer,
        private Closure $outputState,
        private Closure $sourceMapState,
        private SourceMapBuilder $sourceMapping = new SourceMapBuilder(),
        private ValueSerializerInterface $values = new ValueSerializer(),
    ) {}

    public function indentPrefix(int $indent): string
    {
        return $this->renderer->indentCache[$indent] ??= str_repeat('  ', $indent);
    }

    public function formatValue(SassValue $value): string
    {
        return $value instanceof SassNull
            ? ''
            : $this->values->serialize($value, $this->options->style);
    }

    public function preserveCssFragment(string $value): string
    {
        return $this->usesCanonicalCompressedSyntax()
            ? OpaqueCssFragment::wrap($value)
            : $value;
    }

    public function usesCanonicalCompressedSyntax(): bool
    {
        return $this->options->usesCanonicalCompressedSyntax();
    }

    public function formatLoopBoundary(SassValue $value): string
    {
        return $value instanceof SassNull
            ? ''
            : (new ValueSerializer())->serialize($value, $this->options->style);
    }

    public function optimizeBody(string $compiled): string
    {
        return $this->optimizer->optimizeBody($compiled, $this->options);
    }

    public function prependCharset(string $css): string
    {
        $prefix = $this->optimizer->charsetPrefix(
            $css,
            $this->options->usesCanonicalCompressedSyntax(),
        );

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

            $this->sourceMapping->appendMapping(
                $sourceMapState->mappings,
                $sourceMapState->generatedLine,
                $sourceMapState->generatedColumn,
                $origin->sourcePosition(),
                $sourceMapState->sourceIndex($origin),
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
                            $pending['origin']->position,
                            $pending['origin']->sourceIndex,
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

        $sourceMapState->generatedLine  += $newLineCount;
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
     * @return array{0: int, 1: int, 2: int, 3: SourceMapState}
     */
    public function savePosition(): array
    {
        $state = ($this->sourceMapState)();

        return [
            $state->generatedLine,
            $state->generatedColumn,
            count($state->mappings),
            $state,
        ];
    }

    /**
     * @param array{0: int, 1: int, 2: int, 3: SourceMapState} $saved
     */
    public function restorePosition(array $saved): void
    {
        $state = $saved[3];

        $state->generatedLine   = $saved[0];
        $state->generatedColumn = $saved[1];

        if (count($state->mappings) > $saved[2]) {
            array_splice($state->mappings, $saved[2]);
        }
    }

    public function addPendingValueMapping(
        int $offset,
        SourceMapOrigin $origin,
        object $owner,
    ): void {
        $state = ($this->sourceMapState)();

        if (! $state->collectMappings) {
            return;
        }

        $state->pendingValueMappings[] = [
            'offset' => $offset,
            'origin' => $origin,
            'owner'  => $owner,
        ];
    }

    /**
     * @param array{0: int, 1: int, 2: int, 3: SourceMapState} $saved
     */
    public function createDeferredChunk(string $chunk, array $saved): DeferredChunk
    {
        return new DeferredChunk(
            $chunk,
            $saved[0],
            $saved[1],
            array_slice($saved[3]->mappings, $saved[2]),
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

            $column = $lineDelta === 0
                ? $startColumn + ($generated->column - $deferred->baseColumn)
                : $generated->column;

            $state->mappings[] = $mapping->withGeneratedPosition(
                new SourceMapPosition($startLine + $lineDelta, $column),
            );
        }
    }

    public function registerSource(string $path, string $source, AstNode $node): void
    {
        ($this->sourceMapState)()->registerSource($path, $source, $node);
    }

    /** @param callable(): string $compile */
    public function captureOutput(callable $compile): OutputChunk
    {
        $state = ($this->sourceMapState)();

        if (! $state->collectMappings) {
            return new RawChunk($compile());
        }

        $saved   = $this->savePosition();
        $pending = $state->pendingValueMappings;

        $state->generatedLine = 1;
        $state->generatedColumn = 0;

        try {
            return $this->createDeferredChunk($compile(), [1, 0, $saved[2], $state]);
        } finally {
            $this->restorePosition($saved);

            $state->pendingValueMappings = $pending;
        }
    }

    public function transformOutput(OutputChunk $chunk, string $result): OutputChunk
    {
        if ($result === $chunk->content()) {
            return $chunk;
        }

        if (! $chunk instanceof DeferredChunk) {
            return new RawChunk($result);
        }

        return new DeferredChunk(
            $result,
            1,
            0,
            $this->sourceMapping->remapMappingsAfterOptimization(
                $chunk->mappings,
                $chunk->content(),
                $result,
            ),
        );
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
}
