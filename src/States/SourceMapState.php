<?php

declare(strict_types=1);

namespace Bugo\SCSS\States;

use Bugo\SCSS\Nodes\AstNode;
use Bugo\SCSS\Nodes\MapPair;
use Bugo\SCSS\Parser\SourceSpan;
use Bugo\SCSS\SourceMap\SourceMapMapping;
use Bugo\SCSS\SourceMap\SourceMapOrigin;
use Bugo\SCSS\Values\SassMap;
use WeakMap;

use function array_keys;
use function count;
use function get_object_vars;
use function is_array;
use function str_replace;

final class SourceMapState
{
    /** @var array<int, SourceMapMapping> */
    public array $mappings = [];

    /** @var array<int, array{offset: int, origin: SourceMapOrigin, owner: object}> */
    public array $pendingValueMappings = [];

    public bool $collectMappings = false;

    public int $generatedLine = 1;

    public int $generatedColumn = 0;

    /** @var list<string> */
    private array $sources = [];

    /** @var list<string> */
    private array $contents = [];

    /** @var array<string, int> */
    private array $indices = [];

    /** @var WeakMap<AstNode, int>|null */
    private ?WeakMap $origins = null;

    /** @var WeakMap<SassMap, array<int, SourceMapOrigin>>|null */
    private ?WeakMap $mapValuePositions = null;

    /** @var WeakMap<AstNode, SourceSpan>|null */
    private ?WeakMap $spans = null;

    public function registerSource(string $path, string $content, AstNode $node): void
    {
        if (! $this->collectMappings) {
            return;
        }

        $path = $this->mapPath($path);

        if (! isset($this->indices[$path])) {
            $this->indices[$path] = count($this->sources);
            $this->sources[] = $path;
            $this->contents[] = $content;
        }

        /** @var WeakMap<AstNode, int> $origins */
        $origins = $this->origins ?? new WeakMap();

        $this->origins = $origins;

        $this->registerOrigin($origins, $node, $this->indices[$path]);
    }

    public function sourceIndex(AstNode $node): int
    {
        $fragment = $this->span($node);

        return $this->findOrigin($node)
            ?? ($fragment === null
                ? 0
                : ($this->indices[$this->mapPath($fragment->file)] ?? 0));
    }

    public function recordSpan(AstNode $node, SourceSpan $fragment): void
    {
        /** @var WeakMap<AstNode, SourceSpan> $spans */
        $spans = $this->spans ?? new WeakMap();

        $spans[$node] = $fragment;
        $this->spans  = $spans;
    }

    public function span(AstNode $node): ?SourceSpan
    {
        return $this->spans[$node] ?? null;
    }

    /** @param array<int, SourceMapOrigin> $positions */
    public function registerMapValuePositions(SassMap $map, array $positions): void
    {
        /** @var WeakMap<SassMap, array<int, SourceMapOrigin>> $positionsByMap */
        $positionsByMap = $this->mapValuePositions ?? new WeakMap();

        $positionsByMap[$map]    = $positions;
        $this->mapValuePositions = $positionsByMap;
    }

    public function mapValuePosition(SassMap $map, int $index): ?SourceMapOrigin
    {
        $positions = $this->mapValuePositions[$map] ?? [];

        return $positions[$index] ?? null;
    }

    /** @return list<string> */
    public function sources(): array
    {
        return $this->sources;
    }

    /** @return list<string> */
    public function contents(): array
    {
        return $this->contents;
    }

    public function startCollection(): void
    {
        $this->reset();

        $this->collectMappings = true;
    }

    public function stopCollection(): void
    {
        $this->collectMappings = false;
    }

    public function reset(): void
    {
        $this->collectMappings      = false;
        $this->generatedLine        = 1;
        $this->generatedColumn      = 0;
        $this->mappings             = [];
        $this->pendingValueMappings = [];
        $this->sources              = [];
        $this->contents             = [];
        $this->indices              = [];
        $this->origins              = null;
        $this->mapValuePositions    = null;
        $this->spans                = null;
    }

    private function mapPath(string $path): string
    {
        if (
            ($path[1] ?? '') === ':' && (($path[2] ?? '') === '/' || ($path[2] ?? '') === '\\')
        ) {
            return 'file:///' . str_replace('\\', '/', $path);
        }

        return $path;
    }

    /** @param WeakMap<AstNode, int> $origins */
    private function registerOrigin(WeakMap $origins, mixed $value, int $index): void
    {
        if ($value instanceof AstNode) {
            $origins[$value] = $index;

            $value = get_object_vars($value);
        } elseif ($value instanceof MapPair) {
            $value = [$value->key, $value->value];
        }

        if (is_array($value)) {
            foreach (array_keys($value) as $key) {
                $this->registerOrigin($origins, $value[$key], $index);
            }
        }
    }

    private function findOrigin(mixed $value): ?int
    {
        if ($value instanceof AstNode) {
            if (isset($this->origins[$value])) {
                return $this->origins[$value];
            }

            $value = get_object_vars($value);
        }

        if (is_array($value)) {
            foreach (array_keys($value) as $key) {
                $index = $this->findOrigin($value[$key]);

                if ($index !== null) {
                    return $index;
                }
            }
        }

        return null;
    }
}
