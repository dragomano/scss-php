<?php

declare(strict_types=1);

namespace Bugo\SCSS\Runtime;

use Bugo\SCSS\Nodes\AstNode;
use Bugo\SCSS\SourceMap\SourceMapOrigin;
use Bugo\SCSS\Values\SassNull;
use Bugo\SCSS\Values\SassValue;
use LogicException;

use function array_key_exists;
use function array_keys;
use function array_map;

final class VariableRegistry
{
    /** @var array<string, VariableEntry|RawVariableBinding> */
    private array $entries = [];

    public function set(
        string $name,
        SassValue $value,
        int $line = 1,
        ?SourceMapOrigin $valuePosition = null,
    ): void {
        $this->entries[$name] = new VariableEntry($value, $line, valuePosition: $valuePosition);
    }

    public function initializeGlobalSlot(string $name): void
    {
        $this->entries[$name] = new VariableEntry(SassNull::instance(), isGlobalSlot: true);
    }

    public function discardGlobalSlot(string $name): void
    {
        $entry = $this->entries[$name] ?? null;

        if ($entry instanceof VariableEntry && $entry->isGlobalSlot) {
            unset($this->entries[$name]);
        }
    }

    public function has(string $name): bool
    {
        return array_key_exists($name, $this->entries);
    }

    /** @return list<string> */
    public function names(): array
    {
        return array_keys($this->entries);
    }

    public function setExpression(string $name, AstNode $expression, int $line = 1): void
    {
        $this->entries[$name] = new RawVariableBinding($expression, $line);
    }

    public function findBinding(string $name): VariableEntry|RawVariableBinding|null
    {
        return $this->entries[$name] ?? null;
    }

    public function getBinding(string $name): VariableEntry|RawVariableBinding
    {
        return $this->findBinding($name)
            ?? throw new LogicException('Variable "' . $name . '" is not defined in registry.');
    }

    public function find(string $name): ?VariableEntry
    {
        $binding = $this->findBinding($name);

        return $binding !== null ? $this->computedEntry($binding) : null;
    }

    public function get(string $name): VariableEntry
    {
        return $this->computedEntry($this->getBinding($name));
    }

    /**
     * @return array<string, VariableEntry>
     */
    public function all(): array
    {
        return array_map($this->computedEntry(...), $this->entries);
    }

    private function computedEntry(VariableBindingInterface $binding): VariableEntry
    {
        if (! $binding instanceof VariableEntry) {
            throw new LogicException(
                'An unevaluated variable binding is not a computed value.',
            );
        }

        return $binding;
    }
}
