<?php

declare(strict_types=1);

namespace Bugo\SCSS\Builtins\Color\Operations;

use Bugo\Iris\Spaces\RgbColor;
use Bugo\SCSS\Builtins\Color\Conversion\ColorNodeConverter;
use Bugo\SCSS\Builtins\Color\Conversion\DartColorMath;
use Bugo\SCSS\Builtins\Color\Support\ColorArgumentParser;
use Bugo\SCSS\Builtins\Color\Support\ColorChannelDecoder;
use Bugo\SCSS\Builtins\Color\Support\ColorChannelList;
use Bugo\SCSS\Builtins\Color\Support\ColorChannelSchema;
use Bugo\SCSS\Builtins\Color\Support\ColorModuleContext;
use Bugo\SCSS\Builtins\Color\Support\LegacyColorArguments;
use Bugo\SCSS\Builtins\Color\Support\ModernColorArguments;
use Bugo\SCSS\Exceptions\DeferToCssFunctionException;
use Bugo\SCSS\Exceptions\InvalidColorChannelsException;
use Bugo\SCSS\Exceptions\MissingFunctionArgumentsException;
use Bugo\SCSS\Exceptions\UnsupportedColorSpaceException;
use Bugo\SCSS\Nodes\AstNode;
use Bugo\SCSS\Nodes\FunctionNode;
use Bugo\SCSS\Nodes\ListNode;
use Bugo\SCSS\Nodes\MapNode;
use Bugo\SCSS\Nodes\NumberNode;
use Bugo\SCSS\Nodes\StringNode;
use Bugo\SCSS\Runtime\ColorFunctionValue;
use Bugo\SCSS\Values\CssValueValidator;
use Bugo\SCSS\Values\SlashList;

use function abs;
use function array_slice;
use function array_values;
use function count;
use function is_finite;
use function round;
use function sprintf;

final readonly class ColorConstructorEvaluator
{
    private const RGB_CHANNEL_NAMES = ['red', 'green', 'blue'];

    private const HSL_CHANNEL_NAMES = ['hue', 'saturation', 'lightness'];

    public function __construct(
        private ColorArgumentParser $parser,
        private ColorNodeConverter $converter,
        private ColorModuleContext $context,
        private DartColorMath $colorMath = new DartColorMath(),
    ) {}

    /**
     * @param array<int, AstNode> $positional
     * @param array<string, AstNode> $named
     */
    public function hslFunction(array $positional, array $named = []): AstNode
    {
        $positional = LegacyColorArguments::bind('hsl', $positional, $named, $this->parser->callRef('hsl'));

        return $this->hslColorFunction('hsl', $positional);
    }

    /**
     * @param array<int, AstNode> $positional
     * @param array<string, AstNode> $named
     */
    public function hslaFunction(array $positional, array $named = []): AstNode
    {
        $positional = LegacyColorArguments::bind('hsla', $positional, $named, $this->parser->callRef('hsla'));

        return $this->hslColorFunction('hsla', $positional);
    }

    /**
     * @param array<int, AstNode> $positional
     * @param array<string, AstNode> $named
     */
    public function rgbaFunction(array $positional, array $named = []): AstNode
    {
        return $this->rgbColorFunction('rgba', LegacyColorArguments::bind(
            'rgba',
            $positional,
            $named,
            $this->parser->callRef('rgba'),
        ));
    }

    /**
     * @param array<int, AstNode> $positional
     * @param array<string, AstNode> $named
     */
    public function rgbFunction(array $positional, array $named = []): AstNode
    {
        return $this->rgbColorFunction('rgb', LegacyColorArguments::bind(
            'rgb',
            $positional,
            $named,
            $this->parser->callRef('rgb'),
        ));
    }

    /**
     * @param array<int, AstNode> $positional
     * @param array<string, AstNode> $named
     */
    public function hwbFunction(array $positional, array $named = []): AstNode
    {
        $positional = LegacyColorArguments::bind(
            'hwb',
            $positional,
            $named,
            $this->parser->callRef('hwb'),
            $this->context->isGlobalBuiltinCall(),
        );

        $input = count($positional) === 1
            ? $positional[0]
            : new ListNode($positional, 'space');

        if (count($positional) === 4) {
            $input = new ListNode(
                [
                    new ListNode(array_slice($positional, 0, 3), 'space'),
                    $positional[3],
                ],
                'slash',
            );
        }

        $parsed = $this->parser->parseChannels(
            'hwb',
            'channels',
            'hwb',
            ['hue', 'whiteness', 'blackness'],
            $input,
            hasSeparateArguments: count($positional) > 1,
        );

        if ($parsed->isCommaForm()) {
            throw new DeferToCssFunctionException(
                $this->parser->callRef('hwb') . ' should be emitted as a CSS function.',
            );
        }

        $arguments = $parsed->channels;
        $whiteness = ColorChannelList::isMissingChannelNode($arguments[1])
            ? null : LegacyColorArguments::hwbChannel($arguments[1], 'whiteness', 'hwb');
        $blackness = ColorChannelList::isMissingChannelNode($arguments[2])
            ? null : LegacyColorArguments::hwbChannel($arguments[2], 'blackness', 'hwb');

        $alpha = $parsed->alphaValue;
        $hue   = ColorChannelList::isMissingChannelNode($arguments[0])
            ? null : $this->parser->asHueAngle($arguments[0], 'hwb');

        $originChannels = ColorChannelDecoder::normalizeConstructorChannels(
            'hwb',
            [$hue, $whiteness, $blackness],
        );

        [$hue, $whiteness, $blackness] = $originChannels;

        if (
            $hue === null
            || $whiteness === null
            || $blackness === null
            || $alpha === null
        ) {
            $channels = [
                $arguments[0] instanceof NumberNode && $arguments[0]->value == 0
                    ? new NumberNode(0, 'deg') : $arguments[0],
                $arguments[1], $arguments[2],
            ];

            if ($parsed->alphaNode !== null) {
                $channels[] = new StringNode('/');
                $channels[] = $parsed->alphaNode;
            }

            return new ColorFunctionValue(
                new FunctionNode('hwb', [new ListNode($channels, 'space')]),
                'hwb',
                $originChannels,
                $alpha,
            );
        }

        if (! is_finite($whiteness) || ! is_finite($blackness)) {
            return new ColorFunctionValue(
                $this->converter->buildHslFunctionNode(0.0, 0.0, 0.0, $alpha),
                'hwb',
                $originChannels,
                $alpha,
            );
        }

        [$red, $green, $blue] = $this->colorMath->hwbToSrgb($hue, $whiteness, $blackness);

        $red   *= 255.0;
        $green *= 255.0;
        $blue  *= 255.0;

        if (abs($alpha - 1.0) < 0.0000001
            && abs($red - round($red)) < 0.0000001
            && abs($green - round($green)) < 0.0000001
            && abs($blue - round($blue)) < 0.0000001
        ) {
            return new ColorFunctionValue(
                new FunctionNode('rgb', [
                    new NumberNode($red, ''),
                    new NumberNode($green, ''),
                    new NumberNode($blue, ''),
                    new NumberNode($alpha),
                ]),
                'hwb',
                $originChannels,
                $alpha,
                [$red / 255.0, $green / 255.0, $blue / 255.0],
                $this->converter->fromRgb(new RgbColor($red, $green, $blue, $alpha))->value,
            );
        }

        $collapsed = $this->converter->serializeAsUnclampedHsl(
            $red,
            $green,
            $blue,
            $alpha,
        );

        return new ColorFunctionValue(
            $collapsed,
            'hwb',
            $originChannels,
            $alpha,
            [$red / 255.0, $green / 255.0, $blue / 255.0],
        );
    }

    /**
     * @param array<int, AstNode> $positional
     * @param array<string, AstNode> $named
     */
    public function colorFunction(array $positional, array $named = []): ColorFunctionValue
    {
        return $this->modernColorFunction('color', $positional, $named);
    }

    /**
     * @param array<int, AstNode> $positional
     * @param array<string, AstNode> $named
     */
    public function labFunction(array $positional, array $named = []): ColorFunctionValue
    {
        return $this->modernColorFunction('lab', $positional, $named);
    }

    /**
     * @param array<int, AstNode> $positional
     * @param array<string, AstNode> $named
     */
    public function lchFunction(array $positional, array $named = []): ColorFunctionValue
    {
        return $this->modernColorFunction('lch', $positional, $named);
    }

    /**
     * @param array<int, AstNode> $positional
     * @param array<string, AstNode> $named
     */
    public function oklabFunction(array $positional, array $named = []): ColorFunctionValue
    {
        return $this->modernColorFunction('oklab', $positional, $named);
    }

    /**
     * @param array<int, AstNode> $positional
     * @param array<string, AstNode> $named
     */
    public function oklchFunction(array $positional, array $named = []): ColorFunctionValue
    {
        return $this->modernColorFunction('oklch', $positional, $named);
    }

    /**
     * @param array<int, AstNode> $positional
     */
    public function ieHexStr(array $positional): StringNode
    {
        $rgb = $this->converter->toRgb(
            $this->parser->requireColor($positional, 0, 'ie-hex-str'),
        );

        return new StringNode(sprintf(
            '#%02X%02X%02X%02X',
            (int) round($rgb->a * 255.0),
            (int) round($rgb->rValue()),
            (int) round($rgb->gValue()),
            (int) round($rgb->bValue()),
        ));
    }

    /**
     * @param array<int, AstNode> $positional
     * @param array<string, AstNode> $named
     */
    private function modernColorFunction(
        string $name,
        array $positional,
        array $named,
    ): ColorFunctionValue {
        [$space, $channels, $alpha] = $this->modernColorArguments($name, $positional, $named);

        $offset = $name === 'color' ? 1 : 0;
        $types  = ColorChannelSchema::SPACE_CHANNEL_TYPES[$space];
        $nodes  = $offset === 0 ? [] : [new StringNode($space)];

        foreach ($channels as $index => $channel) {
            $type = $types[$index];
            $unit = match ($type) {
                'percent',
                'fraction01' => '%',
                'hue'        => 'deg',
                default      => null,
            };

            $nodes[] = $channel === null ? new StringNode('none') : new NumberNode(
                $type === 'fraction01' ? $channel * 100.0 : $channel,
                $unit,
            );
        }

        $nodes = $alpha === null
            ? [...$nodes, new StringNode('/'), new StringNode('none')]
            : $this->converter->appendSlashAlphaTail($nodes, $alpha);

        return new ColorFunctionValue(
            new FunctionNode($name, [new ListNode($nodes, 'space')]),
            $space,
            $channels,
            $alpha,
        );
    }

    /**
     * @param array<int, AstNode> $positional
     * @param array<string, AstNode> $named
     * @return array{string, array{0: ?float, 1: ?float, 2: ?float}, ?float}
     */
    private function modernColorArguments(string $name, array $positional, array $named): array
    {
        $context   = $this->context->errorCtx($name);
        $input     = ModernColorArguments::bind($name, $positional, $named, $context);
        $parameter = $name === 'color' ? 'description' : 'channels';

        if ($input instanceof ListNode && $input->bracketed) {
            throw InvalidColorChannelsException::bracketed($parameter, $this->parser->renderForError($input));
        }

        $split = $this->parser->parseChannelList(ColorChannelList::preserveAlpha($input));

        if ($split === null) {
            throw new DeferToCssFunctionException($this->parser->callRef($name) . ' should be emitted as a CSS function.');
        }

        $components = $split['components'];

        if (SlashList::divisionLeftOperand($components) !== null) {
            CssValueValidator::validateArguments($split['alpha'] === null
                ? [$components] : [$components, $split['alpha']]);

            throw new DeferToCssFunctionException($this->parser->callRef($name) . ' should be emitted as a CSS function.');
        }

        $components = ColorChannelList::collapseDivision($components);

        if (($components instanceof MapNode && $components->isEmptyList)
            || ($components instanceof ListNode && $components->items === [])
        ) {
            throw InvalidColorChannelsException::emptyList($parameter);
        }

        if ($components instanceof ListNode && $components->bracketed) {
            throw InvalidColorChannelsException::bracketed($parameter, $this->parser->renderForError($components));
        }

        if ($components instanceof ListNode && $components->separator !== 'space') {
            throw InvalidColorChannelsException::wrongSeparator($parameter, $this->parser->renderForError($components));
        }

        $items = $components instanceof ListNode
            ? array_values($components->items)
            : [$components];

        if ($this->parser->isRelativeColorSyntax($items)) {
            throw new DeferToCssFunctionException($this->parser->callRef($name) . ' should be emitted as a CSS function.');
        }

        return ModernColorArguments::decode($name, $items, $split['alpha'], $context);
    }

    /**
     * @param list<AstNode> $positional
     */
    private function rgbColorFunction(string $function, array $positional): AstNode
    {
        if (count($positional) === 1) {
            return $this->colorFromChannels($function, $positional[0]);
        }

        if (count($positional) === 2) {
            return $this->rgbWithAlpha($function, $positional[0], $positional[1]);
        }

        $this->deferUnresolvedChannels($positional, $function);

        $arguments = $positional;

        return $this->converter->buildRgbFunctionNode(
            LegacyColorArguments::rgbChannel($arguments[0], 'red', $function),
            LegacyColorArguments::rgbChannel($arguments[1], 'green', $function),
            LegacyColorArguments::rgbChannel($arguments[2], 'blue', $function),
            LegacyColorArguments::alpha($arguments[3] ?? null, $function),
        );
    }

    /**
     * @param list<AstNode> $positional
     */
    private function hslColorFunction(string $function, array $positional): AstNode
    {
        if (count($positional) === 1) {
            return $this->colorFromChannels($function, $positional[0]);
        }

        $this->deferUnresolvedChannels($positional, $function);

        return $this->buildHslColorFromNodes(
            [$positional[0], $positional[1], $positional[2]],
            LegacyColorArguments::alpha($positional[3] ?? null, $function),
            $function,
        );
    }

    /**
     * @param list<AstNode> $arguments
     */
    private function deferUnresolvedChannels(array $arguments, string $function): void
    {
        foreach ($arguments as $argument) {
            if (ColorChannelList::isSpecialChannelNode($argument)) {
                CssValueValidator::validateArguments($arguments);

                throw new DeferToCssFunctionException($this->parser->callRef($function) . ' should be emitted as a CSS function.');
            }
        }
    }

    private function rgbWithAlpha(string $function, AstNode $input, AstNode $alpha): AstNode
    {
        try {
            $color = ColorArgumentParser::requireColorValue([$input], $this->context->errorCtx($function));
        } catch (MissingFunctionArgumentsException $missingFunctionArgumentsException) {
            if (! ColorChannelList::canExpandChannels($input) && ! ColorChannelList::canExpandChannels($alpha)) {
                throw $missingFunctionArgumentsException;
            }

            CssValueValidator::validateArguments([$input, $alpha]);

            return new FunctionNode($function, [$input, $alpha]);
        }

        if (! $this->converter->isLegacyColor($color)) {
            throw new UnsupportedColorSpaceException($this->converter->detectNativeColorSpace($color), $this->parser->callRef($function));
        }

        $rgb = $this->converter->toRgb($color);

        if (ColorChannelList::isSpecialChannelNode($alpha)) {
            CssValueValidator::validateArguments([$alpha]);

            return new FunctionNode($function, [
                new NumberNode($rgb->rValue()), new NumberNode($rgb->gValue()), new NumberNode($rgb->bValue()), $alpha,
            ]);
        }

        return $this->colorWithAlpha($rgb, LegacyColorArguments::alpha($alpha, $function));
    }

    private function colorWithAlpha(RgbColor $rgb, float $alpha): AstNode
    {
        return $this->converter->serializeRgbResult(new RgbColor(
            r: $rgb->r,
            g: $rgb->g,
            b: $rgb->b,
            a: $alpha,
        ));
    }

    private function colorFromChannels(string $function, AstNode $input): AstNode
    {
        $isHsl = $function === 'hsl' || $function === 'hsla';
        $space = $isHsl ? 'hsl' : 'rgb';

        $parsed = $this->parser->parseChannels(
            $function,
            'channels',
            $space,
            $isHsl ? self::HSL_CHANNEL_NAMES : self::RGB_CHANNEL_NAMES,
            $input,
        );

        if ($parsed->isCommaForm()) {
            return new FunctionNode($function, $parsed->commaArguments);
        }

        $channels   = $parsed->channels;
        $alphaValue = $parsed->alphaValue;

        if ($alphaValue === null || $this->hasMissingChannel($channels)) {
            $native = ColorChannelDecoder::normalizeConstructorChannels(
                $space,
                $isHsl ? $this->hslChannelFloats($channels) : $this->rgbChannelFloats($channels),
            );
            $syntax = $isHsl
                ? $this->converter->buildModernHslFunctionNode($native, $alphaValue)
                : $this->converter->buildModernRgbFunctionNode($native, $alphaValue);

            return new ColorFunctionValue($syntax, $space, $native, $alphaValue);
        }

        if ($isHsl) {
            return $this->buildHslColorFromNodes($channels, $alphaValue, $function);
        }

        return $this->converter->buildRgbFunctionNode(
            LegacyColorArguments::rgbChannel($channels[0], 'red', $function),
            LegacyColorArguments::rgbChannel($channels[1], 'green', $function),
            LegacyColorArguments::rgbChannel($channels[2], 'blue', $function),
            $alphaValue,
        );
    }

    /**
     * @param list<AstNode> $channels
     */
    private function hasMissingChannel(array $channels): bool
    {
        foreach ($channels as $channel) {
            if (ColorChannelList::isMissingChannelNode($channel)) {
                return true;
            }
        }

        return false;
    }

    /**
     * @param list<AstNode> $channels
     * @return array{0: ?float, 1: ?float, 2: ?float}
     */
    private function rgbChannelFloats(array $channels): array
    {
        return [
            $channels[0] instanceof NumberNode ? LegacyColorArguments::rgbChannel($channels[0], 'red', 'rgb') : null,
            $channels[1] instanceof NumberNode ? LegacyColorArguments::rgbChannel($channels[1], 'green', 'rgb') : null,
            $channels[2] instanceof NumberNode ? LegacyColorArguments::rgbChannel($channels[2], 'blue', 'rgb') : null,
        ];
    }

    /**
     * @param list<AstNode> $channels
     * @return array{0: ?float, 1: ?float, 2: ?float}
     */
    private function hslChannelFloats(array $channels): array
    {
        return [
            $channels[0] instanceof NumberNode
                ? $this->parser->asHueAngle($channels[0], 'hsl')
                : null,
            $channels[1] instanceof NumberNode ? $this->parser->asLenientPercentage($channels[1], 'hsl') : null,
            $channels[2] instanceof NumberNode ? $this->parser->asLenientPercentage($channels[2], 'hsl') : null,
        ];
    }

    /**
     * @param list<AstNode> $channels
     */
    private function buildHslColorFromNodes(
        array $channels,
        float $alpha,
        string $context,
    ): AstNode {
        return $this->converter->buildHslFunctionNode(
            ColorChannelDecoder::normalizeHue($this->parser->asHueAngle($channels[0], $context)),
            ColorChannelDecoder::normalizeHslSaturation($this->parser->asLenientPercentage($channels[1], $context)),
            $this->parser->asLenientPercentage($channels[2], $context),
            $alpha,
            true,
        );
    }
}
