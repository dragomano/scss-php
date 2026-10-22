<?php

declare(strict_types=1);

namespace Bugo\SCSS\Builtins\Color\Conversion;

use Bugo\Iris\Converters\SpaceConverter;
use Bugo\Iris\Serializers\LiteralSerializer;
use Bugo\Iris\Spaces\HslColor;
use Bugo\Iris\Spaces\LabColor;
use Bugo\Iris\Spaces\LchColor;
use Bugo\Iris\Spaces\OklabColor;
use Bugo\Iris\Spaces\OklchColor;
use Bugo\Iris\Spaces\RgbColor;
use Bugo\Iris\Spaces\XyzColor;
use Bugo\SCSS\Builtins\Color\Support\ColorArgumentParser;
use Bugo\SCSS\Builtins\Color\Support\ColorChannelDecoder;
use Bugo\SCSS\Builtins\Color\Support\ColorChannelList;
use Bugo\SCSS\Builtins\Color\Support\ColorChannelSchema;
use Bugo\SCSS\Builtins\Color\Support\ColorFunctionArgumentList;
use Bugo\SCSS\Builtins\Color\Support\ColorModuleContext;
use Bugo\SCSS\Builtins\Color\Support\ColorResultBuilder;
use Bugo\SCSS\Builtins\Color\Support\LchChannelData;
use Bugo\SCSS\Exceptions\UnsupportedColorSpaceException;
use Bugo\SCSS\Nodes\AstNode;
use Bugo\SCSS\Nodes\ColorNode;
use Bugo\SCSS\Nodes\FunctionNode;
use Bugo\SCSS\Nodes\ListNode;
use Bugo\SCSS\Nodes\NumberNode;
use Bugo\SCSS\Nodes\StringNode;
use Bugo\SCSS\Runtime\ColorFunctionValue;
use Bugo\SCSS\Values\AstValueInspector;
use Bugo\SCSS\Values\ColorConversion;
use Bugo\SCSS\Values\ColorGamut;
use Bugo\SCSS\Values\ColorGamutMapper;

use function abs;
use function cos;
use function count;
use function deg2rad;
use function in_array;
use function max;
use function min;
use function round;
use function sin;
use function strtolower;

use const M_PI;

/**
 * @phpstan-import-type ChannelVector from DartColorMath
 * @phpstan-import-type ColorComponents from ColorConversion
 *
 * @psalm-import-type ChannelVector from DartColorMath
 * @psalm-import-type ColorComponents from ColorConversion
 */
final readonly class ColorSpaceConverter
{
    private const LIGHTNESS_BOUNDARY_EPSILON = 1e-10;

    public function __construct(
        private ColorArgumentParser $argumentParser,
        private ColorFunctionArgumentList $arguments,
        private ColorChannelSchema $channelSchema,
        private ColorModuleContext $context,
        private SpaceConverter $spaceConverter,
        private LiteralSerializer $literalSerializer,
        private ColorNodeConverter $converter,
        private AstColorReader $reader,
        private ColorResultBuilder $resultBuilder,
        private ColorGamutMapper $gamutMapper,
        private DartColorMath $dartMath = new DartColorMath(),
    ) {}

    /**
     * @param array<int, AstNode> $positional
     */
    public function toSpace(array $positional): AstNode
    {
        $color = $this->argumentParser->requireColor($positional, 0, 'to-space');

        $requestedSpace = strtolower(
            $this->argumentParser->asString($positional[1] ?? null, 'to-space'),
        );

        $space        = ColorChannelSchema::canonicalSpace($requestedSpace);
        $nativeSpace  = $this->converter->detectNativeColorSpace($color);
        $legacyTarget = in_array($space, ['rgb', 'hsl', 'hwb'], true);

        if ($legacyTarget && (
            ($color instanceof ColorFunctionValue && $color->originColorSpace === $space)
            || ($color instanceof ColorNode && $nativeSpace === $space)
        )) {
            return $color;
        }

        $components = null;

        if (in_array($requestedSpace, ColorChannelSchema::GENERIC_COLOR_SPACES, true)) {
            if ($color instanceof ColorFunctionValue && $color->originColorSpace === $space) {
                return $color;
            }

            [$syntax, $components] = $this->convertGenericSpace($color, $requestedSpace, $nativeSpace);
        } elseif ($color instanceof ColorFunctionValue
            && in_array($space, ['lab', 'lch', 'oklab', 'oklch'], true)
            && (in_array($nativeSpace, ColorChannelSchema::GENERIC_COLOR_SPACES, true)
                || in_array($nativeSpace, ['rgb', 'hsl', 'hwb', 'lab', 'lch', 'oklab', 'oklch'], true))
        ) {
            if ($nativeSpace === $space && ! $this->isLightnessOutOfRange($color, $space)) {
                $syntax = $color;
            } else {
                [$syntax, $components] = $this->convertComputedToPerceptual($color, $space);
            }
        } elseif ($color instanceof ColorFunctionValue && $space === 'rgb') {
            [$syntax, $components] = $this->convertComputedToRgb($color);
        } elseif ($color instanceof ColorFunctionValue && in_array($space, ['hsl', 'hwb'], true)) {
            [$syntax, $components] = $this->convertComputedToHslOrHwb($color, $space);
        } elseif ($color instanceof FunctionNode && $legacyTarget
            && strtolower($color->name) === 'color'
            && in_array($nativeSpace, ColorChannelSchema::GENERIC_COLOR_SPACES, true)
            && ($space !== 'hwb' || ! $this->hasAllChannelsMissing($color))
        ) {
            [$syntax, $components] = $this->convertFunctionToLegacy($color, $space, $nativeSpace);
        } elseif ($color instanceof FunctionNode && $legacyTarget
            && in_array(strtolower($color->name), ['rgb', 'rgba', 'hsl', 'hsla', 'hwb', 'lab', 'lch', 'oklab', 'oklch'], true)
        ) {
            [$syntax, $components] = $this->convertFunctionToLegacy($color, $space, $nativeSpace);
        } elseif ($legacyTarget) {
            [$syntax, $components] = $this->convertToLegacy($color, $space);
        } elseif ($color instanceof FunctionNode && $nativeSpace === $space
            && in_array($space, ['lab', 'lch', 'oklab', 'oklch'], true)
        ) {
            [$syntax, $components] = $this->convertFunctionWithinPerceptualSpace($color, $space);
        } elseif ($color instanceof FunctionNode
            && ((strtolower($color->name) === 'color'
                    && in_array($nativeSpace, ColorChannelSchema::GENERIC_COLOR_SPACES, true))
                || in_array(strtolower($color->name), ['rgb', 'rgba', 'hsl', 'hsla', 'hwb'], true)
                || (in_array(strtolower($color->name), ['lab', 'lch', 'oklab', 'oklch'], true)
                    && $nativeSpace !== $space))
            && in_array($space, ['lab', 'lch', 'oklab', 'oklch'], true)
        ) {
            [$syntax, $components] = $this->convertFunctionToPerceptual($color, $space);
        } elseif ($color instanceof FunctionNode) {
            $syntax = $nativeSpace === $requestedSpace
                ? $color
                : $this->buildModernSpaceSyntax($color, $requestedSpace);
        } else {
            [$syntax, $components] = $this->convertLiteralToPerceptual($color, $space);
        }

        if (
            $syntax === $color
            && $color instanceof ColorFunctionValue
            && $color->originColorSpace === $space
        ) {
            return $color;
        }

        if ($components === null) {
            $native = $this->reader->readForConversion($color);

            $components = ColorConversion::convertComponents(
                $native->space,
                $native->channels,
                $native->alpha,
                $space,
                $native->originSrgbChannels,
            );
        }

        [$channels, $alpha] = $components;

        return new ColorFunctionValue(
            $syntax,
            $space,
            $channels,
            $alpha,
            originSrgbChannels: $color instanceof ColorFunctionValue && $nativeSpace === $space
                ? $color->originSrgbChannels
                : null,
            literalRepresentation: $syntax instanceof ColorFunctionValue ? $syntax->literalRepresentation : null,
        );
    }

    /**
     * @param array<int, AstNode> $positional
     * @param array<string, AstNode> $named
     */
    public function toGamut(array $positional, array $named): AstNode
    {
        $rawNode = $positional[0] ?? null;
        $color   = $this->argumentParser->requireColor($positional, 0, 'to-gamut');
        $method  = strtolower($this->argumentParser->asString(
            $named['method'] ?? ($positional[2] ?? new StringNode('local-minde')),
            'to-gamut',
        ));

        $spaceNode     = $named['space'] ?? ($positional[1] ?? null);
        $originalSpace = ColorChannelSchema::canonicalSpace(
            $this->converter->detectNativeColorSpace($color),
        );

        $explicitSpace = $spaceNode !== null
            ? ColorChannelSchema::canonicalSpace(strtolower($this->argumentParser->asString($spaceNode, 'to-gamut')))
            : null;

        $native      = $this->reader->readForConversion($color);
        $srcSpace    = $native->space;
        $srcChannels = $native->channels;

        $alpha = $color instanceof ColorFunctionValue
            ? $native->alpha
            : ColorConversion::convertComponents(
                $native->space,
                $native->channels,
                $native->alpha,
                $originalSpace,
                $native->originSrgbChannels,
            )[1];

        $destSpace   = $explicitSpace ?? $originalSpace;
        $sourceAlpha = $alpha;

        [$channels, $alpha, $channelsChanged] = $this->gamutMapper->map(
            $srcSpace,
            $srcChannels,
            $alpha,
            $destSpace,
            $method,
            $color instanceof ColorFunctionValue ? $color->originSrgbChannels : null,
        );

        if (in_array($destSpace, ColorGamut::UNBOUNDED_SPACES, true)) {
            if ($rawNode instanceof FunctionNode && $this->isOutOfGamutColorMixNode($rawNode)) {
                return $rawNode;
            }

            if (
                $color instanceof FunctionNode
                && $this->isLightnessOutOfRange($color, $originalSpace)
            ) {
                return new ColorFunctionValue(
                    $this->buildColorMixNode(
                        $destSpace,
                        $this->extractXyzD65ForColorMix($color, $destSpace),
                        $alpha ?? 0.0,
                    ),
                    $originalSpace,
                    $srcChannels,
                    $alpha,
                    originSrgbChannels: $color instanceof ColorFunctionValue ? $color->originSrgbChannels : null,
                );
            }

            return $color;
        }

        if (! $channelsChanged && $alpha === $sourceAlpha) {
            return $color;
        }

        return $this->resultBuilder->build(
            $originalSpace,
            $channels,
            $alpha,
            ! $channelsChanged && $color instanceof ColorFunctionValue ? $color->originSrgbChannels : null,
        );
    }

    private function extractLchMissingData(FunctionNode $color): LchChannelData
    {
        $expandedArgs = $this->argumentParser->expandSingleSpaceListArgument($color->arguments);

        [$channels, $alpha] = $this->arguments->splitChannelsAndAlpha($expandedArgs);

        $lightnessMissing = ColorChannelList::isMissingChannelNode($channels[0] ?? new StringNode('none'));
        $chromaMissing    = ColorChannelList::isMissingChannelNode($channels[1] ?? new StringNode('none'));
        $hueMissing       = ColorChannelList::isMissingChannelNode($channels[2] ?? new StringNode('none'));

        return new LchChannelData(
            $lightnessMissing ? 0.0 : $this->argumentParser->asPercentage($channels[0] ?? null, 'to-space'),
            $chromaMissing ? 0.0 : $this->argumentParser->asAbsoluteChannel($channels[1] ?? null, 'to-space', 150.0),
            $hueMissing ? 0.0 : $this->argumentParser->normalizeHue($this->argumentParser->asHueAngle($channels[2] ?? null, 'to-space')),
            $this->converter->parseAlphaPublic($alpha, 'to-space'),
            $lightnessMissing,
            $chromaMissing,
            $hueMissing,
        );
    }

    private function toHslWithMissingChannels(FunctionNode $color): ?HslColor
    {
        if (strtolower($color->name) !== 'hsl' && strtolower($color->name) !== 'hsla') {
            return null;
        }

        /** @var array<int, AstNode> $expandedArgs */
        $expandedArgs = $this->argumentParser->expandSingleSpaceListArgument($color->arguments);

        [$channels, $alpha] = $this->arguments->splitChannelsAndAlpha($expandedArgs);

        if (count($channels) !== 3) {
            return null;
        }

        $hNone = ColorChannelList::isMissingChannelNode($channels[0]);
        $sNone = ColorChannelList::isMissingChannelNode($channels[1]);
        $lNone = ColorChannelList::isMissingChannelNode($channels[2]);

        $hue = $hNone ? null : $this->argumentParser->normalizeHue(
            $this->argumentParser->asNumber($channels[0], 'mix'),
        );

        $sat = $sNone ? null : ColorChannelDecoder::clamp(
            $this->argumentParser->asPercentage($channels[1], 'mix'),
            100.0,
        );

        $lig = $lNone ? null : ColorChannelDecoder::clamp(
            $this->argumentParser->asPercentage($channels[2], 'mix'),
            100.0,
        );

        $alp = 1.0;

        if ($alpha !== null) {
            $alp = ColorChannelList::isMissingChannelNode($alpha)
                ? 0.0
                : ColorChannelDecoder::clamp(
                    $this->argumentParser->asNumber($alpha, 'mix'),
                    1.0,
                );
        }

        return new HslColor($hue, $sat, $lig, $alp);
    }

    private function isSemanticChannelMissing(FunctionNode $color): bool
    {
        $expandedArgs = $this->argumentParser->expandSingleSpaceListArgument($color->arguments);
        $channelIndex = $this->channelSchema->lightnessIndexForFunction(strtolower($color->name));

        return $channelIndex !== null && isset($expandedArgs[$channelIndex])
            && ColorChannelList::isMissingChannelNode($expandedArgs[$channelIndex]);
    }

    private function missingStringNode(): StringNode
    {
        return new StringNode('none');
    }

    /** @return array{FunctionNode, ColorComponents} */
    private function convertComputedToRgb(ColorFunctionValue $color): array
    {
        $native = $this->reader->readForConversion($color);
        $name   = strtolower($color->name);
        $alpha  = $native->alpha ?? 0.0;

        if (
            $native->space !== 'rgb'
            && $name === 'hwb'
            && $native->channels === [null, null, null]
        ) {
            $syntax = $this->converter->serializeRgbResult(new RgbColor(0.0, 0.0, 0.0));
        } else {
            [$r, $g, $b] = $this->unclampedComputedSrgbChannels(
                $native->space,
                $native->channels,
                $native->originSrgbChannels,
            );

            $preserveSyntax = ($native->space === 'rgb'
                && $r >= 0.0 && $r <= 255.0
                && $g >= 0.0 && $g <= 255.0
                && $b >= 0.0 && $b <= 255.0)
                || (in_array($name, ['hsl', 'hsla'], true)
                    && $this->isOutOfGamutLegacyChannels($r, $g, $b));

            if ($preserveSyntax) {
                $syntax = $color;
            } elseif (! $this->isByteRgbInGamut($r, $g, $b)) {
                $syntax = $this->converter->serializeAsUnclampedHsl($r, $g, $b, $alpha, true);
            } else {
                if (! $this->hasMissingChannelNode($color)) {
                    $projection = ColorConversion::convertChannels(
                        $native->space,
                        [$native->channels[0] ?? 0.0, $native->channels[1] ?? 0.0, $native->channels[2] ?? 0.0],
                        'srgb',
                        $native->originSrgbChannels,
                    );

                    $r = ($projection[0] ?? 0.0) * 255.0;
                    $g = ($projection[1] ?? 0.0) * 255.0;
                    $b = ($projection[2] ?? 0.0) * 255.0;
                }

                $syntax = $this->converter->serializeByteRgb(new RgbColor($r, $g, $b, $alpha));
            }
        }

        return [$syntax, ColorConversion::convertComponents(
            $native->space,
            $native->channels,
            $native->alpha,
            'rgb',
            $native->originSrgbChannels,
        )];
    }

    /** @return array{FunctionNode, ColorComponents} */
    private function convertComputedToHslOrHwb(ColorFunctionValue $color, string $space): array
    {
        $native     = $this->reader->readForConversion($color);
        $components = null;

        if ($space === 'hsl' && $native->space === 'hsl') {
            $syntax = $color;
        } else {
            [$syntax] = $this->prepareHslOrHwbOverride($color, $space, $native);

            if ($syntax === null) {
                if ($space === 'hwb') {
                    $components = ColorConversion::convertComponents(
                        $native->space,
                        $native->channels,
                        $native->alpha,
                        $space,
                        $native->originSrgbChannels,
                    );

                    $syntax = $this->buildHwbProjectionSyntax(
                        $components[0],
                        $native->alpha ?? 0.0,
                    );
                } else {
                    [$r, $g, $b] = $this->unclampedComputedSrgbChannels(
                        $native->space,
                        $native->channels,
                        $native->originSrgbChannels,
                        false,
                    );

                    $syntax = $this->converter->serializeAsUnclampedHsl(
                        $r,
                        $g,
                        $b,
                        $native->alpha ?? 0.0,
                        true,
                    );
                }
            }
        }

        $components ??= ColorConversion::convertComponents(
            $native->space,
            $native->channels,
            $native->alpha,
            $space,
            $native->originSrgbChannels,
        );

        return [$syntax, $components];
    }

    /** @return array{FunctionNode, ColorComponents} */
    private function convertToLegacy(AstNode $color, string $space): array
    {
        $syntax = null;
        $native = null;

        if ($color instanceof FunctionNode && $space !== 'rgb') {
            [$syntax, $native] = $this->prepareHslOrHwbOverride($color, $space);
        }

        $native ??= $this->reader->readForConversion($color);

        if ($syntax === null) {
            $r     = $native->channels[0] ?? 0.0;
            $g     = $native->channels[1] ?? 0.0;
            $b     = $native->channels[2] ?? 0.0;
            $alpha = $native->alpha ?? 0.0;

            $syntax = $space === 'rgb'
                ? $this->buildRgbProjectionSyntax($color, $r, $g, $b, $alpha)
                : $this->buildHslOrHwbProjectionSyntax($r, $g, $b, $alpha, $space);
        }

        return [$syntax, ColorConversion::convertComponents(
            $native->space,
            $native->channels,
            $native->alpha,
            $space,
            $native->originSrgbChannels,
        )];
    }

    /** @return array{FunctionNode, ColorComponents} */
    private function convertFunctionToLegacy(
        FunctionNode $color,
        string $space,
        string $nativeSpace,
    ): array {
        if (in_array(strtolower($color->name), ['rgb', 'rgba', 'hsl', 'hsla', 'hwb'], true)) {
            [$syntax, $native] = $this->prepareLegacyFunctionSyntax(
                $color,
                $space,
                $nativeSpace,
            );
        } else {
            $perceptual = $space !== 'rgb'
                && in_array(strtolower($color->name), ['lab', 'lch', 'oklab', 'oklch'], true);

            [$syntax, $native] = $perceptual
                ? $this->prepareHslOrHwbOverride($color, $space)
                : [null, null];

            if ($syntax === null) {
                $alpha    = $this->converter->toAlpha($color);
                $native ??= $this->reader->readForConversion($color);
                $source   = $native->space === 'xyz' ? 'xyz-d65' : $native->space;

                if ($space === 'hwb') {
                    $channels = $this->dartMath->convert($source, $space, $native->channels);
                    $syntax   = $this->buildHwbProjectionSyntax($channels, $alpha);
                } else {
                    $converted = $space === 'rgb' || $perceptual
                        ? $this->dartMath->convert($source, 'rgb', $native->channels)
                        : $this->dartMath->convertNumeric($source, 'rgb', $native->channels);

                    $r = $converted[0] ?? 0.0;
                    $g = $converted[1] ?? 0.0;
                    $b = $converted[2] ?? 0.0;

                    $syntax = $space === 'rgb'
                        ? $this->buildRgbProjectionSyntax($color, $r, $g, $b, $alpha)
                        : $this->converter->serializeAsUnclampedHsl($r, $g, $b, $alpha, true);
                }
            }
        }

        $native ??= $this->reader->readForConversion($color);

        return [$syntax, ColorConversion::convertComponents(
            $native->space,
            $native->channels,
            $native->alpha,
            $space,
        )];
    }

    /** @return array{FunctionNode, NativeColor} */
    private function prepareLegacyFunctionSyntax(
        FunctionNode $color,
        string $space,
        string $source,
    ): array {
        $syntax = null;
        $native = null;

        if ($source === $space && $space === 'hsl') {
            $this->converter->toAlpha($color);

            $syntax = $color;
        } elseif ($source === 'hwb' && $space === 'rgb' && $this->hasAllChannelsMissing($color)) {
            $syntax = $this->converter->serializeRgbResult(new RgbColor(0.0, 0.0, 0.0));
        } elseif ($space !== 'rgb') {
            [$syntax, $native] = $this->prepareHslOrHwbOverride($color, $space);
        }

        if ($syntax === null && $space === 'hwb') {
            $alpha    = $this->converter->toAlpha($color);
            $native ??= $this->reader->readForConversion($color);
            
            $channels = $source === $space
                ? $native->channels
                : $this->dartMath->convert($source, $space, $native->channels);

            $syntax = $this->buildHwbProjectionSyntax($channels, $alpha);
        }

        if ($syntax === null) {
            [[$r, $g, $b, $alpha], $native] = $this->prepareLegacyRgbProjection(
                $color,
                $source,
            );

            $preserveSyntax = $space === 'rgb' && (
                ($source === 'rgb'
                    && $r >= 0.0 && $r <= 255.0
                    && $g >= 0.0 && $g <= 255.0
                    && $b >= 0.0 && $b <= 255.0)
                || ($source === 'hsl' && $this->isOutOfGamutLegacyChannels($r, $g, $b))
            );

            $syntax = $preserveSyntax
                ? $color
                : ($space === 'rgb'
                    ? $this->buildRgbProjectionSyntax($color, $r, $g, $b, $alpha)
                    : $this->converter->serializeAsUnclampedHsl($r, $g, $b, $alpha, true));
        }

        $native ??= $this->reader->readForConversion($color);

        return [$syntax, $native];
    }

    /** @return array{array{float, float, float, float}, NativeColor} */
    private function prepareLegacyRgbProjection(FunctionNode $color, string $source): array
    {
        if ($source === 'rgb') {
            $channels = $this->extractUnclampedRgbChannels($color);
            $native   = $this->reader->readForConversion($color);

            return [$channels, $native];
        }

        $alpha  = $this->converter->toAlpha($color);
        $native = $this->reader->readForConversion($color);

        [$r, $g, $b] = $this->dartMath->convert($source, 'rgb', $native->channels);

        return [[(float) $r, (float) $g, (float) $b, $alpha], $native];
    }

    private function buildModernSpaceSyntax(
        FunctionNode $color,
        string $space,
    ): FunctionNode {
        if ($this->hasAllChannelsMissing($color)) {
            return $this->converter->buildFunctionalColorNode(
                $space,
                [$this->missingStringNode(), $this->missingStringNode(), $this->missingStringNode()],
                $this->converter->toAlpha($color),
            );
        }

        if ($space === 'lch') {
            return $this->convertToLch($color);
        }

        if ($space === 'oklch') {
            return $this->convertToOklch($color);
        }

        if ($space === 'lab') {
            return $this->convertToLab($color);
        }

        if ($space === 'oklab') {
            return $this->convertToOklab($color);
        }

        throw new UnsupportedColorSpaceException(
            $space,
            $this->context->errorCtx('to-space'),
        );
    }

    private function hasMissingChannelNode(FunctionNode $color): bool
    {
        foreach ($this->converter->extractChannelNodes($color) as $node) {
            if ($node instanceof NumberNode) {
                continue;
            }

            if ($node instanceof StringNode && AstValueInspector::isNoneKeyword($node)) {
                return true;
            }
        }

        return false;
    }

    /**
     * @param ChannelVector $channels
     * @param array{0: float, 1: float, 2: float}|null $originSrgbChannels
     * @return array{float, float, float}
     */
    private function unclampedComputedSrgbChannels(
        string $source,
        array $channels,
        ?array $originSrgbChannels,
        bool $missingAsZero = true,
    ): array {
        $source = ColorChannelSchema::canonicalSpace($source);

        if ($source !== 'rgb' && $originSrgbChannels !== null) {
            $source   = 'srgb';
            $channels = $originSrgbChannels;
        }

        $source = $source === 'xyz' ? 'xyz-d65' : $source;

        $converted = $missingAsZero
            ? $this->dartMath->convert($source, 'rgb', $channels)
            : $this->dartMath->convertNumeric($source, 'rgb', $channels);

        return [$converted[0] ?? 0.0, $converted[1] ?? 0.0, $converted[2] ?? 0.0];
    }

    private function isOutOfGamutColorMixNode(?AstNode $node): bool
    {
        if (! ($node instanceof FunctionNode) || strtolower($node->name) !== 'color-mix') {
            return false;
        }

        $arguments = $node->arguments;

        $spaceMarker = ($arguments[0] ?? null) instanceof ListNode
            ? ($arguments[0]->items[0] ?? null)
            : null;

        $targetSpace = ($arguments[0] ?? null) instanceof ListNode
            ? ($arguments[0]->items[1] ?? null)
            : null;

        $colorNode = ($arguments[1] ?? null) instanceof ListNode
            ? ($arguments[1]->items[0] ?? null)
            : null;

        $percentageNode = ($arguments[1] ?? null) instanceof ListNode
            ? ($arguments[1]->items[1] ?? null)
            : null;

        if (
            count($arguments) !== 3
            || ! ($arguments[0] instanceof ListNode)
            || count($arguments[0]->items) !== 2
            || ! ($spaceMarker instanceof StringNode)
            || strtolower($spaceMarker->value) !== 'in'
            || ! ($targetSpace instanceof StringNode)
            || ! in_array(strtolower($targetSpace->value), ColorGamut::UNBOUNDED_SPACES, true)
            || ! ($arguments[1] instanceof ListNode)
            || count($arguments[1]->items) !== 2
            || ! ($colorNode instanceof FunctionNode)
            || strtolower($colorNode->name) !== 'color'
            || ! ($percentageNode instanceof NumberNode)
            || (float) $percentageNode->value !== 100.0
            || ! ($arguments[2] instanceof StringNode)
        ) {
            return false;
        }

        return true;
    }

    private function hasAllChannelsMissing(FunctionNode $color): bool
    {
        if ($color instanceof ColorFunctionValue) {
            return $color->originChannels === [null, null, null];
        }

        $channels = $this->converter->extractChannelNodes($color);
        $offset   = strtolower($color->name) === 'color' ? 1 : 0;

        for ($i = 0; $i < 3; $i++) {
            if (! ColorChannelList::isMissingChannelNode($channels[$i + $offset] ?? new StringNode('none'))) {
                return false;
            }
        }

        return true;
    }

    private function hasMissingHwbNonHueChannels(FunctionNode $color): bool
    {
        $arguments = $this->argumentParser
            ->expandSingleSpaceListArgument($color->arguments);

        return isset($arguments[1], $arguments[2])
            && ColorChannelList::isMissingChannelNode($arguments[1])
            && ColorChannelList::isMissingChannelNode($arguments[2]);
    }

    /** @return array{hue: bool, white: bool, black: bool} */
    private function extractMissingHwbChannels(FunctionNode $color): array
    {
        $arguments = $this->argumentParser
            ->expandSingleSpaceListArgument($color->arguments);

        $none = new StringNode('none');

        return [
            'hue'   => ColorChannelList::isMissingChannelNode($arguments[0] ?? $none),
            'white' => ColorChannelList::isMissingChannelNode($arguments[1] ?? $none),
            'black' => ColorChannelList::isMissingChannelNode($arguments[2] ?? $none),
        ];
    }

    /**
     * @param array{0: float, 1: float, 2: float} $channels
     * @return array{0: float, 1: float, 2: float}
     */
    private function encodeProphotoChannels(array $channels): array
    {
        $converter = $this->spaceConverter;

        return [
            $converter->gamProphoto($channels[0]),
            $converter->gamProphoto($channels[1]),
            $converter->gamProphoto($channels[2]),
        ];
    }

    private function isOutOfGamutLegacyChannels(float $r, float $g, float $b): bool
    {
        return $r < 0.0 || $r > 255.0
            || $g < 0.0 || $g > 255.0
            || $b < 0.0 || $b > 255.0;
    }

    /**
     * @return array{float, float, float, float} [r, g, b in 0-255 unclamped, alpha]
     */
    private function extractUnclampedRgbChannels(FunctionNode $color): array
    {
        $ap = $this->argumentParser;

        /** @var array<int, AstNode> $expandedArgs */
        $expandedArgs = $ap->expandSingleSpaceListArgument($color->arguments);

        $values = [];

        foreach ([0, 1, 2] as $i) {
            $node = $expandedArgs[$i] ?? null;

            if (
                $node instanceof NumberNode
                && ! ColorChannelList::isMissingChannelNode($node)
            ) {
                $val = (float) $node->value;

                $values[$i] = strtolower($node->unit ?? '') === '%'
                    ? $val * 255.0 / 100.0
                    : $val;
            } else {
                $values[$i] = 0.0;
            }
        }

        return [$values[0], $values[1], $values[2], $this->converter->toAlpha($color)];
    }

    private function buildColorMixNode(
        string $space,
        XyzColor $xyz,
        float $alpha,
    ): FunctionNode {
        $xyzNode = $this->converter->buildGenericColorFunctionNode('xyz', [
            (float) $xyz->x,
            (float) $xyz->y,
            (float) $xyz->z,
        ], $alpha);

        return new FunctionNode('color-mix', [
            new ListNode([
                new StringNode('in'),
                new StringNode($space),
            ], 'space'),
            new ListNode([
                $xyzNode,
                new NumberNode(100, '%'),
            ], 'space'),
            new StringNode('black'),
        ]);
    }

    private function extractXyzD65ForColorMix(FunctionNode $color, string $destSpace): XyzColor
    {
        [$srcSpace, $channels] = $this->reader->channelsForConversion($color)
            ?? ['', [0.0, 0.0, 0.0]];

        $converted = $color instanceof ColorFunctionValue
            ? ColorConversion::convertChannels($srcSpace, $color->originChannels, $destSpace, $color->originSrgbChannels)
            : ($srcSpace === $destSpace ? $channels : $this->dartMath->convert($srcSpace, $destSpace, $channels));

        $xyzChannels = $this->dartMath->convert($destSpace, 'xyz-d65', $converted);

        return new XyzColor(
            x: (float) $xyzChannels[0],
            y: (float) $xyzChannels[1],
            z: (float) $xyzChannels[2],
        );
    }

    /** @return ChannelVector|null */
    private function fallbackConversionChannels(FunctionNode $color, string $dest): ?array
    {
        if ($color instanceof ColorFunctionValue) {
            return ColorConversion::convertChannels(
                $color->originColorSpace,
                $color->originChannels,
                $dest,
                $color->originSrgbChannels,
            );
        }

        // Preserve generic input validation before the CSS fallback.
        $this->reader->channelsForConversion($color);

        return null;
    }

    /** @return array{float, float, float} */
    private function numericFallbackConversionChannels(
        FunctionNode $color,
        string $dest,
    ): array {
        $channels = $this->fallbackConversionChannels($color, $dest);

        return [$channels[0] ?? 0.0, $channels[1] ?? 0.0, $channels[2] ?? 0.0];
    }

    private function isLightnessOutOfRange(FunctionNode $color, string $nativeSpace): bool
    {
        if ($color instanceof ColorFunctionValue) {
            if (! in_array($nativeSpace, ['lab', 'lch', 'oklab', 'oklch'], true)) {
                return false;
            }

            $lightness = $color->originChannels[0];

            if ($lightness === null) {
                return false;
            }

            $limit = $nativeSpace === 'oklab' || $nativeSpace === 'oklch' ? 1.0 : 100.0;

            return $lightness < -self::LIGHTNESS_BOUNDARY_EPSILON / 100.0 * $limit
                || $lightness > $limit + self::LIGHTNESS_BOUNDARY_EPSILON / 100.0 * $limit;
        }

        $expandedArgs = $this->argumentParser
            ->expandSingleSpaceListArgument($color->arguments);

        [$channels] = $this->arguments
            ->splitChannelsAndAlpha($expandedArgs);

        $lightnessNode = $channels[0] ?? null;

        if (
            $lightnessNode === null
            || ColorChannelList::isMissingChannelNode($lightnessNode)
        ) {
            return false;
        }

        $lightness = match (true) {
            in_array($nativeSpace, ['oklch', 'oklcha', 'oklab', 'oklaba'], true),
            in_array($nativeSpace, ['lch', 'lcha', 'lab', 'laba'], true) => $this->argumentParser->asPercentage($lightnessNode, 'to-space'),
            default => 50.0,
        };

        return $lightness < -self::LIGHTNESS_BOUNDARY_EPSILON
            || $lightness > 100.0 + self::LIGHTNESS_BOUNDARY_EPSILON;
    }

    private function convertToLch(FunctionNode $color): FunctionNode
    {
        $alpha   = $this->converter->toAlpha($color);
        $dartLch = $this->numericFallbackConversionChannels($color, 'lch');

        return $this->converter->buildFunctionalColorNode('lch', [
            new NumberNode($dartLch[0], '%'),
            new NumberNode($dartLch[1]),
            $this->missingStringNode(),
        ], $alpha);
    }

    private function convertToOklch(FunctionNode $color): FunctionNode
    {
        $dartOklch = $this->numericFallbackConversionChannels($color, 'oklch');
        $alpha     = $this->converter->toAlpha($color);

        return $this->converter->buildFunctionalColorNode('oklch', [
            new NumberNode($dartOklch[0] * 100.0, '%'),
            new NumberNode($dartOklch[1]),
            $this->missingStringNode(),
        ], $alpha);
    }

    private function convertToLab(FunctionNode $color): FunctionNode
    {
        $dartLab = $this->numericFallbackConversionChannels($color, 'lab');

        $labColor = new LabColor(
            l: $dartLab[0],
            a: $dartLab[1],
            b: $dartLab[2],
            alpha: $this->converter->toAlpha($color),
        );

        return $this->converter->buildLabColorNode($labColor);
    }

    private function isByteRgbInGamut(float $r, float $g, float $b): bool
    {
        return ($r > 0.0 || $this->dartMath->fuzzyEquals($r, 0.0)) && ($r < 255.0 || $this->dartMath->fuzzyEquals($r, 255.0))
            && ($g > 0.0 || $this->dartMath->fuzzyEquals($g, 0.0)) && ($g < 255.0 || $this->dartMath->fuzzyEquals($g, 255.0))
            && ($b > 0.0 || $this->dartMath->fuzzyEquals($b, 0.0)) && ($b < 255.0 || $this->dartMath->fuzzyEquals($b, 255.0));
    }

    private function convertToOklab(FunctionNode $color): FunctionNode
    {
        $dartOklab = $this->numericFallbackConversionChannels($color, 'oklab');

        $oklab = new OklabColor(
            l: $dartOklab[0] * 100.0,
            a: $dartOklab[1],
            b: $dartOklab[2],
            alpha: $this->converter->toAlpha($color),
        );

        return $this->converter->buildOklabColorNode($oklab);
    }

    /** @return array{FunctionNode, ColorComponents} */
    private function convertComputedToPerceptual(
        ColorFunctionValue $color,
        string $space,
    ): array {
        $native = $this->reader->readForConversion($color);

        $components = ColorConversion::convertComponents(
            $native->space,
            $native->channels,
            $native->alpha,
            $space,
            $native->originSrgbChannels,
        );

        [$channels, $alpha] = $components;

        if ($channels === [null, null, null]) {
            return [$this->converter->buildFunctionalColorNode(
                $space,
                [$this->missingStringNode(), $this->missingStringNode(), $this->missingStringNode()],
                $alpha ?? 0.0,
            ), $components];
        }

        $lightness            = $channels[0] ?? 0.0;
        $checksLightnessRange = true;
        $preservePowerlessHue = false;

        if ($space === 'oklab' || $space === 'oklch') {
            $lightness *= 100.0;
        }

        if (
            ($native->space === 'lab' && $space === 'oklab')
            || ($native->space === 'oklab' && $space === 'lab')
        ) {
            $lab       = $this->convertComputedLabChannels($native, $space);
            $lightness = $lab->lValue();

            $channels = [
                $channels[0],
                $channels[1] === null ? null : $lab->aValue(),
                $channels[2] === null ? null : $lab->bValue(),
            ];
        } elseif (($native->space === 'lch' && $space === 'oklch')
            || ($native->space === 'oklch' && $space === 'lch')
        ) {
            $polarColor = $this->convertComputedPolarChannels($native);
            $lightness  = $polarColor->lValue();

            $channels = [
                $native->channels[0] === null ? null : $channels[0],
                $native->channels[1] === null ? null : $polarColor->cValue(),
                $native->channels[2] === null ? null : $polarColor->hValue(),
            ];
        } elseif (
            in_array($native->space, ['lch', 'oklch'], true)
            && in_array($space, ['lab', 'oklab'], true)
        ) {
            $checksLightnessRange = ($native->space === 'lch' && $space === 'lab')
                || ! in_array(null, $native->channels, true);

            $channels  = $this->convertComputedPolarToCartesian($native, $space, $channels);
            $lightness = $channels[0] ?? 0.0;
        }

        if (
            ($native->space === $space && $this->isLightnessOutOfRange($color, $space))
            || (
                $checksLightnessRange
                && $channels[0] !== null
                && (
                    $lightness < -self::LIGHTNESS_BOUNDARY_EPSILON
                    || $lightness > 100.0 + self::LIGHTNESS_BOUNDARY_EPSILON
                )
            )
        ) {
            $xyz = $this->dartMath->convert($space, 'xyz-d65', $components[0]);

            return [$this->buildColorMixNode(
                $space,
                new XyzColor((float) $xyz[0], (float) $xyz[1], (float) $xyz[2]),
                $alpha ?? 0.0,
            ), $components];
        }

        if (in_array($native->space, ['rgb', 'hsl', 'hwb'], true)) {
            [$channels, $preservePowerlessHue] = $this->prepareLegacyPerceptualChannels($native, $space, $channels);
        }

        $polar  = $space       === 'lch' || $space === 'oklch';
        $second = $channels[1] ?? 0.0;
        $third  = $channels[2] === null || ($polar && ! $preservePowerlessHue && abs($second) < 0.0000001)
            ? $this->missingStringNode()
            : new NumberNode($channels[2], $polar ? 'deg' : null);

        return [$this->converter->buildFunctionalColorNode($space, [
            $channels[0] === null ? $this->missingStringNode() : new NumberNode($lightness, '%'),
            $channels[1] === null ? $this->missingStringNode() : new NumberNode($second),
            $third,
        ], $alpha ?? 0.0), $components];
    }

    /**
     * @param array{0: ?float, 1: ?float, 2: ?float} $channels
     * @return array{array{0: ?float, 1: ?float, 2: ?float}, bool}
     */
    private function prepareLegacyPerceptualChannels(
        NativeColor $native,
        string $space,
        array $channels,
    ): array {
        $numeric = [$channels[0] ?? 0.0, $channels[1] ?? 0.0, $channels[2] ?? 0.0];

        if ($native->space !== 'hsl' || $native->channels[2] !== null) {
            $rgb = ColorConversion::convertChannels(
                $native->space,
                $native->channels,
                'rgb',
                $native->originSrgbChannels,
            );

            if ($this->isOutOfGamutLegacyChannels(
                $rgb[0] ?? 0.0,
                $rgb[1] ?? 0.0,
                $rgb[2] ?? 0.0,
            )) {
                return [$numeric, true];
            }
        }

        $polar = $space === 'lch' || $space === 'oklch';

        if ($native->space === 'hsl') {
            if (! $polar) {
                if ($native->channels[2] === null) {
                    return [[null, 0.0, 0.0], false];
                }

                return [
                    $native->channels[0] === null && $native->channels[1] === null
                        ? [$numeric[0], null, null]
                        : $numeric,
                    false,
                ];
            }

            return [[
                $native->channels[2] === null ? null : $numeric[0],
                $native->channels[1] === null ? null : $numeric[1],
                $native->channels[0] === null || ($space === 'oklch' && $native->channels[1] === null)
                    ? null
                    : $numeric[2],
            ], false];
        }

        if ($native->space === 'hwb' && $polar) {
            if ($native->channels[1] === null && $native->channels[2] === null) {
                return [[null, null, $numeric[2]], true];
            }

            return [
                [$numeric[0],$numeric[1], $native->channels[0] === null ? null : $numeric[2]],
                false,
            ];
        }

        return [$numeric, false];
    }

    private function convertComputedLabChannels(
        NativeColor $native,
        string $space,
    ): LabColor|OklabColor {
        $xyz = ColorConversion::convertChannels(
            $native->space,
            [
                $native->channels[0] ?? 0.0,
                $native->channels[1] ?? 0.0,
                $native->channels[2] ?? 0.0,
            ],
            $space === 'lab' ? 'xyz-d50' : 'xyz-d65',
            $native->originSrgbChannels,
        );

        $xyzColor = new XyzColor($xyz[0] ?? 0.0, $xyz[1] ?? 0.0, $xyz[2] ?? 0.0);

        return $this->convertXyzToLabChannels($xyzColor, $space);
    }

    private function convertXyzToLabChannels(XyzColor $xyz, string $space): LabColor|OklabColor
    {
        return $space === 'lab'
            ? $this->spaceConverter->xyzD50ToLab($xyz)
            : $this->spaceConverter->xyzD65ToOklab($xyz);
    }

    /**
     * @param array{0: ?float, 1: ?float, 2: ?float} $channels
     * @return array{0: ?float, 1: ?float, 2: ?float}
     */
    private function convertComputedPolarToCartesian(
        NativeColor $native,
        string $space,
        array $channels,
    ): array {
        [$lightness, $chroma, $hue] = $native->channels;

        if ($native->space === 'lch' && $space === 'lab') {
            $lightness   = ColorChannelDecoder::normalizeChannelValue($lightness ?? 0.0);
            $chromaValue = ColorChannelDecoder::normalizeChannelValue($chroma ?? 0.0);
            $hueValue    = ColorChannelDecoder::normalizeChannelValue(
                $this->spaceConverter->normalizeHue($hue ?? 0.0),
            );

            return $this->lchToLabChannels($lightness, $chromaValue, $hueValue, $hue === null);
        }

        if ($native->space === 'oklch' && in_array(null, $native->channels, true)) {
            $lab = $space === 'lab'
                ? $this->convertComputedLabChannels($native, $space)
                : null;

            $lightnessValue = $lightness === null
                ? null
                : ($lab !== null ? $lab->lValue() : ColorChannelDecoder::normalizeChannelValue($lightness) * 100.0);

            if ($chroma === null && $hue === null) {
                return [$lightnessValue, null, null];
            }

            if ($chroma === null) {
                return [$lightnessValue, 0.0, 0.0];
            }

            if ($lab !== null) {
                return [$lightnessValue, $lab->aValue(), $lab->bValue()];
            }

            $hueValue = ColorChannelDecoder::normalizeChannelValue(
                $this->spaceConverter->normalizeHue($hue ?? 0.0),
            );

            [$a, $b] = $this->cartesianChromaChannels(
                max(0.0, ColorChannelDecoder::normalizeChannelValue($chroma)),
                deg2rad($hueValue),
            );

            return [$lightnessValue, $a, $b];
        }

        $bothMissing = $chroma === null && $hue === null && $lightness !== null;

        return [
            $channels[0] === null ? null : ($space === 'oklab' ? $channels[0] * 100.0 : $channels[0]),
            $bothMissing ? null : ($channels[1] ?? 0.0),
            $bothMissing ? null : ($channels[2] ?? 0.0),
        ];
    }

    /** @return array{float, ?float, ?float} */
    private function lchToLabChannels(
        float $lightness,
        float $chroma,
        float $hue,
        bool $hueMissing,
    ): array {
        if (abs($chroma) < 0.0000001 && ($hueMissing || abs($lightness) < 0.0000001)) {
            return [$lightness, null, null];
        }

        [$a, $b] = $this->cartesianChromaChannels($chroma, $hue * M_PI / 180.0);

        return [$lightness, $a, $b];
    }

    /** @return array{float, float} */
    private function cartesianChromaChannels(float $chroma, float $hueRadians): array
    {
        return [$chroma * cos($hueRadians), $chroma * sin($hueRadians)];
    }

    private function convertComputedPolarChannels(NativeColor $native): LchColor|OklchColor
    {
        $lightness = ColorChannelDecoder::normalizeChannelValue($native->channels[0] ?? 0.0);
        $chroma    = ColorChannelDecoder::normalizeChannelValue($native->channels[1] ?? 0.0);
        $hue       = ColorChannelDecoder::normalizeChannelValue(
            $this->spaceConverter->normalizeHue($native->channels[2] ?? 0.0),
        );

        return $this->convertPolarChannels(
            $native->space === 'oklch' ? $lightness * 100.0 : $lightness,
            $native->space === 'oklch' ? max(0.0, $chroma) : $chroma,
            $hue,
            $native->space,
        );
    }

    private function convertPolarChannels(
        float $lightness,
        float $chroma,
        float $hue,
        string $source,
    ): LchColor|OklchColor {
        if ($source === 'oklch') {
            return $this->spaceConverter->oklchToLch(new OklchColor($lightness, $chroma, $hue));
        }

        return $this->spaceConverter->xyzD65ToOklch(
            $this->spaceConverter->lchToXyzD65($lightness, $chroma, $hue),
        );
    }

    /** @return array{FunctionNode, ColorComponents} */
    private function convertFunctionWithinPerceptualSpace(
        FunctionNode $color,
        string $space,
    ): array {
        $outOfRange = $this->isLightnessOutOfRange($color, $space);
        $alpha      = $outOfRange ? $this->converter->toAlpha($color) : 1.0;
        $native     = $this->reader->readForConversion($color);

        $components = ColorConversion::convertComponents(
            $native->space,
            $native->channels,
            $native->alpha,
            $space,
        );

        if (! $outOfRange) {
            return [$color, $components];
        }

        $xyz = $this->dartMath->convert($space, 'xyz-d65', $native->channels);

        return [$this->buildColorMixNode(
            $space,
            new XyzColor((float) $xyz[0], (float) $xyz[1], (float) $xyz[2]),
            $alpha,
        ), $components];
    }

    /** @return array{FunctionNode, ColorComponents} */
    private function convertFunctionToPerceptual(FunctionNode $color, string $space): array
    {
        $fullyMissing   = $this->hasAllChannelsMissing($color);
        $polarData      = null;
        $polarLab       = null;
        $validatedAlpha = null;

        if (! $fullyMissing) {
            if (strtolower($color->name) === 'oklch') {
                if ($space === 'lch') {
                    $this->converter->toAlpha($color);
                }

                $polarData = $this->converter->extractOklchMixData($color, 'mix');

                if ($space === 'lab') {
                    $polarLab = $this->convertXyzToLabChannels(
                        $this->converter->toXyzD50($color),
                        $space,
                    );

                    $validatedAlpha = $this->converter->toAlpha($color);
                }
            } elseif (strtolower($color->name) === 'lch') {
                if ($space === 'oklab') {
                    $validatedAlpha = $this->converter->toAlpha($color);
                }

                $polarData = $this->extractLchMissingData($color);
            }
        }

        $sourceXyz = ((strtolower($color->name) === 'lab' && $space === 'oklab')
            || (strtolower($color->name) === 'oklab' && $space === 'lab'))
            ? $this->converter->toXyzD65WithAlpha($color)
            : null;

        $alpha = $polarData !== null && (
            (strtolower($color->name) === 'lch' && $space === 'oklab')
            || (strtolower($color->name) === 'oklch' && $space !== 'lch' && ! $polarData->hasMissingChannels())
        )
            ? ($validatedAlpha ?? $this->converter->toAlpha($color))
            : ($polarData->a ?? $sourceXyz[1] ?? $this->converter->toAlpha($color));

        $native = $this->reader->readForConversion($color);

        $components = ColorConversion::convertComponents(
            $native->space,
            $native->channels,
            $native->alpha,
            $space,
        );

        if ($fullyMissing) {
            return [$this->converter->buildFunctionalColorNode($space, [
                $this->missingStringNode(),
                $this->missingStringNode(),
                $this->missingStringNode(),
            ], $alpha), $components];
        }

        $converted            = null;
        $cartesianChannels    = null;
        $checksLightnessRange = true;

        if ($sourceXyz !== null) {
            $xyz = $sourceXyz[0];

            if ($space === 'lab') {
                [$x, $y, $z] = $this->spaceConverter->d65ToD50(
                    (float) $xyz->x,
                    (float) $xyz->y,
                    (float) $xyz->z,
                );

                $xyz = new XyzColor($x, $y, $z);
            }

            $lab       = $this->convertXyzToLabChannels($xyz, $space);
            $lightness = $lab->lValue();
            $second    = $lab->aValue();
            $third     = $lab->bValue();
        } elseif ($polarData !== null && ($space === 'lab' || $space === 'oklab')) {
            $channels = [0.0, 0.0, 0.0];

            if ($native->space === 'oklch' && $polarData->hasMissingChannels()) {
                if ($polarLab !== null) {
                    $channels = [$polarLab->lValue(), $polarLab->aValue(), $polarLab->bValue()];
                }
            } elseif ($native->space !== 'lch' || $space !== 'lab') {
                $converted = $this->dartMath->convert(
                    $native->space,
                    $space,
                    $native->channels,
                );

                $channels = [
                    ($converted[0] ?? 0.0) * ($space === 'oklab' ? 100.0 : 1.0),
                    $converted[1] ?? 0.0,
                    $converted[2] ?? 0.0,
                ];
            }

            $cartesianChannels = $this->prepareFunctionPolarCartesianChannels(
                $polarData,
                $native->space,
                $space,
                $channels,
            );

            $lightness = $cartesianChannels[0] ?? 0.0;
            $second    = $cartesianChannels[1] ?? 0.0;
            $third     = $cartesianChannels[2] ?? 0.0;

            $checksLightnessRange = ($native->space === 'lch' && $space === 'lab')
                || ! $polarData->hasMissingChannels();
        } elseif ($polarData !== null) {
            $polarColor = $this->convertPolarChannels(
                $polarData->l,
                $polarData->c,
                $polarData->h,
                $native->space,
            );

            $lightness = $polarColor->lValue();
            $second    = $polarColor->cValue();
            $third     = $polarColor->hValue();
        } else {
            $converted = $this->dartMath->convert(
                $native->space === 'xyz' ? 'xyz-d65' : $native->space,
                $space,
                $native->channels,
            );

            $lightness = $converted[0] ?? 0.0;
            $second    = $converted[1] ?? 0.0;
            $third     = $converted[2] ?? 0.0;

            if ($space === 'oklab' || $space === 'oklch') {
                $lightness *= 100.0;
            }
        }

        $lightnessMissing = $polarData->lightnessMissing
            ?? (in_array($native->space, ['hsl', 'lab', 'oklab'], true) && $this->isSemanticChannelMissing($color));

        if ($checksLightnessRange && ! $lightnessMissing
            && ($lightness < -self::LIGHTNESS_BOUNDARY_EPSILON
                || $lightness > 100.0 + self::LIGHTNESS_BOUNDARY_EPSILON)
        ) {
            $converted ??= $this->dartMath->convert($native->space, $space, $native->channels);

            $xyz = $this->dartMath->convert($space, 'xyz-d65', $converted);

            return [$this->buildColorMixNode(
                $space,
                new XyzColor((float) $xyz[0], (float) $xyz[1], (float) $xyz[2]),
                $alpha,
            ), $components];
        }

        if ($cartesianChannels !== null) {
            $channels = $cartesianChannels;

            $preservePowerlessHue = false;
        } else {
            [$channels, $preservePowerlessHue] = $this->prepareFunctionPerceptualChannels(
                $color,
                $native,
                $space,
                [$lightness, $second, $third],
                $lightnessMissing,
                $polarData,
            );
        }

        $polar = $space === 'lch' || $space === 'oklch';

        return [$this->converter->buildFunctionalColorNode($space, [
            $channels[0] === null ? $this->missingStringNode() : new NumberNode($channels[0], '%'),
            $channels[1] === null ? $this->missingStringNode() : new NumberNode($channels[1]),
            $channels[2] === null || ($polar && ! $preservePowerlessHue && abs($second) < 0.0000001)
                ? $this->missingStringNode()
                : new NumberNode($channels[2], $polar ? 'deg' : null),
        ], $alpha), $components];
    }

    /**
     * @param array{float, float, float} $channels
     * @return array{?float, ?float, ?float}
     */
    private function prepareFunctionPolarCartesianChannels(
        LchChannelData $data,
        string $source,
        string $space,
        array $channels,
    ): array {
        if ($source === 'lch' && $space === 'lab') {
            return $data->lightnessMissing
                ? [null, null, null]
                : $this->lchToLabChannels($data->l, $data->c, $data->h, $data->hueMissing);
        }

        if ($source === 'oklch' && $data->hasMissingChannels()) {
            $lightness = $data->lightnessMissing
                ? null
                : ($space === 'lab' ? $channels[0] : $data->l);

            if ($data->chromaMissing && $data->hueMissing) {
                return [$lightness, null, null];
            }

            if ($data->chromaMissing) {
                return [$lightness, 0.0, 0.0];
            }

            if ($space === 'lab') {
                return [$lightness, $channels[1], $channels[2]];
            }

            [$a, $b] = $this->cartesianChromaChannels($data->c, deg2rad($data->h));

            return [$lightness, $a, $b];
        }

        $bothMissing = $data->chromaMissing && $data->hueMissing && ! $data->lightnessMissing;

        return [
            $data->lightnessMissing ? null : $channels[0],
            $bothMissing ? null : $channels[1],
            $bothMissing ? null : $channels[2],
        ];
    }

    /**
     * @param array{float, float, float} $channels
     * @return array{array{?float, ?float, ?float}, bool}
     */
    private function prepareFunctionPerceptualChannels(
        FunctionNode $color,
        NativeColor $native,
        string $space,
        array $channels,
        bool $lightnessMissing,
        ?LchChannelData $polarData,
    ): array {
        if ($polarData !== null) {
            return [[
                $polarData->lightnessMissing ? null : $channels[0],
                $polarData->chromaMissing ? null : $channels[1],
                $polarData->chromaMissing || $polarData->hueMissing ? null : $channels[2],
            ], false];
        }

        if ($native->space === 'lab' || $native->space === 'oklab') {
            $nodes = $this->argumentParser
                ->expandSingleSpaceListArgument($color->arguments);

            if ($space === 'lab' || $space === 'oklab') {
                [$nodes] = $this->arguments->splitChannelsAndAlpha($nodes);

                return [[
                    $lightnessMissing ? null : $channels[0],
                    isset($nodes[1]) && ColorChannelList::isMissingChannelNode($nodes[1]) ? null : $channels[1],
                    isset($nodes[2]) && ColorChannelList::isMissingChannelNode($nodes[2]) ? null : $channels[2],
                ], false];
            }

            $bothMissing = isset($nodes[1], $nodes[2])
                && ColorChannelList::isMissingChannelNode($nodes[1])
                && ColorChannelList::isMissingChannelNode($nodes[2]);

            return [[
                $lightnessMissing ? null : $channels[0],
                $bothMissing ? null : $channels[1],
                $bothMissing ? null : $channels[2],
            ], false];
        }

        if (! in_array($native->space, ['rgb', 'hsl', 'hwb'], true)) {
            return [$channels, false];
        }

        if (! $lightnessMissing) {
            if ($native->space === 'rgb') {
                $nodes = $this->argumentParser->expandSingleSpaceListArgument($color->arguments);

                $rgb = [
                    ($nodes[0] ?? null) instanceof NumberNode ? ($native->channels[0] ?? 0.0) : 0.0,
                    ($nodes[1] ?? null) instanceof NumberNode ? ($native->channels[1] ?? 0.0) : 0.0,
                    ($nodes[2] ?? null) instanceof NumberNode ? ($native->channels[2] ?? 0.0) : 0.0,
                ];
            } else {
                $rgb = $this->dartMath->convert($native->space, 'rgb', $native->channels);
            }

            if (
                $this->isOutOfGamutLegacyChannels(
                    $rgb[0] ?? 0.0,
                    $rgb[1] ?? 0.0,
                    $rgb[2] ?? 0.0,
                )
            ) {
                return [$channels, true];
            }
        }

        $polar = $space === 'lch' || $space === 'oklch';

        if (! $polar && $lightnessMissing) {
            return [[null, 0.0, 0.0], false];
        }

        $hsl = $this->toHslWithMissingChannels($color);

        if (! $polar) {
            return [$hsl !== null && $hsl->h === null && $hsl->s === null
                ? [$channels[0], null, null]
                : $channels, false];
        }

        if ($native->space === 'hsl') {
            return [[
                $lightnessMissing ? null : $channels[0],
                $hsl !== null && $hsl->s === null ? null : $channels[1],
                $hsl !== null && ($hsl->h === null || ($space === 'oklch' && $hsl->s === null))
                    ? null : $channels[2],
            ], false];
        }

        if ($native->space === 'hwb') {
            $missing = $this->extractMissingHwbChannels($color);

            if ($missing['white'] && $missing['black']) {
                return [[null, null, $channels[2]], true];
            }

            return [
                [$channels[0], $channels[1], $missing['hue'] ? null : $channels[2]],
                false,
            ];
        }

        return [$channels, false];
    }

    /** @return array{FunctionNode, ColorComponents} */
    private function convertLiteralToPerceptual(AstNode $color, string $space): array
    {
        if (! in_array($space, ['lab', 'lch', 'oklab', 'oklch'], true)) {
            throw new UnsupportedColorSpaceException(
                $space,
                $this->context->errorCtx('to-space'),
            );
        }

        $native = $this->reader->readForConversion($color);

        $components = ColorConversion::convertComponents(
            $native->space,
            $native->channels,
            $native->alpha,
            $space,
            $native->originSrgbChannels,
        );

        [$r, $g, $b] = $this->normalizedProjectionChannels($native);

        $alpha     = $native->alpha ?? 0.0;
        $rgb       = new RgbColor($r, $g, $b, $alpha);
        $converter = $this->spaceConverter;

        $perceptual = match ($space) {
            'lab'   => $converter->xyzD50ToLab($converter->rgbToXyzD50($rgb), $alpha),
            'lch'   => $converter->xyzD50ToLch($converter->rgbToXyzD50($rgb)),
            'oklab' => $converter->xyzD65ToOklab($converter->rgbToXyzD65($rgb), $alpha),
            default => $converter->rgbToOklch($rgb),
        };

        if ($perceptual instanceof LchColor || $perceptual instanceof OklchColor) {
            return [$this->converter->buildFunctionalColorNode($space, [
                new NumberNode($perceptual->lValue(), '%'),
                new NumberNode($perceptual->cValue()),
                abs($perceptual->cValue()) < 0.0000001
                    ? $this->missingStringNode()
                    : new NumberNode($perceptual->hValue(), 'deg'),
            ], $alpha), $components];
        }

        return [$this->converter->buildFunctionalColorNode($space, [
            new NumberNode($perceptual->lValue(), '%'),
            new NumberNode($perceptual->aValue()),
            new NumberNode($perceptual->bValue()),
        ], $alpha), $components];
    }

    /** @return array{0: float, 1: float, 2: float} */
    private function normalizedProjectionChannels(NativeColor $native): array
    {
        return [
            ($native->channels[0] ?? 0.0) / 255.0,
            ($native->channels[1] ?? 0.0) / 255.0,
            ($native->channels[2] ?? 0.0) / 255.0,
        ];
    }

    /** @return array{FunctionNode, ColorComponents} */
    private function convertGenericSpace(
        AstNode $color,
        string $space,
        string $nativeSpace,
    ): array {
        if (
            $color instanceof FunctionNode
            && $nativeSpace === ColorChannelSchema::canonicalSpace($space)
        ) {
            $native = $this->reader->readForConversion($color);

            return [$color, [$native->channels, $native->alpha]];
        }

        $alpha = $color instanceof ColorFunctionValue
            ? ($color->originAlpha ?? 0.0)
            : ($color instanceof FunctionNode ? $this->converter->toAlpha($color) : null);

        $native = $this->reader->readForConversion($color);

        $components = ColorConversion::convertComponents(
            $native->space,
            $native->channels,
            $native->alpha,
            $space,
            $native->originSrgbChannels,
        );

        if (! $color instanceof FunctionNode) {
            return [$this->buildGenericProjectionSyntax($native, $space), $components];
        }

        $channels = $components[0];

        if (! $color instanceof ColorFunctionValue) {
            if ($this->hasAllChannelsMissing($color)) {
                $channels = [null, null, null];
            } elseif ($native->space === 'rgb' && strtolower($color->name) === 'color') {
                return [$this->buildGenericProjectionSyntax($native, $space, $color), $components];
            } else {
                $channels = $this->dartMath->convert(
                    $native->space === 'xyz' ? 'xyz-d65' : $native->space,
                    $space === 'xyz' ? 'xyz-d65' : $space,
                    $native->channels,
                );
            }
        }

        return [
            $this->converter->buildGenericColorFunctionNode(
                $space,
                [$channels[0], $channels[1], $channels[2]],
                $alpha ?? 0.0,
            ),
            $components,
        ];
    }

    private function buildGenericProjectionSyntax(
        NativeColor $native,
        string $space,
        ?FunctionNode $color = null,
    ): FunctionNode {
        $channels = $this->normalizedProjectionChannels($native);

        if (in_array($space, ['xyz', 'xyz-d65', 'xyz-d50', 'prophoto-rgb'], true)) {
            if ($color !== null) {
                $xyz = $space === 'xyz-d50' || $space === 'prophoto-rgb'
                    ? $this->converter->toXyzD50($color)
                    : $this->converter->toXyzD65($color);
            } else {
                $rgb = new RgbColor(
                    $channels[0],
                    $channels[1],
                    $channels[2],
                    $native->alpha ?? 0.0,
                );

                $xyz = $space === 'xyz-d50' || $space === 'prophoto-rgb'
                    ? $this->spaceConverter->rgbToXyzD50($rgb)
                    : $this->spaceConverter->rgbToXyzD65($rgb);
            }

            $channels = $space === 'prophoto-rgb'
                ? $this->encodeProphotoChannels($this->spaceConverter->xyzD50ToLinProphoto($xyz))
                : [(float) $xyz->x, (float) $xyz->y, (float) $xyz->z];
        } else {
            $channels = $this->dartMath->convertNumeric('srgb', $space, $channels);
        }

        return $this->converter->buildGenericColorFunctionNode(
            $space,
            $channels,
            $native->alpha ?? 0.0,
        );
    }

    /** @return array{?FunctionNode, ?NativeColor} */
    private function prepareHslOrHwbOverride(
        FunctionNode $color,
        string $space,
        ?NativeColor $native = null,
    ): array {
        if (
            $space === 'hsl'
            && in_array(strtolower($color->name), ['lab', 'oklab'], true)
        ) {
            $channels = $this->argumentParser
                ->expandSingleSpaceListArgument($color->arguments);

            $lightnessMissing = isset($channels[0])
                && ColorChannelList::isMissingChannelNode($channels[0]);

            if ($lightnessMissing) {
                [$hsl, $native] = $this->preparePerceptualHslProjection($color, $native);

                $hsl->arguments[2] = new NumberNode(0.0, '%');

                return [$hsl, $native];
            }
        }

        if (
            $space === 'hsl'
            && in_array(strtolower($color->name), ['lch', 'oklch'], true)
        ) {
            $channels = $this->argumentParser
                ->expandSingleSpaceListArgument($color->arguments);

            $hueMissing = isset($channels[2])
                && ColorChannelList::isMissingChannelNode($channels[2]);

            $lightnessMissing = isset($channels[0])
                && ColorChannelList::isMissingChannelNode($channels[0]);

            if ($hueMissing || $lightnessMissing) {
                [$hsl, $native] = $this->preparePerceptualHslProjection($color, $native);

                if ($hsl->arguments !== []) {
                    $hsl->arguments[0] = $hueMissing ? new NumberNode(0.0) : $hsl->arguments[0];
                    $hsl->arguments[2] = $lightnessMissing ? new NumberNode(0.0, '%') : $hsl->arguments[2];
                }

                return [$hsl, $native];
            }
        }

        if (
            $space === 'hwb'
            && in_array(strtolower($color->name), ['hsl', 'hsla'], true)
        ) {
            $hsl = $this->toHslWithMissingChannels($color);

            if ($hsl !== null && $hsl->h !== null && $hsl->s === null && $hsl->l === null) {
                return [$this->converter->serializeRgbResult(new RgbColor(255.0, 0.0, 0.0)), $native];
            }
        }

        if (
            $space === 'hsl'
            && strtolower($color->name) === 'hwb'
        ) {
            $arguments = $this->argumentParser
                ->expandSingleSpaceListArgument($color->arguments);

            $isMissing = fn(int $index): bool => isset($arguments[$index])
                && ColorChannelList::isMissingChannelNode($arguments[$index]);

            if ($isMissing(1) && $isMissing(2)) {
                $hue = $isMissing(0)
                    ? 0.0
                    : $this->argumentParser->normalizeHue(
                        $this->argumentParser->asNumber($arguments[0], 'to-space'),
                    );

                return [$this->converter->buildHslFunctionNode(
                    $hue,
                    0.0,
                    0.0,
                    $this->converter->toAlpha($color),
                ), $native];
            }
        }

        if (
            $space === 'hwb'
            && strtolower($color->name) === 'hwb'
            && $this->hasMissingHwbNonHueChannels($color)
        ) {
            return [$color, $native];
        }

        if (
            $space === 'hwb'
            && in_array(strtolower($color->name), ['lch', 'oklch'], true)
        ) {
            $channels = $this->argumentParser
                ->expandSingleSpaceListArgument($color->arguments);

            $firstMissing = isset($channels[0])
                && ColorChannelList::isMissingChannelNode($channels[0]);

            $secondMissing = isset($channels[1])
                && ColorChannelList::isMissingChannelNode($channels[1]);

            $hueMissing = isset($channels[2])
                && ColorChannelList::isMissingChannelNode($channels[2]);

            if ($firstMissing && $secondMissing) {
                return [$this->converter->serializeRgbResult(new RgbColor(255.0, 0.0, 0.0)), $native];
            }

            if ($hueMissing) {
                [$hsl, $native] = $this->preparePerceptualHslProjection($color, $native);

                $hsl->arguments[0] = new NumberNode(0.0);

                return [$hsl, $native];
            }
        }

        if ($space === 'hwb' && $this->hasAllChannelsMissing($color)) {
            return [$this->converter->serializeRgbResult(new RgbColor(255.0, 0.0, 0.0)), $native];
        }

        return [null, $native];
    }

    /** @return array{FunctionNode, NativeColor} */
    private function preparePerceptualHslProjection(
        FunctionNode $color,
        ?NativeColor $native,
    ): array {
        $alpha    = $this->converter->toAlpha($color);
        $native ??= $this->reader->readForConversion($color);

        $channels = $color instanceof ColorFunctionValue
            ? $this->unclampedComputedSrgbChannels(
                $native->space,
                $native->channels,
                $native->originSrgbChannels,
                false,
            )
            : $this->dartMath->convert($native->space, 'rgb', $native->channels);

        return [$this->converter->serializeAsUnclampedHsl(
            $channels[0] ?? 0.0,
            $channels[1] ?? 0.0,
            $channels[2] ?? 0.0,
            $alpha,
            true,
        ), $native];
    }

    private function buildHslOrHwbProjectionSyntax(
        float $r,
        float $g,
        float $b,
        float $alpha,
        string $space,
    ): FunctionNode {
        if ($space === 'hwb') {
            $max = max($r, $g, $b);
            $min = min($r, $g, $b);

            if (abs($max) < 1e-10 && abs($min) < 1e-10) {
                return $this->converter->serializeRgbResult(new RgbColor(0.0, 0.0, 0.0));
            }

            if (abs($max - 255.0) < 1e-10 && abs($min - 255.0) < 1e-10) {
                return $this->converter->serializeRgbResult(new RgbColor(255.0, 255.0, 255.0));
            }

        }

        return $this->converter->serializeAsUnclampedHsl($r, $g, $b, $alpha, true);
    }

    /** @param ChannelVector $channels */
    private function buildHwbProjectionSyntax(array $channels, float $alpha): FunctionNode
    {
        [$r, $g, $b] = $this->dartMath->hwbToSrgb(
            $channels[0] ?? 0.0,
            $channels[1] ?? 0.0,
            $channels[2] ?? 0.0,
        );

        $r *= 255.0;
        $g *= 255.0;
        $b *= 255.0;

        if (! $this->isByteRgbInGamut($r, $g, $b)) {
            return $this->converter->serializeAsUnclampedHsl($r, $g, $b, $alpha, true);
        }

        $byteRed   = (int) round($r);
        $byteGreen = (int) round($g);
        $byteBlue  = (int) round($b);

        $named = $this->literalSerializer->findNamedColor(
            $byteRed,
            $byteGreen,
            $byteBlue,
            $alpha,
        );

        if (in_array($named, ['black', 'white', 'transparent'], true)) {
            return new ColorFunctionValue(
                $this->converter->buildRgbFunctionNode($r, $g, $b, $alpha),
                'rgb',
                [$r, $g, $b],
                $alpha,
                literalRepresentation: $named,
            );
        }

        return $this->converter->serializeAsUnclampedHsl($r, $g, $b, $alpha, true);
    }

    private function buildRgbProjectionSyntax(
        AstNode $color,
        float $r,
        float $g,
        float $b,
        float $alpha,
    ): FunctionNode {
        if (! $this->isByteRgbInGamut($r, $g, $b)) {
            return $this->converter->serializeAsUnclampedHsl($r, $g, $b, $alpha, true);
        }

        if (! $color instanceof FunctionNode || $this->hasMissingChannelNode($color)) {
            $rgb = new RgbColor(r: $r, g: $g, b: $b, a: $alpha);
        } else {
            $rgb = $this->converter->toRgb($color);
        }

        return $this->converter->serializeByteRgb($rgb);
    }
}
