<?php

declare(strict_types=1);

namespace Bugo\SCSS\Output;

use Bugo\Iris\Serializers\LiteralSerializer;
use Bugo\Iris\Spaces\RgbColor;
use Bugo\SCSS\Builtins\Color\Conversion\DartColorMath;
use Bugo\SCSS\Builtins\Color\Support\ColorChannelDecoder;
use Bugo\SCSS\Builtins\Color\Support\ColorChannelSchema;
use Bugo\SCSS\Builtins\Color\Support\ColorCssChannels;
use Bugo\SCSS\Builtins\Color\Support\RgbChannelScale;
use Bugo\SCSS\Exceptions\UnsupportedColorSpaceException;
use Bugo\SCSS\Parser\Support\CssColorLiteral;
use Bugo\SCSS\Style;
use Bugo\SCSS\Values\ColorConversion;
use Bugo\SCSS\Values\CssFunctionResult;
use Bugo\SCSS\Values\SassColor;
use Bugo\SCSS\Values\SassNumber;
use LogicException;

use function abs;
use function in_array;
use function is_finite;
use function is_nan;
use function is_string;
use function round;
use function str_contains;
use function str_ends_with;
use function str_starts_with;
use function strlen;
use function trim;

final readonly class CssColorArgumentSerializer
{
    public function __construct(
        private LiteralSerializer $literals = new LiteralSerializer(),
        private NumberSerializer $numbers = new NumberSerializer(),
        private DartColorMath $math = new DartColorMath(),
    ) {}

    public function validate(SassColor $color): void
    {
        $this->validatedLiteral($color);
    }

    public function serialize(
        SassColor $color,
        ValueSerializerInterface $literalSerializer,
    ): string {
        $literal = $this->validatedLiteral($color);

        if ($literal !== null) {
            $literal = trim($literal);

            if (
                $color->alpha === 1.0
                && str_starts_with($literal, '#')
                && in_array(
                    strlen($literal),
                    [5, 9],
                    true,
                )
            ) {
                return $this->serializeRgbLiteral(ColorConversion::numericChannels(
                    ColorChannelSchema::canonicalSpace($color->space),
                    $color->channels,
                    'rgb',
                    $this->finitePrecisionOrigin($color->originSrgbChannels),
                ));
            }

            return trim($literalSerializer->serialize($color, Style::EXPANDED));
        }

        return $this->serializeNative($color);
    }

    public function serializeNative(
        SassColor $color,
        Style $style = Style::EXPANDED,
        bool $dartCompressed = false,
    ): string {
        $space              = ColorChannelSchema::canonicalSpace($color->space);
        $originSrgbChannels = $this->finitePrecisionOrigin($color->originSrgbChannels);

        $channels = $space === 'rgb'
            ? $color->channels
            : ColorChannelDecoder::normalizeColorChannels(
                $space,
                $color->channels,
                $this->math,
            );

        if (($space === 'lab' || $space === 'oklab') && is_nan($color->channels[0] ?? 0.0)) {
            $channels[0] = $color->channels[0];
        }

        return match ($space) {
            'rgb'   => $this->serializeRgb(
                $channels,
                $color->alpha,
                $color->representation === null || $dartCompressed,
                $style,
                $dartCompressed,
            ),
            'hsl'   => $this->serializeHsl($channels, $color->alpha, $style),
            'hwb'   => $this->serializeHwb(
                $channels,
                $color->alpha,
                $originSrgbChannels,
                $style,
                $dartCompressed,
            ),
            default => $this->serializeModernSpace(
                $space,
                $channels,
                $color->alpha,
                $originSrgbChannels,
                $style,
                $dartCompressed,
            ),
        };
    }

    private function validatedLiteral(SassColor $color): ?string
    {
        $space = ColorChannelSchema::canonicalSpace($color->space);

        if (! isset(ColorChannelSchema::SPACE_CHANNEL_TYPES[$space])) {
            throw new UnsupportedColorSpaceException($color->space, 'CSS argument');
        }

        $representation = $color->representation;
        if (! is_string($representation)) {
            return null;
        }

        if (CssColorLiteral::toHex($representation) !== null) {
            return $representation;
        }

        if (! $this->isFunctionHint($representation)) {
            throw new LogicException(
                'Canonical CSS argument is not prepared: ' . SassColor::class,
            );
        }

        return null;
    }

    /**
     * @param array{0: float, 1: float, 2: float}|null $channels
     * @return array{0: float, 1: float, 2: float}|null
     */
    private function finitePrecisionOrigin(?array $channels): ?array
    {
        foreach ($channels ?? [] as $channel) {
            if (! is_finite($channel)) {
                return null;
            }
        }

        return $channels;
    }

    /** @param array{0: ?float, 1: ?float, 2: ?float} $channels */
    private function serializeRgb(
        array $channels,
        ?float $alpha,
        bool $allowLiteral,
        Style $style,
        bool $dartCompressed,
    ): string {
        [$red, $green, $blue] = $channels;

        if ($red === null || $green === null || $blue === null || $alpha === null) {
            return $this->serializeModern(
                'rgb',
                $channels,
                [null, null, null],
                $alpha,
                $style,
            );
        }

        if (
            ! is_finite($red)
            || ! is_finite($green)
            || ! is_finite($blue)
            || ColorCssChannels::isOutsideCanonicalRgbRange($red, $green, $blue)
        ) {
            [$hsl, $convertedAlpha] = ColorConversion::convertComponents(
                'rgb',
                [$red, $green, $blue],
                $alpha,
                'hsl',
            );

            return $this->serializeHsl($hsl, $convertedAlpha, $style);
        }

        if (
            $allowLiteral
            && $alpha === 1.0
            && ColorCssChannels::hasCanonicalIntegralBytes([$red, $green, $blue])
        ) {
            return $this->serializeRgbLiteral([$red, $green, $blue]);
        }

        $unit = null;

        if ($red !== round($red) || $green !== round($green) || $blue !== round($blue)) {
            $channels = ColorCssChannels::rgbPercentages([$red, $green, $blue]);
            $unit     = '%';
        }

        $rgb = $this->serializeLegacy(
            'rgb',
            $channels,
            [$unit, $unit, $unit],
            $alpha,
            $style,
        );

        if ($dartCompressed && $unit !== null && $alpha !== 1.0) {
            [$hsl, $convertedAlpha] = ColorConversion::convertComponents(
                'rgb',
                [$red, $green, $blue],
                $alpha,
                'hsl',
            );

            $alternative = $this->serializeHsl($hsl, $convertedAlpha, $style);

            return strlen($alternative) < strlen($rgb) ? $alternative : $rgb;
        }

        return $rgb;
    }

    /** @param array{0: float, 1: float, 2: float} $channels */
    private function serializeRgbLiteral(array $channels): string
    {
        return $this->literals->serialize(RgbChannelScale::toNormalized(new RgbColor(
            r: $channels[0],
            g: $channels[1],
            b: $channels[2],
        )));
    }

    /** @param array{0: ?float, 1: ?float, 2: ?float} $channels */
    private function serializeHsl(array $channels, ?float $alpha, Style $style): string
    {
        if (in_array(null, $channels, true) || $alpha === null) {
            return $this->serializeModern(
                'hsl',
                $channels,
                ['deg', '%', '%'],
                $alpha,
                $style,
            );
        }

        return $this->serializeLegacy(
            'hsl',
            $channels,
            [null, '%', '%'],
            $alpha,
            $style,
        );
    }

    /**
     * @param array{0: ?float, 1: ?float, 2: ?float} $channels
     * @param array{0: float, 1: float, 2: float}|null $originSrgbChannels
     */
    private function serializeHwb(
        array $channels,
        ?float $alpha,
        ?array $originSrgbChannels,
        Style $style,
        bool $dartCompressed,
    ): string {
        [$hue, $whiteness, $blackness] = $channels;

        if ($hue === null || $whiteness === null || $blackness === null || $alpha === null) {
            return $this->serializeModern(
                'hwb',
                $channels,
                ['deg', '%', '%'],
                $alpha,
                $style,
            );
        }

        $srgb = ColorConversion::numericChannels('hwb', $channels, 'srgb', $originSrgbChannels);

        $bytes = [$srgb[0] * 255.0, $srgb[1] * 255.0, $srgb[2] * 255.0];

        if (
            $alpha === 1.0
            && is_finite($whiteness)
            && is_finite($blackness)
            && ! ColorCssChannels::isOutsideCanonicalRgbRange($bytes[0], $bytes[1], $bytes[2])
            && ColorCssChannels::hasCanonicalIntegralBytes($bytes)
        ) {
            return $this->serializeRgbLiteral($bytes);
        }

        [$hsl, $convertedAlpha] = ColorConversion::convertComponents(
            'hwb',
            $channels,
            $alpha,
            'hsl',
            $originSrgbChannels,
        );

        $css = $this->serializeHsl($hsl, $convertedAlpha, $style);

        if (
            $dartCompressed
            && $alpha !== 1.0
            && ! ColorCssChannels::isOutsideCanonicalRgbRange($bytes[0], $bytes[1], $bytes[2])
        ) {
            $rgb = $this->serializeLegacy(
                'rgb',
                ColorCssChannels::rgbPercentages($bytes),
                ['%', '%', '%'],
                $alpha,
                $style,
            );

            return strlen($rgb) <= strlen($css) ? $rgb : $css;
        }

        return $css;
    }

    /**
     * @param array{0: ?float, 1: ?float, 2: ?float} $channels
     * @param array{0: float, 1: float, 2: float}|null $originSrgbChannels
     */
    private function serializeModernSpace(
        string $space,
        array $channels,
        ?float $alpha,
        ?array $originSrgbChannels,
        Style $style,
        bool $dartCompressed,
    ): string {
        if (ColorChannelSchema::isPerceptualSpace($space)) {
            $lightness = $channels[0];
            $units     = ['%', null, $space === 'lch' || $space === 'oklch' ? 'deg' : null];

            if (($space === 'oklab' || $space === 'oklch') && $lightness !== null) {
                $lightness *= 100.0;
            }

            if ($lightness !== null && abs(100.0 - $lightness) < 1e-10) {
                $lightness = 100.0;
            }

            if (
                $lightness !== null
                && (
                    is_nan($lightness)
                    || ColorCssChannels::isOutOfPercentageRange($lightness)
                )
            ) {
                if (in_array(null, $channels, true)) {
                    $channels[0] = $lightness;

                    return $this->serializeModern(
                        $space,
                        $channels,
                        $units,
                        $alpha,
                        $style,
                        'from black',
                    );
                }

                [$xyz, $convertedAlpha] = ColorConversion::convertComponents(
                    $space,
                    $channels,
                    $alpha,
                    'xyz',
                    $originSrgbChannels,
                );

                return CssFunctionResult::compose('color-mix', [
                    'in ' . $space,
                    $this->serializeModern(
                        'color',
                        $xyz,
                        [null, null, null],
                        $convertedAlpha,
                        $style,
                        'xyz',
                    ) . ' 100%',
                    'black',
                ]);
            }

            if ($dartCompressed) {
                return $this->serializeModern(
                    $space,
                    $channels,
                    [null, null, null],
                    $alpha,
                    $style,
                );
            }

            $channels[0] = $lightness;

            return $this->serializeModern($space, $channels, $units, $alpha, $style);
        }

        return $this->serializeModern(
            'color',
            $channels,
            [null, null, null],
            $alpha,
            $style,
            $space,
        );
    }

    /**
     * @param array{0: ?float, 1: ?float, 2: ?float} $channels
     * @param array{0: ?string, 1: ?string, 2: ?string} $units
     */
    private function serializeLegacy(
        string $name,
        array $channels,
        array $units,
        float $alpha,
        Style $style,
    ): string {
        $parts = [];

        foreach ($channels as $index => $channel) {
            $parts[] = $this->channelText($channel, $units[$index], $style);
        }

        if ($alpha !== 1.0) {
            $name   .= 'a';
            $parts[] = $this->channelText($alpha, null, $style);
        }

        return FunctionSerializer::serialize($name, $parts);
    }

    /**
     * @param array{0: ?float, 1: ?float, 2: ?float} $channels
     * @param array{0: ?string, 1: ?string, 2: ?string} $units
     */
    private function serializeModern(
        string $name,
        array $channels,
        array $units,
        ?float $alpha,
        Style $style,
        ?string $space = null,
    ): string {
        $parts = $space === null ? [] : [$space];

        foreach ($channels as $index => $channel) {
            $parts[] = $this->channelText($channel, $units[$index], $style);
        }

        return FunctionSerializer::serializeModernColor(
            $name,
            $parts,
            $alpha === 1.0 ? null : $this->channelText(
                $alpha,
                null,
                $style,
            ),
        );
    }

    private function channelText(?float $channel, ?string $unit, Style $style): string
    {
        return $channel === null
            ? 'none'
            : $this->numbers->serialize(new SassNumber(
                $channel === 0.0 ? 0.0 : $channel,
                $unit,
            ), $style);
    }

    private function isFunctionHint(string $representation): bool
    {
        return str_contains($representation, '(') && str_ends_with(trim($representation), ')');
    }
}
