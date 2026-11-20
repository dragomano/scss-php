<?php

declare(strict_types=1);

namespace Bugo\SCSS\Values;

use LogicException;

use function array_shift;
use function array_values;

final readonly class SassMap implements SassValue
{
    /**
     * @param list<array{key: SassValue, value: SassValue}> $pairs
     */
    public function __construct(public array $pairs) {}

    public static function fromValue(SassValue $value): self
    {
        if ($value instanceof self) {
            return $value;
        }

        if ($value instanceof SassList && $value->items === []) {
            return new self([]);
        }

        throw new LogicException('Expected a Sass map or empty list.');
    }

    public function get(SassValue $key): ?SassValue
    {
        $index = $this->findIndex($key);

        return $index === null ? null : $this->pairs[$index]['value'];
    }

    public function hasKey(SassValue $key): bool
    {
        return $this->findIndex($key) !== null;
    }

    public function getPath(SassValue $key, SassValue ...$keys): ?SassValue
    {
        $value = $this->get($key);

        if ($keys === [] || ! $value instanceof self) {
            return $keys === [] ? $value : null;
        }

        return $value->getPath(...array_values($keys));
    }

    public function hasPath(SassValue $key, SassValue ...$keys): bool
    {
        return $this->getPath($key, ...$keys) !== null;
    }

    public function withPathValue(SassValue $value, SassValue $key, SassValue ...$keys): self
    {
        return $this->modifyPath(
            $key,
            array_values($keys),
            static fn(SassValue $existing): SassValue => $value,
        );
    }

    public function mergeAt(self $right, SassValue $key, SassValue ...$keys): self
    {
        return $this->modifyPath(
            $key,
            array_values($keys),
            static fn(SassValue $existing): self => $existing instanceof self
            ? $existing->merge($right) : $right,
        );
    }

    public function withoutPath(SassValue $key, SassValue ...$keys): self
    {
        if ($keys === []) {
            return $this->withoutKey($key);
        }

        $value = $this->get($key);

        if (! $value instanceof self) {
            return $this;
        }

        $updated = $value->withoutPath(...array_values($keys));

        return $updated === $value ? $this : $this->withValue($key, $updated);
    }

    public function deepMerge(self $right): self
    {
        $result = $this;

        foreach ($right->pairs as $pair) {
            $existing = $result->get($pair['key']);
            $value    = $pair['value'];

            if (
                $existing instanceof self
                && (
                    $value instanceof self
                    || ($value instanceof SassList && $value->items === [])
                )
            ) {
                $value = $existing->deepMerge(self::fromValue($value));
            }

            $result = $result->withValue($pair['key'], $value);
        }

        return $result;
    }

    public function withValue(SassValue $key, SassValue $value): self
    {
        $index = $this->findIndex($key);
        $pairs = $this->pairs;

        if ($index === null) {
            $pairs[] = ['key' => $key, 'value' => $value];
        } else {
            $pairs[$index] = ['key' => $pairs[$index]['key'], 'value' => $value];
        }

        return new self($pairs);
    }

    public function withoutKey(SassValue $key): self
    {
        $index = $this->findIndex($key);

        if ($index === null) {
            return $this;
        }

        $pairs = $this->pairs;
        unset($pairs[$index]);

        return new self(array_values($pairs));
    }

    public function withoutKeys(SassValue ...$keys): self
    {
        if ($keys === []) {
            return $this;
        }

        $pairs = [];

        foreach ($this->pairs as $pair) {
            foreach ($keys as $key) {
                if (ValueEquality::equals($pair['key'], $key, EqualityProfile::MapKey)) {
                    continue 2;
                }
            }

            $pairs[] = $pair;
        }

        return new self($pairs);
    }

    public function merge(self $right): self
    {
        $merged = $this;

        foreach ($right->pairs as $pair) {
            $merged = $merged->withValue($pair['key'], $pair['value']);
        }

        return $merged;
    }

    public function keys(): SassList
    {
        $keys = [];

        foreach ($this->pairs as $pair) {
            $keys[] = $pair['key'];
        }

        return new SassList($keys, 'comma');
    }

    public function values(): SassList
    {
        $values = [];

        foreach ($this->pairs as $pair) {
            $values[] = $pair['value'];
        }

        return new SassList($values, 'comma');
    }

    private function findIndex(SassValue $key): ?int
    {
        foreach ($this->pairs as $index => $pair) {
            if (ValueEquality::equals($pair['key'], $key, EqualityProfile::MapKey)) {
                return $index;
            }
        }

        return null;
    }

    /**
     * @param list<SassValue> $keys
     * @param callable(SassValue): SassValue $modify
     */
    private function modifyPath(SassValue $key, array $keys, callable $modify): self
    {
        $existing = $this->get($key) ?? new self([]);

        if ($keys === []) {
            return $this->withValue($key, $modify($existing));
        }

        $child = $existing instanceof self ? $existing : new self([]);
        $next  = array_shift($keys);

        return $this->withValue($key, $child->modifyPath($next, $keys, $modify));
    }
}
