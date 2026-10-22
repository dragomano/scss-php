<?php

declare(strict_types=1);

use Bugo\SCSS\Builtins\Color\ColorModuleFactory;
use Bugo\SCSS\Builtins\Color\Support\ColorModuleContext;
use Bugo\SCSS\Compiler;
use Bugo\SCSS\Exceptions\DeferToCssFunctionException;
use Bugo\SCSS\Exceptions\InvalidColorChannelsException;
use Bugo\SCSS\Exceptions\MissingFunctionArgumentsException;
use Bugo\SCSS\Exceptions\UnsupportedColorSpaceException;
use Bugo\SCSS\Nodes\ColorNode;
use Bugo\SCSS\Nodes\FunctionNode;
use Bugo\SCSS\Nodes\ListNode;
use Bugo\SCSS\Nodes\NullNode;
use Bugo\SCSS\Nodes\NumberNode;
use Bugo\SCSS\Nodes\StringNode;
use Bugo\SCSS\Runtime\BuiltinCallContext;
use Bugo\SCSS\Runtime\ColorFunctionValue;
use Bugo\SCSS\Runtime\ResolvedCssFunction;

use const INF as FLOAT_INFINITY;

describe('ColorConstructorEvaluator', function () {
    beforeEach(function () {
        $context = new ColorModuleContext(
            errorCtx: static fn(string $function): string => $function,
            isGlobalBuiltinCall: static fn(): bool => false,
            warn: static function (?BuiltinCallContext $callContext, string $message): void {},
        );

        $this->constructors = (new ColorModuleFactory())->create($context)->constructors;
    });

    it('retains native fields in missing legacy constructor results', function (
        string $method,
        array $nodes,
        string $space,
        array $expected,
    ) {
        $input    = new ListNode([...$nodes, new StringNode('/'), new StringNode('none')], 'space');
        $snapshot = serialize($input);
        $result   = $this->constructors->$method([$input]);

        expect($result)->toBeInstanceOf(ColorFunctionValue::class);
        /** @var ColorFunctionValue $result */
        expect($result->originColorSpace)->toBe($space)
            ->and($result->originChannels)->toBe($expected)
            ->and($result->originAlpha)->toBeNull()
            ->and(serialize($input))->toBe($snapshot);
    })->with([
        ['rgbFunction', [new StringNode('none'), new NumberNode(300), new NumberNode(-20)], 'rgb', [null, 255.0, 0.0]],
        ['hslFunction', [new StringNode('none'), new NumberNode(-50, '%'), new NumberNode(150, '%')], 'hsl', [null, 0.0, 150.0]],
        ['hwbFunction', [new StringNode('none'), new NumberNode(80, '%'), new NumberNode(80, '%')], 'hwb', [null, 50.0, 50.0]],
        ['hwbFunction', [new NumberNode(380), new StringNode('none'), new NumberNode(120, '%')], 'hwb', [20.0, null, 120.0]],
    ]);

    it('retains hwb metadata when its output collapses for non-finite channels', function () {
        $result = $this->constructors->hwbFunction([
            new NumberNode(210), new NumberNode(-FLOAT_INFINITY, '%'), new NumberNode(40, '%'), new NumberNode(0.7),
        ]);

        expect($result)->toBeInstanceOf(ColorFunctionValue::class);
        /** @var ColorFunctionValue $result */
        expect($result->originColorSpace)->toBe('hwb')
            ->and($result->originChannels)->toBe([210.0, -FLOAT_INFINITY, 40.0])
            ->and($result->originAlpha)->toBe(0.7);
    });

    it('keeps hwb channel queries available for non-finite constructor inputs', function () {
        /** @lang text */
        $source = <<<'SCSS'
        @use "sass:color";
        $c: hwb(210 calc(-infinity * 1%) 40% / .7);
        .x {
          space: color.space($c);
          hue: color.channel($c, "hue");
          white: color.channel($c, "whiteness");
          black: color.channel($c, "blackness");
          missing: color.is-missing($c, "whiteness");
        }
        SCSS;

        /** @lang text */
        $expected = <<<'CSS'
        .x {
          space: hwb;
          hue: 210deg;
          white: calc(-infinity * 1%);
          black: 40%;
          missing: false;
        }
        CSS;

        expect((new Compiler())->compileString($source))->toEqualCss($expected);
    });

    it('preserves a calculation alpha when a native color becomes a CSS call', function () {
        $color    = new ColorFunctionValue(new FunctionNode('round', []), 'rgb', [12.0, 34.0, 56.0], 0.7);
        $alpha    = new FunctionNode('round', [new StringNode('var(--a)')]);
        $snapshot = serialize([$color, $alpha]);
        $result   = $this->constructors->rgbFunction([$color, $alpha]);

        expect($result)->toBeInstanceOf(FunctionNode::class);
        /** @var FunctionNode $result */
        expect($result->arguments[3])->toBe($alpha)
            ->and(serialize([$color, $alpha]))->toBe($snapshot);
    });

    it('preserves separate hwb calculation argument semantics', function () {
        $calculation = new FunctionNode('round', [new StringNode('var(--a)')]);

        expect(fn() => $this->constructors->hwbFunction([new NumberNode(10), new NumberNode(20), new NumberNode(30), $calculation]))
            ->toThrow(DeferToCssFunctionException::class);
    });

    it('defers ambiguous modern alpha strings without discarding them', function () {
        $input = new ListNode([new NumberNode(50, '%'), new NumberNode(10), new StringNode('20/var(--a)/var(--b)')], 'space');

        expect(fn() => $this->constructors->labFunction([$input]))->toThrow(DeferToCssFunctionException::class);
    });

    it('rejects bracketed components inside a slash list', function () {
        $components = new ListNode([new NumberNode(50, '%'), new NumberNode(10), new NumberNode(20)], 'space', bracketed: true);

        $input = new ListNode([$components, new NumberNode(0.5)], 'slash');

        expect(fn() => $this->constructors->labFunction([$input]))->toThrow(InvalidColorChannelsException::class);
    });

    it('keeps a missing channel out of numeric division', function () {
        $input = new ListNode([
            new NumberNode(50, '%'), new NumberNode(10), new StringNode('none'),
            new StringNode('/'), new NumberNode(0.5), new StringNode('/'), new NumberNode(0.2),
        ], 'space');

        expect(fn() => $this->constructors->labFunction([$input]))
            ->toThrow(MissingFunctionArgumentsException::class, 'lab() expects number arguments.');
    });

    describe('rgbaFunction', function () {
        it('checks the native color space independently of presentation', function () {
            $color = new ColorFunctionValue(new FunctionNode('rgb', []), 'oklch', [0.5, 0.1, 20.0], 0.7);

            expect(fn() => $this->constructors->rgbaFunction([$color, new FunctionNode('var', [new StringNode('--a')])]))
                ->toThrow(UnsupportedColorSpaceException::class);
        });

        it('does not convert a resolved CSS call when alpha expands channels', function () {
            $color  = new ResolvedCssFunction('rgb', [new NumberNode(1), new NumberNode(2), new NumberNode(3)]);
            $alpha  = new FunctionNode('var', [new StringNode('--a')]);
            $result = $this->constructors->rgbaFunction([$color, $alpha]);

            expect($result)->toBeInstanceOf(FunctionNode::class);
            /** @var FunctionNode $result */
            expect($result->arguments)->toBe([$color, $alpha]);
        });

        it('builds rgb from named red, green and blue channels', function () {
            /** @var FunctionNode $result */
            $result = $this->constructors->rgbaFunction([], [
                'red'   => new NumberNode(255),
                'green' => new NumberNode(0),
                'blue'  => new NumberNode(0),
            ]);

            expect($result)->toBeInstanceOf(FunctionNode::class)
                ->and($result->name)->toBe('rgb')
                ->and($result->arguments)->toHaveCount(3)
                ->and($result->arguments[0])->toBeInstanceOf(NumberNode::class)
                ->and($result->arguments[0]->value)->toBe(255.0)
                ->and($result->arguments[1]->value)->toBe(0.0)
                ->and($result->arguments[2]->value)->toBe(0.0);
        });

        it('keeps a named alpha alongside named rgb channels', function () {
            /** @var FunctionNode $result */
            $result = $this->constructors->rgbaFunction([], [
                'red'   => new NumberNode(255),
                'green' => new NumberNode(0),
                'blue'  => new NumberNode(0),
                'alpha' => new NumberNode(0.5),
            ]);

            expect($result)->toBeInstanceOf(FunctionNode::class)
                ->and($result->name)->toBe('rgba')
                ->and($result->arguments)->toHaveCount(4)
                ->and($result->arguments[3])->toBeInstanceOf(NumberNode::class)
                ->and($result->arguments[3]->value)->toBe(0.5);
        });

        it('defers rgba with an unresolvable color and numeric alpha to CSS', function () {
            $var = new FunctionNode('var', [new StringNode('--x')]);

            /** @var FunctionNode $result */
            $result = $this->constructors->rgbaFunction([$var, new NumberNode(0.5)]);

            expect($result)->toBeInstanceOf(FunctionNode::class)
                ->and($result->name)->toBe('rgba')
                ->and($result->arguments)->toHaveCount(2)
                ->and($result->arguments[0])->toBe($var)
                ->and($result->arguments[1])->toBeInstanceOf(NumberNode::class)
                ->and($result->arguments[1]->value)->toBe(0.5);
        });

        it('keeps a non-numeric alpha node when rebuilding a two-argument rgba', function () {
            $alpha = new FunctionNode('var', [new StringNode('--a')]);

            /** @var FunctionNode $result */
            $result = $this->constructors->rgbaFunction([new ColorNode('red'), $alpha]);

            expect($result)->toBeInstanceOf(FunctionNode::class)
                ->and($result->name)->toBe('rgba')
                ->and($result->arguments)->toHaveCount(4)
                ->and($result->arguments[0])->toBeInstanceOf(NumberNode::class)
                ->and($result->arguments[0]->value)->toBe(255.0)
                ->and($result->arguments[1]->value)->toBe(0.0)
                ->and($result->arguments[2]->value)->toBe(0.0)
                ->and($result->arguments[3])->toBe($alpha);
        });

        it('keeps channel expansion with an unresolved color and a non-numeric operand', function () {
            $var    = new FunctionNode('var', [new StringNode('--x')]);
            $alpha  = new StringNode('q');
            $result = $this->constructors->rgbaFunction([$var, $alpha]);

            expect($result)->toBeInstanceOf(FunctionNode::class);
            /** @var FunctionNode $result */
            expect($result->name)->toBe('rgba')->and($result->arguments)->toBe([$var, $alpha]);
        });

        it('rethrows when the color argument cannot be resolved at all', function () {
            expect(fn() => $this->constructors->rgbaFunction([new NumberNode(1, 'px'), new NumberNode(0.5)]))
                ->toThrow(MissingFunctionArgumentsException::class, 'rgba() expects color arguments.');
        });
    });

    it('defers unquoted CSS number text in modern constructor channels', function () {
        $input = new ListNode([new StringNode('var(--lightness)'), new NumberNode(2), new NumberNode(3)], 'space');

        expect(fn() => $this->constructors->labFunction([$input]))->toThrow(DeferToCssFunctionException::class);
    });

    it('defers a relative rgba channel list', function () {
        $input = new ListNode([
            new StringNode('from'), new ColorNode('red'), new StringNode('r'), new StringNode('g'), new StringNode('b'),
        ], 'space');

        expect(fn() => $this->constructors->rgbaFunction([$input]))->toThrow(DeferToCssFunctionException::class);
    });

    describe('hwbFunction', function () {
        it('emits a modern hwb function when the alpha is missing', function () {
            /** @var FunctionNode $hueZero */
            $hueZero = $this->constructors->hwbFunction([
                new NumberNode(0),
                new NumberNode(30, '%'),
                new ListNode([new NumberNode(50, '%'), new StringNode('/'), new StringNode('none')], 'space'),
            ]);

            expect($hueZero)->toBeInstanceOf(FunctionNode::class)
                ->and($hueZero->name)->toBe('hwb')
                ->and($hueZero->arguments)->toHaveCount(1)
                ->and($hueZero->arguments[0])->toBeInstanceOf(ListNode::class);

            /** @var ListNode $list */
            $list = $hueZero->arguments[0];

            expect($list->separator)->toBe('space')
                ->and($list->items[0])->toBeInstanceOf(NumberNode::class)
                ->and($list->items[0]->value)->toBe(0)
                ->and($list->items[0]->unit)->toBe('deg')
                ->and($list->items[1]->value)->toBe(30)
                ->and($list->items[2]->value)->toBe(50)
                ->and($list->items[3]->value)->toBe('/')
                ->and($list->items[4]->value)->toBe('none');

            /** @var FunctionNode $hueKept */
            $hueKept = $this->constructors->hwbFunction([
                new NumberNode(120),
                new NumberNode(30, '%'),
                new ListNode([new NumberNode(50, '%'), new StringNode('/'), new StringNode('none')], 'space'),
            ]);

            expect($hueKept)->toBeInstanceOf(FunctionNode::class)
                ->and($hueKept->name)->toBe('hwb')
                ->and($hueKept->arguments[0])->toBeInstanceOf(ListNode::class);

            /** @var ListNode $keptList */
            $keptList = $hueKept->arguments[0];

            expect($keptList->items[0])->toBeInstanceOf(NumberNode::class)
                ->and($keptList->items[0]->value)->toBe(120)
                ->and($keptList->items[4]->value)->toBe('none');
        });

        it('emits a modern hwb function when a channel is missing and alpha is present', function () {
            /** @var FunctionNode $result */
            $result = $this->constructors->hwbFunction([
                new NumberNode(30, '%'),
                new StringNode('none'),
                new NumberNode(40, '%'),
                new NumberNode(0.5),
            ]);

            expect($result)->toBeInstanceOf(FunctionNode::class)
                ->and($result->name)->toBe('hwb')
                ->and($result->arguments)->toHaveCount(1)
                ->and($result->arguments[0])->toBeInstanceOf(ListNode::class);

            /** @var ListNode $list */
            $list = $result->arguments[0];

            expect($list->separator)->toBe('space')
                ->and($list->items)->toHaveCount(5)
                ->and($list->items[0]->value)->toBe(30)
                ->and($list->items[1]->value)->toBe('none')
                ->and($list->items[2]->value)->toBe(40)
                ->and($list->items[3]->value)->toBe('/')
                ->and($list->items[4]->value)->toBe(0.5);
        });

        it('replaces a zero hue with 0deg when a channel is missing', function () {
            /** @var FunctionNode $result */
            $result = $this->constructors->hwbFunction([
                new NumberNode(0),
                new StringNode('none'),
                new NumberNode(40, '%'),
                new NumberNode(0.5),
            ]);

            expect($result)->toBeInstanceOf(FunctionNode::class)
                ->and($result->arguments[0])->toBeInstanceOf(ListNode::class);

            /** @var ListNode $list */
            $list = $result->arguments[0];

            expect($list->items[0])->toBeInstanceOf(NumberNode::class)
                ->and($list->items[0]->value)->toBe(0)
                ->and($list->items[0]->unit)->toBe('deg')
                ->and($list->items[1]->value)->toBe('none');
        });

        it('rejects a channel list embedded as a comma-separated hue argument', function () {
            expect(fn() => $this->constructors->hwbFunction([
                new ListNode([new StringNode('none'), new StringNode('/'), new NumberNode(0, 'deg')], 'comma'),
                new NumberNode(30, '%'), new NumberNode(50, '%'),
            ]))->toThrow(InvalidColorChannelsException::class);
        });
    });

    it('keeps raw numeric slash chains opaque for positional and named modern calls', function (string $name, string $parameter) {
        $input    = new ListNode([new NumberNode(1), new StringNode('/'), new NumberNode(0.5), new StringNode('/'), new NullNode()]);
        $snapshot = serialize($input);
        $method   = $name . 'Function';

        expect(fn() => $this->constructors->$method([$input]))->toThrow(DeferToCssFunctionException::class)
            ->and(fn() => $this->constructors->$method([], [$parameter => $input]))->toThrow(DeferToCssFunctionException::class)
            ->and(serialize($input))->toBe($snapshot);
    })->with([
        ['lab', 'channels'], ['lch', 'channels'], ['oklab', 'channels'], ['oklch', 'channels'], ['color', 'description'],
    ]);
});
