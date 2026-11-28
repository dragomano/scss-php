<?php

declare(strict_types=1);

namespace Bugo\SCSS\Values;

use Bugo\SCSS\Exceptions\UnknownListSeparatorException;

use function array_merge;
use function array_values;
use function count;
use function in_array;

readonly class SassList implements SassValue
{
    /**
     * @param list<SassValue> $items
     */
    public function __construct(
        public array $items = [],
        public string $separator = 'space',
        public bool $bracketed = false,
        public int $parenthesized = 0,
    ) {}

    public static function fromValue(SassValue $value): self
    {
        if ($value instanceof SassArgumentList) {
            return new self($value->items, $value->separator, $value->bracketed);
        }

        if ($value instanceof self) {
            return $value;
        }

        if ($value instanceof SassMap) {
            $items = [];

            foreach ($value->pairs as $pair) {
                $items[] = new self([$pair['key'], $pair['value']]);
            }

            return new self($items, $items === [] ? 'space' : 'comma');
        }

        return new self([$value]);
    }

    public static function zip(SassValue ...$values): self
    {
        $lists  = [];
        $length = null;

        foreach ($values as $value) {
            $list    = self::fromValue($value);
            $lists[] = $list;
            $count   = count($list->items);

            if ($length === null || $count < $length) {
                $length = $count;
            }
        }

        $items = [];

        for ($index = 0; $index < ($length ?? 0); $index++) {
            $row = [];

            foreach ($lists as $list) {
                $row[] = $list->items[$index];
            }

            $items[] = new self($row);
        }

        return new self($items, 'comma');
    }

    public function isEmpty(): bool
    {
        return $this->items === [];
    }

    public function isEmptyAndUnbracketed(): bool
    {
        return ! $this->bracketed && $this->isEmpty();
    }

    public function isUnbracketedSpaceSeparated(): bool
    {
        return ! $this->bracketed && $this->separator === 'space';
    }

    public function singleParenthesizedItem(): ?SassValue
    {
        return $this->parenthesized > 0 && ! $this->bracketed && count($this->items) === 1
            ? $this->items[0]
            : null;
    }

    public function nth(int $index, string $context = 'list.nth'): SassValue
    {
        return $this->items[ListIndex::resolve(
            $index,
            count($this->items),
            $context,
        )];
    }

    public function withNth(
        int $index,
        SassValue $value,
        string $context = 'list.set-nth',
    ): self {
        $items = $this->items;

        $items[ListIndex::resolve(
            $index,
            count($items),
            $context,
        )] = $value;

        return new self(
            array_values($items),
            $this->separator,
            $this->bracketed,
        );
    }

    public function append(SassValue $value, string $separator = 'auto'): self
    {
        return new self(
            [...$this->items, $value],
            self::resolveSeparator($separator, $this->separator),
            $this->bracketed,
        );
    }

    public function join(
        SassValue $value,
        string $separator = 'auto',
        ?bool $bracketed = null,
    ): self {
        $right   = self::fromValue($value);
        $default = self::joinSeparator(
            $this->separator,
            count($this->items),
            $right->separator,
        );

        return new self(
            array_merge($this->items, $right->items),
            self::resolveSeparator($separator, $default),
            $bracketed ?? $this->bracketed,
        );
    }

    public function indexOf(SassValue $value): ?int
    {
        foreach ($this->items as $index => $item) {
            if (ValueEquality::equals($item, $value, EqualityProfile::ListIndex)) {
                return $index + 1;
            }
        }

        return null;
    }

    public static function resolveSeparator(string $separator, string $default): string
    {
        if ($separator === 'auto') {
            return $default;
        }

        if (! in_array(
            $separator,
            ['comma', 'space', 'slash'],
            true,
        )) {
            throw new UnknownListSeparatorException($separator);
        }

        return $separator;
    }

    public static function joinSeparator(string $left, int $leftCount, string $right): string
    {
        return $leftCount <= 1 && $left === 'space' ? $right : $left;
    }
}
