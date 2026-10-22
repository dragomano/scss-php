<?php

declare(strict_types=1);

namespace Bugo\SCSS\Builtins\Color\Conversion;

use Bugo\SCSS\Builtins\Color\Support\ColorArgumentParser;
use Bugo\SCSS\Builtins\Color\Support\ColorChannelDecoder;
use Bugo\SCSS\Builtins\Color\Support\ColorChannelSchema;
use Bugo\SCSS\Builtins\Color\Support\ColorFunctionArgumentList;
use Bugo\SCSS\Builtins\Color\Support\ColorModuleContext;
use Bugo\SCSS\Exceptions\MissingFunctionArgumentsException;
use Bugo\SCSS\Exceptions\UnsupportedColorSpaceException;
use Bugo\SCSS\Nodes\AstNode;
use Bugo\SCSS\Nodes\FunctionNode;
use Bugo\SCSS\Nodes\NumberNode;
use Bugo\SCSS\Runtime\ColorFunctionValue;
use Bugo\SCSS\Values\AstValueInspector;

use function array_slice;
use function count;
use function in_array;
use function strtolower;

use const M_PI;

final readonly class AstColorReader
{
    public function __construct(
        private ColorNodeConverter $converter,
        private ColorArgumentParser $parser,
        private ColorFunctionArgumentList $arguments,
        private ColorModuleContext $context,
    ) {}

    public static function readComputed(ColorFunctionValue $color): NativeColor
    {
        return new NativeColor(
            ColorChannelSchema::canonicalSpace($color->originColorSpace),
            $color->originChannels,
            $color->originAlpha,
            $color->originSrgbChannels,
        );
    }

    public function readForModification(AstNode $color, string $nativeSpace): NativeColor
    {
        if ($color instanceof ColorFunctionValue) {
            return self::readComputed($color);
        }

        if (! $color instanceof FunctionNode) {
            return $this->rgbColor($color, $nativeSpace);
        }

        [$nodes, $alphaNode] = $this->arguments->splitChannelsAndAlpha($this->arguments->expandArguments($color), false);

        $isColorFunction = strtolower($color->name) === 'color';

        if ($alphaNode === null && ! $isColorFunction && count($nodes) > 3) {
            $alphaNode = $nodes[3];
            $nodes     = array_slice($nodes, 0, 3);
        }

        $offset = $isColorFunction ? 1 : 0;
        $space  = $isColorFunction
            ? $this->converter->detectGenericColorSpace($color)
            : $nativeSpace;

        $types = ColorChannelSchema::SPACE_CHANNEL_TYPES[$space]
            ?? throw new UnsupportedColorSpaceException($space, $this->context->errorCtx('color'));

        $channels = [];

        for ($index = 0; $index < 3; $index++) {
            $node = $nodes[$offset + $index] ?? null;

            $channels[] = $node === null || AstValueInspector::isNoneKeyword($node)
                ? null : $this->modificationChannel($node, $types[$index]);
        }

        $alpha = $alphaNode === null ? 1.0 : (AstValueInspector::isNoneKeyword($alphaNode)
            ? null : $this->modificationChannel($alphaNode, 'alpha'));

        return new NativeColor(
            $nativeSpace,
            [$channels[0], $channels[1], $channels[2]],
            $alpha,
        );
    }

    public function readForConversion(AstNode $color): NativeColor
    {
        if ($color instanceof ColorFunctionValue) {
            return self::readComputed($color);
        }

        if (
            $color instanceof FunctionNode
            && ($native = $this->channelsForConversion($color)) !== null
        ) {
            [, $alphaNode] = $this->arguments->splitChannelsAndAlpha(
                $this->arguments->expandArguments($color),
                strtolower($color->name) !== 'color',
            );

            $alpha = $alphaNode !== null && AstValueInspector::isNoneKeyword($alphaNode)
                ? null : $this->converter->parseAlphaPublic($alphaNode, 'to-space');

            return new NativeColor(
                ColorChannelSchema::canonicalSpace($native[0]),
                $native[1],
                $alpha,
            );
        }

        return $this->rgbColor($color, 'rgb');
    }

    /** @return array{string, array{0: ?float, 1: ?float, 2: ?float}}|null */
    public function channelsForConversion(FunctionNode $color): ?array
    {
        if ($color instanceof ColorFunctionValue) {
            $native = self::readComputed($color);

            return [$native->space, $native->channels];
        }

        $space = match (strtolower($color->name)) {
            'rgb', 'rgba'     => 'rgb',
            'hsl', 'hsla'     => 'hsl',
            'hwb', 'hwba'     => 'hwb',
            'lab', 'laba'     => 'lab',
            'lch', 'lcha'     => 'lch',
            'oklab', 'oklaba' => 'oklab',
            'oklch', 'oklcha' => 'oklch',
            'color'           => 'color',
            default           => null,
        };

        if ($space === null) {
            return null;
        }

        [$nodes] = $this->arguments->splitChannelsAndAlpha(
            $this->arguments->expandArguments($color),
            false,
        );

        $offset = 0;

        if ($space === 'color') {
            $space = $this->converter->detectGenericColorSpace($color);

            if (
                ! in_array($space, ColorChannelSchema::GENERIC_COLOR_SPACES, true)
                && $space !== 'display-p3-linear'
            ) {
                return null;
            }

            $offset = 1;
        }

        $space = $space === 'xyz-d65' ? 'xyz' : $space;
        $types = ColorChannelSchema::SPACE_CHANNEL_TYPES[$space];

        return [
            $space === 'xyz' ? 'xyz-d65' : $space,
            [
                $this->conversionChannel($nodes[$offset] ?? null, $types[0]),
                $this->conversionChannel($nodes[$offset + 1] ?? null, $types[1]),
                $this->conversionChannel($nodes[$offset + 2] ?? null, $types[2]),
            ],
        ];
    }

    private function rgbColor(AstNode $color, string $space): NativeColor
    {
        $rgb = $this->converter->toRgb($color);

        return new NativeColor(
            $space,
            [$rgb->rValue(), $rgb->gValue(), $rgb->bValue()],
            $rgb->a,
        );
    }

    private function modificationChannel(AstNode $node, string $type): float
    {
        if (! $node instanceof NumberNode) {
            throw new MissingFunctionArgumentsException(
                $this->context->errorCtx('color'),
                'number arguments',
            );
        }

        return $type === 'hue'
            ? $this->parser->asHueAngle($node, 'color')
            : ColorChannelDecoder::decode((float) $node->value, $node->unit, $type);
    }

    private function conversionChannel(?AstNode $node, string $type): ?float
    {
        if (! $node instanceof NumberNode) {
            return null;
        }

        $value = (float) $node->value;
        $unit  = strtolower($node->unit ?? '');

        if ($type === 'hue') {
            return match ($unit) {
                '', 'deg' => $value,
                'rad'     => $value * 180.0 / M_PI,
                'grad'    => $value * 0.9,
                'turn'    => $value * 360.0,
                default   => null,
            };
        }

        if ($unit !== '' && $unit !== '%') {
            return null;
        }

        if ($unit === '') {
            return $value;
        }

        return match ($type) {
            'byte'     => $value * 255.0 / 100.0,
            'lab-ab'   => $value * 125.0 / 100.0,
            'lch-c'    => $value * 150.0 / 100.0,
            'oklab-ab' => $value * 0.4 / 100.0,
            'fraction01',
            'oklch-c'  => ColorChannelDecoder::decode($value, $unit, $type),
            'unit01'   => $value / 100.0,
            default    => $value,
        };
    }
}
