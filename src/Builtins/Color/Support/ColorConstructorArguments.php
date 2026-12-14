<?php

declare(strict_types=1);

namespace Bugo\SCSS\Builtins\Color\Support;

use Bugo\SCSS\Exceptions\InvalidColorChannelsException;
use Bugo\SCSS\Exceptions\MissingFunctionArgumentsException;
use Bugo\SCSS\Exceptions\UnsupportedColorSpaceException;
use Bugo\SCSS\Output\ValueSerializerInterface;
use Bugo\SCSS\Values\CssValueValidator;
use Bugo\SCSS\Values\NumberArithmetic;
use Bugo\SCSS\Values\SassCalculation;
use Bugo\SCSS\Values\SassColor;
use Bugo\SCSS\Values\SassCssFunction;
use Bugo\SCSS\Values\SassList;
use Bugo\SCSS\Values\SassNull;
use Bugo\SCSS\Values\SassNumber;
use Bugo\SCSS\Values\SassSlashOperator;
use Bugo\SCSS\Values\SassString;
use Bugo\SCSS\Values\SassValue;
use Bugo\SCSS\Values\SlashList;

use function array_key_last;
use function array_map;
use function array_pop;
use function array_shift;
use function array_slice;
use function count;
use function implode;
use function in_array;
use function max;
use function round;
use function str_contains;
use function str_starts_with;
use function strtolower;
use function substr_count;
use function trim;

final readonly class ColorConstructorArguments
{
    private const array SPECIAL_NUMBERS = [
        'attr',
        'calc',
        'clamp',
        'env',
        'if',
        'max',
        'min',
        'var',
    ];

    public function __construct(
        private ColorChannelSchema $schema,
        private ValueSerializerInterface $serializer,
    ) {}

    /**
     * @param non-empty-list<SassValue> $arguments
     */
    public function evaluate(
        string $name,
        array $arguments,
        string $context,
    ): SassColor|SassCssFunction {
        $hasSeparateArguments = isset($arguments[1]);

        $spacedSlash = $arguments[0] instanceof SassList
            && $arguments[0]->separator === 'slash';

        [$channels, $alpha] = $hasSeparateArguments
            ? [array_slice($arguments, 0, 3), $arguments[3] ?? null]
            : $this->split($arguments[0], $name === 'color' ? 'description' : 'channels');

        $space    = ColorChannelSchema::spaceForFunction($name) ?? $name;
        $legacy   = ColorChannelSchema::isLegacySpace($space);
        $argument = $name === 'color' ? 'description' : 'channels';

        if ($channels === []) {
            throw InvalidColorChannelsException::emptyList($argument);
        }

        $first = $channels[0];
        $last  = $channels[array_key_last($channels)];

        if (
            ! $hasSeparateArguments
            && $last instanceof SassString
            && ! $last->quoted
            && substr_count($last->value, '/') > 1
        ) {
            return $this->cssCall($name, $channels, $alpha, spacedSlash: $spacedSlash);
        }

        if (
            $first instanceof SassString
            && ! $first->quoted
            && strtolower(trim($first->value)) === 'from'
        ) {
            return $this->cssCall(
                $name,
                $channels,
                $alpha,
                $hasSeparateArguments,
                $spacedSlash,
            );
        }

        if ($hasSeparateArguments && $space !== 'hwb') {
            foreach ($arguments as $value) {
                if ($this->isSymbolic($value, true)) {
                    return $this->cssCall($name, $channels, $alpha, true);
                }
            }
        }

        if (
            ! $legacy
            && $alpha instanceof SassNull
            && $this->divisionHead($channels) !== null
        ) {
            return $this->cssCall($name, $channels, $alpha, spacedSlash: $spacedSlash);
        }

        if (! $hasSeparateArguments) {
            $channels = $this->evaluateChannelDivision($channels);
        }

        if (
            $alpha !== null
            && $this->divisionHead($channels) !== null
            && (
                ! $legacy
                || $this->isSymbolic($first, true)
            )
        ) {
            return $this->cssCall($name, $channels, $alpha, spacedSlash: $spacedSlash);
        }

        $rawAlpha  = $alpha;
        $lastIndex = array_key_last($channels);
        $last      = $channels[$lastIndex];

        if ($alpha !== null && ! $hasSeparateArguments) {
            $alpha = $this->visibleOperand($alpha) ?? $alpha;

            if ($space !== 'hwb' || count($channels) === 1) {
                $channels[$lastIndex] = $this->visibleOperand($last) ?? $last;
            }
        }

        if (count($channels) === 1 && $this->isCall($channels[0], ['attr', 'if', 'var'])) {
            return $this->cssCall($name, $channels, $alpha, spacedSlash: $spacedSlash);
        }

        $description       = [];
        $expandDescription = $space === 'color' && $this->isCall($first, ['attr', 'if', 'var']);

        if ($expandDescription) {
            $description = [$channels[0]];
            $channels    = array_slice($channels, 1);
        } elseif ($space === 'color') {
            $first = array_shift($channels);

            if (! $first instanceof SassString || $first->quoted) {
                throw new MissingFunctionArgumentsException(
                    $context,
                    'an unquoted color space name',
                );
            }

            $space = ColorChannelSchema::canonicalSpace($first->value);

            if (! ColorChannelSchema::isGenericSpace($space)) {
                throw new UnsupportedColorSpaceException($space, $context);
            }

            $description = [$first];
        }

        if ($channels === []) {
            throw InvalidColorChannelsException::constructorChannels($space, 0);
        }

        $symbolicUnit = $hasSeparateArguments
            ? null
            : $this->symbolicDivisionUnit($last, $rawAlpha);

        if ($symbolicUnit !== null && str_contains($symbolicUnit, '/')) {
            return $this->cssCall(
                $name,
                [...$description, ...$channels],
                $alpha,
                spacedSlash: $spacedSlash,
            );
        }

        $lastIndex = array_key_last($channels);
        $special   = false;

        foreach ($channels as $index => $channel) {
            if (
                $channel instanceof SassNumber
                || $this->isMissing($channel)
                && (
                    ! $hasSeparateArguments
                    || $space === 'hwb'
                )
            ) {
                continue;
            }

            if (
                $this->isSymbolic(
                    $channel,
                    $alpha === null || $hasSeparateArguments || $index !== $lastIndex,
                )
            ) {
                $special = true;

                continue;
            }

            if (
                ! $legacy
                || $hasSeparateArguments
                && ! (
                    $space === 'hwb'
                    && $channel instanceof SassList
                )
            ) {
                throw new MissingFunctionArgumentsException($context, 'number arguments');
            }

            throw InvalidColorChannelsException::channelType(
                $argument,
                $this->schema->channelNamesForSpace(
                    $space,
                )[$index] ?? 'channel ' . ($index + 1),
                $this->describe($channel),
            );
        }

        if ($alpha !== null && (
            $this->isSymbolic($alpha, $hasSeparateArguments)
                || $symbolicUnit !== null
                && ($alpha instanceof SassNumber || $this->isMissing($alpha))
        )) {
            return $this->cssCall(
                $name,
                [...$description, ...$channels],
                $alpha,
                $hasSeparateArguments || ($legacy && $space !== 'hwb' && count(
                    $channels,
                ) === 3),
                $spacedSlash,
            );
        }

        $decodedAlpha = $this->decodeAlpha(
            $alpha,
            $argument,
            $context,
            $legacy,
            $hasSeparateArguments,
        );

        if ($special || $expandDescription) {
            return $this->cssCall(
                $name,
                [...$description, ...$channels],
                $alpha,
                $hasSeparateArguments || ($legacy && $space !== 'hwb' && count(
                    $channels,
                ) === 3),
                $spacedSlash,
            );
        }

        if (count($channels) !== 3) {
            if (! $legacy) {
                throw InvalidColorChannelsException::constructorChannels(
                    $space,
                    count($channels),
                );
            }

            throw InvalidColorChannelsException::channelCount(
                $space,
                $argument,
                $this->describe($arguments[0]),
                count($channels),
            );
        }

        $types        = ColorChannelSchema::SPACE_CHANNEL_TYPES[$space];
        $channelNames = $this->schema->channelNamesForSpace($space);
        $decoded      = [];

        foreach ($channels as $index => $channel) {
            $decoded[] = $channel instanceof SassNumber
                ? $this->decodeChannel($channel, $space, $types[$index], $channelNames[$index])
                : null;
        }

        $color = SassColor::fromChannels(
            $space,
            [$decoded[0], $decoded[1], $decoded[2]],
            $decodedAlpha,
        );

        [$red, $green, $blue] = $color->channels;

        if (
            $space === 'rgb'
            && $color->alpha === 1.0
            && $red !== null
            && $green !== null
            && $blue !== null
            && ColorCssChannels::hasCanonicalIntegralBytes([$red, $green, $blue])
        ) {
            $rgb = new SassCssFunction('rgb', [
                new SassNumber(round($red)),
                new SassNumber(round($green)),
                new SassNumber(round($blue)),
            ]);

            return new SassColor($space, $color->channels, $color->alpha, representation: $rgb);
        }

        return $color;
    }

    /**
     * @return array{list<SassValue>, ?SassValue}
     */
    private function split(SassValue $input, string $argument): array
    {
        if (
            $input instanceof SassList
            && ! $input->bracketed
            && in_array(
                $input->separator,
                ['slash', '/'],
                true,
            )
        ) {
            if (count($input->items) !== 2) {
                throw InvalidColorChannelsException::slashElementCount(
                    $argument,
                    count($input->items),
                );
            }

            [$body, $alpha] = $input->items;

            return [$this->components($body, $argument), $alpha];
        }

        $items = $this->components($input, $argument);

        foreach ($items as $index => $item) {
            if (SlashList::isValueToken($item)) {
                $alpha = $items[$index + 1]
                    ?? throw InvalidColorChannelsException::missingAlpha();

                return [
                    [...array_slice($items, 0, $index), ...array_slice($items, $index + 2)],
                    $alpha,
                ];
            }
        }

        $tail = $items === [] ? null : $items[array_key_last($items)];

        if (
            $tail instanceof SassList
            && $tail->isUnbracketedSpaceSeparated()
            && count($tail->items) === 3
            && SlashList::isValueToken($tail->items[1])
        ) {
            array_pop($items);

            return [[...$items, $tail->items[0]], $tail->items[2]];
        }

        return [$items, null];
    }

    /**
     * @template T of list<SassValue>
     * @param T $values
     * @return (T is non-empty-list<SassValue> ? non-empty-list<SassValue> : list<SassValue>)
     */
    private function evaluateChannelDivision(array $values): array
    {
        $resolved = [];

        foreach ($values as $value) {
            if (
                $value instanceof SassList
                && $value->isUnbracketedSpaceSeparated()
            ) {
                $items = $this->evaluateChannelDivision($value->items);

                if ($items !== $value->items) {
                    $value = count($items) === 1 ? $items[0] : new SassList(
                        $items,
                        parenthesized: $value->parenthesized,
                    );
                }
            }

            $resolved[] = $value;
        }

        for ($index = 0; $index + 2 < count($resolved);) {
            $left     = $resolved[$index];
            $operator = $resolved[$index + 1];
            $right    = $resolved[$index + 2];

            if (
                ! $left instanceof SassNumber
                || ! SlashList::isValueToken($operator)
                || ! $right instanceof SassNumber
            ) {
                $index++;

                continue;
            }

            $division = NumberArithmetic::applyOperator(
                $left,
                '/',
                $right,
                insideCalc: true,
                isLiteral: false,
            );

            $resolved = [
                ...array_slice($resolved, 0, $index),
                $division,
                ...array_slice($resolved, $index + 3),
            ];

            $index = max(0, $index - 1);
        }

        return $resolved;
    }

    /** @return list<SassValue> */
    private function components(SassValue $value, string $argument): array
    {
        if (! $value instanceof SassList) {
            return [$value];
        }

        if ($value->bracketed) {
            throw InvalidColorChannelsException::bracketed($argument, $this->describe($value));
        }

        if ($value->separator !== 'space') {
            throw InvalidColorChannelsException::wrongSeparator(
                $argument,
                $this->describe($value),
            );
        }

        return $value->items;
    }

    private function decodeAlpha(
        ?SassValue $alpha,
        string $argument,
        string $context,
        bool $legacy,
        bool $hasSeparateArguments,
    ): ?float {
        if ($alpha === null) {
            return 1.0;
        }

        if ($alpha instanceof SassNumber) {
            $value = ColorChannelDecoder::decodeConstructor(
                $alpha->value,
                $alpha->unit,
                'alpha',
                'alpha',
            );

            return ColorChannelDecoder::clamp($value, 1.0);
        }

        if (! $hasSeparateArguments && $this->isMissing($alpha)) {
            return null;
        }

        if (! $legacy || $hasSeparateArguments) {
            throw new MissingFunctionArgumentsException($context, 'number arguments');
        }

        throw InvalidColorChannelsException::alphaType($argument, $this->describe($alpha));
    }

    private function decodeChannel(
        SassNumber $channel,
        string $space,
        string $type,
        string $name,
    ): float {
        if ($space === 'hsl' || ($space === 'hwb' && $type === 'hue')) {
            return ColorChannelDecoder::normalizeChannelValue(ColorChannelDecoder::decode(
                (float) $channel->value,
                $channel->unit,
                $type,
            ));
        }

        if ($space === 'hwb') {
            return ColorChannelDecoder::decodeHwbConstructorChannel(
                $channel->value,
                $channel->unit,
                $name,
            );
        }

        $value = ColorChannelDecoder::decodeConstructor(
            $channel->value,
            $channel->unit,
            $type,
            $name,
        );

        return $space === 'rgb' ? ColorChannelDecoder::clamp($value, 255.0) : $value;
    }

    /**
     * @param list<SassValue> $channels
     */
    private function cssCall(
        string $name,
        array $channels,
        ?SassValue $alpha,
        bool $comma = false,
        bool $spacedSlash = false,
    ): SassCssFunction {
        if ($alpha !== null) {
            if (! $comma) {
                $channels[] = $spacedSlash ? new SassString('/') : new SassSlashOperator();
            }

            $channels[] = $alpha;
        }

        CssValueValidator::validateArguments($channels);

        return new SassCssFunction($name, $comma ? $channels : [new SassList($channels)]);
    }

    private function isMissing(SassValue $value): bool
    {
        return $value instanceof SassString
            && ! $value->quoted
            && strtolower(trim($value->value)) === 'none';
    }

    private function isSymbolic(SassValue $value, bool $allowCalculations): bool
    {
        if (
            $value instanceof SassList
            && $value->isUnbracketedSpaceSeparated()
        ) {
            $value = $this->divisionHead($value->items) ?? $value;
        }

        return $this->isSpecialNumber($value)
            || ($allowCalculations && ($value instanceof SassCalculation
                || ($value instanceof SassCssFunction && SassCalculation::isCalculationFunctionName(
                    $value->name,
                ))));
    }

    /** @param list<SassValue> $values */
    private function divisionHead(array $values): ?SassValue
    {
        $count = count($values);
        if ($count < 3 || $count % 2 === 0) {
            return null;
        }

        for ($index = 1; $index < $count; $index += 2) {
            if (! SlashList::isValueToken($values[$index])) {
                return null;
            }
        }

        return $values[0];
    }

    /** @param list<string> $names */
    public function isCall(SassValue $value, array $names): bool
    {
        if ($value instanceof SassCssFunction || $value instanceof SassCalculation) {
            return in_array(
                strtolower($value->name),
                $names,
                true,
            );
        }

        if ($value instanceof SassString && ! $value->quoted) {
            $text = strtolower($value->value);

            foreach ($names as $name) {
                if (str_starts_with($text, $name . '(')) {
                    return true;
                }
            }
        }

        return false;
    }

    public function isSpecialNumber(SassValue $value): bool
    {
        return $this->isCall($value, self::SPECIAL_NUMBERS);
    }

    private function visibleOperand(SassValue $value): ?SassValue
    {
        if (
            $value instanceof SassNull
            || (
                $value instanceof SassString
                && ! $value->quoted
                && $value->value === ''
            )
        ) {
            return null;
        }

        if (! $value instanceof SassList || $value->bracketed) {
            return $value;
        }

        $single = null;
        foreach ($value->items as $item) {
            $visible = $this->visibleOperand($item);

            if ($visible === null) {
                continue;
            }

            if ($single !== null) {
                return $value;
            }

            $single = $visible;
        }

        return $single;
    }

    private function symbolicDivisionUnit(SassValue $channel, ?SassValue $alpha): ?string
    {
        if ($alpha === null || $channel instanceof SassColor) {
            return null;
        }

        $channelValue = $this->visibleOperand($channel);
        $alphaValue   = $this->visibleOperand($alpha);

        if (
            $channelValue instanceof SassNumber
            && $alphaValue instanceof SassNumber
            && $channelValue === $channel
            && $alphaValue === $alpha
        ) {
            return null;
        }

        $productUnit = null;
        foreach ([$channelValue, $alphaValue] as $value) {
            if (! $value instanceof SassNumber || $value->unit === null) {
                continue;
            }

            if (str_contains($value->unit, '/')) {
                return $value->unit;
            }

            if (str_contains($value->unit, '*')) {
                $productUnit = $value->unit;
            }
        }

        return $productUnit;
    }

    private function describe(SassValue $value): string
    {
        if (! $value instanceof SassList) {
            return $this->serializer->serialize($value);
        }

        $joiner = match ($value->separator) {
            'comma' => ', ',
            'slash' => ' / ',
            default => ' ',
        };

        $text = implode($joiner, array_map($this->describe(...), $value->items));

        return $value->bracketed ? '[' . $text . ']' : '(' . $text . ')';
    }
}
