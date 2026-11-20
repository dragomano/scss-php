<?php

declare(strict_types=1);

namespace Bugo\SCSS\Output;

use Bugo\SCSS\Style;
use Bugo\SCSS\Values\SassList;
use Bugo\SCSS\Values\SassMap;
use Bugo\SCSS\Values\SassNull;
use Bugo\SCSS\Values\SassSlashOperator;
use Bugo\SCSS\Values\SassValue;

final class CssArgumentSerializer
{
    /**
     * @param list<SassValue> $arguments
     * @return list<string>
     */
    public static function serializeRestArguments(
        array $arguments,
        ValueSerializerInterface $serializer,
    ): array {
        $texts = [];

        $serializeValue = static fn(
            SassValue $value,
            Style $style,
        ): string => $serializer->serialize($value, $style);

        foreach ($arguments as $argument) {
            $text = self::serialize(
                $argument,
                Style::EXPANDED,
                $serializeValue,
                isListItem: true,
            );

            if ($text !== '') {
                $texts[] = $text;
            }
        }

        return $texts;
    }

    /** @param callable(SassValue, Style, bool): string $serializeValue */
    public static function serialize(
        SassValue $value,
        Style $style,
        callable $serializeValue,
        bool $compactSlash = true,
        bool $isListItem = false,
    ): string {
        if ($value instanceof SassNull) {
            return '';
        }

        if ($value instanceof SassList) {
            if ($value->items === [] && ! $value->bracketed) {
                return $isListItem ? '' : '()';
            }

            return self::serializeList($value, $style, $serializeValue, $compactSlash);
        }

        if ($isListItem && $value instanceof SassMap && $value->pairs === []) {
            return '';
        }

        return $serializeValue($value, $style, $compactSlash);
    }

    /** @param callable(SassValue, Style, bool): string $serializeValue */
    private static function serializeList(
        SassList $list,
        Style $style,
        callable $serializeValue,
        bool $compactSlash,
    ): string {
        $items     = [];
        $operators = [];

        foreach ($list->items as $item) {
            $items[]     = self::serialize($item, $style, $serializeValue, $compactSlash, true);
            $operators[] = $item instanceof SassSlashOperator;
        }

        if ($list->separator === 'space' && $compactSlash) {
            $items = SlashOperatorCompactor::compact($operators, $items);
        }

        return ListSerializer::serializeCss($items, $list->separator, $list->bracketed);
    }
}
