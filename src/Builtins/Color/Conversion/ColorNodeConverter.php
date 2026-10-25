<?php

declare(strict_types=1);

namespace Bugo\SCSS\Builtins\Color\Conversion;

use Bugo\Iris\Converters\ModelConverter;
use Bugo\Iris\Converters\SpaceConverter;
use Bugo\Iris\LiteralParser;
use Bugo\Iris\Serializers\LiteralSerializer;
use Bugo\Iris\Spaces\HslColor;
use Bugo\Iris\Spaces\HwbColor;
use Bugo\Iris\Spaces\LabColor;
use Bugo\Iris\Spaces\OklabColor;
use Bugo\Iris\Spaces\OklchColor;
use Bugo\Iris\Spaces\RgbColor;
use Bugo\Iris\Spaces\XyzColor;
use Bugo\SCSS\Builtins\Color\ColorAstParser;
use Bugo\SCSS\Builtins\Color\Support\ColorArgumentParser;
use Bugo\SCSS\Builtins\Color\Support\ColorChannelDecoder;
use Bugo\SCSS\Builtins\Color\Support\ColorChannelList;
use Bugo\SCSS\Builtins\Color\Support\ColorChannelSchema;
use Bugo\SCSS\Builtins\Color\Support\ColorCssChannels;
use Bugo\SCSS\Builtins\Color\Support\ColorFunctionArgumentList;
use Bugo\SCSS\Builtins\Color\Support\ColorModuleContext;
use Bugo\SCSS\Builtins\Color\Support\LchChannelData;
use Bugo\SCSS\Builtins\Color\Support\RgbChannelScale;
use Bugo\SCSS\Exceptions\DeferToCssFunctionException;
use Bugo\SCSS\Exceptions\MissingFunctionArgumentsException;
use Bugo\SCSS\Exceptions\UnsupportedColorValueException;
use Bugo\SCSS\Nodes\AstNode;
use Bugo\SCSS\Nodes\ColorNode;
use Bugo\SCSS\Nodes\FunctionNode;
use Bugo\SCSS\Nodes\ListNode;
use Bugo\SCSS\Nodes\NumberNode;
use Bugo\SCSS\Nodes\StringNode;
use Bugo\SCSS\Runtime\ColorFunctionValue;

use function abs;
use function in_array;
use function max;
use function round;
use function str_contains;
use function str_starts_with;
use function strtolower;
use function trim;

final readonly class ColorNodeConverter
{
    public function __construct(
        private ColorArgumentParser $argumentParser,
        private ColorFunctionArgumentList $arguments,
        private ColorAstParser $colorAstParser,
        private ColorModuleContext $context,
        private CssColorFunctionConverter $cssColorFunctionConverter,
        private LiteralParser $literalParser,
        private LiteralSerializer $literalSerializer,
        private ModelConverter $modelConverter,
        private SpaceConverter $spaceConverter,
        private DartColorMath $dartMath = new DartColorMath(),
    ) {}

    public function toRgb(AstNode $color): RgbColor
    {
        if ($color instanceof FunctionNode) {
            $rgba = $this->cssColorFunctionConverter->tryConvertToRgba($color);

            if ($rgba === null) {
                $this->throwUnsupportedFunction($color);
            }

            return new RgbColor(
                r: $rgba->rValue() * 255.0,
                g: $rgba->gValue() * 255.0,
                b: $rgba->bValue() * 255.0,
                a: $rgba->a,
            );
        }

        if (! ($color instanceof ColorNode || $color instanceof StringNode)) {
            throw new MissingFunctionArgumentsException(
                $this->context->errorCtx('color'),
                'color arguments',
            );
        }

        $parsed = $this->literalParser->toRgb($color->value);

        if ($parsed !== null) {
            return RgbChannelScale::toByte($parsed);
        }

        if ($color instanceof StringNode) {
            try {
                $parsedColor = $this->colorAstParser->parse($color->value);

                if ($parsedColor !== null) {
                    return $this->toRgb($parsedColor);
                }
            } catch (UnsupportedColorValueException $e) {
                $this->throwDeferredOrUnsupported($color, $e);
            }

            $this->throwDeferredOrUnsupported($color, null);
        }

        throw new UnsupportedColorValueException(strtolower($color->value));
    }

    public function toAlpha(AstNode $color): float
    {
        if ($color instanceof ColorFunctionValue) {
            return $color->originAlpha ?? 0.0;
        }

        if ($color instanceof FunctionNode) {
            $xyz = $this->toXyzD65WithAlpha($color);

            if ($xyz !== null) {
                return $xyz[1];
            }
        }

        return $this->toRgb($color)->a;
    }

    public function toXyzD65(FunctionNode $color): XyzColor
    {
        $xyz = $this->toXyzD65WithAlpha($color);

        if ($xyz === null) {
            $this->throwUnsupportedFunction($color);
        }

        return $xyz[0];
    }

    public function toXyzD50(FunctionNode $color): XyzColor
    {
        $xyz = $this->cssColorFunctionConverter->tryConvertToXyzD50($color);

        if ($xyz === null) {
            $this->throwUnsupportedFunction($color);
        }

        return $xyz[0];
    }

    /**
     * @return array{0: XyzColor, 1: float}|null
     */
    public function toXyzD65WithAlpha(FunctionNode $color): ?array
    {
        return $this->cssColorFunctionConverter->tryConvertToXyzD65($color);
    }

    public function toHsl(AstNode $color): HslColor
    {
        return $this->modelConverter->rgbToHslColor(
            RgbChannelScale::toNormalized($this->toRgb($color)),
        );
    }

    public function toHwb(AstNode $color): HwbColor
    {
        $rgb      = $this->toRgb($color);
        $channels = RgbChannelScale::toNormalizedChannels($rgb, 1.0);

        return new HwbColor(
            h: $this->spaceConverter->hueFromNormalizedRgb(
                $channels,
            ),
            w: $channels->min * 100.0,
            b: (1.0 - $channels->max) * 100.0,
            a: $rgb->a,
        );
    }

    public function parseColorString(string $value): FunctionNode|ColorNode|null
    {
        return $this->colorAstParser->parse($value);
    }

    public function detectNativeColorSpace(AstNode $color): string
    {
        if ($color instanceof ColorFunctionValue) {
            return ColorChannelSchema::canonicalSpace($color->originColorSpace);
        }

        if ($color instanceof FunctionNode) {
            return match (strtolower($color->name)) {
                'rgb', 'rgba'     => 'rgb',
                'hwb', 'hwba'     => 'hwb',
                'lab', 'laba'     => 'lab',
                'lch', 'lcha'     => 'lch',
                'oklab', 'oklaba' => 'oklab',
                'oklch', 'oklcha' => 'oklch',
                'color'           => $this->detectGenericColorSpace($color),
                default           => 'hsl',
            };
        }

        return 'rgb';
    }

    public function detectGenericColorSpace(FunctionNode $color): string
    {
        $spaceNode = $this->arguments->expandArguments($color)[0] ?? null;

        if (! ($spaceNode instanceof StringNode)) {
            return 'srgb';
        }

        return match (strtolower($spaceNode->value)) {
            'xyz-d65' => 'xyz',
            default   => strtolower($spaceNode->value),
        };
    }

    /**
     * @return array<int, AstNode>
     */
    public function extractChannelNodes(FunctionNode $fn): array
    {
        [$channels] = $this->extractRawChannels($fn);

        return $channels;
    }

    public function isLegacyColor(AstNode $color): bool
    {
        if ($color instanceof ColorFunctionValue) {
            return in_array($this->detectNativeColorSpace($color), ['rgb', 'hsl', 'hwb'], true);
        }

        if ($color instanceof ColorNode) {
            return true;
        }

        if ($color instanceof FunctionNode) {
            return in_array(strtolower($color->name), ['rgb', 'rgba', 'hsl', 'hsla', 'hwb'], true);
        }

        if ($color instanceof StringNode) {
            $value = strtolower(trim($color->value));

            if (str_starts_with($value, '#') || ! str_contains($value, '(')) {
                return true;
            }

            foreach (['rgb(', 'rgba(', 'hsl(', 'hsla(', 'hwb('] as $prefix) {
                if (str_starts_with($value, $prefix)) {
                    return true;
                }
            }

            return false;
        }

        return false;
    }

    public function extractOklchMixData(AstNode $color, string $context): LchChannelData
    {
        if ($color instanceof FunctionNode && strtolower($color->name) === 'oklch') {
            [$channels, $alpha] = $this->extractRawChannels($color);

            $lightnessMissing = $this->isMissing($channels[0] ?? null);
            $chromaMissing    = $this->isMissing($channels[1] ?? null);
            $hueMissing       = $this->isMissing($channels[2] ?? null);

            return new LchChannelData(
                $lightnessMissing ? 0.0 : $this->parseLightness($channels[0] ?? null, $context),
                $chromaMissing ? 0.0 : $this->parseChroma($channels[1] ?? null, $context),
                $hueMissing ? 0.0 : $this->parseHue($channels[2] ?? null, $context),
                $this->parseAlpha($alpha, $context),
                $lightnessMissing,
                $chromaMissing,
                $hueMissing,
            );
        }

        $oklch = $this->spaceConverter->rgbToOklch(
            RgbChannelScale::toNormalized($this->toRgb($color)),
        );

        return new LchChannelData(
            $oklch->lValue(),
            $oklch->cValue(),
            $oklch->hValue(),
            $oklch->a,
        );
    }

    public function fromRgb(RgbColor $rgb): ColorNode
    {
        return new ColorNode(
            $this->literalSerializer->serialize(RgbChannelScale::toNormalized($rgb)),
        );
    }

    public function serializeRgbResult(RgbColor $rgb): ColorFunctionValue
    {
        $channels = [$rgb->rValue(), $rgb->gValue(), $rgb->bValue()];

        // When values are out of gamut, serialize as unclamped HSL
        $outOfGamut = $rgb->r < 0.0 || $rgb->r > 255.0
            || $rgb->g < 0.0 || $rgb->g > 255.0
            || $rgb->b < 0.0 || $rgb->b > 255.0;

        if ($outOfGamut) {
            return new ColorFunctionValue(
                $this->serializeAsUnclampedHsl(
                    $rgb->rValue(),
                    $rgb->gValue(),
                    $rgb->bValue(),
                    $rgb->a,
                ),
                'rgb',
                $channels,
                $rgb->a,
            );
        }

        $hasFractionalChannels = abs($rgb->rValue() - round($rgb->rValue())) > 0.0000001
            || abs($rgb->gValue() - round($rgb->gValue())) > 0.0000001
            || abs($rgb->bValue() - round($rgb->bValue())) > 0.0000001;

        if (! $hasFractionalChannels && abs($rgb->a - 1.0) < 0.0000001) {
            return new ColorFunctionValue(
                new FunctionNode('rgb', [
                    new NumberNode($rgb->rValue(), ''),
                    new NumberNode($rgb->gValue(), ''),
                    new NumberNode($rgb->bValue(), ''),
                    new NumberNode($rgb->a),
                ]),
                'rgb',
                $channels,
                $rgb->a,
                literalRepresentation: $this->fromRgb($rgb)->value,
            );
        }

        if ($hasFractionalChannels) {
            [$redPercent, $greenPercent, $bluePercent] = ColorCssChannels::rgbPercentages($channels);

            $r = new NumberNode(
                (float) $this->spaceConverter->trimFloat(
                    $redPercent,
                    10,
                ),
                '%',
            );

            $g = new NumberNode(
                (float) $this->spaceConverter->trimFloat(
                    $greenPercent,
                    10,
                ),
                '%',
            );

            $b = new NumberNode(
                (float) $this->spaceConverter->trimFloat(
                    $bluePercent,
                    10,
                ),
                '%',
            );
        } else {
            $r = new NumberNode(
                (float) $this->spaceConverter->trimFloat(
                    $this->spaceConverter->clamp($rgb->r, 255.0),
                    10,
                ),
            );

            $g = new NumberNode(
                (float) $this->spaceConverter->trimFloat(
                    $this->spaceConverter->clamp($rgb->g, 255.0),
                    10,
                ),
            );

            $b = new NumberNode(
                (float) $this->spaceConverter->trimFloat(
                    $this->spaceConverter->clamp($rgb->b, 255.0),
                    10,
                ),
            );
        }

        if (abs($rgb->a - 1.0) < 0.0000001) {
            return new ColorFunctionValue(
                new FunctionNode('rgb', [$r, $g, $b]),
                'rgb',
                $channels,
                $rgb->a,
            );
        }

        $alpha = new NumberNode(
            (float) $this->spaceConverter->trimFloat(
                $this->spaceConverter->clamp($rgb->a, 1.0),
                10,
            ),
        );

        return new ColorFunctionValue(
            new FunctionNode('rgba', [$r, $g, $b, $alpha]),
            'rgb',
            $channels,
            $rgb->a,
        );
    }

    public function serializeByteRgb(RgbColor $byteRgb): ColorFunctionValue
    {
        $hasFractional = ! $this->dartMath->fuzzyIsInt($byteRgb->rValue())
            || ! $this->dartMath->fuzzyIsInt($byteRgb->gValue())
            || ! $this->dartMath->fuzzyIsInt($byteRgb->bValue())
            || abs($byteRgb->a - 1.0) > 0.0000001;

        $inGamut = ($byteRgb->rValue() > 0.0 || $this->dartMath->fuzzyEquals($byteRgb->rValue(), 0.0))
            && ($byteRgb->rValue() < 255.0 || $this->dartMath->fuzzyEquals($byteRgb->rValue(), 255.0))
            && ($byteRgb->gValue() > 0.0 || $this->dartMath->fuzzyEquals($byteRgb->gValue(), 0.0))
            && ($byteRgb->gValue() < 255.0 || $this->dartMath->fuzzyEquals($byteRgb->gValue(), 255.0))
            && ($byteRgb->bValue() > 0.0 || $this->dartMath->fuzzyEquals($byteRgb->bValue(), 0.0))
            && ($byteRgb->bValue() < 255.0 || $this->dartMath->fuzzyEquals($byteRgb->bValue(), 255.0));

        if (! $hasFractional && $inGamut) {
            return $this->serializeRgbResult(new RgbColor(
                r: round($byteRgb->rValue()),
                g: round($byteRgb->gValue()),
                b: round($byteRgb->bValue()),
                a: $byteRgb->a,
            ));
        }

        return $this->serializeAsFloatRgb(new RgbColor(
            r: $byteRgb->rValue() / 255.0,
            g: $byteRgb->gValue() / 255.0,
            b: $byteRgb->bValue() / 255.0,
            a: $byteRgb->a,
        ));
    }

    public function serializeAsFloatRgb(RgbColor $rgb): ColorFunctionValue
    {
        return $this->buildRgbFunctionNode(
            $rgb->rValue() * 255.0,
            $rgb->gValue() * 255.0,
            $rgb->bValue() * 255.0,
            $rgb->a,
        );
    }

    public function serializeAsOklchString(
        OklchColor $oklch,
        bool $zeroChromaAsPercent = false,
    ): FunctionNode {
        $c = $zeroChromaAsPercent && $oklch->cValue() <= 0.0
            ? new NumberNode(0, '%')
            : new NumberNode($oklch->cValue());

        return $this->buildFunctionalColorNode('oklch', [
            new NumberNode($oklch->lValue(), '%'),
            $c,
            new NumberNode($oklch->hValue(), 'deg'),
        ], $oklch->a);
    }

    /**
     * @param array{l: float|null, c: float|null, h: float|null, a: float} $channels
     */
    public function buildOklchColorNodeWithNone(array $channels): FunctionNode
    {
        $lNode = $channels['l'] !== null
            ? new NumberNode($channels['l'], '%')
            : new StringNode('none');

        $cNode = $channels['c'] !== null
            ? new NumberNode($channels['c'])
            : new StringNode('none');

        $hNode = $channels['h'] !== null
            ? new NumberNode($channels['h'], 'deg')
            : new StringNode('none');

        return $this->buildFunctionalColorNode(
            'oklch',
            [$lNode, $cNode, $hNode],
            $channels['a'],
        );
    }

    public function buildLabColorNode(LabColor $lab): FunctionNode
    {
        return $this->buildFunctionalColorNode('lab', [
            new NumberNode($lab->lValue(), '%'),
            new NumberNode($lab->aValue()),
            new NumberNode($lab->bValue()),
        ], $lab->alpha);
    }

    public function buildOklabColorNode(OklabColor $oklab): FunctionNode
    {
        return $this->buildFunctionalColorNode('oklab', [
            new NumberNode($oklab->lValue(), '%'),
            new NumberNode($oklab->aValue()),
            new NumberNode($oklab->bValue()),
        ], $oklab->alpha);
    }

    /** @param array{0: ?float, 1: ?float, 2: ?float} $channels */
    public function buildGenericColorFunctionNode(
        string $space,
        array $channels,
        float $alpha,
    ): FunctionNode {
        return $this->buildFunctionalColorNode('color', [
            new StringNode($space),
            $channels[0] === null ? new StringNode('none') : new NumberNode($channels[0]),
            $channels[1] === null ? new StringNode('none') : new NumberNode($channels[1]),
            $channels[2] === null ? new StringNode('none') : new NumberNode($channels[2]),
        ], $alpha);
    }

    public function buildHslFunctionNode(
        float $hue,
        float $saturation,
        float $lightness,
        float $alpha,
        bool $isLiteral = false,
    ): FunctionNode {
        $hue = $this->spaceConverter->normalizeHue($hue);

        $arguments = [
            new NumberNode($hue, null, $isLiteral),
            new NumberNode($saturation, '%', $isLiteral),
            new NumberNode($lightness, '%', $isLiteral),
        ];

        $syntax = abs($alpha - 1.0) >= 0.000001
            ? new FunctionNode(
                'hsla',
                [$arguments[0], $arguments[1], $arguments[2], $this->buildAlphaNode($alpha)],
            )
            : new FunctionNode('hsl', $arguments);

        return new ColorFunctionValue($syntax, 'hsl', [$hue, $saturation, $lightness], $alpha);
    }

    public function serializeAsUnclampedHsl(
        float $r,
        float $g,
        float $b,
        float $alpha,
        bool $round = false,
    ): FunctionNode {
        // Normalize 0-255 input to 0-1 range for HSL math
        [$h, $s, $l] = $this->dartMath->srgbToHsl($r / 255.0, $g / 255.0, $b / 255.0);

        $h = $this->spaceConverter->normalizeHue($h);

        $trimFloat = fn(float $value): float => (float) $this->spaceConverter->trimFloat($value, 10);

        $arguments = [
            new NumberNode($round ? $trimFloat($h) : $h, null, false),
            new NumberNode($round ? $trimFloat($s) : $s, '%', false),
            new NumberNode($round ? $trimFloat($l) : $l, '%', false),
        ];

        if (abs($alpha - 1.0) >= 0.000001) {
            return new FunctionNode(
                'hsla',
                [$arguments[0], $arguments[1], $arguments[2], $this->buildAlphaNode($alpha)],
            );
        }

        return new FunctionNode('hsl', $arguments);
    }

    public function buildRgbFunctionNode(
        float $red,
        float $green,
        float $blue,
        float $alpha,
    ): ColorFunctionValue {
        $hasNonInteger = abs($red - round($red)) > 0.0000001
            || abs($green - round($green)) > 0.0000001
            || abs($blue - round($blue)) > 0.0000001;

        if ($hasNonInteger) {
            [$redPercent, $greenPercent, $bluePercent] = ColorCssChannels::rgbPercentages([$red, $green, $blue]);
            
            $r = new NumberNode($redPercent, '%');
            $g = new NumberNode($greenPercent, '%');
            $b = new NumberNode($bluePercent, '%');
        } else {
            $r = new NumberNode($red);
            $g = new NumberNode($green);
            $b = new NumberNode($blue);
        }

        $syntax = abs($alpha - 1.0) >= 0.000001
            ? new FunctionNode('rgba', [$r, $g, $b, new NumberNode($alpha)])
            : new FunctionNode('rgb', [$r, $g, $b]);

        return new ColorFunctionValue($syntax, 'rgb', [$red, $green, $blue], $alpha);
    }

    /** @param list<AstNode> $channels */
    public function buildFunctionalColorNode(
        string $name,
        array $channels,
        float $alpha,
    ): FunctionNode {
        return new FunctionNode(
            $name,
            [new ListNode($this->appendSlashAlphaTail($channels, $alpha), 'space')],
        );
    }

    /**
     * @param list<AstNode> $channels
     * @return list<AstNode>
     */
    public function appendSlashAlphaTail(array $channels, float $alpha): array
    {
        if ($alpha >= 1.0) {
            return $channels;
        }

        $channels[] = new StringNode('/');
        $channels[] = $this->buildAlphaNode($alpha);

        return $channels;
    }

    /**
     * @param array{0: ?float, 1: ?float, 2: ?float} $channels null = missing channel
     */
    public function buildModernRgbFunctionNode(array $channels, ?float $alpha): FunctionNode
    {
        $nodes = [];

        foreach ($channels as $channel) {
            $nodes[] = $channel === null ? new StringNode('none') : new NumberNode($channel);
        }

        return new FunctionNode(
            'rgb',
            [new ListNode($this->appendModernAlphaTail($nodes, $alpha), 'space')],
        );
    }

    /**
     * @param array{0: ?float, 1: ?float, 2: ?float} $channels null = missing channel
     */
    public function buildModernHslFunctionNode(array $channels, ?float $alpha): FunctionNode
    {
        [$hue, $saturation, $lightness] = $channels;

        $nodes = [
            $hue === null
                ? new StringNode('none')
                : new NumberNode($this->spaceConverter->normalizeHue($hue), 'deg'),
            $saturation === null
                ? new StringNode('none')
                : new NumberNode(ColorChannelDecoder::normalizeHslSaturation($saturation), '%'),
            $lightness === null
                ? new StringNode('none')
                : new NumberNode($lightness, '%'),
        ];

        return new FunctionNode(
            'hsl',
            [new ListNode($this->appendModernAlphaTail($nodes, $alpha), 'space')],
        );
    }

    public function buildAlphaNode(float $alpha): NumberNode
    {
        return new NumberNode($alpha);
    }

    public function parseAlphaPublic(?AstNode $node, string $context): float
    {
        return $this->parseAlpha($node, $context);
    }

    /**
     * @param array{l: float|null, a: float|null, b: float|null, alpha: float} $channels
     */
    public function buildOklabColorNodeWithNone(array $channels): FunctionNode
    {
        return $this->buildLabFamilyColorNodeWithNone('oklab', $channels);
    }

    /**
     * @param array{l: float|null, a: float|null, b: float|null, alpha: float} $channels
     */
    public function buildLabColorNodeWithNone(array $channels): FunctionNode
    {
        return $this->buildLabFamilyColorNodeWithNone('lab', $channels);
    }

    /**
     * @param array{l: float|null, a: float|null, b: float|null, alpha: float} $channels
     */
    private function buildLabFamilyColorNodeWithNone(
        string $space,
        array $channels,
    ): FunctionNode {
        $lNode = $channels['l'] !== null
            ? new NumberNode($channels['l'], '%')
            : new StringNode('none');

        $aNode = $channels['a'] !== null
            ? new NumberNode($channels['a'])
            : new StringNode('none');

        $bNode = $channels['b'] !== null
            ? new NumberNode($channels['b'])
            : new StringNode('none');

        return $this->buildFunctionalColorNode(
            $space,
            [$lNode, $aNode, $bNode],
            $channels['alpha'],
        );
    }

    public function buildLchColorNodeWithNone(
        ?float $l,
        ?float $c,
        ?float $h,
        float $alpha,
    ): FunctionNode {
        $lNode = $l !== null
            ? new NumberNode($l, '%')
            : new StringNode('none');

        $cNode = $c !== null
            ? new NumberNode($c)
            : new StringNode('none');

        $hNode = $h !== null
            ? new NumberNode($h, 'deg')
            : new StringNode('none');

        return $this->buildFunctionalColorNode('lch', [$lNode, $cNode, $hNode], $alpha);
    }

    private function throwUnsupportedFunction(FunctionNode $color): never
    {
        $errorValue = strtolower($color->name) === 'color'
            ? $this->detectGenericColorSpace($color)
            : $color->name;

        throw new UnsupportedColorValueException($errorValue);
    }

    private function throwDeferredOrUnsupported(
        StringNode $color,
        ?UnsupportedColorValueException $previous,
    ): never {
        if (! $color->quoted && str_contains($color->value, '(')) {
            throw new DeferToCssFunctionException(
                $this->context->errorCtx('color') . ' should be emitted as a CSS function.',
                0,
                $previous,
            );
        }

        throw $previous ?? new UnsupportedColorValueException(strtolower($color->value));
    }

    /**
     * @param list<AstNode> $nodes
     * @return list<AstNode>
     */
    private function appendModernAlphaTail(array $nodes, ?float $alpha): array
    {
        if ($alpha === null) {
            $nodes[] = new StringNode('/');
            $nodes[] = new StringNode('none');

            return $nodes;
        }

        if ($alpha < 1.0) {
            $nodes[] = new StringNode('/');
            $nodes[] = $this->buildAlphaNode($alpha);
        }

        return $nodes;
    }

    /**
     * @return array{0: array<int, AstNode>, 1: ?AstNode}
     */
    private function extractRawChannels(FunctionNode $color): array
    {
        return $this->arguments->splitChannelsAndAlpha(
            $this->arguments->expandArguments($color),
            false,
        );
    }

    private function parseLightness(?AstNode $node, string $context): float
    {
        return $this->argumentParser->asPercentage($node, $context);
    }

    private function parseChroma(?AstNode $node, string $context): float
    {
        return max(
            0.0,
            $this->argumentParser->asAbsoluteChannel($node, $context, 0.4),
        );
    }

    private function parseHue(?AstNode $node, string $context): float
    {
        return $this->argumentParser->normalizeHue(
            $this->argumentParser->asHueAngle($node, $context),
        );
    }

    private function parseAlpha(?AstNode $node, string $context): float
    {
        if ($node === null) {
            return 1.0;
        }

        if ($this->isMissing($node)) {
            return 0.0;
        }

        return ColorChannelDecoder::clamp(
            $this->argumentParser->asNumber($node, $context),
            1.0,
        );
    }

    private function isMissing(?AstNode $node): bool
    {
        return $node !== null && ColorChannelList::isMissingChannelNode($node);
    }
}
