<?php

declare(strict_types=1);

namespace Bugo\SCSS\Output;

use Bugo\Iris\Serializers\Serializer;
use Bugo\SCSS\Builtins\Color\Conversion\ColorValueConverter;
use Bugo\SCSS\Builtins\Color\Support\ColorChannelSchema;
use Bugo\SCSS\Parser\Support\CssNamedColors;
use Bugo\SCSS\Parser\Support\StringEscapeDecoder;
use Bugo\SCSS\Style;
use Bugo\SCSS\Values\CalculationOperator;
use Bugo\SCSS\Values\CssFunctionResult;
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
        private CssColorArgumentSerializer $colorArguments = new CssColorArgumentSerializer(),
        private ?OutputProfileRules $outputRules = null,
        private bool $canonicalCompressedSyntax = false,
    ) {
        $this->calculations = new CalculationSerializer(
            $numberSerializer,
            $canonicalCompressedSyntax,
        );
    }

    public function serialize(SassValue $value, Style $style = Style::EXPANDED): string
    {
        $css = $this->serializeValue($value, $style, true);

        if (
            $this->canonicalCompressedSyntax
            && $style === Style::COMPRESSED
            && $value instanceof SassString
            && ! $value->quoted
            && str_contains($css, ' ')
        ) {
            return OpaqueCssFragment::wrap($css);
        }

        return $css;
    }

    public function serializeCalculationOperand(
        SassNumber $number,
        Style $style = Style::EXPANDED,
        bool $canonicalArgument = false,
    ): string {
        return $this->numberSerializer->serializeCalculationOperand(
            $number,
            $style,
            $canonicalArgument,
        );
    }

    private function serializeValue(SassValue $value, Style $style, bool $compactSlash): string
    {
        return match (true) {
            $value instanceof SassBoolean       => $value->value ? 'true' : 'false',
            $value instanceof SassNull          => 'null',
            $value instanceof SassNumber        => $this->numberSerializer->serialize(
                $value,
                $style,
            ),
            $value instanceof SassString        => $this->serializeString($value),
            $value instanceof SassSlashOperator => '/',
            $value instanceof SassColor         => $this->serializeColor(
                $value,
                $style,
                $compactSlash,
            ),
            $value instanceof SassList          => $this->serializeList(
                $value,
                $style,
                $compactSlash,
            ),
            $value instanceof SassMap           => $this->serializeMap($value, $style),
            $value instanceof SassCalculation, $value instanceof SassCalculationOperation, $value instanceof SassCalculationGroup,
            $value instanceof SassCalculationSequence, $value instanceof CalculationOperator => $this->calculations->serialize(
                $value,
                $style,
                fn(SassValue $inner): string => $this->serializeValue(
                    $inner,
                    $style,
                    false,
                ),
            ),
            $value instanceof SassCssFunction => $this->serializeFunction(
                $value,
                $style,
                $compactSlash,
            ),
            $value instanceof SassFunctionRef => $this->serializeFunctionReference($value),
            $value instanceof SassMixin       => $this->serializeMixinReference($value),
            $value instanceof SassModule      => $value->builtinName === null ? 'get-module()' : 'get-module("' . $value->builtinName . '")',
            default                           => throw new LogicException(
                'Unsupported Sass value: ' . $value::class,
            ),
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

    private function serializeMixinReference(SassMixin $reference): string
    {
        $builtinName = $reference->builtinBinding?->value;
        $name        = $builtinName ?? $this->callableDisplayName($reference->name);

        return 'get-mixin("' . $name . '")';
    }

    private function callableDisplayName(string $name): string
    {
        $offset = strrpos($name, '.');
        $name   = $offset === false ? $name : substr($name, $offset + 1);

        return StringEscapeDecoder::encodeQuotedContent($name, '"');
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
        if (
            $style === Style::COMPRESSED
            && $this->outputRules?->quantizeColors === false
            && (
                $this->canonicalCompressedSyntax
                || ! is_string($color->representation)
            )
        ) {
            $native = $this->colorArguments->serializeNative(
                $color,
                $style,
                dartCompressed: true,
            );

            $hex = CssNamedColors::NAMED_HEX[$native] ?? $native;

            if (str_starts_with($hex, '#')) {
                $shortened = $this->colorSerializer->serialize($hex, true);

                if (strlen($shortened) < strlen($native)) {
                    return $shortened;
                }
            }

            return $native;
        }

        if ($color->representation instanceof SassCssFunction) {
            $css = $this->serializeFunction(
                $color->representation,
                $style,
                $compactSlash,
                opaque: false,
            );

            return $style === Style::COMPRESSED && $color->space === 'rgb'
                && ! in_array(null, $color->channels, true) && $color->alpha !== null
                ? $this->colorSerializer->serialize($css, true)
                : $css;
        }

        if ($color->representation === null) {
            $css = $this->colorArguments->serializeNative($color, $style);

            if (
                $style !== Style::COMPRESSED
                || $color->alpha === null
                || in_array(null, $color->channels, true)
                || str_contains($css, 'calc(')
                || ColorChannelSchema::isPerceptualSpace($color->space)
            ) {
                return $css;
            }

            return $this->colorSerializer->serialize(
                CssNamedColors::NAMED_HEX[$css] ?? $css,
                true,
            );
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

        if ($this->canonicalCompressedSyntax && $color->alpha === 1.0) {
            return $this->colorArguments->serializeNative($color, $style, dartCompressed: true);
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

    private function serializeList(
        SassList $list,
        Style $style,
        bool $compactSlash,
    ): string {
        $items     = [];
        $operators = [];

        foreach ($list->items as $item) {
            $items[] = $item instanceof SassList && $item->isEmptyAndUnbracketed()
                ? ''
                : $this->serializeValue($item, $style, $compactSlash);

            $operators[] = $item instanceof SassSlashOperator;
        }

        if ($list->separator === 'space' && $compactSlash) {
            $items = SlashOperatorCompactor::compact($operators, $items);
        }

        return ListSerializer::serialize($items, $list->separator, $list->bracketed);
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
        bool $opaque = true,
    ): string {
        $name    = strtolower($function->name);
        $protect = $opaque
            && $style === Style::COMPRESSED
            && $this->outputRules?->compactCssFunctions === false
            && (! $this->canonicalCompressedSyntax || ! SassCalculation::isCalculationFunctionName(
                $name,
            ));

        if ($protect) {
            $style = Style::EXPANDED;
        }

        if (
            $style === Style::COMPRESSED
            && $this->outputRules?->quantizeColors === true
            && (
                $name === 'hsl'
                || $name === 'hsla'
            )
        ) {
            $color = (new ColorValueConverter())->fromFunction($function);

            if ($color !== null && ! in_array(
                null,
                $color->channels,
                true,
            ) && $color->alpha !== null) {
                return $this->serializeColor(
                    $color->toSpace('rgb'),
                    $style,
                    $compactSlash,
                );
            }
        }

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

        $serializeValue = $this->serializeValue(...);

        foreach ($function->arguments as $argument) {
            $parts[] = CssArgumentSerializer::serialize(
                $argument,
                $style,
                $serializeValue,
                $compactSlashArguments,
            );
        }

        $css = $this->canonicalCompressedSyntax && $opaque && $name === 'color' && count(
            $parts,
        ) > 1
            ? CssFunctionResult::compose($function->name, $parts)
            : FunctionSerializer::serialize($function->name, $parts);

        if ($protect) {
            return OpaqueCssFragment::wrap($css);
        }

        return $function->compressColor && $style === Style::COMPRESSED
            && ($this->outputRules->quantizeColors ?? true) ? $this->colorSerializer->serialize(
                $css,
                true,
            ) : $css;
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
