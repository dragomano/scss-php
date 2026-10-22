<?php

declare(strict_types=1);

namespace Bugo\SCSS\Builtins\Color\Operations;

use Bugo\SCSS\Builtins\Color\Conversion\AstColorReader;
use Bugo\SCSS\Builtins\Color\Conversion\ColorNodeConverter;
use Bugo\SCSS\Builtins\Color\Support\ColorArgumentParser;
use Bugo\SCSS\Builtins\Color\Support\ColorChannelList;
use Bugo\SCSS\Builtins\Color\Support\ColorChannelSchema;
use Bugo\SCSS\Builtins\Color\Support\ColorModificationArguments;
use Bugo\SCSS\Builtins\Color\Support\ColorModuleContext;
use Bugo\SCSS\Builtins\Color\Support\ColorResultBuilder;
use Bugo\SCSS\Builtins\Color\Support\ColorValueFormatter;
use Bugo\SCSS\Exceptions\DeferToCssFunctionException;
use Bugo\SCSS\Exceptions\InvalidColorChannelsException;
use Bugo\SCSS\Exceptions\MissingFunctionArgumentsException;
use Bugo\SCSS\Nodes\AstNode;
use Bugo\SCSS\Nodes\BooleanNode;
use Bugo\SCSS\Nodes\FunctionNode;
use Bugo\SCSS\Nodes\ListNode;
use Bugo\SCSS\Nodes\NullNode;
use Bugo\SCSS\Nodes\NumberNode;
use Bugo\SCSS\Nodes\StringNode;
use Bugo\SCSS\Runtime\BuiltinCallContext;
use Bugo\SCSS\Runtime\ColorFunctionValue;
use Bugo\SCSS\Values\ColorComparison;
use Bugo\SCSS\Values\ColorInverter;
use Bugo\SCSS\Values\ColorMixer;
use Bugo\SCSS\Values\ColorModifier;
use Bugo\SCSS\Values\LegacyColorModifier;

use function array_keys;
use function count;
use function explode;
use function sprintf;
use function strtolower;
use function trim;

final readonly class ColorFunctionEvaluator
{
    public function __construct(
        private ColorArgumentParser $argumentParser,
        private ColorModuleContext $context,
        private ColorValueFormatter $formatter,
        private ColorNodeConverter $converter,
        private AstColorReader $reader,
        private LegacyColorModifier $legacyModifier,
        private ColorResultBuilder $resultBuilder,
        private ColorInverter $inverter,
        private ColorMixer $mixer,
        private ColorModifier $modifier,
    ) {}

    /**
     * @param array<int, AstNode> $positional
     * @param array<string, AstNode> $named
     */
    public function scaleColor(array $positional, array $named): AstNode
    {
        return $this->applyColorOperation(
            ColorArgumentParser::requireColorValue($positional, $this->context->errorCtx('scale-color')),
            $named,
            'scale-color',
            'scale',
        );
    }

    /**
     * @param array<int, AstNode> $positional
     * @param array<string, AstNode> $named
     */
    public function adjustColor(array $positional, array $named, string $context = 'adjust-color'): AstNode
    {
        return $this->applyColorOperation(
            ColorArgumentParser::requireColorValue($positional, $this->context->errorCtx($context)),
            $named,
            $context,
            'adjust',
        );
    }

    /**
     * @param array<int, AstNode> $positional
     * @param array<string, AstNode> $named
     */
    public function changeColor(array $positional, array $named): AstNode
    {
        return $this->applyColorOperation(
            ColorArgumentParser::requireColorValue($positional, $this->context->errorCtx('change-color')),
            $named,
            'change-color',
            'change',
        );
    }

    /**
     * @param array<int, AstNode> $positional
     * @param array<string, AstNode> $named
     */
    public function same(array $positional, array $named = []): BooleanNode
    {
        if (! isset($positional[0]) && isset($named['color1'])) {
            $positional[0] = $named['color1'];
        }

        if (! isset($positional[1]) && isset($named['color2'])) {
            $positional[1] = $named['color2'];
        }

        $left  = $this->converter->toRgb($this->argumentParser->requireColor($positional, 0, 'same'));
        $right = $this->converter->toRgb($this->argumentParser->requireColor($positional, 1, 'same'));

        return new BooleanNode(ColorComparison::sameRgba(
            [$left->rValue(), $left->gValue(), $left->bValue(), $left->a],
            [$right->rValue(), $right->gValue(), $right->bValue(), $right->a],
        ));
    }

    /**
     * @param array<int, AstNode> $positional
     * @param array<string, AstNode> $named
     */
    public function invert(array $positional, array $named): AstNode
    {
        $color = $this->argumentParser->requireColorOrDefer($positional, 'invert');

        $spaceNode = $named['space'] ?? null;

        $space = $spaceNode === null
            ? null
            : $this->argumentParser->asString($spaceNode, 'invert');

        if ($spaceNode instanceof StringNode && $spaceNode->quoted) {
            throw InvalidColorChannelsException::quotedSpace();
        }

        $weightNode = $named['weight'] ?? ($positional[1] ?? new NumberNode(100));

        $weight = $weightNode instanceof NumberNode
            ? (float) $weightNode->value
            : $this->argumentParser->asPercentage($weightNode, 'invert');

        $source = ColorChannelSchema::canonicalSpace($this->converter->detectNativeColorSpace($color));
        $native = $this->reader->readForModification($color, $source);

        [$channels, $alpha, $changed] = $this->inverter->invert(
            $source,
            [$native->channels[0], $native->channels[1], $native->channels[2]],
            $native->alpha,
            $weight,
            $space,
            $native->originSrgbChannels,
        );

        if (! $changed) {
            return $color;
        }

        return $this->resultBuilder->build(
            $source,
            $channels,
            $alpha,
            preserveNonFinite: true,
        );
    }

    /** @param array<int, AstNode> $positional */
    public function adjustHue(array $positional, ?BuiltinCallContext $context): AstNode
    {
        $color   = $this->argumentParser->requireColorOrDefer($positional, 'adjust-hue');
        $degrees = $this->argumentParser->asHueAngle($positional[1] ?? null, 'adjust-hue');

        if ($context !== null && $context->logWarning !== null) {
            $this->context->warn(
                $context,
                $this->formatColorAdjustHint($color, 'hue', $this->formatter->formatDegrees($degrees)),
            );
        }

        if ($this->converter->isLegacyColor($color)) {
            return $this->adjustLegacyChannel($color, 'hue', $degrees);
        }

        return $this->adjustColor([$color], ['hue' => new NumberNode($degrees)], 'adjust-hue');
    }

    /** @param array<int, AstNode> $positional */
    public function adjustAlphaChannel(
        array $positional,
        int $direction,
        string $context,
        ?BuiltinCallContext $callContext,
    ): AstNode {
        $color  = $this->argumentParser->requireColor($positional, 0, $context);
        $amount = $this->argumentParser->asNumber($positional[1] ?? null, $context) * (float) $direction;

        if ($callContext !== null && $callContext->logWarning !== null) {
            $this->context->warn(
                $callContext,
                $this->buildScaleSuggestion($color, 'alpha', $direction, $amount) . ', or '
                . $this->formatColorAdjustHint($color, 'alpha', $this->formatter->formatSignedNumber($amount)),
                true,
            );
        }

        if ($this->converter->isLegacyColor($color)) {
            return $this->adjustLegacyChannel($color, 'alpha', $amount);
        }

        return $this->adjustColor([$color], ['alpha' => new NumberNode($amount)], $context);
    }

    /** @param array<int, AstNode> $positional */
    public function adjustColorChannelByPercent(
        array $positional,
        string $channel,
        int $direction,
        string $context,
        bool $allowCssDefer = false,
        ?BuiltinCallContext $callContext = null,
    ): AstNode {
        if ($allowCssDefer && ! isset($positional[0]) && isset($positional[1])) {
            return new FunctionNode($context, [$positional[1]]);
        }

        if (
            $allowCssDefer
            && ! isset($positional[1])
            && isset($positional[0])
            && ColorChannelList::isSpecialNumberNode($positional[0])
        ) {
            throw new DeferToCssFunctionException(
                $this->argumentParser->callRef($context) . ' should be emitted as a CSS function.',
            );
        }

        $color = $allowCssDefer
            ? $this->argumentParser->requireColorOrDefer($positional, $context)
            : $this->argumentParser->requireColor($positional, 0, $context);

        $amount = $this->argumentParser->asPercentage($positional[1] ?? null, $context) * (float) $direction;

        if ($callContext !== null && $callContext->logWarning !== null) {
            $this->context->warn(
                $callContext,
                $this->buildScaleSuggestion($color, $channel, $direction, $amount) . ', or '
                . $this->formatColorAdjustHint($color, $channel, $this->formatter->formatSignedPercentage($amount)),
                true,
            );
        }

        if (
            ($channel === 'lightness' || $channel === 'saturation')
            && $this->converter->isLegacyColor($color)
        ) {
            return $this->adjustLegacyChannel($color, $channel, $amount);
        }

        return $this->adjustColor(
            [$color],
            [$channel => new NumberNode($amount, '%')],
            $context,
        );
    }


    /**
     * @param array<int, AstNode> $positional
     * @param array<string, AstNode> $named
     */
    public function complement(array $positional, array $named = []): AstNode
    {
        $color     = $this->argumentParser->requireColorOrDefer($positional, 'complement');
        $spaceNode = $named['space'] ?? ($positional[1] ?? null);
        $space     = $spaceNode === null
            ? null
            : strtolower($this->argumentParser->asString($spaceNode, 'complement'));

        $arguments = ['hue' => new NumberNode(180)];

        if ($space !== null) {
            $arguments['space'] = new StringNode($space);
        }

        return $this->applyColorOperation(
            $color,
            $arguments,
            'complement',
            'adjust',
        );
    }

    /** @param array<int, AstNode> $positional */
    public function grayscale(array $positional): AstNode
    {
        $color = $this->argumentParser->requireColorOrDefer($positional, 'grayscale');

        $named = $this->converter->isLegacyColor($color)
            ? ['saturation' => new NumberNode(0, '%'), 'space' => new StringNode('hsl')]
            : ['chroma' => new NumberNode(0), 'space' => new StringNode('oklch')];

        return $this->applyColorOperation($color, $named, 'grayscale', 'change');
    }

    /**
     * @param array<int, AstNode> $positional
     * @param array<string, AstNode> $named
     */
    public function mix(array $positional, array $named): AstNode
    {
        $color1 = $positional[0]
            ?? $named['color1']
            ?? throw MissingFunctionArgumentsException::required($this->context->errorCtx('mix'), 'color');
        $color2 = $positional[1]
            ?? $named['color2']
            ?? throw MissingFunctionArgumentsException::required($this->context->errorCtx('mix'), 'color');

        $color1 = ColorArgumentParser::requireColorValue(
            [$color1],
            $this->context->errorCtx('mix'),
        );

        $color2 = ColorArgumentParser::requireColorValue(
            [$color2],
            $this->context->errorCtx('mix'),
        );

        $weightNode = $named['weight'] ?? ($positional[2] ?? new NumberNode(50));
        $methodNode = $named['method'] ?? ($positional[3] ?? null);
        $explicit   = $methodNode !== null && ! $methodNode instanceof NullNode;

        ['space' => $space, 'hue' => $hue] = $explicit
            ? $this->resolveMixMethod($methodNode)
            : ['space' => null, 'hue' => null];

        $weight = $weightNode instanceof NumberNode
            ? (float) $weightNode->value
            : $this->argumentParser->asPercentage($weightNode, 'mix');

        $firstSpace  = $this->converter->detectNativeColorSpace($color1);
        $secondSpace = $this->converter->detectNativeColorSpace($color2);

        $first = $this->reader->readForModification(
            $color1,
            ColorChannelSchema::canonicalSpace($firstSpace),
        );

        $second = $this->reader->readForModification(
            $color2,
            ColorChannelSchema::canonicalSpace($secondSpace),
        );

        [$resultSpace, $channels, $alpha, $selected] = $this->mixer->mix(
            $firstSpace,
            [$first->channels[0], $first->channels[1], $first->channels[2]],
            $first->alpha,
            $secondSpace,
            [$second->channels[0], $second->channels[1], $second->channels[2]],
            $second->alpha,
            $weight,
            $space,
            $hue,
            $first->originSrgbChannels,
            $second->originSrgbChannels,
        );

        return match ($selected) {
            true  => $color1,
            false => $color2,
            null  => $explicit
                ? $this->resultBuilder->build($resultSpace, $channels, $alpha, normalizeChannels: false)
                : $this->resultBuilder->buildLegacyRgb($channels, $alpha, legacyMix: true),
        };
    }

    /**
     * @param array<string, AstNode> $named
     */
    private function applyColorOperation(
        AstNode $color,
        array $named,
        string $context,
        string $mode,
    ): AstNode {
        $requestedSpace = null;

        if (isset($named['space'])) {
            $requestedSpace = ColorModificationArguments::space(
                $named['space'],
                $this->context->errorCtx($context),
            );

            unset($named['space']);
        }

        $nativeSpace = $this->converter->detectNativeColorSpace($color);
        $targetSpace = $this->modifier->resolveSpace(
            $nativeSpace,
            array_keys($named),
            $requestedSpace,
            $context,
        );

        $provided = ColorModificationArguments::parse(
            $named,
            $targetSpace,
            $mode,
            $this->context->errorCtx('color'),
        );

        $native = $this->reader->readForModification($color, $nativeSpace);

        [$channels, $alpha] = $this->modifier->modify(
            $nativeSpace,
            [$native->channels[0], $native->channels[1], $native->channels[2]],
            $native->alpha,
            $provided,
            $mode,
            $requestedSpace,
            $native->originSrgbChannels,
        );

        if (
            $provided === []
            && $targetSpace === $nativeSpace
            && $channels === $native->channels
            && $alpha === $native->alpha
        ) {
            return $color;
        }

        return $this->resultBuilder->build(
            $nativeSpace,
            $channels,
            $alpha,
            normalizeChannels: false,
        );
    }

    private function adjustLegacyChannel(
        AstNode $color,
        string $channel,
        float $amount,
    ): ColorFunctionValue {
        $space  = $this->converter->detectNativeColorSpace($color);
        $native = $this->reader->readForModification($color, $space);

        [$channels, $alpha] = $this->legacyModifier->adjust(
            $space,
            [$native->channels[0], $native->channels[1], $native->channels[2]],
            $native->alpha,
            $channel,
            $amount,
            $native->originSrgbChannels,
        );

        return $space === 'rgb'
            ? $this->resultBuilder->buildLegacyRgb($channels, $alpha, $channel !== 'alpha')
            : $this->resultBuilder->build($space, $channels, $alpha);
    }

    private function formatColorAdjustHint(
        AstNode $color,
        string $channel,
        string $formattedAmount,
    ): string {
        return $this->formatColorFunctionHint(
            'color.adjust',
            $color,
            $channel,
            $formattedAmount,
        );
    }

    private function formatColorFunctionHint(
        string $function,
        AstNode $color,
        string $channel,
        string $formattedAmount,
    ): string {
        return sprintf(
            '%s(%s, $%s: %s)',
            $function,
            $this->formatter->describeValue($color),
            $channel,
            $formattedAmount,
        );
    }

    private function buildScaleSuggestion(
        AstNode $color,
        string $channel,
        int $direction,
        float $amount,
    ): string {
        $max = $channel === 'alpha' ? 1.0 : 100.0;

        $current = match ($channel) {
            'lightness'  => $this->converter->toHsl($color)->lValue(),
            'saturation' => $this->converter->toHsl($color)->sValue(),
            default      => $channel === 'alpha' ? $this->converter->toAlpha($color) : 0.0,
        };

        $remaining = $direction > 0 ? ($max - $current) : $current;

        if (abs($remaining) < 0.000001) {
            $scale = 0.0;
        } else {
            $scale = min(100.0, abs($amount) / $remaining * 100.0);
        }

        return $this->formatColorFunctionHint(
            'color.scale',
            $color,
            $channel,
            $this->formatter->formatSignedPercentage(
                $direction > 0 ? $scale : -$scale,
            ),
        );
    }

    /** @return array{space: string, hue: ?string} */
    private function resolveMixMethod(AstNode $method): array
    {
        if ($method instanceof ListNode) {
            if ($method->bracketed || $method->separator !== 'space') {
                throw InvalidColorChannelsException::mixMethod();
            }

            $nodes = $method->items;
        } else {
            $nodes = [$method];
        }

        $parts = [];

        foreach ($nodes as $node) {
            if (! $node instanceof StringNode || $node->quoted) {
                throw InvalidColorChannelsException::mixMethod();
            }

            foreach (explode(' ', strtolower(trim($node->value))) as $part) {
                if ($part !== '') {
                    $parts[] = $part;
                }
            }
        }

        if (count($parts) === 1) {
            return ['space' => $parts[0], 'hue' => null];
        }

        if (count($parts) !== 3 || $parts[2] !== 'hue') {
            throw InvalidColorChannelsException::mixMethod();
        }

        return ['space' => $parts[0], 'hue' => $parts[1]];
    }
}
