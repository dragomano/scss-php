<?php

declare(strict_types=1);

use Bugo\Iris\Converters\SpaceConverter;
use Bugo\SCSS\Builtins\Color\Support\ColorArgumentParser;
use Bugo\SCSS\Builtins\Color\Support\ColorModuleContext;
use Bugo\SCSS\Exceptions\DeferToCssFunctionException;
use Bugo\SCSS\Exceptions\InvalidColorChannelsException;
use Bugo\SCSS\Exceptions\MissingFunctionArgumentsException;
use Bugo\SCSS\Exceptions\SassArgumentException;
use Bugo\SCSS\Nodes\AstNode;
use Bugo\SCSS\Nodes\ColorNode;
use Bugo\SCSS\Nodes\FunctionNode;
use Bugo\SCSS\Nodes\ListNode;
use Bugo\SCSS\Nodes\MapNode;
use Bugo\SCSS\Nodes\NullNode;
use Bugo\SCSS\Nodes\NumberNode;
use Bugo\SCSS\Nodes\StringNode;
use Bugo\SCSS\Runtime\ColorFunctionValue;
use Bugo\SCSS\Runtime\ResolvedCssFunction;
use Bugo\SCSS\Values\CssValueValidator;

describe('ColorArgumentParser', function () {
    beforeEach(function () {
        $this->parser = new ColorArgumentParser(
            new SpaceConverter(),
            new ColorModuleContext(
                errorCtx: static fn(string $name): string => $name,
                isGlobalBuiltinCall: static fn(): bool => false,
                warn: static function (): void {},
            ),
        );
    });

    it('preserves calculation identities while deferring a legacy channel list', function () {
        $calculation = new FunctionNode('round', [new StringNode('var(--r)')]);
        $channels    = [$calculation, new NumberNode(20), new NumberNode(30)];
        $alpha       = new NumberNode(0.5);
        $input       = new ListNode([new ListNode($channels, 'space'), $alpha], 'slash');
        $snapshot    = serialize($input);
        $result      = $this->parser->parseChannels('rgb', 'channels', 'rgb', ['red', 'green', 'blue'], $input);

        expect($result->commaArguments)->toBe([...$channels, $alpha])
            ->and(serialize($input))->toBe($snapshot);
    });

    it('validates the final calculation operand and alpha before channel deferral', function () {
        $calculation = new FunctionNode('round', [new StringNode('var(--x)')]);
        $numeric     = new NumberNode(10);
        $before      = new ListNode([$calculation, $numeric, $numeric], 'space');
        $last        = new ListNode([$numeric, $numeric, $calculation], 'space');

        foreach ([
            new ListNode([$last, new NumberNode(0.5)], 'slash'),
            new ListNode([$before, new NumberNode(1, 'px')], 'slash'),
            new ListNode([$before, $calculation], 'slash'),
        ] as $input) {
            expect(fn() => $this->parser->parseChannels('rgb', 'channels', 'rgb', ['red', 'green', 'blue'], $input))
                ->toThrow(SassArgumentException::class);
        }
    });

    it('retains separate arguments instead of treating their alpha pair as division', function () {
        $calculation = new FunctionNode('round', [new StringNode('var(--b)')]);
        $channels    = [new NumberNode(210), new NumberNode(20, '%'), $calculation];
        $alpha       = new NumberNode(0.5);
        $input       = new ListNode([new ListNode($channels, 'space'), $alpha], 'slash');
        $snapshot    = serialize($input);
        $result      = $this->parser->parseChannels('hwb', 'channels', 'hwb', ['hue', 'whiteness', 'blackness'], $input, hasSeparateArguments: true);

        expect($result->commaArguments)->toBe([...$channels, $alpha])
            ->and(serialize($input))->toBe($snapshot);
    });

    it('validates compound numeric alpha units for separate hwb arguments', function () {
        $channels = new ListNode([new NumberNode(210), new NumberNode(20, '%'), new FunctionNode('var', [new StringNode('--b')])], 'space');
        $input    = new ListNode([$channels, new NumberNode(1, 'px/s')], 'slash');

        expect(fn() => $this->parser->parseChannels('hwb', 'channels', 'hwb', ['hue', 'whiteness', 'blackness'], $input, hasSeparateArguments: true))
            ->toThrow(InvalidColorChannelsException::class, '$alpha: Expected');
    });

    it('validates nested division operands before CSS channel emission', function () {
        $variable = new FunctionNode('var', [new StringNode('--a')]);
        $invalid  = new ListNode([$variable, new StringNode('/'), new MapNode(isEmptyList: true)], 'space');
        $snapshot = serialize($invalid);
        $input    = new ListNode([new NumberNode(1), new NumberNode(2), $variable, new StringNode('/'), $invalid], 'space');

        expect(fn() => CssValueValidator::validateArguments([$invalid]))
            ->toThrow(SassArgumentException::class)
            ->and(fn() => $this->parser->parseChannels('rgb', 'channels', 'rgb', ['red', 'green', 'blue'], $input))
            ->toThrow(SassArgumentException::class)
            ->and(fn() => $this->parser->parseChannels('rgb', 'channels', 'rgb', ['red', 'green', 'blue'], $invalid))
            ->toThrow(SassArgumentException::class)
            ->and(serialize($invalid))->toBe($snapshot);
    });

    it('preserves product operands when a channel list becomes a comma CSS call', function () {
        $channels = [new NumberNode(10), new NumberNode(20), new StringNode('none')];
        $alpha    = new NumberNode(1, 'px*px', false);
        $input    = new ListNode([new ListNode($channels, 'space'), $alpha], 'slash');
        $snapshot = serialize($input);
        $result   = $this->parser->parseChannels('rgb', 'channels', 'rgb', ['red', 'green', 'blue'], $input);

        expect($result->commaArguments)->toBe([...$channels, $alpha])
            ->and(serialize($input))->toBe($snapshot);
    });

    it('validates opaque compound CSS operands before deferring', function () {
        $alpha = new NumberNode(1, 'px/s', false);
        $input = new ListNode([new ListNode([new NumberNode(10), new NumberNode(20), new MapNode(isEmptyList: true)], 'space'), $alpha], 'slash');

        expect(fn() => $this->parser->parseChannels('rgb', 'channels', 'rgb', ['red', 'green', 'blue'], $input))
            ->toThrow(SassArgumentException::class, "() isn't a valid CSS value.");
    });

    it('accepts native colors and ordinary color syntax without copying them', function (AstNode $node) {
        expect(ColorArgumentParser::requireColorValue([$node], 'color.adjust'))->toBe($node);
    })->with([
        [new ColorNode('#369')],
        [new FunctionNode('lab', [new NumberNode(50), new NumberNode(10), new NumberNode(20)])],
        [new ColorFunctionValue(new FunctionNode('calc', []), 'lab', [50.0, 10.0, 20.0], 0.7)],
    ]);

    it('rejects missing and extra positional color arguments', function () {
        expect(fn() => ColorArgumentParser::requireColorValue([], 'color.adjust'))
            ->toThrow(MissingFunctionArgumentsException::class, "color.adjust() expects required argument 'color'.")
            ->and(fn() => ColorArgumentParser::requireColorValue([new ColorNode('#369'), new NumberNode(1)], 'color.adjust'))
            ->toThrow(InvalidColorChannelsException::class, 'Only one positional argument is allowed.');
    });

    it('rejects strings other values and resolved css calls as colors', function (AstNode $node) {
        expect(fn() => ColorArgumentParser::requireColorValue([$node], 'color.adjust'))
            ->toThrow(MissingFunctionArgumentsException::class, 'color.adjust() expects color arguments.');
    })->with([
        [new StringNode('red')], [new StringNode('red', true)], [new NumberNode(1)], [new NullNode()],
        [new FunctionNode('var', [new StringNode('--color')])],
        [new ResolvedCssFunction('rgb', [new NumberNode(1), new NumberNode(2), new NumberNode(3)])],
    ]);

    it('accepts computed colors without interpreting their presentation', function (string $name) {
        $color = new ColorFunctionValue(new FunctionNode($name, []), 'hwb', [210.0, 20.0, 40.0], null);

        expect($this->parser->requireColor([$color], 0, 'to-space'))->toBe($color)
            ->and($this->parser->requireColorOrDefer([$color], 'change'))->toBe($color);
    })->with(['calc', 'color-mix', 'hsl']);

    it('defers css functions when color arguments are missing', function () {
        expect(fn() => $this->parser->requireColorOrDefer([new NumberNode(1)], 'adjust-hue'))
            ->toThrow(DeferToCssFunctionException::class);
    });

    it('does not defer when the exception is not about color arguments', function () {
        $exception = MissingFunctionArgumentsException::count('saturate', 2);

        expect($this->parser->shouldDeferToCss($exception))->toBeFalse();
    });

    it('defers supported css functions with invalid color arguments', function () {
        expect(fn() => $this->parser->requireColorOrDefer([new NumberNode(1)], 'saturate'))
            ->toThrow(DeferToCssFunctionException::class, 'saturate() expects color arguments.');
    });

    it('validates numeric conversions and hue units', function () {
        expect(fn() => $this->parser->asNumber(new StringNode('10'), 'scale'))
            ->toThrow(MissingFunctionArgumentsException::class, 'scale() expects number arguments.')
            ->and(fn() => $this->parser->asHueAngle(new StringNode('10'), 'spin'))
            ->toThrow(MissingFunctionArgumentsException::class, 'spin() expects number arguments.')
            ->and($this->parser->asHueAngle(new NumberNode(INF), 'spin'))->toBe(0.0)
            ->and($this->parser->asHueAngle(new NumberNode(-INF), 'spin'))->toBe(0.0)
            ->and($this->parser->asHueAngle(new NumberNode(NAN), 'spin'))->toBe(0.0)
            ->and($this->parser->asHueAngle(new NumberNode(1, 'rad'), 'spin'))->toBe(180.0 / M_PI)
            ->and($this->parser->asHueAngle(new NumberNode(100, 'grad'), 'spin'))->toBe(90.0);
    });

    it('validates absolute color channels', function () {
        expect(fn() => $this->parser->asAbsoluteChannel(new StringNode('10'), 'lab', 125.0))
            ->toThrow(MissingFunctionArgumentsException::class, 'lab() expects number arguments.')
            ->and($this->parser->asAbsoluteChannel(new NumberNode(INF), 'lab', 125.0))->toBe(INF);
    });

    it('validates string and percentage arguments', function () {
        expect(fn() => $this->parser->asString(new ColorNode('#fff'), 'color'))
            ->toThrow(MissingFunctionArgumentsException::class, 'color() expects string arguments.')
            ->and(fn() => $this->parser->asPercentage(new StringNode('50%'), 'mix'))
            ->toThrow(MissingFunctionArgumentsException::class, 'mix() expects a percentage number.')
            ->and(fn() => $this->parser->asPercentage(new NumberNode(50, 'px'), 'mix'))
            ->toThrow(MissingFunctionArgumentsException::class, 'mix() expects percentage values.');
    });

    it('unwraps calc numbers only for supported calc shapes', function () {
        $direct         = new FunctionNode('calc', [new NumberNode(25, '%')]);
        $nested         = new FunctionNode('calc', [new ListNode([new NumberNode(10)])]);
        $twoArguments   = new FunctionNode('calc', [new NumberNode(1), new NumberNode(2)]);
        $nonNumericList = new FunctionNode('calc', [new ListNode([new StringNode('foo')])]);

        $directResult = $this->parser->unwrapCalcNumber($direct);
        $nestedResult = $this->parser->unwrapCalcNumber($nested);

        expect($this->parser->unwrapCalcNumber($twoArguments))->toBeNull()
            ->and($directResult)->toBeInstanceOf(NumberNode::class)
            ->and($directResult?->value)->toBe(25)
            ->and($nestedResult)->toBeInstanceOf(NumberNode::class)
            ->and($nestedResult?->value)->toBe(10)
            ->and($this->parser->unwrapCalcNumber($nonNumericList))->toBeNull()
            ->and($this->parser->unwrapCalcNumber(new StringNode('calc(10%)')))->toBeNull();
    });

    it('drops the sign of negative zero channels', function () {
        $isNegativeZero = static fn(float $value): bool => $value === 0.0 && fdiv(1.0, $value) < 0;

        expect($isNegativeZero($this->parser->asNumber(new NumberNode(-0.0), 'scale')))->toBeFalse()
            ->and($isNegativeZero($this->parser->asHueAngle(new NumberNode(-0.0, 'rad'), 'spin')))->toBeFalse()
            ->and($isNegativeZero($this->parser->asAbsoluteChannel(new NumberNode(-0.0, '%'), 'lab', 125.0)))->toBeFalse()
            ->and($isNegativeZero($this->parser->asPercentage(new NumberNode(-0.0, '%'), 'mix')))->toBeFalse()
            ->and($isNegativeZero($this->parser->asLenientPercentage(new NumberNode(-0.0, '%'), 'hsl')))->toBeFalse()
            ->and($isNegativeZero($this->parser->normalizeHue(-360.0)))->toBeFalse();
    });

    describe('edge branches', function () {
        it('splits an explicit slash marker before validating channel counts', function () {
            $hue    = new NumberNode(210);
            $alpha  = new NumberNode(0.5);
            $extra  = new NumberNode(40, '%');
            $input  = new ListNode([$hue, new StringNode('/'), $alpha, $extra], 'space');
            $result = $this->parser->parseChannelList($input);

            expect($result['components'] ?? null)->toEqual(new ListNode([$hue, $extra], 'space'))
                ->and($result['alpha'] ?? null)->toBe($alpha);
        });

        it('rethrows missing color arguments without deferring', function () {
            expect(fn() => $this->parser->requireColorOrDefer([], 'saturate'))
                ->toThrow(MissingFunctionArgumentsException::class, "saturate() expects required argument 'color'.");
        });

        it('returns null for ambiguous multi-slash channel strings', function () {
            $input = new ListNode([new NumberNode(1), new StringNode('a/b/c')], 'space');

            expect($this->parser->parseChannelList($input))->toBeNull()
                ->and(fn() => $this->parser->parseChannels('hsl', 'channels', 'hsl', ['hue', 'saturation', 'lightness'], $input))
                ->toThrow(DeferToCssFunctionException::class, 'hsl() should be emitted as a CSS function.');
        });

        it('rejects empty and bracketed channel lists', function () {
            expect(fn() => $this->parser->parseChannels('hsl', 'channels', 'hsl', ['hue', 'saturation', 'lightness'], new ListNode([], 'space')))
                ->toThrow(InvalidColorChannelsException::class, '$channels: Color component list may not be empty.')
                ->and(fn() => $this->parser->parseChannels('hsl', 'channels', 'hsl', ['hue', 'saturation', 'lightness'], new ListNode([new NumberNode(1), new NumberNode(2), new NumberNode(3)], 'space', true)))
                ->toThrow(InvalidColorChannelsException::class, '$channels: Expected an unbracketed list, was [1 2 3]');
        });

        it('defers special alpha channels outside three-channel colors', function () {
            $input = new ListNode([
                new NumberNode(1),
                new NumberNode(2),
                new StringNode('/'),
                new FunctionNode('calc', [new NumberNode(0.5)]),
            ], 'space');

            expect(fn() => $this->parser->parseChannels('hsl', 'channels', 'hsl', ['hue', 'saturation', 'lightness'], $input))
                ->toThrow(DeferToCssFunctionException::class, 'hsl() should be emitted as a CSS function.');
        });

        it('validates channel counts and slash-separated element counts', function () {
            expect(fn() => $this->parser->parseChannels('hsl', 'channels', 'hsl', ['hue', 'saturation', 'lightness'], new NumberNode(1)))
                ->toThrow(InvalidColorChannelsException::class, '$channels: The hsl color space has 3 channels but 1 has 1.')
                ->and(fn() => $this->parser->parseChannels('hsl', 'channels', 'hsl', ['hue', 'saturation', 'lightness'], new ListNode([new NumberNode(1), new StringNode('/'), new NumberNode(2)], 'slash')))
                ->toThrow(InvalidColorChannelsException::class, '$channels: Only 2 slash-separated elements allowed, but 3 were passed.');
        });

        it('rejects non-numeric alpha channels', function () {
            $input = new ListNode([
                new ListNode([new NumberNode(1), new NumberNode(2), new NumberNode(3)], 'space'),
                new StringNode('red', true),
            ], 'slash');

            expect(fn() => $this->parser->parseChannels('hsl', 'channels', 'hsl', ['hue', 'saturation', 'lightness'], $input))
                ->toThrow(InvalidColorChannelsException::class, '$channels: Expected alpha to be a number, was "red".');
        });

        it('splits trailing slash fractions embedded in channel strings', function () {
            $plain = $this->parser->parseChannelList(new ListNode([new NumberNode(1), new StringNode('2/0.5')], 'space'));

            $unit = $this->parser->parseChannelList(new ListNode([new StringNode('-3px/4')], 'space'));

            $words = $this->parser->parseChannelList(new ListNode([new StringNode('foo/var(--x)')], 'space'));

            expect($plain['components'] ?? null)->toEqual(new ListNode([new NumberNode(1), new NumberNode(2)], 'space'))
                ->and($plain['alpha'] ?? null)->toEqual(new NumberNode(0.5))
                ->and($unit['components'] ?? null)->toEqual(new ListNode([new NumberNode(-3, 'px')], 'space'))
                ->and($unit['alpha'] ?? null)->toEqual(new NumberNode(4))
                ->and($words['components'] ?? null)->toEqual(new ListNode([new StringNode('foo')], 'space'))
                ->and($words['alpha'] ?? null)->toEqual(new StringNode('var(--x)'));
        });

        it('throws lenient percentage errors for non-number values', function () {
            expect(fn() => $this->parser->asLenientPercentage(new StringNode('x'), 'hsl'))
                ->toThrow(MissingFunctionArgumentsException::class, 'hsl() expects number arguments.');
        });

        it('keeps malformed color-mix arguments for argument validation', function () {
            expect(fn() => $this->parser->requireColor([new FunctionNode('color-mix', [new StringNode('red')])], 0, 'mix'))
                ->toThrow(MissingFunctionArgumentsException::class, 'mix() expects color arguments.');
        });

        it('renders lists, strings, functions and fallback nodes for errors', function () {
            expect($this->parser->renderForError(new ListNode([new StringNode('a'), new StringNode('b')], 'slash')))->toBe('(a / b)')
                ->and($this->parser->renderForError(new ListNode([new NumberNode(1), new NumberNode(2)], 'space')))->toBe('(1 2)')
                ->and($this->parser->renderForError(new StringNode('red', true)))->toBe('"red"')
                ->and($this->parser->renderForError(new FunctionNode('var', [new StringNode('--x')])))->toBe('var(--x)')
                ->and($this->parser->renderForError(new MapNode()))->toBe('');
        });
    });
    it('projects a final slash channel without relaxing separate argument binding', function () {
        $number   = new NumberNode(30);
        $last     = new ListNode([$number, new MapNode(isEmptyList: true)]);
        $channels = new ListNode([new NumberNode(10), new NumberNode(20), $last]);
        $alpha    = new NumberNode(0.5);
        $input    = new ListNode([$channels, $alpha], 'slash');
        $snapshot = serialize($input);
        $result   = $this->parser->parseChannels('rgb', 'channels', 'rgb', ['red', 'green', 'blue'], $input);

        expect($result->channels[2])->toBe($number)
            ->and($result->alphaNode)->toBe($alpha)
            ->and($result->alphaValue)->toBe(0.5)
            ->and(fn() => $this->parser->parseChannels('hwb', 'channels', 'hwb', ['hue', 'whiteness', 'blackness'], $input, true))
            ->toThrow(InvalidColorChannelsException::class)
            ->and(serialize($input))->toBe($snapshot);
    });

    it('defers a whole attr or CSS if substitution before interpreting null as scalar alpha', function () {
        foreach ([new FunctionNode('attr', [new StringNode('data-color')]), new FunctionNode('if', [], modernSyntax: true)] as $operand) {
            $input    = new ListNode([new ListNode([$operand]), new NullNode()], 'slash');
            $snapshot = serialize($input);

            expect(fn() => $this->parser->parseChannels('rgb', 'channels', 'rgb', ['red', 'green', 'blue'], $input))
                ->toThrow(DeferToCssFunctionException::class)
                ->and(serialize($input))->toBe($snapshot);
        }
    });
});
