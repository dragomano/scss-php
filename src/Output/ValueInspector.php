<?php

declare(strict_types=1);

namespace Bugo\SCSS\Output;

use Bugo\SCSS\Style;
use Bugo\SCSS\Values\CalculationValueValidator;
use Bugo\SCSS\Values\SassCalculation;
use Bugo\SCSS\Values\SassList;
use Bugo\SCSS\Values\SassMap;
use Bugo\SCSS\Values\SassSlashOperator;
use Bugo\SCSS\Values\SassString;
use Bugo\SCSS\Values\SassValue;
use Bugo\SCSS\Values\SassValueType;

use function count;
use function implode;
use function str_replace;

final readonly class ValueInspector
{
    public function __construct(private ValueSerializerInterface $serializer = new ValueSerializer(
        numberSerializer: new NumberSerializer(
            inspect: true,
        ),
    ), ) {}

    public function inspect(SassValue $value): string
    {
        SassValueType::fromValue($value);

        if ($value instanceof SassList) {
            return $this->inspectList($value);
        }

        if ($value instanceof SassMap) {
            $pairs = [];

            foreach ($value->pairs as $pair) {
                $pairs[] = $this->inspectItem($pair['key'], 'comma', true)
                    . ': '
                    . $this->inspectItem($pair['value'], 'comma', true);
            }

            return '(' . implode(', ', $pairs) . ')';
        }

        if ($value instanceof SassString && ! $value->quoted) {
            return str_replace("\n", ' ', $value->value);
        }

        if ($value instanceof SassCalculation) {
            CalculationValueValidator::validate($value);
        }

        return $this->serializer->serialize($value, Style::EXPANDED);
    }

    private function inspectList(SassList $list): string
    {
        $items = [];

        foreach ($list->items as $item) {
            if ($item instanceof SassSlashOperator) {
                $items[] = '/';

                continue;
            }

            $spaceListInBrackets = $list->bracketed
                && count($list->items) === 1
                && $list->separator === 'space'
                && $item instanceof SassList
                && $item->separator === 'space';

            $items[] = $spaceListInBrackets ? $this->inspect($item) : $this->inspectItem(
                $item,
                $list->separator,
            );
        }

        if ($items === []) {
            return $list->bracketed ? '[]' : '()';
        }

        $text = implode(
            match ($list->separator) {
                'comma' => ', ',
                'slash' => ' / ',
                default => ' ',
            },
            $items,
        );

        if (count($items) === 1 && $list->separator === 'comma') {
            $text .= ',';
        } elseif (count($items) === 1 && $list->separator === 'slash') {
            $text .= '/';
        }

        if ($list->bracketed) {
            return '[' . $text . ']';
        }

        return count($items) === 1 && $list->separator !== 'space' ? '(' . $text . ')' : $text;
    }

    private function inspectItem(
        SassValue $value,
        string $parentSeparator,
        bool $inMap = false,
    ): string {
        $text = $this->inspect($value);

        if (! $value instanceof SassList || $value->bracketed) {
            return $text;
        }

        if ($inMap && $value->separator === 'comma') {
            return '(' . $text . ')';
        }

        if (count($value->items) < 2) {
            return $text;
        }

        $precedence = ['space' => 0, 'slash' => 1, 'comma' => 2];

        return ($precedence[$value->separator] ?? 0) >= ($precedence[$parentSeparator] ?? 0)
            ? '(' . $text . ')'
            : $text;
    }
}
