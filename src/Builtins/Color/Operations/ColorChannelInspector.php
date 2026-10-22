<?php

declare(strict_types=1);

namespace Bugo\SCSS\Builtins\Color\Operations;

use Bugo\SCSS\Builtins\Color\Conversion\AstColorReader;
use Bugo\SCSS\Builtins\Color\Conversion\ColorNodeConverter;
use Bugo\SCSS\Builtins\Color\Conversion\ColorValueConverter;
use Bugo\SCSS\Builtins\Color\Support\ColorArgumentParser;
use Bugo\SCSS\Builtins\Color\Support\ColorModuleContext;
use Bugo\SCSS\Builtins\Color\Support\ColorValueFormatter;
use Bugo\SCSS\Exceptions\DeferToCssFunctionException;
use Bugo\SCSS\Exceptions\UnsupportedColorValueException;
use Bugo\SCSS\Nodes\AstNode;
use Bugo\SCSS\Nodes\BooleanNode;
use Bugo\SCSS\Nodes\NumberNode;
use Bugo\SCSS\Nodes\StringNode;
use Bugo\SCSS\Runtime\BuiltinCallContext;
use Bugo\SCSS\Runtime\ColorFunctionValue;
use Bugo\SCSS\Values\ColorChannels;
use Bugo\SCSS\Values\ColorGamut;
use Bugo\SCSS\Values\SassColor;
use Bugo\SCSS\Values\SassCssFunction;
use Bugo\SCSS\Values\ValueFactory;

use function count;
use function ctype_alnum;
use function ctype_alpha;
use function implode;
use function rtrim;
use function strlen;
use function strpos;
use function strtolower;
use function substr;

final readonly class ColorChannelInspector
{
    public function __construct(
        private ColorArgumentParser $argumentParser,
        private ColorModuleContext $context,
        private ColorValueFormatter $formatter,
        private ColorNodeConverter $converter,
        private ValueFactory $values = new ValueFactory(),
    ) {}

    /**
     * @param array<int, AstNode> $positional
     * @param array<string, AstNode> $named
     */
    public function channel(array $positional, array $named): NumberNode
    {
        $color       = $this->argumentParser->requireColor($positional, 0, 'channel');
        $channelName = $this->argumentParser->asString($positional[1] ?? null, 'channel');

        if (isset($named['space'])) {
            $space = strtolower($this->argumentParser->asString($named['space'], 'channel'));
        } elseif (isset($positional[2])) {
            $space = strtolower($this->argumentParser->asString($positional[2], 'channel'));
        } else {
            $space = null;
        }

        return $this->resolveChannelValue($color, $space, $channelName);
    }

    public function resolveChannelValue(
        AstNode $color,
        ?string $space,
        string $channelName,
    ): NumberNode {
        $value = $this->colorValue($color);

        [$channel, $unit] = ColorChannels::read(
            $value->space,
            $value->channels,
            $value->alpha,
            $channelName,
            $space,
            $value->originSrgbChannels,
        );

        return new NumberNode($channel, $unit);
    }

    /**
     * @param array<int, AstNode> $positional
     */
    public function deprecatedChannelValue(
        array $positional,
        string $space,
        string $channelName,
        string $context,
        ?BuiltinCallContext $callContext,
    ): NumberNode {
        $color = $this->argumentParser->requireColor($positional, 0, $context);

        if ($callContext !== null && $callContext->logWarning !== null) {
            $this->context->warn(
                $callContext,
                'color.channel(' . $this->formatter->describeValue($color) . ', "' . $channelName . '", $space: ' . $space . ')',
            );
        }

        return $this->resolveChannelValue($color, $space, $channelName);
    }

    /**
     * @param array<int, AstNode> $positional
     */
    public function channelAlpha(
        array $positional,
        string $name,
        ?BuiltinCallContext $context,
    ): AstNode {
        $isGlobal = $this->context->isGlobalBuiltinCall();

        if (! $isGlobal) {
            $cssFallback = $this->cssFilterFallback($positional, $name);

            if ($cssFallback !== null) {
                $this->context->warn($context, $cssFallback);

                throw new DeferToCssFunctionException($cssFallback);
            }
        }

        try {
            $color = $isGlobal
                ? $this->argumentParser->requireColorOrDefer($positional, $name)
                : $this->argumentParser->requireColor($positional, 0, $name);
            $alpha = $this->converter->toRgb($color)->a;
        } catch (UnsupportedColorValueException $unsupportedColorValueException) {
            if ($isGlobal) {
                throw new DeferToCssFunctionException(
                    $unsupportedColorValueException->getMessage(),
                    0,
                    $unsupportedColorValueException,
                );
            }

            throw $unsupportedColorValueException;
        }

        if ($isGlobal) {
            if ($context !== null && $context->logWarning !== null) {
                $this->context->warn(
                    $context,
                    'color.channel(' . $this->formatter->describeValue($color) . ', "alpha")',
                );
            }
        }

        return new NumberNode($alpha);
    }

    /**
     * @param array<int, AstNode> $positional
     */
    public function isMissing(array $positional): BooleanNode
    {
        $color       = $this->argumentParser->requireColor($positional, 0, 'is-missing');
        $channelName = $this->argumentParser->asString($positional[1] ?? null, 'is-missing');

        return new BooleanNode($this->colorValue($color)->isMissing($channelName));
    }

    /**
     * @param array<int, AstNode> $positional
     * @param array<string, AstNode> $named
     */
    public function isPowerless(array $positional, array $named): BooleanNode
    {
        $color       = $this->argumentParser->requireColor($positional, 0, 'is-powerless');
        $channelName = $this->argumentParser->asString($positional[1] ?? null, 'is-powerless');

        $spaceNode = $named['space'] ?? ($positional[2] ?? null);

        $space = $spaceNode === null
            ? null
            : strtolower($this->argumentParser->asString($spaceNode, 'is-powerless'));

        return new BooleanNode($this->colorValue($color)->isPowerless($channelName, $space));
    }

    /**
     * @param array<int, AstNode> $positional
     */
    public function space(array $positional): StringNode
    {
        $color = $this->argumentParser->requireColor($positional, 0, 'space');

        return new StringNode($this->colorValue($color)->space);
    }

    /**
     * @param array<int, AstNode> $positional
     * @param array<string, AstNode> $named
     */
    public function isInGamut(array $positional, array $named = []): BooleanNode
    {
        $color = $this->argumentParser->requireColor(
            $positional,
            0,
            'is-in-gamut',
        );

        $spaceNode = $named['space'] ?? ($positional[1] ?? null);

        $space = $spaceNode === null
            ? null
            : strtolower($this->argumentParser->asString($spaceNode, 'is-in-gamut'));

        if ($color instanceof ColorFunctionValue) {
            return new BooleanNode(ColorGamut::contains(
                $color->originColorSpace,
                $color->originChannels,
                $space,
                $color->originSrgbChannels,
            ));
        }

        return new BooleanNode($this->colorValue($color)->isInGamut($space));
    }

    /**
     * @param array<int, AstNode> $positional
     */
    public function isLegacy(array $positional): BooleanNode
    {
        $color = $this->argumentParser->requireColor($positional, 0, 'is-legacy');

        return new BooleanNode($this->converter->isLegacyColor($color));
    }

    /**
     * @param array<int, AstNode> $positional
     */
    private function cssFilterFallback(array $positional, string $name): ?string
    {
        if ($positional === []) {
            return null;
        }

        if ($name === 'opacity') {
            $single = count($positional) === 1 ? $positional[0] : null;

            return $single instanceof NumberNode && $single->unit === null
                ? 'opacity(' . $this->formatter->formatNumberNode($single) . ')'
                : null;
        }

        $arguments = [];

        foreach ($positional as $argument) {
            if (! $this->isMicrosoftFilterArgument($argument)) {
                return null;
            }

            /** @var StringNode $argument */
            $arguments[] = $argument->value;
        }

        return 'alpha(' . implode(', ', $arguments) . ')';
    }

    private function isMicrosoftFilterArgument(AstNode $node): bool
    {
        if (! ($node instanceof StringNode) || $node->quoted) {
            return false;
        }

        $equals = strpos($node->value, '=');

        if ($equals === false) {
            return false;
        }

        $identifier = rtrim(substr($node->value, 0, $equals));

        if ($identifier === '') {
            return false;
        }

        $first = $identifier[0];

        if ($first !== '-' && $first !== '_' && ($first >= "\x80" || ! ctype_alpha($first))) {
            return false;
        }

        for ($i = 1, $length = strlen($identifier); $i < $length; $i++) {
            $character = $identifier[$i];

            if (
                $character !== '-'
                && $character !== '_'
                && ($character >= "\x80" || ! ctype_alnum($character))
            ) {
                return false;
            }
        }

        return true;
    }

    private function colorValue(AstNode $color): SassColor
    {
        if ($color instanceof ColorFunctionValue) {
            $native = AstColorReader::readComputed($color);

            return new SassColor(
                $color->originColorSpace,
                $native->channels,
                $native->alpha,
                $color->originColorSpace,
                $native->originSrgbChannels,
            );
        }

        if ($color instanceof StringNode) {
            $parsed = $this->converter->parseColorString($color->value);

            if ($parsed === null) {
                throw new UnsupportedColorValueException($color->value);
            }

            $color = $parsed;
        }

        $value = $this->values->fromAst($color);

        if ($value instanceof SassCssFunction) {
            $value = (new ColorValueConverter())->fromFunction($value);
        }

        if (! $value instanceof SassColor) {
            throw new UnsupportedColorValueException($this->formatter->describeValue($color));
        }

        return $value;
    }
}
