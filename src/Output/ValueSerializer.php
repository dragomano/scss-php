<?php

declare(strict_types=1);

namespace Bugo\SCSS\Output;

use Bugo\Iris\Serializers\Serializer;
use Bugo\SCSS\Parser\Support\StringEscapeDecoder;
use Bugo\SCSS\Style;
use Bugo\SCSS\Values\CalculationOperator;
use Bugo\SCSS\Values\SassBoolean;
use Bugo\SCSS\Values\SassCalculation;
use Bugo\SCSS\Values\SassCalculationGroup;
use Bugo\SCSS\Values\SassCalculationOperation;
use Bugo\SCSS\Values\SassCalculationSequence;
use Bugo\SCSS\Values\SassColor;
use Bugo\SCSS\Values\SassCssFunction;
use Bugo\SCSS\Values\SassFunctionRef;
use Bugo\SCSS\Values\SassList;
use Bugo\SCSS\Values\SassMap;
use Bugo\SCSS\Values\SassMixin;
use Bugo\SCSS\Values\SassModule;
use Bugo\SCSS\Values\SassNull;
use Bugo\SCSS\Values\SassNumber;
use Bugo\SCSS\Values\SassSlashOperator;
use Bugo\SCSS\Values\SassString;
use Bugo\SCSS\Values\SassValue;
use LogicException;

use function implode;
use function in_array;
use function round;
use function str_contains;
use function str_starts_with;
use function strlen;
use function strrpos;
use function strtolower;
use function substr;
use function trim;

final readonly class ValueSerializer implements ValueSerializerInterface
{
    private CalculationSerializer $calculations;

    public function __construct(
        private Serializer $colorSerializer = new Serializer(),
        private NumberSerializer $numberSerializer = new NumberSerializer(),
    ) {
        $this->calculations = new CalculationSerializer($numberSerializer);
    }

    public function serialize(SassValue $value, Style $style = Style::EXPANDED): string
    {
        return $this->serializeValue($value, $style, true);
    }

    public function serializeCalculationOperand(
        SassNumber $number,
        Style $style = Style::EXPANDED,
    ): string {
        return $this->numberSerializer->serializeCalculationOperand($number, $style);
    }

    private function serializeValue(SassValue $value, Style $style, bool $compactSlash): string
    {
        return match (true) {
            $value instanceof SassBoolean       => $value->value ? 'true' : 'false',
            $value instanceof SassNull          => 'null',
            $value instanceof SassNumber        => $this->numberSerializer->serialize($value, $style),
            $value instanceof SassString        => $this->serializeString($value),
            $value instanceof SassSlashOperator => '/',
            $value instanceof SassColor         => $this->serializeColor($value, $style, $compactSlash),
            $value instanceof SassList          => $this->serializeList($value, $style, $compactSlash),
            $value instanceof SassMap           => $this->serializeMap($value, $style),
            $value instanceof SassCalculation, $value instanceof SassCalculationOperation, $value instanceof SassCalculationGroup,
            $value instanceof SassCalculationSequence, $value instanceof CalculationOperator => $this->calculations->serialize(
                $value,
                $style,
                fn(SassValue $inner): string => $this->serializeValue($inner, $style, false),
            ),
            $value instanceof SassCssFunction => $this->serializeFunction($value, $style, $compactSlash),
            $value instanceof SassFunctionRef => $this->serializeFunctionReference($value),
            $value instanceof SassMixin       => 'get-mixin("' . $this->callableDisplayName($value->name) . '")',
            $value instanceof SassModule      => $value->builtinName === null ? 'get-module()' : 'get-module("' . $value->builtinName . '")',
            default                           => throw new LogicException('Unsupported Sass value: ' . $value::class),
        };
    }

    private function serializeFunctionReference(SassFunctionRef $reference): string
    {
        $binding = $reference->builtinBinding;

        $name = $binding === null
            ? $reference->name
            : ($binding->globalName ?? $binding->name);

        return 'get-function("' . $this->callableDisplayName($name) . '")';
    }

    private function callableDisplayName(string $name): string
    {
        $offset = strrpos($name, '.');

        return $offset === false ? $name : substr($name, $offset + 1);
    }

    private function serializeString(SassString $string): string
    {
        if (! $string->quoted) {
            return StringEscapeDecoder::encodeUnquotedContent($string->value);
        }

        $quote = str_contains($string->value, '"') && ! str_contains($string->value, "'")
            ? "'"
            : '"';

        return $quote
            . StringEscapeDecoder::encodeQuotedContent($string->value, $quote)
            . $quote;
    }

    private function serializeColor(SassColor $color, Style $style, bool $compactSlash): string
    {
        if ($color->representation instanceof SassCssFunction) {
            return $this->serializeFunction($color->representation, $style, $compactSlash);
        }

        if ($color->representation === null) {
            return $this->serializeNativeColor($color, $style);
        }

        $trimmed = trim($color->representation);

        if (! str_starts_with($trimmed, '#')) {
            return $this->colorSerializer->serialize(
                $color->representation,
                $style === Style::COMPRESSED,
            );
        }

        $hexLen = strlen($trimmed);
        if ($hexLen !== 5 && $hexLen !== 9) {
            return $trimmed;
        }

        $parts = [];
        foreach ($color->channels as $channel) {
            $parts[] = $this->numberSerializer->serialize(
                new SassNumber((int) round($channel ?? 0.0)),
                $style,
            );
        }

        $parts[] = $this->numberSerializer->serialize(
            new SassNumber($color->alpha ?? 1.0),
            $style,
        );

        return FunctionSerializer::serialize('rgba', $parts);
    }

    private function serializeNativeColor(SassColor $color, Style $style): string
    {
        $parts = [];

        foreach ($color->channels as $index => $channel) {
            $unit = ($color->space === 'hsl' || $color->space === 'hwb') && $index > 0
                || ($color->space === 'lab' || $color->space === 'lch') && $index === 0 ? '%' : null;

            $parts[] = $channel === null
                ? 'none'
                : $this->numberSerializer->serialize(new SassNumber($channel, $unit), $style);
        }

        $name = $color->space;

        if (! in_array($name, ['rgb', 'hsl', 'hwb', 'lab', 'lch', 'oklab', 'oklch'], true)) {
            $name  = 'color';
            $parts = [$color->space, ...$parts];
        }

        $joined = implode(' ', $parts);

        if ($color->alpha !== 1.0) {
            $joined .= ' / ' . ($color->alpha === null
                ? 'none'
                : $this->numberSerializer->serialize(new SassNumber($color->alpha), $style));
        }

        $css = $name . '(' . $joined . ')';

        return $color->space === 'rgb'
            && $color->alpha !== null
            && ! in_array(null, $color->channels, true)
                ? $this->colorSerializer->serialize($css, $style === Style::COMPRESSED)
                : $css;
    }

    private function serializeList(
        SassList $list,
        Style $style,
        bool $compactSlash,
        bool $isCssArgument = false,
    ): string {
        $items     = [];
        $operators = [];

        foreach ($list->items as $item) {
            $items[] = $isCssArgument
                ? $this->serializeCssArgument($item, $style, $compactSlash, true)
                : $this->serializeValue($item, $style, $compactSlash);

            $operators[] = $item instanceof SassSlashOperator;
        }

        if ($list->separator === 'space' && $compactSlash) {
            $items = SlashOperatorCompactor::compact($operators, $items);
        }

        return $isCssArgument
            ? ListSerializer::serializeCss($items, $list->separator, $list->bracketed)
            : ListSerializer::serialize($items, $list->separator, $list->bracketed);
    }

    private function serializeMap(SassMap $map, Style $style): string
    {
        $parts = [];

        foreach ($map->pairs as $pair) {
            $parts[] = $this->serialize($pair['key'], $style)
                . ': '
                . $this->serialize($pair['value'], $style);
        }

        return '(' . implode(', ', $parts) . ')';
    }

    private function serializeFunction(
        SassCssFunction $function,
        Style $style,
        bool $compactSlash,
    ): string {
        $name = strtolower($function->name);

        $compactSlashArguments = $compactSlash
            && ! SassCalculation::isCalculationFunctionName($name);

        if (
            $compactSlashArguments
            && $name === 'color'
            && ! $this->isColorFromSyntax($function)
        ) {
            $compactSlashArguments = false;
        }

        $parts = [];

        foreach ($function->arguments as $argument) {
            $parts[] = $this->serializeCssArgument($argument, $style, $compactSlashArguments);
        }

        return FunctionSerializer::serialize($function->name, $parts);
    }

    private function serializeCssArgument(
        SassValue $value,
        Style $style,
        bool $compactSlash,
        bool $isListItem = false,
    ): string {
        if ($value instanceof SassNull) {
            return '';
        }

        if ($value instanceof SassList) {
            if ($value->items === [] && ! $value->bracketed) {
                return $isListItem ? '' : '()';
            }

            return $this->serializeList($value, $style, $compactSlash, true);
        }

        if ($isListItem && $value instanceof SassMap && $value->pairs === []) {
            return '';
        }

        return $this->serializeValue($value, $style, $compactSlash);
    }

    private function isColorFromSyntax(SassCssFunction $function): bool
    {
        $first = $function->arguments[0] ?? null;

        if ($first instanceof SassList) {
            $first = $first->items[0] ?? null;
        }

        return $first instanceof SassString
            && ! $first->quoted
            && strtolower(trim($first->value)) === 'from';
    }
}
