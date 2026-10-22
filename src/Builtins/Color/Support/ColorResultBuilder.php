<?php

declare(strict_types=1);

namespace Bugo\SCSS\Builtins\Color\Support;

use Bugo\Iris\Converters\SpaceConverter;
use Bugo\Iris\Spaces\RgbColor;
use Bugo\SCSS\Builtins\Color\Conversion\ColorNodeConverter;
use Bugo\SCSS\Builtins\Color\Conversion\DartColorMath;
use Bugo\SCSS\Nodes\FunctionNode;
use Bugo\SCSS\Nodes\ListNode;
use Bugo\SCSS\Nodes\NumberNode;
use Bugo\SCSS\Nodes\StringNode;
use Bugo\SCSS\Runtime\ColorFunctionValue;

use function abs;
use function min;
use function round;

/**
 * @phpstan-import-type ChannelVector from DartColorMath
 * @psalm-import-type ChannelVector from DartColorMath
 */
final readonly class ColorResultBuilder
{
    public function __construct(
        private SpaceConverter $spaceConverter,
        private ColorNodeConverter $converter,
        private DartColorMath $dartMath = new DartColorMath(),
    ) {}

    /**
     * @param ChannelVector $channels
     * @param array{0: float, 1: float, 2: float}|null $originSrgbChannels
     */
    public function build(
        string $nativeSpace,
        array $channels,
        ?float $alpha,
        ?array $originSrgbChannels = null,
        bool $preserveNonFinite = false,
        bool $normalizeChannels = true,
    ): ColorFunctionValue {
        $native = $normalizeChannels ? ColorChannelDecoder::normalizeModifiedChannels(
            $nativeSpace,
            [$channels[0], $channels[1], $channels[2]],
            $preserveNonFinite,
        ) : [$channels[0], $channels[1], $channels[2]];

        $syntax = $this->buildSyntax($nativeSpace, $native, $alpha);

        return new ColorFunctionValue(
            $syntax,
            $nativeSpace,
            $native,
            $alpha,
            originSrgbChannels: $originSrgbChannels,
            literalRepresentation: $syntax instanceof ColorFunctionValue ? $syntax->literalRepresentation : null,
        );
    }

    /**
     * @param ChannelVector $channels rgb bytes
     * @param float|null $alpha
     * @param bool $hslDerived
     */
    public function buildLegacyRgb(
        array $channels,
        ?float $alpha,
        bool $hslDerived = false,
        bool $legacyMix = false,
    ): ColorFunctionValue {
        [$c0, $c1, $c2] = $channels;

        $resolvedAlpha = $alpha ?? 1.0;

        if ($c0 === null || $c1 === null || $c2 === null || $alpha === null) {
            return new ColorFunctionValue(
                $this->converter->buildModernRgbFunctionNode([$c0, $c1, $c2], $alpha),
                'rgb',
                [$c0, $c1, $c2],
                $alpha,
            );
        }

        if ($this->isOutOfByteRange($c0, $c1, $c2)) {
            $collapsed = $this->converter->serializeAsUnclampedHsl(
                $c0,
                $c1,
                $c2,
                $resolvedAlpha,
            );

            return new ColorFunctionValue($collapsed, 'rgb', [$c0, $c1, $c2], $alpha);
        }

        $opaque = abs($resolvedAlpha - 1.0) < 0.000001;

        if ($legacyMix || ($opaque && $this->hasFuzzyIntegralBytes($channels))) {
            $syntax = $this->converter->serializeRgbResult(
                new RgbColor(r: $c0, g: $c1, b: $c2, a: $legacyMix ? $resolvedAlpha : 1.0),
            );

            return new ColorFunctionValue(
                $syntax,
                'rgb',
                [$c0, $c1, $c2],
                $alpha,
                literalRepresentation: $syntax->literalRepresentation,
            );
        }

        $canPrintBytes = $hslDerived
            ? $this->hasBoundaryBytes($channels)
            : ($c0 === round($c0) && $c1 === round($c1) && $c2 === round($c2));

        if ($canPrintBytes) {
            $nodes = [new NumberNode(round($c0)), new NumberNode(round($c1)), new NumberNode(round($c2))];
            $name  = $opaque ? 'rgb' : 'rgba';

            return new ColorFunctionValue(
                new FunctionNode($name, $opaque ? $nodes : [...$nodes, $this->converter->buildAlphaNode($resolvedAlpha)]),
                'rgb',
                [$c0, $c1, $c2],
                $alpha,
            );
        }

        $percentNodes = [
            new NumberNode($c0 * 100.0 / 255.0, '%'),
            new NumberNode($c1 * 100.0 / 255.0, '%'),
            new NumberNode($c2 * 100.0 / 255.0, '%'),
        ];

        if (! $opaque) {
            return new ColorFunctionValue(
                new FunctionNode(
                    'rgba',
                    [...$percentNodes, $this->converter->buildAlphaNode($resolvedAlpha)],
                ),
                'rgb',
                [$c0, $c1, $c2],
                $alpha,
            );
        }

        return new ColorFunctionValue(
            new FunctionNode('rgb', $percentNodes),
            'rgb',
            [$c0, $c1, $c2],
            $alpha,
        );
    }

    /**
     * @param string $space
     * @param ChannelVector $channels
     * @param float $alpha
     * @return FunctionNode
     */
    public function buildOutOfRangeSyntax(
        string $space,
        array $channels,
        float $alpha,
    ): FunctionNode {
        $xyz = $this->dartMath->convertNumeric(($space === 'xyz' ? 'xyz-d65' : $space), 'xyz-d65', [
            $channels[0] ?? 0.0,
            $channels[1] ?? 0.0,
            $channels[2] ?? 0.0,
        ]);

        $xyzNode = $this->converter->buildGenericColorFunctionNode('xyz', $xyz, $alpha);

        return new FunctionNode('color-mix', [
            new ListNode([new StringNode('in'), new StringNode($space)], 'space'),
            new ListNode([$xyzNode, new NumberNode(100, '%')], 'space'),
            new StringNode('black'),
        ]);
    }

    /** @param ChannelVector $channels */
    private function buildSyntax(
        string $nativeSpace,
        array $channels,
        ?float $alpha,
    ): FunctionNode {
        foreach ($channels as $i => $channel) {
            if ($channel !== null && abs($channel) < 0.000000000001) {
                $channels[$i] = 0.0;
            }
        }

        [$c0, $c1, $c2] = $channels;

        switch ($nativeSpace) {
            case 'rgb':
                return $this->buildLegacyRgb($channels, $alpha);

            case 'hsl':
                if ($c0 === null || $c1 === null || $c2 === null || $alpha === null) {
                    return $this->converter->buildModernHslFunctionNode([$c0, $c1, $c2], $alpha);
                }

                return $this->converter->buildHslFunctionNode($c0, $c1, $c2, $alpha);

            case 'hwb':
                if ($c0 === null || $c1 === null || $c2 === null || $alpha === null) {
                    return $this->converter->buildFunctionalColorNode('hwb', [
                        $c0 === null
                            ? new StringNode('none')
                            : (
                                $c0 == 0.0
                                    ? new StringNode('0deg')
                                    : new NumberNode($this->spaceConverter->normalizeHue($c0), 'deg')
                            ),
                        $c1 === null ? new StringNode('none') : new NumberNode($c1, '%'),
                        $c2 === null ? new StringNode('none') : new NumberNode($c2, '%'),
                    ], min($alpha ?? 1.0, 1.0));
                }

                if ($this->isOutOfPercentageRange($c1, $c2) || $c1 + $c2 > 100.0) {
                    $hwbSrgb = $this->dartMath->hwbToSrgb($c0, $c1, $c2);

                    [$h, $saturation, $lightness] = $this->dartMath->srgbToHsl(
                        $hwbSrgb[0],
                        $hwbSrgb[1],
                        $hwbSrgb[2],
                    );

                    return $this->converter->buildHslFunctionNode($h, $saturation, $lightness, $alpha);
                }

                $srgb  = $this->dartMath->hwbToSrgb($c0, $c1, $c2);
                $bytes = [$srgb[0] * 255.0, $srgb[1] * 255.0, $srgb[2] * 255.0];

                if (
                    $alpha === 1.0
                    && ! $this->isOutOfByteRange(...$bytes)
                    && $this->hasFuzzyIntegralBytes($bytes)
                ) {
                    return $this->converter->serializeRgbResult(new RgbColor(
                        r: (int) round($bytes[0]),
                        g: (int) round($bytes[1]),
                        b: (int) round($bytes[2]),
                        a: 1,
                    ));
                }

                [$h, $saturation, $lightness] = $this->dartMath->srgbToHsl(
                    $srgb[0],
                    $srgb[1],
                    $srgb[2],
                );

                return $this->converter->buildHslFunctionNode(
                    $h,
                    $saturation,
                    $lightness,
                    $alpha,
                );

            case 'lab':
            case 'oklab':
                if ($this->isOutOfLightnessRange($nativeSpace, $c0)) {
                    return $this->buildOutOfRangeSyntax(
                        $nativeSpace,
                        $channels,
                        $alpha ?? 1.0,
                    );
                }

                return $nativeSpace === 'lab'
                    ? $this->converter->buildLabColorNodeWithNone([
                        'l'     => $c0,
                        'a'     => $c1,
                        'b'     => $c2,
                        'alpha' => $alpha ?? 1.0,
                    ])
                    : $this->converter->buildOklabColorNodeWithNone([
                        'l'     => $c0 === null ? null : $c0 * 100.0,
                        'a'     => $c1,
                        'b'     => $c2,
                        'alpha' => $alpha ?? 1.0,
                    ]);

            case 'lch':
            case 'oklch':
                if ($this->isOutOfLightnessRange($nativeSpace, $c0)) {
                    return $this->buildOutOfRangeSyntax($nativeSpace, $channels, $alpha ?? 1.0);
                }

                $hue = $c2 === null ? null : $this->spaceConverter->normalizeHue($c2);

                return $nativeSpace === 'lch'
                    ? $this->converter->buildLchColorNodeWithNone($c0, $c1, $hue, $alpha ?? 1.0)
                    : $this->converter->buildOklchColorNodeWithNone([
                        'l' => $c0 === null ? null : $c0 * 100.0,
                        'c' => $c1,
                        'h' => $hue,
                        'a' => $alpha ?? 1.0,
                    ]);

            default:
                return $this->buildGenericModernNode($nativeSpace, $channels, $alpha);
        }
    }

    private function isOutOfByteRange(float ...$channels): bool
    {
        foreach ($channels as $channel) {
            if ($channel < 0.0 || $channel > 255.0) {
                return true;
            }
        }

        return false;
    }

    private function isOutOfPercentageRange(float ...$channels): bool
    {
        foreach ($channels as $channel) {
            if ($channel < 0.0 || $channel > 100.0) {
                return true;
            }
        }

        return false;
    }

    private function isOutOfLightnessRange(string $space, ?float $lightness): bool
    {
        if ($lightness === null) {
            return false;
        }

        $limit = $space === 'oklab' || $space === 'oklch' ? 1.0 : 100.0;

        return $lightness < -$limit * 0.000000001
            || $lightness > $limit + $limit * 0.000000001;
    }

    /**
     * @param ChannelVector $channels
     * @return bool
     */
    private function hasFuzzyIntegralBytes(array $channels): bool
    {
        foreach ($channels as $channel) {
            if ($channel === null || ! $this->dartMath->fuzzyIsInt($channel)) {
                return false;
            }
        }

        return true;
    }

    /**
     * @param ChannelVector $channels
     * @return bool
     */
    private function hasBoundaryBytes(array $channels): bool
    {
        foreach ($channels as $channel) {
            if (! ($channel === 0.0 || $channel === 255.0)) {
                return false;
            }
        }

        return true;
    }

    /**
     * @param string $space
     * @param ChannelVector $channels
     * @param float|null $alpha
     * @return FunctionNode
     */
    private function buildGenericModernNode(
        string $space,
        array $channels,
        ?float $alpha,
    ): FunctionNode {
        $trim  = fn(float $value): float => (float) $this->spaceConverter->trimFloat($value, 10);
        $items = [new StringNode($space)];

        foreach ($channels as $channel) {
            $items[] = $channel === null ? new StringNode('none') : new NumberNode($trim($channel));
        }

        if ($alpha === null) {
            $items[] = new StringNode('/');
            $items[] = new StringNode('none');
        } elseif ($alpha < 1.0) {
            $items[] = new StringNode('/');
            $items[] = $this->converter->buildAlphaNode($alpha);
        }

        return new FunctionNode('color', [new ListNode($items, 'space')]);
    }
}
