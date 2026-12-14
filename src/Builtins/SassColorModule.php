<?php

declare(strict_types=1);

namespace Bugo\SCSS\Builtins;

use Bugo\Iris\Converters\ModelConverter;
use Bugo\SCSS\Builtins\Color\Conversion\ColorValueConverter;
use Bugo\SCSS\Builtins\Color\Support\ColorChannelDecoder;
use Bugo\SCSS\Builtins\Color\Support\ColorChannelSchema;
use Bugo\SCSS\Builtins\Color\Support\ColorConstructorArguments;
use Bugo\SCSS\Builtins\Color\Support\RgbChannelScale;
use Bugo\SCSS\Exceptions\DeferToCssFunctionException;
use Bugo\SCSS\Exceptions\DuplicateArgumentException;
use Bugo\SCSS\Exceptions\InvalidArgumentTypeException;
use Bugo\SCSS\Exceptions\InvalidColorChannelsException;
use Bugo\SCSS\Exceptions\MissingFunctionArgumentsException;
use Bugo\SCSS\Exceptions\UnknownColorChannelException;
use Bugo\SCSS\Exceptions\UnknownParameterException;
use Bugo\SCSS\Exceptions\UnknownSassFunctionException;
use Bugo\SCSS\Exceptions\UnsupportedColorSpaceException;
use Bugo\SCSS\Output\ValueSerializer;
use Bugo\SCSS\Runtime\BuiltinCallContext;
use Bugo\SCSS\Values\ColorModifier;
use Bugo\SCSS\Values\CssValueValidator;
use Bugo\SCSS\Values\LegacyColorModifier;
use Bugo\SCSS\Values\SassBoolean;
use Bugo\SCSS\Values\SassCalculation;
use Bugo\SCSS\Values\SassColor;
use Bugo\SCSS\Values\SassCssFunction;
use Bugo\SCSS\Values\SassList;
use Bugo\SCSS\Values\SassNull;
use Bugo\SCSS\Values\SassNumber;
use Bugo\SCSS\Values\SassString;
use Bugo\SCSS\Values\SassValue;
use Override;

use function abs;
use function array_key_first;
use function array_keys;
use function array_map;
use function array_values;
use function count;
use function explode;
use function in_array;
use function min;
use function ord;
use function round;
use function sprintf;
use function str_replace;
use function strlen;
use function strpos;
use function strspn;
use function strtolower;
use function strval;
use function substr;
use function trim;

final class SassColorModule extends AbstractModule
{
    private const array FILTER_UNICODE_WHITESPACE = [
        "\u{00A0}", "\u{1680}", "\u{2000}", "\u{2001}", "\u{2002}", "\u{2003}",
        "\u{2004}", "\u{2005}", "\u{2006}", "\u{2007}", "\u{2008}", "\u{2009}",
        "\u{200A}", "\u{2028}", "\u{2029}", "\u{202F}", "\u{205F}", "\u{3000}",
        "\u{FEFF}",
    ];

    public function __construct(
        private ?ColorValueConverter $colors = null,
        private ?ColorChannelSchema $schema = null,
    ) {}

    #[Override]
    public function getName(): string
    {
        return 'color';
    }

    #[Override]
    #[BuiltinFunction('alpha', ['color' => true], 'alpha')]
    #[BuiltinFunction('blackness', ['color' => true], 'blackness')]
    #[BuiltinFunction('blue', ['color' => true], 'blue')]
    #[BuiltinFunction(
        'channel',
        ['color' => true, 'channel' => true, 'space' => false],
    )]
    #[BuiltinFunction('complement', ['color' => true, 'space' => false], 'complement')]
    #[BuiltinFunction('grayscale', ['color' => true], 'grayscale')]
    #[BuiltinFunction('green', ['color' => true], 'green')]
    #[BuiltinFunction('hue', ['color' => true], 'hue')]
    #[BuiltinFunction('ie-hex-str', ['color' => true], 'ie-hex-str')]
    #[BuiltinFunction(
        'invert',
        ['color' => true, 'weight' => false, 'space' => false],
        'invert',
    )]
    #[BuiltinFunction('is-in-gamut', ['color' => true, 'space' => false])]
    #[BuiltinFunction('is-legacy', ['color' => true])]
    #[BuiltinFunction('is-missing', ['color' => true, 'channel' => true])]
    #[BuiltinFunction('is-powerless', ['color' => true, 'channel' => true, 'space' => false])]
    #[BuiltinFunction('lightness', ['color' => true], 'lightness')]
    #[BuiltinFunction(
        'mix',
        ['color1' => true, 'color2' => true, 'weight' => false, 'method' => false],
        'mix',
    )]
    #[BuiltinFunction('opacity', ['color' => true], 'opacity')]
    #[BuiltinFunction('red', ['color' => true], 'red')]
    #[BuiltinFunction('same', ['color1' => true, 'color2' => true])]
    #[BuiltinFunction('saturation', ['color' => true], 'saturation')]
    #[BuiltinFunction('space', ['color' => true])]
    #[BuiltinFunction('to-gamut', ['color' => true, 'space' => false, 'method' => false])]
    #[BuiltinFunction('to-space', ['color' => true, 'space' => true])]
    #[BuiltinFunction('whiteness', ['color' => true], 'whiteness')]
    #[BuiltinFunction(
        'adjust-hue',
        ['color' => true, 'degrees' => true],
        'adjust-hue',
        exported: false,
    )]
    #[BuiltinFunction('darken', ['color' => true, 'amount' => true], 'darken', exported: false)]
    #[BuiltinFunction(
        'desaturate',
        ['color' => true, 'amount' => true],
        'desaturate',
        exported: false,
    )]
    #[BuiltinFunction(
        'fade-in',
        ['color' => true, 'amount' => true],
        'fade-in',
        exported: false,
    )]
    #[BuiltinFunction(
        'fade-out',
        ['color' => true, 'amount' => true],
        'fade-out',
        exported: false,
    )]
    #[BuiltinFunction(
        'lighten',
        ['color' => true, 'amount' => true],
        'lighten',
        exported: false,
    )]
    #[BuiltinFunction(
        'opacify',
        ['color' => true, 'amount' => true],
        'opacify',
        exported: false,
    )]
    #[BuiltinFunction(
        'saturate',
        ['color' => true, 'amount' => true],
        'saturate',
        exported: false,
    )]
    #[BuiltinFunction(
        'transparentize',
        ['color' => true, 'amount' => true],
        'transparentize',
        exported: false,
    )]
    public function call(
        string $name,
        array $positional,
        array $named,
        ?BuiltinCallContext $context = null,
    ): SassValue {
        $previousContext = $this->beginBuiltinCall($name, $context);

        try {
            if (ColorChannelSchema::spaceForFunction($name) !== null) {
                return $this->construct($name, $positional, $named);
            }

            if (in_array(
                $name,
                [
                    'adjust',
                    'adjust-color',
                    'change',
                    'change-color',
                    'scale',
                    'scale-color',
                ],
                true,
            )) {
                return $this->modify($name, $positional, $named);
            }

            $filter = $name === 'alpha'
                ? $this->microsoftAlphaFilter(array_values($positional), $named)
                : $this->cssFilter($name, array_values($positional), $named);

            if ($filter !== null) {
                return $filter;
            }

            if (
                $name === 'mix'
                && (
                    ! isset($positional[0])
                    && ! isset($named['color1'])
                    || ! isset($positional[1])
                    && ! isset($named['color2'])
                )
            ) {
                throw MissingFunctionArgumentsException::required(
                    $this->builtinCallReference($name),
                    'color',
                );
            }

            $function   = BuiltinFunctionCatalog::for(self::class)->definitions[$name] ?? null;
            $parameters = $function['function']->parameters ?? ['color' => true];

            $args = BuiltinArgumentBinder::bind(
                $positional,
                $named,
                $parameters,
            )->validatedPositional();

            if ($name === 'alpha' || $name === 'opacity') {
                return $this->colorOpacity($name, $args[0]);
            }

            $color = $this->requireColor($args[0], $name);

            return match ($name) {
                'red', 'green', 'blue' => $this->deprecatedChannel($color, $name, 'rgb'),
                'hue', 'saturation', 'lightness' => $this->deprecatedChannel(
                    $color,
                    $name,
                    'hsl',
                ),
                'blackness', 'whiteness' => $this->deprecatedChannel($color, $name, 'hwb'),
                'channel' => $color->channel(
                    $this->requireText($args[1], $name),
                    $this->optionalText($args[2] ?? null, $name),
                ),
                'space' => new SassString($color->space),
                'is-legacy' => SassBoolean::fromBool(
                    ColorChannelSchema::isLegacySpace($color->space),
                ),
                'is-missing' => SassBoolean::fromBool(
                    $color->isMissing($this->requireText($args[1], $name)),
                ),
                'is-powerless' => SassBoolean::fromBool($color->isPowerless($this->requireText(
                    $args[1],
                    $name,
                ), $this->optionalText($args[2] ?? null, $name))),
                'is-in-gamut' => SassBoolean::fromBool(
                    $color->isInGamut($this->optionalText($args[1] ?? null, $name)),
                ),
                'to-gamut' => $color->toGamut(
                    $this->optionalText($args[1] ?? null, $name),
                    $this->optionalText($args[2] ?? null, $name) ?? 'local-minde',
                ),
                'to-space' => $this->toSpace($color, $args[1]),
                'invert' => $color->invert(
                    $this->optionalNumber(
                        $args[1] ?? null,
                        $name,
                        100.0,
                    ),
                    $this->optionalText($args[2] ?? null, $name),
                ),
                'complement' => $color->adjust(
                    ['hue' => 180.0],
                    $this->optionalText($args[1] ?? null, $name),
                ),
                'grayscale' => $this->isLegacy($color) ? $color->change(
                    ['saturation' => 0.0],
                    'hsl',
                ) : $color->change(['chroma' => 0.0], 'oklch'),
                'adjust-hue' => $this->legacyAdjustment($color, $name, 'hue', $args[1]),
                'darken', 'lighten' => $this->legacyAdjustment(
                    $color,
                    $name,
                    'lightness',
                    $args[1],
                ),
                'desaturate', 'saturate' => $this->legacyAdjustment(
                    $color,
                    $name,
                    'saturation',
                    $args[1],
                ),
                'fade-in', 'opacify', 'fade-out', 'transparentize' => $this->legacyAdjustment(
                    $color,
                    $name,
                    'alpha',
                    $args[1],
                ),
                'same' => SassBoolean::fromBool(
                    $color->same($this->requireColor($args[1], $name)),
                ),
                'mix' => $this->mix(
                    $color,
                    $this->requireColor($args[1], $name),
                    $args,
                ),
                'ie-hex-str' => $this->hex($color),
                default => throw new UnknownSassFunctionException('color', $name),
            };
        } finally {
            $this->endBuiltinCall($previousContext);
        }
    }

    /**
     * @param list<SassValue> $positional
     * @param array<array-key, SassValue> $named
     */
    private function cssFilter(string $name, array $positional, array $named): ?SassCssFunction
    {
        if (! in_array(
            $name,
            ['invert', 'grayscale', 'saturate'],
            true,
        )) {
            return null;
        }

        $global = $this->activeBuiltinContext?->isGlobalBuiltinCall() ?? true;
        $first  = $positional[0] ?? null;

        if (
            $global
            && $name === 'saturate'
            && $positional === []
            && isset($named['amount'])
            && count($named) === 1
        ) {
            CssValueValidator::validateArguments([$named['amount']]);

            return new SassCssFunction($name, [$named['amount']]);
        }

        if ($first === null || $first instanceof SassColor || $named !== []) {
            return null;
        }

        if (! $global && ! (
            in_array(
                $name,
                ['invert', 'grayscale'],
                true,
            ) && ! $first instanceof SassCssFunction && ! $first instanceof SassCalculation
        )) {
            return null;
        }

        CssValueValidator::validateArguments($positional);

        throw new DeferToCssFunctionException($this->builtinCallReference(
            $name,
        ) . ' should be emitted as a CSS function.', );
    }

    /**
     * @param list<SassValue> $positional
     * @param array<array-key, SassValue> $named
     */
    private function microsoftAlphaFilter(
        array $positional,
        array $named,
    ): ?SassCssFunction {
        $arguments = $positional;
        if ($positional === [] && count($named) === 1 && isset($named['color'])) {
            $arguments = [$named['color']];
        }

        if (! $this->isMicrosoftFilter($arguments)) {
            return null;
        }

        $filter  = new SassCssFunction('alpha', $arguments);
        $context = $this->activeBuiltinContext;

        if ($context?->isGlobalBuiltinCall() === false) {
            $context->warn(
                '[color-module-compat] Using color.alpha() for a Microsoft filter is '
                . 'deprecated. Recommendation: ' . (new ValueSerializer())->serialize($filter),
            );
        }

        if ($positional !== [] && $named !== []) {
            throw new UnknownParameterException(...array_map(strval(...), array_keys($named)));
        }

        return $filter;
    }

    /** @param list<SassValue> $arguments */
    private function isMicrosoftFilter(array $arguments): bool
    {
        if ($arguments === []) {
            return false;
        }

        foreach ($arguments as $argument) {
            if (! $argument instanceof SassString || $argument->quoted) {
                return false;
            }

            $equals = strpos($argument->value, '=');
            if ($equals === false) {
                return false;
            }

            $nameLength = strspn(
                $argument->value,
                'abcdefghijklmnopqrstuvwxyzABCDEFGHIJKLMNOPQRSTUVWXYZ',
            );

            $padding = substr($argument->value, $nameLength, $equals - $nameLength);

            if ($nameLength === 0 || trim(
                str_replace(self::FILTER_UNICODE_WHITESPACE, ' ', $padding),
                " \t\n\v\f\r",
            ) !== '') {
                return false;
            }
        }

        return true;
    }

    /**
     * @param array<int, SassValue> $positional
     * @param array<array-key, SassValue> $named
     */
    #[BuiltinFunction('hwb', globalName: 'hwb')]
    #[BuiltinFunction('color', globalName: 'color', exported: false)]
    #[BuiltinFunction('hsl', globalName: 'hsl', exported: false)]
    #[BuiltinFunction('hsla', globalName: 'hsla', exported: false)]
    #[BuiltinFunction('lab', globalName: 'lab', exported: false)]
    #[BuiltinFunction('lch', globalName: 'lch', exported: false)]
    #[BuiltinFunction('oklab', globalName: 'oklab', exported: false)]
    #[BuiltinFunction('oklch', globalName: 'oklch', exported: false)]
    #[BuiltinFunction('rgb', globalName: 'rgb', exported: false)]
    #[BuiltinFunction('rgba', globalName: 'rgba', exported: false)]
    private function construct(string $name, array $positional, array $named): SassValue
    {
        $space     = ColorChannelSchema::spaceForFunction($name, caseSensitive: true);
        $arguments = $this->bindConstructor($name, $space, $positional, $named);
        $isRgb     = $space === 'rgb';

        if ($isRgb && count($arguments) === 2) {
            return $this->rgbWithAlpha($name, $arguments[0], $arguments[1]);
        }

        $result = (new ColorConstructorArguments(
            $this->schema(),
            new ValueSerializer(),
        ))->evaluate(
            $name,
            $arguments,
            $this->builtinErrorContext($name),
        );

        if (
            $isRgb
            && $named !== []
            && count($arguments) >= 3
            && $result instanceof SassCssFunction
        ) {
            return new SassCssFunction(
                $result->name,
                $result->arguments,
                $result->parenthesized,
                compressColor: true,
            );
        }

        return $result;
    }

    /**
     * @param array<int, SassValue> $positional
     * @param array<array-key, SassValue> $named
     * @return non-empty-list<SassValue>
     */
    private function bindConstructor(
        string $name,
        ?string $space,
        array $positional,
        array $named,
    ): array {
        $count  = count($positional) + count($named);
        $legacy = ColorChannelSchema::isLegacySpace($space ?? '');

        $channelsOnly = $space === 'hwb'
            && ($this->activeBuiltinContext?->isGlobalBuiltinCall() ?? true);

        $parameter = $space === 'color' ? 'description' : 'channels';

        [$parameters, $required] = match (true) {
            ! $legacy || $channelsOnly => [[$parameter], 1],
            $count >= 3 => [match ($space) {
                'rgb'   => ['red', 'green', 'blue', 'alpha'],
                'hwb'   => ['hue', 'whiteness', 'blackness', 'alpha'],
                default => ['hue', 'saturation', 'lightness', 'alpha'],
            }, 3],
            $count === 2 && $space === 'rgb' => [['color', 'alpha'], 2],
            $count === 2 && $space === 'hsl' => [['hue', 'saturation'], 2],
            default => [['channels'], 1],
        };

        if (count($positional) > count($parameters)) {
            throw InvalidColorChannelsException::constructorArguments(
                count($positional),
                count($parameters),
            );
        }

        $arguments = [];
        foreach ($parameters as $index => $slot) {
            if (isset($positional[$index], $named[$slot])) {
                throw InvalidColorChannelsException::duplicateArgument($slot);
            }

            $value = $positional[$index] ?? $named[$slot] ?? null;
            if ($value === null && $index < $required) {
                throw MissingFunctionArgumentsException::required(
                    $this->builtinErrorContext($name),
                    $slot,
                );
            }

            if ($value !== null) {
                $arguments[] = $value;
            }

            unset($named[$slot]);
        }

        if ($named !== []) {
            throw InvalidColorChannelsException::unknownArgument(
                (string) array_key_first($named),
            );
        }

        /** @var non-empty-list<SassValue> $arguments The first parameter is always required. */
        return $arguments;
    }

    private function rgbWithAlpha(string $name, SassValue $input, SassValue $alpha): SassValue
    {
        $channelsThatExpand = ['var', 'attr'];

        $channels = new ColorConstructorArguments($this->schema(), new ValueSerializer());

        if (! $input instanceof SassColor) {
            if (
                ! $channels->isCall($input, $channelsThatExpand)
                && ! $channels->isCall($alpha, $channelsThatExpand)
            ) {
                throw new MissingFunctionArgumentsException(
                    $this->builtinErrorContext($name),
                    'color arguments',
                );
            }

            CssValueValidator::validateArguments([$input, $alpha]);

            return new SassCssFunction($name, [$input, $alpha]);
        }

        if (! ColorChannelSchema::isLegacySpace($input->space)) {
            throw new UnsupportedColorSpaceException(
                $input->space,
                $this->builtinCallReference($name),
            );
        }

        $color = $input->toSpace('rgb');
        if ($alpha instanceof SassCalculation
            || ($alpha instanceof SassCssFunction && SassCalculation::isCalculationFunctionName(
                $alpha->name,
            ))
            || $channels->isCall(
                $alpha,
                ['attr', 'calc', 'clamp', 'env', 'if', 'max', 'min', 'var'],
            )
        ) {
            CssValueValidator::validateArguments([$alpha]);

            return new SassCssFunction($name, [
                new SassNumber($color->channels[0] ?? 0.0),
                new SassNumber($color->channels[1] ?? 0.0),
                new SassNumber($color->channels[2] ?? 0.0),
                $alpha,
            ]);
        }

        if (! $alpha instanceof SassNumber) {
            throw new MissingFunctionArgumentsException(
                $this->builtinErrorContext($name),
                'number arguments',
            );
        }

        $decoded = ColorChannelDecoder::decodeConstructor(
            $alpha->value,
            $alpha->unit,
            'alpha',
            'alpha',
        );

        return $color->change(['alpha' => ColorChannelDecoder::clamp($decoded, 1.0)]);
    }

    /**
     * @param array<int, SassValue> $positional
     * @param array<array-key, SassValue> $named
     */
    #[BuiltinFunction('adjust')]
    #[BuiltinFunction('change')]
    #[BuiltinFunction('scale')]
    #[BuiltinFunction('adjust-color', globalName: 'adjust-color', exported: false)]
    #[BuiltinFunction('change-color', globalName: 'change-color', exported: false)]
    #[BuiltinFunction('scale-color', globalName: 'scale-color', exported: false)]
    private function modify(string $name, array $positional, array $named): SassColor
    {
        if (count($positional) > 1) {
            throw InvalidColorChannelsException::positionalArguments();
        }

        if (isset($named['color']) && isset($positional[0])) {
            throw new DuplicateArgumentException('color');
        }

        $context = $this->builtinErrorContext($name);

        $input = $positional[0]
            ?? $named['color']
            ?? throw MissingFunctionArgumentsException::required($context, 'color');

        if (! $input instanceof SassColor) {
            throw new MissingFunctionArgumentsException($context, 'color arguments');
        }

        $color     = $input;
        $spaceName = $named['space'] ?? null;

        if ($spaceName instanceof SassString && $spaceName->quoted) {
            throw InvalidColorChannelsException::quotedSpace();
        }

        $requested = $this->optionalText($spaceName, $name);

        unset($named['space'], $named['color']);

        $space = (new ColorModifier())->resolveSpace(
            $color->space,
            array_map(strval(...), array_keys($named)),
            $requested,
            $context,
        );

        $mode = match ($name) {
            'scale',
            'scale-color'  => 'scale',
            'change',
            'change-color' => 'change',
            default        => 'adjust',
        };

        $channels = [];
        foreach ($named as $key => $value) {
            $channel = strtolower((string) $key);
            $index   = $this->schema()->indexForSpace($space, $channel);

            if ($index === null) {
                throw new UnknownColorChannelException($space, $channel);
            }

            if (
                $mode === 'change'
                && $value instanceof SassString
                && ! $value->quoted
                && strtolower($value->value) === 'none'
            ) {
                $channels[$channel] = null;

                continue;
            }

            if (! $value instanceof SassNumber) {
                throw new MissingFunctionArgumentsException(
                    $this->builtinErrorContext('color'),
                    'number arguments',
                );
            }

            $type = $index === 3
                ? 'alpha'
                : ColorChannelSchema::SPACE_CHANNEL_TYPES[$space][$index];

            $channels[$channel] = ColorChannelDecoder::decodeModification(
                $value->value,
                $value->unit,
                $type,
                $channel,
                $mode,
                $space,
            );
        }

        if ($mode === 'change') {
            return $color->change($channels, $requested);
        }

        /** @var array<string, float> $channels Only change can store missing channels. */

        return $mode === 'scale'
            ? $color->scale($channels, $requested)
            : $color->adjust($channels, $requested);
    }

    /** @param array<int, SassValue> $arguments */
    private function mix(SassColor $left, SassColor $right, array $arguments): SassColor
    {
        $method = $arguments[3] ?? SassNull::instance();

        [$space, $hue] = $method instanceof SassNull ? [null, null] : $this->mixMethod($method);

        return $left->mix(
            $right,
            $this->optionalNumber(
                $arguments[2] ?? null,
                'mix',
                50.0,
            ),
            $space,
            $hue,
        );
    }

    /** @return array{string, ?string} */
    private function mixMethod(SassValue $method): array
    {
        if (
            $method instanceof SassList
            && (
                $method->bracketed
                || $method->separator !== 'space'
            )
        ) {
            throw InvalidColorChannelsException::mixMethod();
        }

        $parts = [];
        foreach ($method instanceof SassList ? $method->items : [$method] as $item) {
            if (! $item instanceof SassString || $item->quoted) {
                throw InvalidColorChannelsException::mixMethod();
            }

            foreach (explode(' ', strtolower(trim($item->value))) as $part) {
                if ($part !== '') {
                    $parts[] = $part;
                }
            }
        }

        return match (true) {
            count($parts) === 1 => [$parts[0], null],
            count($parts) === 3 && $parts[2] === 'hue' => [$parts[0], $parts[1]],
            default => throw InvalidColorChannelsException::mixMethod(),
        };
    }

    private function isLegacy(SassColor $value): bool
    {
        return ColorChannelSchema::isLegacySpace($value->space);
    }

    private function legacyAdjustment(
        SassColor $color,
        string $function,
        string $channel,
        SassValue $value,
    ): SassColor {
        $amount = $this->requireNumber($value, $function);
        if ($channel === 'hue' && $value instanceof SassNumber) {
            $amount = ColorChannelDecoder::decode($amount, $value->unit, 'hue');
        }

        if (in_array(
            $function,
            ['darken', 'desaturate', 'fade-out', 'transparentize'],
            true,
        )) {
            $amount = -$amount;
        }

        $this->warnLegacyAdjustment($color, $function, $channel, $amount);

        if (! $this->isLegacy($color)) {
            return $color->adjust([$channel => $amount]);
        }

        [$channels, $alpha] = (new LegacyColorModifier())->adjust(
            $color->space,
            $color->channels,
            $color->alpha,
            $channel,
            $amount,
            $color->originSrgbChannels,
        );

        return new SassColor($color->space, $channels, $alpha);
    }

    private function deprecatedChannel(
        SassColor $color,
        string $channel,
        string $space,
    ): SassNumber {
        $context = $this->activeBuiltinContext;

        if ($context?->logWarning !== null) {
            $source = (new ValueSerializer())->serialize($color);

            $context->warnAboutDeprecatedBuiltinFunction(
                $context->builtinDisplayName ?? $channel,
                'color.channel(' . $source . ', "' . $channel . '", $space: '
                    . $space . ')',
            );
        }

        $value = $color->channel($channel, $space);

        return $space === 'rgb' ? new SassNumber(round($value->value)) : $value;
    }

    private function colorOpacity(string $name, SassValue $value): SassNumber|SassCssFunction
    {
        $context     = $this->activeBuiltinContext;
        $global      = $context?->isGlobalBuiltinCall() ?? true;
        $displayName = $global ? $name : 'color.' . $name;

        if (
            $name === 'opacity'
            && (
                $value instanceof SassNumber
                || (
                    $global
                    && $this->isCssOpacityValue($value)
                )
            )
        ) {
            CssValueValidator::validateArguments([$value]);
            if (! $global) {
                $number = (new ValueSerializer())->serialize($value);

                $context?->warn(
                    '[color-module-compat] Passing a number (' . $number
                    . ') to color.opacity() is deprecated. Recommendation: opacity('
                    . $number . ')',
                );
            }

            return new SassCssFunction('opacity', [$value]);
        }

        if ($name === 'alpha' && $value instanceof SassColor && ! $this->isLegacy($value)) {
            throw InvalidColorChannelsException::deprecatedAlpha($displayName);
        }

        if ($global && $name === 'opacity') {
            $context?->warn(
                '[global-builtin] Global built-in functions are deprecated and will be '
                . 'removed in Dart Sass 3.0.0. Use color.opacity instead.',
            );
        } else {
            $context?->warn(
                '[color-opacity] ' . $displayName
                . '() is deprecated. Suggestion: color.channel($color, "alpha")',
            );
        }

        $color = $this->requireColor($value, $name, false);

        return $color->channel('alpha');
    }

    private function isCssOpacityValue(SassValue $value): bool
    {
        if ($value instanceof SassCalculation) {
            return true;
        }

        $serializer = new ValueSerializer();
        if (! (new ColorConstructorArguments($this->schema(), $serializer))->isSpecialNumber(
            $value,
        )) {
            return false;
        }

        $text = $value instanceof SassString ? $value->value : $serializer->serialize($value);

        // Dart Sass's six-character check counts UTF-16 code units.
        $codeUnits = 0;
        for ($index = 0, $length = strlen(
            $text,
        ); $index < $length && $codeUnits < 6; $index++) {
            $byte = ord($text[$index]);
            if (($byte & 0xC0) !== 0x80) {
                $codeUnits += $byte >= 0xF0 ? 2 : 1;
            }
        }

        return $codeUnits >= 6;
    }

    private function warnLegacyAdjustment(
        SassColor $color,
        string $function,
        string $channel,
        float $amount,
    ): void {
        $context = $this->activeBuiltinContext;
        if ($context === null || $context->logWarning === null) {
            return;
        }

        $serializer = new ValueSerializer();
        $source     = $serializer->serialize($color);

        $unit = match ($channel) {
            'alpha' => null,
            'hue'   => 'deg',
            default => '%',
        };

        $text   = $serializer->serialize(new SassNumber($amount, $unit));
        $adjust = "color.adjust($source, \$$channel: $text)";

        if ($channel === 'hue') {
            $context->warnAboutDeprecatedBuiltinFunction(
                $context->builtinDisplayName ?? $function,
                $adjust,
            );

            return;
        }

        $max     = $channel === 'alpha' ? 1.0 : 100.0;
        $current = $color->alpha ?? 0.0;

        if ($channel !== 'alpha') {
            $rgb = $color->toSpace('rgb');

            $hsl = (new ModelConverter())->rgbToHslColor(
                RgbChannelScale::toNormalized(
                    $rgb->channels[0] ?? 0.0,
                    $rgb->channels[1] ?? 0.0,
                    $rgb->channels[2] ?? 0.0,
                    $rgb->alpha ?? 0.0,
                ),
            );

            $current = $channel === 'lightness' ? $hsl->lValue() : $hsl->sValue();
        }

        $remaining = $amount < 0.0 ? $current : $max - $current;

        $scale = abs($remaining) < 0.000001
            ? 0.0
            : min(100.0, abs($amount) / $remaining * 100.0);

        $scale = $amount < 0.0 ? -$scale : $scale;

        $text = $serializer->serialize(new SassNumber($scale, '%'));

        $context->warnAboutDeprecatedBuiltinFunction(
            $context->builtinDisplayName ?? $function,
            "color.scale($source, \$$channel: $text), or " . $adjust,
            true,
        );
    }

    private function hex(SassColor $color): SassString
    {
        $rgb = $color->toSpace('rgb');

        return new SassString(sprintf(
            '#%02X%02X%02X%02X',
            (int) round(255.0 * ($rgb->alpha ?? 0.0)),
            (int) round($rgb->channels[0] ?? 0.0),
            (int) round($rgb->channels[1] ?? 0.0),
            (int) round($rgb->channels[2] ?? 0.0),
        ));
    }

    private function requireColor(
        SassValue $value,
        string $function,
        bool $allowLiteral = true,
    ): SassColor {
        if ($value instanceof SassColor) {
            return $value;
        }

        $color = $allowLiteral && $value instanceof SassString && ! $value->quoted
            ? ($this->colors ??= new ColorValueConverter())->fromLiteral($value->value)
            : null;

        return $color ?? throw new MissingFunctionArgumentsException(
            $this->builtinCallReference($function),
            'color arguments',
        );
    }

    private function schema(): ColorChannelSchema
    {
        return $this->schema ??= new ColorChannelSchema();
    }

    private function toSpace(SassColor $color, SassValue $argument): SassColor
    {
        $space = ColorChannelSchema::canonicalSpace($this->requireText($argument, 'to-space'));
        if (! isset(ColorChannelSchema::SPACE_CHANNEL_TYPES[$space])) {
            throw new UnsupportedColorSpaceException(
                $space,
                $this->builtinCallReference('to-space'),
            );
        }

        return $color->toSpace($space);
    }

    private function requireText(SassValue $value, string $function): string
    {
        if (! $value instanceof SassString) {
            throw new InvalidArgumentTypeException(
                $this->builtinErrorContext($function),
                'string',
                $value::class,
            );
        }

        return $value->value;
    }

    private function optionalText(?SassValue $value, string $function): ?string
    {
        return $value === null ? null : $this->requireText($value, $function);
    }

    private function requireNumber(SassValue $value, string $function): float
    {
        if (! $value instanceof SassNumber) {
            throw new MissingFunctionArgumentsException(
                $this->builtinErrorContext($function),
                'number arguments',
            );
        }

        return (float) $value->value;
    }

    private function optionalNumber(?SassValue $value, string $function, float $default): float
    {
        return $value === null ? $default : $this->requireNumber($value, $function);
    }
}
