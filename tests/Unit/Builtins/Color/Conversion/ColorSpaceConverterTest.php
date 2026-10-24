<?php

declare(strict_types=1);

use Bugo\SCSS\Builtins\Color\ColorModuleFactory;
use Bugo\SCSS\Builtins\Color\Support\ColorModuleContext;
use Bugo\SCSS\Compiler;
use Bugo\SCSS\Exceptions\DeferToCssFunctionException;
use Bugo\SCSS\Exceptions\MissingFunctionArgumentsException;
use Bugo\SCSS\Exceptions\UnsupportedColorSpaceException;
use Bugo\SCSS\Exceptions\UnsupportedColorValueException;
use Bugo\SCSS\Nodes\ColorNode;
use Bugo\SCSS\Nodes\FunctionNode;
use Bugo\SCSS\Nodes\ListNode;
use Bugo\SCSS\Nodes\NumberNode;
use Bugo\SCSS\Nodes\StringNode;
use Bugo\SCSS\Output\ValueSerializer;
use Bugo\SCSS\Parser;
use Bugo\SCSS\Runtime\ColorFunctionValue;
use Bugo\SCSS\Runtime\FunctionInvocation;
use Bugo\SCSS\Runtime\FunctionReference;
use Bugo\SCSS\Values\SassColor;
use Bugo\SCSS\Values\ValueFactory;

describe('ColorSpaceConverter', function () {
    beforeEach(function () {
        $context = new ColorModuleContext(
            errorCtx: static fn(string $name): string => $name,
            isGlobalBuiltinCall: static fn(): bool => false,
            warn: static function (): void {},
        );

        $services = (new ColorModuleFactory())->create($context);

        $this->interop = $services->spaceConverter;
    });

    it('preserves HSL operand binding and missing fields through to-space', function (string $source, array $channels, ?float $alpha, string $target) {
        $input    = (new Parser())->parseInlineExpression($source);
        $snapshot = serialize($input);
        $expected = (new SassColor('hsl', $channels, $alpha))->toSpace($target);
        $result   = $this->interop->toSpace([$input, new StringNode($target)]);

        expect($result)->toBeInstanceOf(ColorFunctionValue::class);
        /** @var ColorFunctionValue $result */
        expect($result->originColorSpace)->toBe($target)
            ->and($result->originChannels)->toBe($expected->channels)
            ->and($result->originAlpha)->toBe($expected->alpha)
            ->and(serialize($input))->toBe($snapshot);
    })->with([
        ['hsl(none 50% 25% / .7)', [null, 50.0, 25.0], 0.7],
        ['hsl(120 50% 25% / none)', [120.0, 50.0, 25.0], null],
        ['hsla(120, 50%, 25%, .25)', [120.0, 50.0, 25.0], 0.25],
        ['hsl(120 50% 25% .25)', [120.0, 50.0, 25.0], 0.25],
    ])->with(['lab', 'lch', 'oklab', 'oklch', 'hwb']);

    it('validates incomplete HSL operands through legacy conversion', function (string $name) {
        $input = new FunctionNode($name, [new NumberNode(120.0, 'deg'), new NumberNode(50.0, '%')]);

        expect(fn() => $this->interop->toSpace([$input, new StringNode('hwb')]))
            ->toThrow(UnsupportedColorValueException::class, "Unsupported color value '$name'.");
    })->with(['hsl', 'hsla']);

    it('emits generic channels from converted native data without traversing presentation', function (string $target) {
        $deferred = new FunctionInvocation(new FunctionReference('unavailable'), []);
        $hint     = [0.1234567890123, 0.4567890123456, 0.6789012345678];
        $input    = new ColorFunctionValue(new FunctionNode('calc', [$deferred]), 'hsl', [210.0, 50.0, 40.0], 0.7, $hint);
        $snapshot = serialize($input);
        $expected = (new SassColor('hsl', [210.0, 50.0, 40.0], 0.7, originSrgbChannels: $hint))->toSpace($target);
        $result   = $this->interop->toSpace([$input, new StringNode($target)]);

        expect($result)->toBeInstanceOf(ColorFunctionValue::class);

        /** @var ColorFunctionValue $result */
        expect($result->originColorSpace)->toBe($target === 'xyz-d65' ? 'xyz' : $target)
            ->and($result->originChannels)->toBe($expected->channels)
            ->and($result->originAlpha)->toBe(0.7)
            ->and($result->originSrgbChannels)->toBeNull()
            ->and($result->name)->toBe('color')
            ->and(serialize($input))->toBe($snapshot);

        $nodes = $result->arguments[0]->items;

        expect($nodes[0]->value)->toBe($target);

        foreach ($result->originChannels as $index => $channel) {
            expect($nodes[$index + 1])->toBeInstanceOf(NumberNode::class)
                ->and($nodes[$index + 1]->value)->toBe($channel);
        }
    })->with(['srgb', 'srgb-linear', 'display-p3', 'display-p3-linear', 'a98-rgb', 'prophoto-rgb', 'rec2020', 'xyz', 'xyz-d50', 'xyz-d65']);

    it('keeps analogous missing channels in generic output and native data', function (string $target) {
        $input  = new ColorFunctionValue(new FunctionNode('color-mix', [new StringNode('unused')]), 'srgb', [null, 0.4, 0.6], null);
        $result = $this->interop->toSpace([$input, new StringNode($target)]);

        expect($result)->toBeInstanceOf(ColorFunctionValue::class);

        /** @var ColorFunctionValue $result */
        $nodes = $result->arguments[0]->items;

        expect($result->originChannels[0])->toBeNull()
            ->and($result->originAlpha)->toBe(0.0)
            ->and($nodes[1])->toBeInstanceOf(StringNode::class)
            ->and($nodes[1]->value)->toBe('none')
            ->and($nodes[2]->value)->toBe($result->originChannels[1])
            ->and($nodes[3]->value)->toBe($result->originChannels[2])
            ->and($input->originChannels)->toBe([null, 0.4, 0.6])
            ->and($input->originAlpha)->toBeNull();
    })->with(['srgb-linear', 'display-p3', 'display-p3-linear', 'a98-rgb', 'prophoto-rgb', 'rec2020', 'xyz', 'xyz-d50', 'xyz-d65']);

    it('preserves generic same-space identity and origin hints', function (string $target) {
        $space = $target === 'xyz-d65' ? 'xyz' : $target;
        $input = new ColorFunctionValue(new FunctionNode('calc', [new StringNode('unresolved')]), $space, [0.1, null, 0.3], null, [0.2, 0.4, 0.6], 'hint');

        expect($this->interop->toSpace([$input, new StringNode($target)]))->toBe($input)
            ->and($input->originSrgbChannels)->toBe([0.2, 0.4, 0.6])
            ->and($input->originAlpha)->toBeNull()
            ->and($input->literalRepresentation)->toBe('hint');
    })->with(['srgb', 'srgb-linear', 'display-p3', 'display-p3-linear', 'a98-rgb', 'prophoto-rgb', 'rec2020', 'xyz', 'xyz-d50', 'xyz-d65']);

    it('preserves ordinary generic fields and input syntax across target spaces', function (string $target) {
        $input    = (new Parser())->parseInlineExpression('color(srgb none .4 .6 / .7)');
        $snapshot = serialize($input);
        $result   = $this->interop->toSpace([$input, new StringNode($target)]);

        expect($result)->toBeInstanceOf(ColorFunctionValue::class);
        /** @var ColorFunctionValue $result */
        expect($result->originColorSpace)->toBe($target === 'xyz-d65' ? 'xyz' : $target)
            ->and($result->originChannels[0])->toBeNull()
            ->and($result->originAlpha)->toBe(0.7)
            ->and(serialize($input))->toBe($snapshot);

        $nodes = $result->arguments[0]->items;

        expect($nodes[1])->toBeInstanceOf(StringNode::class)
            ->and($nodes[1]->value)->toBe('none');

        foreach ([1, 2] as $index) {
            expect($nodes[$index + 1]->value)->toBe($result->originChannels[$index]);
        }
    })->with(['srgb', 'srgb-linear', 'display-p3', 'display-p3-linear', 'a98-rgb', 'prophoto-rgb', 'rec2020', 'xyz', 'xyz-d50', 'xyz-d65']);

    it('preserves ordinary generic same-space arguments and missing alpha', function (string $space) {
        $input  = new FunctionNode('color', [new StringNode($space), new StringNode('none'), new NumberNode(0.4), new NumberNode(0.6), new StringNode('/'), new StringNode('none')], 19);
        $result = $this->interop->toSpace([$input, new StringNode($space)]);

        expect($result)->toBeInstanceOf(ColorFunctionValue::class);
        /** @var ColorFunctionValue $result */
        expect($result->originChannels)->toBe([null, 0.4, 0.6])
            ->and($result->originAlpha)->toBeNull()
            ->and($result->arguments)->toBe($input->arguments)
            ->and($result->line)->toBe(19);
    })->with(['srgb', 'srgb-linear', 'display-p3', 'display-p3-linear', 'a98-rgb', 'prophoto-rgb', 'rec2020', 'xyz', 'xyz-d50', 'xyz-d65']);

    it('keeps ordinary percentage alpha presentation distinct from conversion metadata', function () {
        $input  = (new Parser())->parseInlineExpression('color(srgb .2 .4 .6 / 70%)');
        $result = $this->interop->toSpace([$input, new StringNode('display-p3')]);

        expect($result)->toBeInstanceOf(ColorFunctionValue::class);
        /** @var ColorFunctionValue $result */
        expect($result->originAlpha)->toBe(1.0)
            ->and($result->arguments[0]->items[5]->value)->toBe(0.7);
    });

    it('preserves raw non-finite presentation separately from normalized generic fields', function () {
        $input  = new FunctionNode('color', [new StringNode('srgb'), new NumberNode(NAN), new NumberNode(INF), new NumberNode(-INF)]);
        $result = $this->interop->toSpace([$input, new StringNode('srgb-linear')]);

        expect($result)->toBeInstanceOf(ColorFunctionValue::class);
        /** @var ColorFunctionValue $result */
        expect($result->originChannels)->toBe([0.0, INF, -INF])
            ->and($result->arguments[0]->items[1]->value)->toBeNan()
            ->and($result->arguments[0]->items[2]->value)->toBe(INF)
            ->and($result->arguments[0]->items[3]->value)->toBe(-INF);
    });

    it('keeps fully missing ordinary generic fields and resolved alpha', function () {
        $input  = (new Parser())->parseInlineExpression('color(srgb none none none / none)');
        $result = $this->interop->toSpace([$input, new StringNode('xyz-d50')]);

        expect($result)->toBeInstanceOf(ColorFunctionValue::class);
        /** @var ColorFunctionValue $result */
        expect($result->originChannels)->toBe([null, null, null])
            ->and($result->originAlpha)->toBe(0.0);

        foreach ([1, 2, 3] as $index) {
            expect($result->arguments[0]->items[$index]->value)->toBe('none');
        }
    });

    it('preserves literal presentation precision alongside native conversion fields', function (string $target, array $display, array $native) {
        $result = $this->interop->toSpace([new ColorNode('red'), new StringNode($target)]);

        expect($result)->toBeInstanceOf(ColorFunctionValue::class);
        /** @var ColorFunctionValue $result */
        expect($result->originChannels)->toBe($native);

        foreach ($display as $index => $channel) {
            expect($result->arguments[0]->items[$index + 1]->value)->toBe($channel);
        }
    })->with([
        ['xyz-d50', [0.4360657468742695, 0.22249317711056527, 0.013923921463169413], [0.43606574687426936, 0.22249317711056518, 0.01392392146316939]],
        ['prophoto-rgb', [0.7022480752276677, 0.2757205310249222, 0.10354766465019584], [0.7022480752276675, 0.2757205310249221, 0.10354766465019576]],
        ['srgb-linear', [1.0, 0.0, 0.0], [1.0, 0.0, 0.0]],
    ]);

    it('retains literal alpha and input identity across generic conversions', function (string $target) {
        $input    = new ColorNode('#12345678');
        $snapshot = serialize($input);
        $result   = $this->interop->toSpace([$input, new StringNode($target)]);

        expect($result)->toBeInstanceOf(ColorFunctionValue::class);
        /** @var ColorFunctionValue $result */
        expect($result->originAlpha)->toBe(120 / 255)
            ->and($result->arguments[0]->items[5]->value)->toBe(120 / 255)
            ->and(serialize($input))->toBe($snapshot);
    })->with(['srgb', 'srgb-linear', 'display-p3', 'display-p3-linear', 'a98-rgb', 'prophoto-rgb', 'rec2020', 'xyz', 'xyz-d50', 'xyz-d65']);

    it('preserves low-level CSS color projection precision', function (string $target, array $expected) {
        $input    = (new Parser())->parseInlineExpression('color(lab .2 .4 .6)');
        $snapshot = serialize($input);
        $result   = $this->interop->toSpace([$input, new StringNode($target)]);

        expect($result)->toBeInstanceOf(ColorFunctionValue::class);
        /** @var ColorFunctionValue $result */
        expect(serialize($input))->toBe($snapshot);

        foreach ($expected as $index => $channel) {
            expect($result->arguments[0]->items[$index + 1]->value)->toBe($channel);
        }
    })->with([
        ['srgb', [0.00888727815851875, 0.0014704833416503578, -0.0028191324288980232]],
        ['prophoto-rgb', [0.005935649713961311, 0.0025749008741355844, -0.0026215096969945404]],
        ['xyz', [0.00028498872399479875, 0.00021191222320266398, -0.0001805420831315949]],
        ['xyz-d50', [0.0003125727130912126, 0.0002214112919758908, -0.00013518873228224985]],
        ['xyz-d65', [0.00028498872399479875, 0.00021191222320266398, -0.0001805420831315949]],
    ]);

    it('retains the perceptual fallback for a low-level CSS color wrapper', function () {
        $input  = (new Parser())->parseInlineExpression('color(lab .2 .4 .6)');
        $result = $this->interop->toSpace([$input, new StringNode('oklab')]);

        expect((new ValueSerializer())->serialize((new ValueFactory())->fromAst($result)))->toBe('oklab(0% 0 0)');
    });

    it('preserves ordinary generic validation before conversion', function (string $expression) {
        $input = (new Parser())->parseInlineExpression($expression);

        expect(fn() => $this->interop->toSpace([$input, new StringNode('display-p3')]))->toThrow(UnsupportedColorValueException::class);
    })->with(['color(srgb .2 4px .6)', 'color(srgb .2 .4 .6 / 2px)', 'color(srgb .2 .4 .6 / var(--x))']);

    it('preserves ordinary missing hwb syntax and native data in the same space', function () {
        $input = new FunctionNode('hwb', [new ListNode([
            new NumberNode(210, 'deg'), new StringNode('none'), new StringNode('none'),
            new StringNode('/'), new StringNode('none'),
        ], 'space')], 19);

        $snapshot = serialize($input);
        $result   = $this->interop->toSpace([$input, new StringNode('hwb')]);

        expect($result)->toBeInstanceOf(ColorFunctionValue::class);
        /** @var ColorFunctionValue $result */
        expect($result->originColorSpace)->toBe('hwb')
            ->and($result->originChannels)->toBe([210.0, null, null])
            ->and($result->originAlpha)->toBeNull()
            ->and($result->arguments)->toBe($input->arguments)
            ->and($result->line)->toBe(19)
            ->and(serialize($input))->toBe($snapshot);
    });

    it('preserves modern native data before output rounding', function (string $space, array $expected) {
        $input  = new ColorFunctionValue(new FunctionNode('calc', []), 'srgb', [0.2, 0.4, 0.6], 0.9999995);
        $result = $this->interop->toSpace([$input, new StringNode($space)]);

        expect($result)->toBeInstanceOf(ColorFunctionValue::class);
        /** @var ColorFunctionValue $result */
        expect($result->originColorSpace)->toBe($space === 'xyz-d65' ? 'xyz' : $space)
            ->and($result->originAlpha)->toBe(0.9999995);

        foreach ($expected as $index => $channel) {
            expect($result->originChannels[$index])->toBeCloseTo($channel, 1e-8);
        }
    })->with([
        ['lab', [41.5208239274, -4.5730899326, -33.4941945924]],
        ['lch', [41.5208239274, 33.8049437646, 262.2252620788]],
        ['oklab', [0.499314455845, -0.0330434876, -0.0929665921]],
        ['oklch', [0.499314455845, 0.0986643771, 250.4330574202]],
        ['srgb-linear', [0.0331047666, 0.1328683216, 0.3185467781]],
        ['display-p3', [0.2498513331, 0.3952400722, 0.5840337708]],
        ['display-p3-linear', [0.0508165917, 0.1295567503, 0.3002280326]],
        ['a98-rgb', [0.2814316253, 0.3994051501, 0.5878866513]],
        ['prophoto-rgb', [0.2876613559, 0.3195515327, 0.5045379079]],
        ['rec2020', [0.3460272802, 0.4247406336, 0.6034416216]],
        ['xyz', [0.1186553058, 0.1250592561, 0.3192661072]],
        ['xyz-d50', [0.1111874591, 0.121927404, 0.2408340301]],
        ['xyz-d65', [0.1186553058, 0.1250592561, 0.3192661072]],
    ]);

    it('preserves ordinary generic perceptual fields across RGB and XYZ spaces', function (string $source, string $target) {
        $input    = (new Parser())->parseInlineExpression('color(' . $source . ' .2 .4 .6 / .7)');
        $snapshot = serialize($input);
        $expected = (new SassColor($source, [0.2, 0.4, 0.6], 0.7))->toSpace($target);
        $result   = $this->interop->toSpace([$input, new StringNode($target)]);

        expect($result)->toBeInstanceOf(ColorFunctionValue::class);
        /** @var ColorFunctionValue $result */
        expect($result->name)->toBe($target)
            ->and($result->originChannels)->toBe($expected->channels)
            ->and($result->originAlpha)->toBe(0.7)
            ->and($result->originSrgbChannels)->toBeNull()
            ->and($result->literalRepresentation)->toBeNull()
            ->and(serialize($input))->toBe($snapshot);
    })->with(['srgb', 'srgb-linear', 'display-p3', 'display-p3-linear', 'a98-rgb', 'prophoto-rgb', 'rec2020', 'xyz', 'xyz-d50', 'xyz-d65'])->with(['lab', 'lch', 'oklab', 'oklch']);

    it('keeps ordinary perceptual percentage alpha syntax distinct from native alpha', function (string $target) {
        $input  = (new Parser())->parseInlineExpression('color(srgb .2 .4 .6 / 70%)');
        $result = $this->interop->toSpace([$input, new StringNode($target)]);

        expect($result)->toBeInstanceOf(ColorFunctionValue::class);
        /** @var ColorFunctionValue $result */
        expect($result->originAlpha)->toBe(1.0)
            ->and($result->arguments[0]->items[4]->value)->toBe(0.7);
    })->with(['lab', 'lch', 'oklab', 'oklch']);

    it('preserves fully missing ordinary perceptual channels and resolved alpha', function (string $target) {
        $input  = (new Parser())->parseInlineExpression('color(xyz none none none / none)');
        $result = $this->interop->toSpace([$input, new StringNode($target)]);

        expect($result)->toBeInstanceOf(ColorFunctionValue::class);
        /** @var ColorFunctionValue $result */
        expect($result->originChannels)->toBe([null, null, null])
            ->and($result->originAlpha)->toBe(0.0);

        foreach ([0, 1, 2] as $index) {
            expect($result->arguments[0]->items[$index])->toBeInstanceOf(StringNode::class)
                ->and($result->arguments[0]->items[$index]->value)->toBe('none');
        }
    })->with(['lab', 'lch', 'oklab', 'oklch']);

    it('retains ordinary generic color mix round-trip precision', function (string $target, array $expected) {
        $input    = (new Parser())->parseInlineExpression('color(xyz 1.2 -.2 .3 / .7)');
        $snapshot = serialize($input);
        $result   = $this->interop->toSpace([$input, new StringNode($target)]);

        expect($result)->toBeInstanceOf(ColorFunctionValue::class);
        /** @var ColorFunctionValue $result */
        expect($result->name)->toBe('color-mix')
            ->and($result->originColorSpace)->toBe($target)
            ->and($result->originAlpha)->toBe(0.7)
            ->and(serialize($input))->toBe($snapshot);

        $nodes = $result->arguments[1]->items[0]->arguments[0]->items;

        foreach ($expected as $index => $channel) {
            expect($nodes[$index + 1]->value)->toBe($channel);
        }
    })->with([
        ['lab', [1.2000000000000008, -0.20000000000000004, 0.2999999999999996]],
        ['lch', [1.1999999999999982, -0.19999999999999984, 0.3000000000000066]],
        ['oklab', [1.1999999999999995, -0.20000000000000004, 0.3000000000000002]],
        ['oklch', [1.1999999999999977, -0.20000000000000004, 0.3000000000000044]],
    ]);

    it('uses computed generic fields for perceptual output independently of presentation', function (string $target) {
        $deferred = new FunctionInvocation(new FunctionReference('unavailable'), []);
        $hint     = [0.1234567890123, 0.4567890123456, 0.6789012345678];
        $input    = new ColorFunctionValue(new FunctionNode('lab', [$deferred]), 'xyz-d65', [0.1, 0.2, 0.3], 0.7, $hint, 'stale');
        $snapshot = serialize($input);
        $expected = (new SassColor('xyz', [0.1, 0.2, 0.3], 0.7, originSrgbChannels: $hint))->toSpace($target);
        $result   = $this->interop->toSpace([$input, new StringNode($target)]);

        expect($result)->toBeInstanceOf(ColorFunctionValue::class);
        /** @var ColorFunctionValue $result */
        expect($result->name)->toBe($target)
            ->and($result->originColorSpace)->toBe($target)
            ->and($result->originChannels)->toBe($expected->channels)
            ->and($result->originAlpha)->toBe(0.7)
            ->and($result->originSrgbChannels)->toBeNull()
            ->and($result->literalRepresentation)->toBeNull()
            ->and(serialize($input))->toBe($snapshot);

        $nodes     = $result->arguments[0]->items;
        $lightness = $expected->channels[0] * ($target === 'oklab' || $target === 'oklch' ? 100.0 : 1.0);

        expect($nodes[0]->value)->toBe($lightness)
            ->and($nodes[0]->unit)->toBe('%')
            ->and($nodes[1]->value)->toBe($expected->channels[1])
            ->and($nodes[2]->value)->toBe($expected->channels[2]);
    })->with(['lab', 'lch', 'oklab', 'oklch']);

    it('keeps fully missing computed generic channels in perceptual results', function (string $target) {
        $input  = new ColorFunctionValue(new FunctionNode('calc', []), 'display-p3', [null, null, null], null, [0.2, 0.4, 0.6]);
        $result = $this->interop->toSpace([$input, new StringNode($target)]);

        expect($result)->toBeInstanceOf(ColorFunctionValue::class);
        /** @var ColorFunctionValue $result */
        expect($result->originChannels)->toBe([null, null, null])
            ->and($result->originAlpha)->toBe(0.0);

        foreach ([0, 1, 2] as $index) {
            $node = $result->arguments[0]->items[$index];
            expect($node)->toBeInstanceOf(StringNode::class)
                ->and($node->value)->toBe('none');
        }
    })->with(['lab', 'lch', 'oklab', 'oklch']);

    it('resolves partial missing computed generic channels before perceptual conversion', function (string $target) {
        $input    = new ColorFunctionValue(new FunctionNode('color', []), 'srgb', [null, 0.4, 0.6], null);
        $snapshot = serialize($input);
        $expected = (new SassColor('srgb', [null, 0.4, 0.6], null))->toSpace($target);
        $result   = $this->interop->toSpace([$input, new StringNode($target)]);

        expect($result)->toBeInstanceOf(ColorFunctionValue::class);
        /** @var ColorFunctionValue $result */
        expect($result->originChannels)->toBe($expected->channels)
            ->and($result->originAlpha)->toBe(0.0)
            ->and(serialize($input))->toBe($snapshot);

        foreach ([0, 1, 2] as $index) {
            expect($result->arguments[0]->items[$index])->toBeInstanceOf(NumberNode::class);
        }
    })->with(['lab', 'lch', 'oklab', 'oklch']);

    it('preserves powerless hue in computed generic polar conversion', function (string $target) {
        $input  = new ColorFunctionValue(new FunctionNode('calc', []), 'srgb', [0.0, 0.0, 0.0], 1.0);
        $result = $this->interop->toSpace([$input, new StringNode($target)]);

        expect($result)->toBeInstanceOf(ColorFunctionValue::class);
        /** @var ColorFunctionValue $result */
        expect($result->originChannels[2])->toBeNull()
            ->and($result->arguments[0]->items[2])->toBeInstanceOf(StringNode::class)
            ->and($result->arguments[0]->items[2]->value)->toBe('none');
    })->with(['lch', 'oklch']);

    it('preserves perceptual color mix round-trip precision from computed generic channels', function (string $target, array $expected) {
        $input  = new ColorFunctionValue(new FunctionNode('calc', []), 'srgb', [10.0, 20.0, 30.0], 0.7);
        $result = $this->interop->toSpace([$input, new StringNode($target)]);

        expect($result)->toBeInstanceOf(ColorFunctionValue::class);
        /** @var ColorFunctionValue $result */
        expect($result->name)->toBe('color-mix')
            ->and($result->originColorSpace)->toBe($target)
            ->and($result->originAlpha)->toBe(0.7);

        $nodes = $result->arguments[1]->items[0]->arguments[0]->items;

        foreach ($expected as $index => $channel) {
            expect($nodes[$index + 1]->value)->toBe($channel);
        }
    })->with([
        ['lab', [1071.2477693091228, 1110.6422949630185, 3089.7302721995534]],
        ['lch', [1071.2477693091223, 1110.6422949630185, 3089.7302721995534]],
        ['oklab', [1071.2477693091228, 1110.6422949630187, 3089.730272199556]],
        ['oklch', [1071.2477693091228, 1110.6422949630187, 3089.730272199556]],
    ]);

    it('preserves complete fields when same-space output requires color mix', function () {
        $input  = new ColorFunctionValue(new FunctionNode('calc', []), 'lab', [200.0, 10.0, 20.0], null, [1.2, -0.1, 0.5], 'stale');
        $result = $this->interop->toSpace([$input, new StringNode('lab')]);

        expect($result)->toBeInstanceOf(ColorFunctionValue::class);
        /** @var ColorFunctionValue $result */
        expect($result->name)->toBe('color-mix')
            ->and($result->originColorSpace)->toBe('lab')
            ->and($result->originChannels)->toBe([200.0, 10.0, 20.0])
            ->and($result->originAlpha)->toBeNull()
            ->and($result->originSrgbChannels)->toBe([1.2, -0.1, 0.5])
            ->and($result->literalRepresentation)->toBeNull()
            ->and($input->literalRepresentation)->toBe('stale');
    });

    it('uses computed Cartesian channels for polar output without reading presentation', function (string $source, string $target) {
        $channels = $source === 'lab' ? [50.0, 10.0, 20.0] : [0.5, 0.1, -0.2];
        $hint     = [0.1234567890123, 0.4567890123456, 0.6789012345678];
        $deferred = new FunctionInvocation(new FunctionReference('unavailable'), []);
        $input    = new ColorFunctionValue(new FunctionNode('hsl', [$deferred]), $source, $channels, null, $hint, 'stale');
        $snapshot = serialize($input);
        $expected = (new SassColor($source, $channels, null, originSrgbChannels: $hint))->toSpace($target);
        $result   = $this->interop->toSpace([$input, new StringNode($target)]);

        expect($result)->toBeInstanceOf(ColorFunctionValue::class);
        /** @var ColorFunctionValue $result */
        expect($result->originChannels)->toBe($expected->channels)
            ->and($result->originColorSpace)->toBe($target)
            ->and($result->originAlpha)->toBe(0.0)
            ->and($result->originSrgbChannels)->toBeNull()
            ->and($result->literalRepresentation)->toBeNull()
            ->and(serialize($input))->toBe($snapshot);
    })->with([['lab', 'lch'], ['lab', 'oklch'], ['oklab', 'lch'], ['oklab', 'oklch']]);

    it('preserves Cartesian missing lightness and paired missing chromatic channels in polar syntax', function (string $source, string $target) {
        $lightness = new ColorFunctionValue(new FunctionNode('calc', []), $source, [null, 0.1, 0.2], null);
        $chromatic = new ColorFunctionValue(new FunctionNode('calc', []), $source, [0.5, null, null], null);
        $first     = $this->interop->toSpace([$lightness, new StringNode($target)]);
        $second    = $this->interop->toSpace([$chromatic, new StringNode($target)]);

        expect($first)->toBeInstanceOf(ColorFunctionValue::class)
            ->and($second)->toBeInstanceOf(ColorFunctionValue::class);
        /** @var ColorFunctionValue $first */
        /** @var ColorFunctionValue $second */
        expect($first->originChannels[0])->toBeNull()
            ->and($first->arguments[0]->items[0]->value)->toBe('none')
            ->and($first->arguments[0]->items[1])->toBeInstanceOf(NumberNode::class)
            ->and($second->originChannels[1])->toBeNull()
            ->and($second->originChannels[2])->toBeNull()
            ->and($second->arguments[0]->items[1]->value)->toBe('none')
            ->and($second->arguments[0]->items[2]->value)->toBe('none');
    })->with([['lab', 'lch'], ['lab', 'oklch'], ['oklab', 'lch'], ['oklab', 'oklch']]);

    it('preserves Cartesian cross-space missing channels for computed and ordinary inputs', function (string $source, string $target, array $channels) {
        if ($source === 'lab' && $channels[0] !== null) {
            $channels[0] *= 100.0;
        }

        $nodes = [];

        foreach ($channels as $index => $channel) {
            $value = $index === 0 && $source === 'oklab' && $channel !== null ? $channel * 100.0 : $channel;
            $nodes[] = $value === null ? new StringNode('none') : new NumberNode($value, $index === 0 ? '%' : null);
        }

        $nodes[]      = new StringNode('/');
        $nodes[]      = new StringNode('none');
        $ordinary     = new FunctionNode($source, [new ListNode($nodes, 'space')]);
        $presentation = $this->interop->toSpace([$ordinary, new StringNode($target)]);
        $deferred     = new FunctionInvocation(new FunctionReference('unavailable'), []);
        $input        = new ColorFunctionValue(new FunctionNode('hsl', [$deferred]), $source, $channels, null, literalRepresentation: 'stale');
        $snapshot     = serialize($input);
        $native       = (new SassColor($source, $channels, null))->toSpace($target);
        $result       = $this->interop->toSpace([$input, new StringNode($target)]);

        expect($presentation)->toBeInstanceOf(ColorFunctionValue::class)
            ->and($result)->toBeInstanceOf(ColorFunctionValue::class);
        /** @var ColorFunctionValue $presentation */
        /** @var ColorFunctionValue $result */
        expect($result->name)->toBe($presentation->name)
            ->and($result->originChannels)->toBe($native->channels)
            ->and($presentation->originChannels)->toBe($native->channels)
            ->and($result->originAlpha)->toBe(0.0)
            ->and($result->originSrgbChannels)->toBeNull()
            ->and($result->literalRepresentation)->toBeNull()
            ->and(serialize($input))->toBe($snapshot);

        if ($result->name !== 'color-mix') {
            foreach ([$result, $presentation] as $output) {
                foreach ($channels as $index => $channel) {
                    $node = $output->arguments[0]->items[$index];

                    if ($channel === null) {
                        expect($node)->toBeInstanceOf(StringNode::class)
                            ->and($node->value)->toBe('none');
                    } else {
                        expect($node)->toBeInstanceOf(NumberNode::class);
                    }
                }
            }
        }
    })->with([['lab', 'oklab'], ['oklab', 'lab']])->with([
        [[0.5, 0.1, 0.2]], [[null, 0.1, 0.2]], [[0.5, null, 0.2]], [[0.5, 0.1, null]],
        [[null, null, 0.2]], [[null, 0.1, null]], [[0.5, null, null]], [[null, null, null]],
        [[1.5, 0.1, 0.2]], [[-0.5, 0.1, 0.2]],
    ]);

    it('keeps Cartesian cross-space Iris presentation precision distinct from native channels', function (string $source, string $target, array $channels, array $expected) {
        $input  = new ColorFunctionValue(new FunctionNode('calc', []), $source, $channels, null);
        $result = $this->interop->toSpace([$input, new StringNode($target)]);

        expect($result)->toBeInstanceOf(ColorFunctionValue::class);
        /** @var ColorFunctionValue $result */
        expect($result->name)->toBe($target)
            ->and($result->originAlpha)->toBe(0.0);

        foreach ($expected as $index => $channel) {
            expect($result->arguments[0]->items[$index]->value)->toBe($channel);
        }
    })->with([
        ['lab', 'oklab', [50.0, 10.0, 20.0], [57.01543491705545, 0.026246684345676535, 0.04928106691257811]],
        ['oklab', 'lab', [0.5, 0.1, -0.2], [37.8914466081657, 53.15890198151346, -71.04940145381732]],
    ]);

    it('uses precise origins for Cartesian cross-space data and syntax', function (string $source, string $target) {
        $channels = $source === 'lab' ? [50.0, 10.0, 20.0] : [0.5, 0.1, 0.2];
        $hint     = [0.1234567890123, 0.4567890123456, 0.6789012345678];
        $input    = new ColorFunctionValue(new FunctionNode('calc', []), $source, $channels, 0.7, $hint);
        $snapshot = serialize($input);
        $expected = (new SassColor($source, $channels, 0.7, originSrgbChannels: $hint))->toSpace($target);
        $result   = $this->interop->toSpace([$input, new StringNode($target)]);

        expect($result)->toBeInstanceOf(ColorFunctionValue::class);
        /** @var ColorFunctionValue $result */
        expect($result->name)->toBe($target)
            ->and($result->originChannels)->toBe($expected->channels)
            ->and($result->originAlpha)->toBe(0.7)
            ->and($result->originSrgbChannels)->toBeNull()
            ->and(serialize($input))->toBe($snapshot);

        foreach ([0, 1, 2] as $index) {
            expect($result->arguments[0]->items[$index])->toBeInstanceOf(NumberNode::class);
        }
    })->with([['lab', 'oklab'], ['oklab', 'lab']]);

    it('preserves polar cross-space missing channels and Iris syntax without reading presentation', function (string $source, string $target, array $channels) {
        if ($source === 'lch' && $channels[0] !== null) {
            $channels[0] *= 100.0;
        }

        $nodes = [];

        foreach ($channels as $index => $channel) {
            $value = $index === 0 && $source === 'oklch' && $channel !== null ? $channel * 100.0 : $channel;
            $nodes[] = $value === null ? new StringNode('none') : new NumberNode($value, match ($index) {
                0 => '%',
                2 => 'deg',
                default => null,
            });
        }

        $nodes[]          = new StringNode('/');
        $nodes[]          = new StringNode('none');
        $ordinary         = new FunctionNode($source, [new ListNode($nodes, 'space')]);
        $ordinarySnapshot = serialize($ordinary);
        $presentation     = $this->interop->toSpace([$ordinary, new StringNode($target)]);
        $deferred         = new FunctionInvocation(new FunctionReference('unavailable'), []);
        $input            = new ColorFunctionValue(new FunctionNode('hsl', [$deferred]), $source, $channels, null, literalRepresentation: 'stale');
        $snapshot         = serialize($input);
        $native           = (new SassColor($source, $channels, null))->toSpace($target);
        $result           = $this->interop->toSpace([$input, new StringNode($target)]);

        expect($presentation)->toBeInstanceOf(ColorFunctionValue::class)
            ->and($result)->toBeInstanceOf(ColorFunctionValue::class);
        /** @var ColorFunctionValue $presentation */
        /** @var ColorFunctionValue $result */
        expect($result->name)->toBe($presentation->name)
            ->and($result->arguments)->toEqual($presentation->arguments)
            ->and($result->originChannels)->toBe($native->channels)
            ->and($result->originAlpha)->toBe(0.0)
            ->and($result->originSrgbChannels)->toBeNull()
            ->and($result->literalRepresentation)->toBeNull()
            ->and(serialize($input))->toBe($snapshot)
            ->and(serialize($ordinary))->toBe($ordinarySnapshot);
    })->with([['lch', 'oklch'], ['oklch', 'lch']])->with([
        [[0.5, 0.1, 210.0]], [[null, 0.1, 210.0]], [[0.5, null, 210.0]], [[0.5, 0.1, null]],
        [[null, null, 210.0]], [[null, 0.1, null]], [[0.5, null, null]], [[null, null, null]],
        [[1.5, 0.1, 210.0]], [[-0.5, 0.1, 210.0]], [[0.0, 0.0, 210.0]],
    ]);

    it('preserves polar cross-space Iris precision including hue normalization', function (string $source, string $target, array $channels, array $expected) {
        $input  = new ColorFunctionValue(new FunctionNode('calc', []), $source, $channels, null);
        $result = $this->interop->toSpace([$input, new StringNode($target)]);

        expect($result)->toBeInstanceOf(ColorFunctionValue::class);
        /** @var ColorFunctionValue $result */
        expect($result->name)->toBe($target)
            ->and($result->originAlpha)->toBe(0.0);

        foreach ($expected as $index => $channel) {
            expect($result->arguments[0]->items[$index]->value)->toBe($channel);
        }
    })->with([
        ['lch', 'oklch', [50.0, 10.0, 20.0], [57.16051894498687, 0.029153666106031643, 17.222592585429915]],
        ['oklch', 'lch', [0.5, 0.1, -0.2], [40.74047946156943, 32.842709141761375, 0.4855339635561121]],
    ]);

    it('keeps polar presentation separate from precise native origin hints', function (string $source, string $target) {
        $channels    = $source === 'lch' ? [50.0, 10.0, 210.0] : [0.5, 0.1, 210.0];
        $hint        = [0.1234567890123, 0.4567890123456, 0.6789012345678];
        $input       = new ColorFunctionValue(new FunctionNode('calc', []), $source, $channels, 0.7, $hint);
        $withoutHint = new ColorFunctionValue(new FunctionNode('calc', []), $source, $channels, 0.7);
        $snapshot    = serialize($input);
        $expected    = (new SassColor($source, $channels, 0.7, originSrgbChannels: $hint))->toSpace($target);
        $plainResult = $this->interop->toSpace([$withoutHint, new StringNode($target)]);
        $result      = $this->interop->toSpace([$input, new StringNode($target)]);

        expect($plainResult)->toBeInstanceOf(ColorFunctionValue::class)
            ->and($result)->toBeInstanceOf(ColorFunctionValue::class);
        /** @var ColorFunctionValue $plainResult */
        /** @var ColorFunctionValue $result */
        expect($result->arguments)->toEqual($plainResult->arguments)
            ->and($result->originChannels)->toBe($expected->channels)
            ->and($result->originChannels)->not->toBe($plainResult->originChannels)
            ->and($result->originAlpha)->toBe(0.7)
            ->and($result->originSrgbChannels)->toBeNull()
            ->and(serialize($input))->toBe($snapshot);
    })->with([['lch', 'oklch'], ['oklch', 'lch']]);

    it('converts polar native channels to Cartesian spaces without reading presentation', function (string $source, string $target, array $channels) {
        if ($source === 'lch' && $channels[0] !== null) {
            $channels[0] *= 100.0;
        }

        $nodes = [];

        foreach ($channels as $index => $channel) {
            $value = $index === 0 && $source === 'oklch' && $channel !== null ? $channel * 100.0 : $channel;
            $nodes[] = $value === null ? new StringNode('none') : new NumberNode($value, match ($index) {
                0 => '%',
                2 => 'deg',
                default => null,
            });
        }

        $nodes[]          = new StringNode('/');
        $nodes[]          = new StringNode('none');
        $ordinary         = new FunctionNode($source, [new ListNode($nodes, 'space')]);
        $ordinarySnapshot = serialize($ordinary);
        $presentation     = $this->interop->toSpace([$ordinary, new StringNode($target)]);
        $deferred         = new FunctionInvocation(new FunctionReference('unavailable'), []);
        $input            = new ColorFunctionValue(new FunctionNode('hsl', [$deferred]), $source, $channels, null, literalRepresentation: 'stale');
        $snapshot         = serialize($input);
        $native           = (new SassColor($source, $channels, null))->toSpace($target);
        $result           = $this->interop->toSpace([$input, new StringNode($target)]);

        expect($presentation)->toBeInstanceOf(ColorFunctionValue::class)
            ->and($result)->toBeInstanceOf(ColorFunctionValue::class);
        /** @var ColorFunctionValue $presentation */
        /** @var ColorFunctionValue $result */
        expect($result->name)->toBe($presentation->name)
            ->and($result->originColorSpace)->toBe($target)
            ->and($result->originChannels)->toBe($native->channels)
            ->and($result->originAlpha)->toBe(0.0)
            ->and($result->originSrgbChannels)->toBeNull()
            ->and($result->literalRepresentation)->toBeNull()
            ->and(serialize($input))->toBe($snapshot)
            ->and(serialize($ordinary))->toBe($ordinarySnapshot);

        if ($result->name !== 'color-mix' && $channels[0] === null) {
            expect($result->arguments[0]->items[0])->toBeInstanceOf(StringNode::class)
                ->and($result->arguments[0]->items[0]->value)->toBe('none');
        }
    })->with([['lch', 'lab'], ['lch', 'oklab'], ['oklch', 'lab'], ['oklch', 'oklab']])->with([
        [[0.5, 0.1, 210.0]], [[null, 0.1, 210.0]], [[0.5, null, 210.0]], [[0.5, 0.1, null]],
        [[null, null, 210.0]], [[null, 0.1, null]], [[0.5, null, null]], [[null, null, null]],
        [[0.0, 0.0, 210.0]], [[0.0, 0.1, 210.0]], [[1.5, 0.1, 210.0]], [[-0.5, 0.1, 210.0]],
        [[1.5, null, 210.0]], [[1.5, 0.1, null]],
    ]);

    it('preserves polar to Cartesian presentation precision', function (string $source, string $target, array $channels, array $expected) {
        $input  = new ColorFunctionValue(new FunctionNode('calc', []), $source, $channels, null);
        $result = $this->interop->toSpace([$input, new StringNode($target)]);

        expect($result)->toBeInstanceOf(ColorFunctionValue::class);
        /** @var ColorFunctionValue $result */
        expect($result->name)->toBe($target);

        foreach ($expected as $index => $channel) {
            expect($result->arguments[0]->items[$index]->value)->toBe($channel);
        }
    })->with([
        ['lch', 'lab', [50.0, 10.0, 20.0], [50.0, 9.396926207859085, 3.420201433256687]],
        ['lch', 'oklab', [50.0, 10.0, 20.0], [57.16051894498687, 0.02784646486332465, 0.008631954705488443]],
        ['oklch', 'lab', [0.5, 0.1, -0.2], [40.74047946156941, 32.84152990680694, 0.2783112478039973]],
        ['oklch', 'oklab', [0.5, 0.1, -0.2], [50.0, 0.09999939076577949, -0.00034906514152238666]],
    ]);

    it('preserves zero-lightness presentation separately from native missing chromatic channels', function (string $source, string $target) {
        $channels = [0.0, 0.1, 210.0];
        $input    = new ColorFunctionValue(new FunctionNode('calc', []), $source, $channels, null);
        $result   = $this->interop->toSpace([$input, new StringNode($target)]);

        expect($result)->toBeInstanceOf(ColorFunctionValue::class);
        /** @var ColorFunctionValue $result */
        expect($result->name)->toBe($target);

        foreach ([1, 2] as $index) {
            $node = $result->arguments[0]->items[$index];
            expect($node)->toBeInstanceOf(NumberNode::class)
                ->and($node->value)->not->toBe(0.0);

            if ($source === 'lch') {
                expect($result->originChannels[$index])->toBeNull();
            } else {
                expect($result->originChannels[$index])->not->toBeNull();
            }
        }
    })->with([['lch', 'lab'], ['oklch', 'oklab']]);

    it('uses precise origins for polar to Cartesian native channels', function (string $source, string $target) {
        $channels = $source === 'lch' ? [50.0, 0.1, 210.0] : [0.5, 0.1, 210.0];
        $hint     = [0.1234567890123, 0.4567890123456, 0.6789012345678];
        $input    = new ColorFunctionValue(new FunctionNode('calc', []), $source, $channels, 0.7, $hint, 'stale');
        $snapshot = serialize($input);
        $expected = (new SassColor($source, $channels, 0.7, originSrgbChannels: $hint))->toSpace($target);
        $result   = $this->interop->toSpace([$input, new StringNode($target)]);

        expect($result)->toBeInstanceOf(ColorFunctionValue::class);
        /** @var ColorFunctionValue $result */
        expect($result->originChannels)->toBe($expected->channels)
            ->and($result->originAlpha)->toBe(0.7)
            ->and($result->originSrgbChannels)->toBeNull()
            ->and($result->literalRepresentation)->toBeNull()
            ->and(serialize($input))->toBe($snapshot);
    })->with([['lch', 'lab'], ['lch', 'oklab'], ['oklch', 'lab'], ['oklch', 'oklab']]);

    it('preserves literal perceptual channels and alpha across accepted AST forms', function (string $literal, array $channels, float $alpha, string $kind, string $target) {
        $input    = $kind === 'color' ? new ColorNode($literal) : new StringNode($literal, $kind === 'quoted');
        $snapshot = serialize($input);
        $expected = (new SassColor('rgb', $channels, $alpha))->toSpace($target);
        $result   = $this->interop->toSpace([$input, new StringNode($target)]);

        expect($result)->toBeInstanceOf(ColorFunctionValue::class);
        /** @var ColorFunctionValue $result */
        expect($result->name)->toBe($target)
            ->and($result->originColorSpace)->toBe($target)
            ->and($result->originChannels)->toBe($expected->channels)
            ->and($result->originAlpha)->toBe($alpha)
            ->and($result->originSrgbChannels)->toBeNull()
            ->and($result->literalRepresentation)->toBeNull()
            ->and(serialize($input))->toBe($snapshot);
    })->with([
        ['red', [255.0, 0.0, 0.0], 1.0],
        ['#12345678', [18.0, 52.0, 86.0], 120.0 / 255.0],
        ['transparent', [0.0, 0.0, 0.0], 0.0],
        ['gray', [128.0, 128.0, 128.0], 1.0],
        ['white', [255.0, 255.0, 255.0], 1.0],
        ['#010101', [1.0, 1.0, 1.0], 1.0],
    ])->with(['color', 'string', 'quoted'])->with(['lab', 'lch', 'oklab', 'oklch']);

    it('keeps Iris literal presentation precision separate from native perceptual data', function (string $target, array $expected) {
        $result = $this->interop->toSpace([new ColorNode('red'), new StringNode($target)]);

        expect($result)->toBeInstanceOf(ColorFunctionValue::class);
        /** @var ColorFunctionValue $result */
        expect($result->name)->toBe($target);

        foreach ($expected as $index => $channel) {
            expect($result->arguments[0]->items[$index]->value)->toBe($channel);
        }

        expect($result->arguments[0]->items[2]->value)->not->toBe($result->originChannels[2]);
    })->with([
        ['lab', [54.29054140467193, 80.80492817043528, 69.89096476862426]],
        ['lch', [54.29054140467193, 106.83718160321472, 40.8576565050116]],
        ['oklab', [62.79553639214313, 0.22486306842627424, 0.12584627733058495]],
        ['oklch', [62.79553639214313, 0.25768330380536064, 29.233880279627893]],
    ]);

    it('keeps powerless literal hue missing in polar presentation', function (string $target) {
        $result = $this->interop->toSpace([new ColorNode('black'), new StringNode($target)]);

        expect($result)->toBeInstanceOf(ColorFunctionValue::class);
        /** @var ColorFunctionValue $result */
        expect($result->originChannels[2])->toBeNull()
            ->and($result->arguments[0]->items[2])->toBeInstanceOf(StringNode::class)
            ->and($result->arguments[0]->items[2]->value)->toBe('none');
    })->with(['lch', 'oklch']);

    it('reports unsupported target spaces before parsing input channels', function (bool $functional) {
        $input = $functional ? new FunctionNode('rgb', [new NumberNode(10.0)]) : new ColorNode('invalid');

        expect(fn() => $this->interop->toSpace([$input, new StringNode('unknown')]))
            ->toThrow(UnsupportedColorSpaceException::class);
    })->with([false, true]);

    it('preserves ordinary legacy perceptual fields across argument forms', function (string $name, string $source, array $channels, string $target, string $form) {
        $nodes = [];

        foreach ($channels as $index => $channel) {
            $nodes[] = new NumberNode($channel, $source === 'rgb' ? null : ($index === 0 ? 'deg' : '%'));
        }

        if ($form === 'space') {
            $nodes[] = new StringNode('/');
        }

        $nodes[]  = new NumberNode(0.7);
        $input    = new FunctionNode($name, $form === 'space' ? [new ListNode($nodes, 'space')] : $nodes);
        $snapshot = serialize($input);
        $expected = (new SassColor($source, $channels, 0.7))->toSpace($target);
        $result   = $this->interop->toSpace([$input, new StringNode($target)]);

        expect($result)->toBeInstanceOf(ColorFunctionValue::class);
        /** @var ColorFunctionValue $result */
        expect($result->name)->toBe($target)
            ->and($result->originChannels)->toBe($expected->channels)
            ->and($result->originAlpha)->toBe(0.7)
            ->and($result->originSrgbChannels)->toBeNull()
            ->and($result->literalRepresentation)->toBeNull()
            ->and(serialize($input))->toBe($snapshot);
    })->with([
        ['rgb', 'rgb', [10.0, 20.0, 30.0]], ['rgba', 'rgb', [10.0, 20.0, 30.0]],
        ['hsl', 'hsl', [210.0, 20.0, 30.0]], ['hsla', 'hsl', [210.0, 20.0, 30.0]],
        ['hwb', 'hwb', [210.0, 20.0, 30.0]],
    ])->with(['lab', 'lch', 'oklab', 'oklch'])->with(['space', 'fourth']);

    it('preserves ordinary legacy percentage alpha presentation separately from native data', function (string $name, string $target) {
        $input  = (new Parser())->parseInlineExpression($name . '(10 20 30 / 70%)');
        $result = $this->interop->toSpace([$input, new StringNode($target)]);

        expect($result)->toBeInstanceOf(ColorFunctionValue::class);
        /** @var ColorFunctionValue $result */
        expect($result->originAlpha)->toBe(1.0)
            ->and($result->arguments[0]->items[4]->value)->toBe(0.7);
    })->with(['rgb', 'rgba', 'hsl', 'hsla', 'hwb'])->with(['lab', 'lch', 'oklab', 'oklch']);

    it('keeps explicit missing HSL lightness across function aliases', function (string $name, string $target) {
        $input  = (new Parser())->parseInlineExpression($name . '(210 20% none / .7)');
        $result = $this->interop->toSpace([$input, new StringNode($target)]);

        expect($result)->toBeInstanceOf(ColorFunctionValue::class);
        /** @var ColorFunctionValue $result */
        expect($result->arguments[0]->items[0])->toBeInstanceOf(StringNode::class)
            ->and($result->arguments[0]->items[0]->value)->toBe('none')
            ->and($result->originAlpha)->toBe(0.7);
    })->with(['hsl', 'hsla'])->with(['lab', 'lch', 'oklab', 'oklch']);

    it('keeps numeric HWB hue when whiteness and blackness are missing', function (string $target) {
        $input    = (new Parser())->parseInlineExpression('hwb(210 none none / .7)');
        $expected = (new SassColor('hwb', [210.0, null, null], 0.7))->toSpace($target);
        $result   = $this->interop->toSpace([$input, new StringNode($target)]);

        expect($result)->toBeInstanceOf(ColorFunctionValue::class);
        /** @var ColorFunctionValue $result */
        expect($result->originChannels)->toBe($expected->channels)
            ->and($result->arguments[0]->items[0]->value)->toBe('none')
            ->and($result->arguments[0]->items[1]->value)->toBe('none')
            ->and($result->arguments[0]->items[2])->toBeInstanceOf(NumberNode::class);
    })->with(['lch', 'oklch']);

    it('retains ordinary legacy color mix precision from raw destination channels', function (string $target, array $expected) {
        $input    = new FunctionNode('hsl', [new NumberNode(210.0), new NumberNode(120.0), new NumberNode(150.0), new NumberNode(0.7)]);
        $snapshot = serialize($input);
        $result   = $this->interop->toSpace([$input, new StringNode($target)]);

        expect($result)->toBeInstanceOf(ColorFunctionValue::class);
        /** @var ColorFunctionValue $result */
        expect($result->name)->toBe('color-mix')
            ->and($result->originColorSpace)->toBe($target)
            ->and($result->originAlpha)->toBe(0.7)
            ->and(serialize($input))->toBe($snapshot);

        $nodes = $result->arguments[1]->items[0]->arguments[0]->items;

        foreach ($expected as $index => $channel) {
            expect($nodes[$index + 1]->value)->toBe($channel);
        }
    })->with([
        ['lab', [3.339048904048815, 3.051960035938115, 1.1582055363237234]],
        ['lch', [3.339048904048815, 3.051960035938115, 1.1582055363237234]],
        ['oklab', [3.3390489040488185, 3.051960035938112, 1.1582055363237242]],
        ['oklch', [3.3390489040488185, 3.051960035938112, 1.1582055363237242]],
    ]);

    it('preserves ordinary perceptual range handling after legacy input preparation', function (string $expression, string $target) {
        $input    = (new Parser())->parseInlineExpression($expression);
        $snapshot = serialize($input);
        $result   = $this->interop->toSpace([$input, new StringNode($target)]);

        expect($result)->toBeInstanceOf(ColorFunctionValue::class);
        /** @var ColorFunctionValue $result */
        expect($result->name)->toBe('color-mix')
            ->and($result->originColorSpace)->toBe($target)
            ->and($result->originAlpha)->toBe(0.7)
            ->and(serialize($input))->toBe($snapshot);
    })->with([
        ['lab(150% 10 20 / .7)', 'lch'], ['lab(150% 10 20 / .7)', 'oklch'],
        ['oklch(1.5 .1 210 / .7)', 'lab'], ['lch(150% 10 20 / .7)', 'oklab'],
    ]);

    it('preserves ordinary Cartesian missing lightness in polar targets', function (string $target) {
        $input  = (new Parser())->parseInlineExpression('lab(none 10 20)');
        $result = $this->interop->toSpace([$input, new StringNode($target)]);

        expect($result)->toBeInstanceOf(ColorFunctionValue::class);
        /** @var ColorFunctionValue $result */
        expect($result->originChannels[0])->toBeNull()
            ->and($result->arguments[0]->items[0]->value)->toBe('none');
    })->with(['lch', 'oklch']);

    it('retains low-level CSS color fallback syntax separately from native fields', function (string $target) {
        $input  = (new Parser())->parseInlineExpression('color(lab .2 .4 .6)');
        $result = $this->interop->toSpace([$input, new StringNode($target)]);

        expect($result)->toBeInstanceOf(ColorFunctionValue::class);
        /** @var ColorFunctionValue $result */
        expect($result->name)->toBe($target)
            ->and($result->originChannels[0])->toBeGreaterThan(0.0)
            ->and($result->arguments[0]->items[0]->value)->toBe(0.0)
            ->and($result->arguments[0]->items[1]->value)->toBe(0.0)
            ->and($result->arguments[0]->items[2]->value)->toBe('none');
    })->with(['lch', 'oklch']);

    it('retains low-level Cartesian CSS fallback syntax separately from native channels', function (string $source, string $target) {
        $input    = (new Parser())->parseInlineExpression('color(' . $source . ' .2 .4 .6)');
        $snapshot = serialize($input);
        $result   = $this->interop->toSpace([$input, new StringNode($target)]);

        expect($result)->toBeInstanceOf(ColorFunctionValue::class);
        /** @var ColorFunctionValue $result */
        expect($result->name)->toBe($target)
            ->and($result->originChannels)->not->toBe([0.0, 0.0, 0.0])
            ->and(serialize($input))->toBe($snapshot);

        foreach ($result->arguments[0]->items as $node) {
            expect($node)->toBeInstanceOf(NumberNode::class)
                ->and($node->value)->toBe(0.0);
        }
    })->with([['lab', 'oklab'], ['oklab', 'lab']]);

    it('retains fully missing low-level CSS fallback syntax with resolved native channels', function (string $source, string $target) {
        $input    = (new Parser())->parseInlineExpression('color(' . $source . ' none none none)');
        $snapshot = serialize($input);
        $result   = $this->interop->toSpace([$input, new StringNode($target)]);

        expect($result)->toBeInstanceOf(ColorFunctionValue::class);
        /** @var ColorFunctionValue $result */
        expect($result->name)->toBe($target)
            ->and($result->originChannels)->toBe([0.0, 0.0, 0.0])
            ->and($result->originAlpha)->toBe(1.0)
            ->and(serialize($input))->toBe($snapshot);

        foreach ($result->arguments[0]->items as $node) {
            expect($node)->toBeInstanceOf(StringNode::class)
                ->and($node->value)->toBe('none');
        }
    })->with([['lab', 'oklab'], ['oklab', 'lab']]);

    it('keeps ordinary HSL arguments when converting to its own legacy space', function () {
        $input  = (new Parser())->parseInlineExpression('hsl(210 20% 30% / .7)');
        $result = $this->interop->toSpace([$input, new StringNode('hsl')]);

        expect($result)->toBeInstanceOf(ColorFunctionValue::class);
        /** @var ColorFunctionValue $result */
        expect($result->originColorSpace)->toBe('hsl')
            ->and($result->originChannels)->toBe([210.0, 20.0, 30.0])
            ->and($result->originAlpha)->toBe(0.7)
            ->and($result->arguments)->toBe($input->arguments);
    });

    it('converts computed legacy colors to perceptual spaces without reading presentation', function (string $source, string $target, array $channels) {
        $nodes = [];

        foreach ($channels as $index => $channel) {
            $nodes[] = $channel === null
                ? new StringNode('none')
                : new NumberNode($channel, $source === 'rgb' ? null : ($index === 0 ? 'deg' : '%'));
        }

        $nodes[]          = new StringNode('/');
        $nodes[]          = new StringNode('none');
        $ordinary         = new FunctionNode($source, [new ListNode($nodes, 'space')]);
        $ordinarySnapshot = serialize($ordinary);
        $presentation     = $this->interop->toSpace([$ordinary, new StringNode($target)]);
        $deferred         = new FunctionInvocation(new FunctionReference('unavailable'), []);
        $input            = new ColorFunctionValue(new FunctionNode('lab', [$deferred]), $source, $channels, null, literalRepresentation: 'stale');
        $snapshot         = serialize($input);
        $native           = (new SassColor($source, $channels, null))->toSpace($target);
        $result           = $this->interop->toSpace([$input, new StringNode($target)]);

        expect($presentation)->toBeInstanceOf(ColorFunctionValue::class)
            ->and($result)->toBeInstanceOf(ColorFunctionValue::class);
        /** @var ColorFunctionValue $presentation */
        /** @var ColorFunctionValue $result */
        expect($result->name)->toBe($presentation->name)
            ->and($result->arguments)->toEqual($presentation->arguments)
            ->and($result->originChannels)->toBe($native->channels)
            ->and($result->originAlpha)->toBe(0.0)
            ->and($result->originSrgbChannels)->toBeNull()
            ->and($result->literalRepresentation)->toBeNull()
            ->and(serialize($input))->toBe($snapshot)
            ->and(serialize($ordinary))->toBe($ordinarySnapshot);
    })->with(['rgb', 'hsl', 'hwb'])->with(['lab', 'lch', 'oklab', 'oklch'])->with([
        [[210.0, 50.0, 40.0]], [[null, 50.0, 40.0]], [[210.0, null, 40.0]], [[210.0, 50.0, null]],
        [[null, null, 40.0]], [[null, 50.0, null]], [[210.0, null, null]], [[null, null, null]],
        [[0.0, 0.0, 0.0]], [[0.0, 0.0, 100.0]], [[210.0, 150.0, 40.0]], [[210.0, 50.0, 140.0]],
    ]);

    it('uses precise legacy origins for perceptual data and output', function (string $source, string $target) {
        $channels = [210.0, 50.0, 40.0];
        $hint     = [0.1234567890123, 0.4567890123456, 0.6789012345678];
        $deferred = new FunctionInvocation(new FunctionReference('unavailable'), []);
        $input    = new ColorFunctionValue(new FunctionNode('hsl', [$deferred]), $source, $channels, 0.7, $hint, 'stale');
        $snapshot = serialize($input);
        $expected = (new SassColor($source, $channels, 0.7, originSrgbChannels: $hint))->toSpace($target);
        $result   = $this->interop->toSpace([$input, new StringNode($target)]);

        expect($result)->toBeInstanceOf(ColorFunctionValue::class);
        /** @var ColorFunctionValue $result */
        expect($result->originChannels)->toBe($expected->channels)
            ->and($result->originAlpha)->toBe(0.7)
            ->and($result->originSrgbChannels)->toBeNull()
            ->and($result->literalRepresentation)->toBeNull()
            ->and($result->name)->toBe($target)
            ->and(serialize($input))->toBe($snapshot);

        foreach ($expected->channels as $index => $channel) {
            $value = $index === 0 && ($target === 'oklab' || $target === 'oklch') ? $channel * 100.0 : $channel;
            expect($result->arguments[0]->items[$index])->toBeInstanceOf(NumberNode::class)
                ->and($result->arguments[0]->items[$index]->value)->toBe($value);
        }
    })->with(['rgb', 'hsl', 'hwb'])->with(['lab', 'lch', 'oklab', 'oklch']);

    it('resolves missing RGB inputs before computing perceptual lightness', function (string $target) {
        $input  = new ColorFunctionValue(new FunctionNode('calc', []), 'rgb', [null, 40.0, 80.0], null);
        $result = $this->interop->toSpace([$input, new StringNode($target)]);

        expect($result)->toBeInstanceOf(ColorFunctionValue::class);
        /** @var ColorFunctionValue $result */
        $lightness = $result->originChannels[0];
        expect($lightness)->toBeGreaterThan(0.0)
            ->and($result->arguments[0]->items[0])->toBeInstanceOf(NumberNode::class)
            ->and($result->arguments[0]->items[0]->value)->toBe(
                $target === 'oklab' || $target === 'oklch' ? $lightness * 100.0 : $lightness,
            );
    })->with(['lab', 'lch', 'oklab', 'oklch']);

    it('resolves missing alpha from adjusted polar metadata before emitting cross-space syntax', function (string $source, string $target, string $adjustment, string $chromatic) {
        $lightness = $source === 'lch' ? '50%' : '.5';
        $color     = $source . '(' . $lightness . ' ' . $chromatic . ' / none)';

        $css = (new Compiler())->compileString(
            '@use "sass:color"; @use "sass:meta"; .alpha { value: meta.inspect(color.to-space(color.adjust('
            . $color . ', $lightness: ' . $adjustment . '), ' . $target . ')); }',
        );

        expect($css)->toContain('/ 0)');
    })->with([
        ['lch', 'oklch'], ['oklch', 'lch'], ['lch', 'lab'], ['lch', 'oklab'], ['oklch', 'lab'], ['oklch', 'oklab'],
    ])->with(['-100%', '0%', '100%'])->with(['10 20', 'none none']);

    it('preserves ordinary perceptual same-space syntax and nullable fields', function (string $space, int $mask, string $form) {
        $ok     = $space === 'oklab' || $space === 'oklch';
        $values = [$ok ? 0.5 : 50.0, 0.1, 210.0];
        $nodes  = [];

        foreach ($values as $index => $value) {
            $nodes[] = ($mask & (1 << $index)) !== 0 ? new StringNode('none') : new NumberNode($value);
        }

        $items       = $nodes;
        $items[]     = new StringNode('/');
        $items[]     = new StringNode('none');
        $arguments   = $form === 'space' ? [new ListNode($items, 'space')] : $items;
        $dynamicName = new StringNode('unresolved');
        $input       = new FunctionNode(strtoupper($space), $arguments, 19, true, 2, $dynamicName);
        $snapshot    = serialize($input);
        $result      = $this->interop->toSpace([$input, new StringNode($space)]);

        expect($result)->toBeInstanceOf(ColorFunctionValue::class);
        /** @var ColorFunctionValue $result */
        expect($result->name)->toBe(strtoupper($space))
            ->and($result->arguments)->toBe($arguments)
            ->and($result->line)->toBe(19)
            ->and($result->modernSyntax)->toBeTrue()
            ->and($result->parenthesized)->toBe(2)
            ->and($result->dynamicName)->toBe($dynamicName)
            ->and($result->originColorSpace)->toBe($space)
            ->and($result->originAlpha)->toBeNull()
            ->and($result->originSrgbChannels)->toBeNull()
            ->and($result->literalRepresentation)->toBeNull()
            ->and(serialize($input))->toBe($snapshot);

        foreach ($values as $index => $value) {
            expect($result->originChannels[$index])->toBe(($mask & (1 << $index)) !== 0 ? null : $value);
        }
    })->with(['lab', 'lch', 'oklab', 'oklch'])->with(range(0, 7))->with(['flat', 'space']);

    it('keeps the ordinary percentage lightness threshold in the same perceptual space', function (string $space, float $lightness, bool $mix) {
        $input    = new FunctionNode($space, [new NumberNode($lightness, '%'), new NumberNode(0.1), new NumberNode(210.0)]);
        $snapshot = serialize($input);
        $result   = $this->interop->toSpace([$input, new StringNode($space)]);

        expect($result)->toBeInstanceOf(ColorFunctionValue::class);
        /** @var ColorFunctionValue $result */
        expect($result->name)->toBe($mix ? 'color-mix' : $space)
            ->and($result->originChannels[0])->toBe($space === 'oklab' || $space === 'oklch' ? $lightness / 100.0 : $lightness)
            ->and($result->originAlpha)->toBe(1.0)
            ->and(serialize($input))->toBe($snapshot);
    })->with(['lab', 'lch', 'oklab', 'oklch'])->with([
        [100.0 + 1e-10, false], [100.0 + 2e-10, true],
        [-1e-10, false], [-2e-10, true], [50.0, false], [150.0, true],
    ]);

    it('preserves bare ordinary OK lightness syntax even outside the native range', function (string $space, float $lightness) {
        $input  = new FunctionNode($space, [new NumberNode($lightness), new NumberNode(0.1), new NumberNode(210.0)]);
        $result = $this->interop->toSpace([$input, new StringNode($space)]);

        expect($result)->toBeInstanceOf(ColorFunctionValue::class);
        /** @var ColorFunctionValue $result */
        expect($result->name)->toBe($space)
            ->and($result->arguments)->toBe($input->arguments)
            ->and($result->originChannels[0])->toBe($lightness);
    })->with(['oklab', 'oklch'])->with([1.5, 50.0]);

    it('preserves same-space calc lightness syntax without inventing a native number', function (string $space) {
        $input  = new FunctionNode($space, [new FunctionNode('calc', [new NumberNode(50.0, '%')]), new NumberNode(0.1), new NumberNode(210.0)]);
        $result = $this->interop->toSpace([$input, new StringNode($space)]);

        expect($result)->toBeInstanceOf(ColorFunctionValue::class);
        /** @var ColorFunctionValue $result */
        expect($result->arguments)->toBe($input->arguments)
            ->and($result->originChannels)->toBe([null, 0.1, 210.0]);
    })->with(['lab', 'lch', 'oklab', 'oklch']);

    it('validates ordinary same-space lightness before native alpha', function (string $space, string $unit) {
        $input = new FunctionNode($space, [new NumberNode(50.0, $unit), new NumberNode(0.1), new NumberNode(210.0), new StringNode('/'), new FunctionNode('var', [new StringNode('--alpha')])]);

        expect(fn() => $this->interop->toSpace([$input, new StringNode($space)]))
            ->toThrow(MissingFunctionArgumentsException::class, 'to-space() expects percentage values');
    })->with(['lab', 'lch', 'oklab', 'oklch'])->with(['px', '']);

    it('preserves the unsupported color diagnostic for an unknown same-space request', function (string $channels) {
        $input = (new Parser())->parseInlineExpression('color(unknown ' . $channels . ')');

        expect(fn() => $this->interop->toSpace([$input, new StringNode('unknown')]))
            ->toThrow(UnsupportedColorValueException::class, "Unsupported color value 'unknown'.");
    })->with(['.2 .4 .6', 'none none none', '.2 4px .6', '.2 .4 .6 / var(--alpha)']);

    it('preserves perceptual same-space identity including nullable alpha and hints', function (string $space) {
        $channels = $space === 'oklab' || $space === 'oklch' ? [0.5, null, null] : [50.0, null, null];
        $hint     = [0.2, 0.4, 0.6];
        $input    = new ColorFunctionValue(new FunctionNode('calc', [new StringNode('unresolved')]), $space, $channels, null, $hint, 'stale');
        $snapshot = serialize($input);

        expect($this->interop->toSpace([$input, new StringNode($space)]))->toBe($input)
            ->and(serialize($input))->toBe($snapshot);
    })->with(['lab', 'lch', 'oklab', 'oklch']);

    it('preserves native fields when perceptual same-space conversion emits color mix', function (string $space) {
        $channels = $space === 'oklab' || $space === 'oklch' ? [1.5, 0.1, 0.2] : [150.0, 10.0, 20.0];
        $hint     = [0.2, 0.4, 0.6];
        $input    = new ColorFunctionValue(new FunctionNode('calc', []), $space, $channels, null, $hint, 'stale');
        $result   = $this->interop->toSpace([$input, new StringNode($space)]);

        expect($result)->toBeInstanceOf(ColorFunctionValue::class);
        /** @var ColorFunctionValue $result */
        expect($result->name)->toBe('color-mix')
            ->and($result->originChannels)->toBe($channels)
            ->and($result->originAlpha)->toBeNull()
            ->and($result->originSrgbChannels)->toBe($hint)
            ->and($result->literalRepresentation)->toBeNull();
    })->with(['lab', 'lch', 'oklab', 'oklch']);

    it('keeps the native lightness threshold for perceptual same-space identity', function (string $space, float $lightness, bool $mix) {
        $input  = new ColorFunctionValue(new FunctionNode('calc', []), $space, [$lightness, 0.1, 0.2], null);
        $result = $this->interop->toSpace([$input, new StringNode($space)]);

        if ($mix) {
            expect($result)->toBeInstanceOf(ColorFunctionValue::class);
            /** @var ColorFunctionValue $result */
            expect($result->name)->toBe('color-mix');
        } else {
            expect($result)->toBe($input);
        }
    })->with([
        ['oklab', 1.0 + 1e-12, false], ['oklab', 1.0 + 2e-12, true],
        ['oklch', 1.0 + 1e-12, false], ['oklch', 1.0 + 2e-12, true],
    ]);

    it('preserves the ordinary Cartesian AST path for polar conversion', function (string $source, string $target, string $mode) {
        $lightness = $source === 'lab' ? '50%' : '.5';
        $chromatic = match ($mode) {
            'missing'   => 'none none',
            'powerless' => '0 0',
            default     => '.1 .2',
        };

        $input    = (new Parser())->parseInlineExpression($source . '(' . $lightness . ' ' . $chromatic . ')');
        $snapshot = serialize($input);
        $result   = $this->interop->toSpace([$input, new StringNode($target)]);

        expect($result)->toBeInstanceOf(ColorFunctionValue::class);
        /** @var ColorFunctionValue $result */
        expect($result->originColorSpace)->toBe($target)
            ->and(serialize($input))->toBe($snapshot);

        $nodes = $result->arguments[0]->items;

        if ($mode === 'missing') {
            expect($result->originChannels[1])->toBeNull()
                ->and($result->originChannels[2])->toBeNull()
                ->and($nodes[1]->value)->toBe('none')
                ->and($nodes[2]->value)->toBe('none');
        } else {
            expect($nodes[1])->toBeInstanceOf(NumberNode::class);

            if ($mode === 'powerless') {
                expect($nodes[2]->value)->toBe('none');
            } else {
                expect($nodes[2])->toBeInstanceOf(NumberNode::class);
            }
        }
    })->with([
        ['lab', 'lch', 'present'], ['lab', 'oklch', 'present'],
        ['oklab', 'lch', 'present'], ['oklab', 'oklch', 'present'],
        ['lab', 'lch', 'missing'], ['lab', 'oklch', 'missing'],
        ['oklab', 'lch', 'missing'], ['oklab', 'oklch', 'missing'],
        ['lab', 'lch', 'powerless'], ['lab', 'oklch', 'powerless'],
        ['oklab', 'lch', 'powerless'], ['oklab', 'oklch', 'powerless'],
    ]);

    it('preserves ordinary Cartesian polar fields across argument forms', function (string $source, string $target, string $form) {
        $channels = $source === 'lab' ? [50.0, 10.0, 20.0] : [0.5, 0.1, 0.2];
        $nodes    = [];

        foreach ($channels as $channel) {
            $nodes[] = new NumberNode($channel);
        }

        $alpha = new NumberNode(0.7);

        if ($form === 'nested-slash') {
            $nodes[2] = new ListNode([$nodes[2], new StringNode('/'), $alpha], 'space');
        } else {
            if ($form !== 'fourth') {
                $nodes[] = new StringNode('/');
            }

            $nodes[] = $alpha;
        }

        $input    = new FunctionNode($source, $form === 'space' ? [new ListNode($nodes, 'space')] : $nodes);
        $snapshot = serialize($input);
        $expected = (new SassColor($source, $channels, 0.7))->toSpace($target);
        $result   = $this->interop->toSpace([$input, new StringNode($target)]);

        expect($result)->toBeInstanceOf(ColorFunctionValue::class);
        /** @var ColorFunctionValue $result */
        expect($result->name)->toBe($target)
            ->and($result->originColorSpace)->toBe($target)
            ->and($result->originChannels)->toBe($expected->channels)
            ->and($result->originAlpha)->toBe(0.7)
            ->and($result->originSrgbChannels)->toBeNull()
            ->and($result->literalRepresentation)->toBeNull()
            ->and($result->arguments[0]->items[4]->value)->toBe(0.7)
            ->and(serialize($input))->toBe($snapshot);
    })->with(['lab', 'oklab'])->with(['lch', 'oklch'])->with(['flat', 'space', 'fourth', 'nested-slash']);

    it('preserves individual ordinary Cartesian missing channels in polar output', function (string $source, string $target, int $missing) {
        $channels           = $source === 'lab' ? [50.0, 10.0, 20.0] : [0.5, 0.1, 0.2];
        $channels[$missing] = null;
        $nodes              = [];

        foreach ($channels as $channel) {
            $nodes[] = $channel === null ? new StringNode('none') : new NumberNode($channel);
        }

        $input    = new FunctionNode($source, $nodes);
        $snapshot = serialize($input);
        $expected = (new SassColor($source, $channels, 1.0))->toSpace($target);
        $result   = $this->interop->toSpace([$input, new StringNode($target)]);

        expect($result)->toBeInstanceOf(ColorFunctionValue::class);
        /** @var ColorFunctionValue $result */
        expect($result->name)->toBe($target)
            ->and($result->originChannels)->toBe($expected->channels)
            ->and($result->arguments[0]->items[1])->toBeInstanceOf(NumberNode::class)
            ->and($result->arguments[0]->items[2])->toBeInstanceOf(NumberNode::class)
            ->and(serialize($input))->toBe($snapshot);

        if ($missing === 0) {
            expect($result->arguments[0]->items[0]->value)->toBe('none');
        }
    })->with(['lab', 'oklab'])->with(['lch', 'oklch'])->with([0, 1, 2]);

    it('keeps ordinary Cartesian explicit missing groups distinct from nested slash syntax', function (string $source, string $target, bool $nested) {
        $nodes = [new NumberNode($source === 'lab' ? 50.0 : 0.5), new StringNode('none'), new StringNode('none')];
        $alpha = new NumberNode(0.7);

        if ($nested) {
            $nodes[2] = new ListNode([$nodes[2], new StringNode('/'), $alpha], 'space');
        } else {
            $nodes[] = new StringNode('/');
            $nodes[] = $alpha;
        }

        $input    = new FunctionNode($source, [new ListNode($nodes, 'space')]);
        $snapshot = serialize($input);
        $result   = $this->interop->toSpace([$input, new StringNode($target)]);

        expect($result)->toBeInstanceOf(ColorFunctionValue::class);
        /** @var ColorFunctionValue $result */
        expect($result->originChannels[1])->toBeNull()
            ->and($result->originChannels[2])->toBeNull()
            ->and($result->originAlpha)->toBe(0.7)
            ->and($result->arguments[0]->items[2]->value)->toBe('none')
            ->and(serialize($input))->toBe($snapshot);

        if ($nested) {
            expect($result->arguments[0]->items[1])->toBeInstanceOf(NumberNode::class);
        } else {
            expect($result->arguments[0]->items[1]->value)->toBe('none');
        }
    })->with(['lab', 'oklab'])->with(['lch', 'oklch'])->with([false, true]);

    it('preserves ordinary Cartesian alpha syntax separately from native alpha in polar output', function (string $source, string $target, string $alpha, float $native, float $display) {
        $channels = $source === 'lab' ? '50 10 20' : '.5 .1 .2';
        $input    = (new Parser())->parseInlineExpression($source . '(' . $channels . ' / ' . $alpha . ')');
        $result   = $this->interop->toSpace([$input, new StringNode($target)]);

        expect($result)->toBeInstanceOf(ColorFunctionValue::class);
        /** @var ColorFunctionValue $result */
        expect($result->originAlpha)->toBe($native)
            ->and($result->arguments[0]->items[4]->value)->toBe($display);
    })->with(['lab', 'oklab'])->with(['lch', 'oklch'])->with([['70%', 1.0, 0.7], ['none', 0.0, 0.0]]);

    it('retains ordinary Cartesian color mix XYZ precision in polar output', function (string $source, string $target, array $expected) {
        $input    = new FunctionNode($source, [new NumberNode(400.0), new NumberNode(-20.0), new NumberNode(300.0), new NumberNode(0.7)]);
        $snapshot = serialize($input);
        $result   = $this->interop->toSpace([$input, new StringNode($target)]);

        expect($result)->toBeInstanceOf(ColorFunctionValue::class);
        /** @var ColorFunctionValue $result */
        expect($result->name)->toBe('color-mix')
            ->and($result->originColorSpace)->toBe($target)
            ->and($result->originAlpha)->toBe(0.7)
            ->and(serialize($input))->toBe($snapshot);

        $nodes = $result->arguments[1]->items[0]->arguments[0]->items;

        foreach ($expected as $index => $channel) {
            expect($nodes[$index + 1]->value)->toBe($channel);
        }
    })->with([
        ['lab', 'lch', [40.49714962634163, 45.52042522979764, 9.550414745812896]],
        ['lab', 'oklch', [40.497149626341646, 45.52042522979762, 9.550414745812898]],
        ['oklab', 'lch', [85628462.81776087, 58600129.70706156, -30947715.90558912]],
        ['oklab', 'oklch', [85628462.8285561, 58600129.70674107, -30947715.90544999]],
    ]);

    it('preserves ordinary Cartesian cross-space native fields across argument forms', function (string $source, string $target, string $form) {
        $channels = $source === 'lab' ? [50.0, 10.0, 20.0] : [0.5, 0.1, 0.2];
        $nodes    = [];

        foreach ($channels as $channel) {
            $nodes[] = new NumberNode($channel);
        }

        $alpha = new NumberNode(0.7);

        if ($form === 'nested-slash') {
            $nodes[2] = new ListNode([$nodes[2], new StringNode('/'), $alpha], 'space');
        } else {
            if ($form !== 'fourth') {
                $nodes[] = new StringNode('/');
            }

            $nodes[] = $alpha;
        }

        $input    = new FunctionNode($source, $form === 'space' ? [new ListNode($nodes, 'space')] : $nodes);
        $snapshot = serialize($input);
        $expected = (new SassColor($source, $channels, 0.7))->toSpace($target);
        $result   = $this->interop->toSpace([$input, new StringNode($target)]);

        expect($result)->toBeInstanceOf(ColorFunctionValue::class);
        /** @var ColorFunctionValue $result */
        expect($result->name)->toBe($target)
            ->and($result->originColorSpace)->toBe($target)
            ->and($result->originChannels)->toBe($expected->channels)
            ->and($result->originAlpha)->toBe(0.7)
            ->and($result->originSrgbChannels)->toBeNull()
            ->and($result->literalRepresentation)->toBeNull()
            ->and($result->arguments[0]->items[4]->value)->toBe(0.7)
            ->and(serialize($input))->toBe($snapshot);
    })->with([['lab', 'oklab'], ['oklab', 'lab']])->with(['flat', 'space', 'fourth', 'nested-slash']);

    it('preserves ordinary Cartesian cross-space explicit missing masks including nested slash groups', function (string $source, string $target, int $mask, bool $nested) {
        $channels = $source === 'lab' ? [50.0, 10.0, 20.0] : [0.5, 0.1, 0.2];
        $nodes    = [];

        foreach ($channels as $index => $channel) {
            if (($mask & (1 << $index)) !== 0) {
                $channels[$index] = null;
                $nodes[] = new StringNode('none');
            } else {
                $nodes[] = new NumberNode(
                    $index === 0 && $source === 'oklab' ? $channel * 100.0 : $channel,
                    $index === 0 && $source === 'oklab' ? '%' : null,
                );
            }
        }

        $alpha = new NumberNode(0.7);

        if ($nested) {
            $nodes[2] = new ListNode([$nodes[2], new StringNode('/'), $alpha], 'space');
        } else {
            $nodes[] = new StringNode('/');
            $nodes[] = $alpha;
        }

        $input    = new FunctionNode($source, [new ListNode($nodes, 'space')]);
        $snapshot = serialize($input);
        $expected = (new SassColor($source, $channels, 0.7))->toSpace($target);
        $result   = $this->interop->toSpace([$input, new StringNode($target)]);

        expect($result)->toBeInstanceOf(ColorFunctionValue::class);
        /** @var ColorFunctionValue $result */
        expect($result->name)->toBe($target)
            ->and($result->originChannels)->toBe($expected->channels)
            ->and($result->originAlpha)->toBe(0.7)
            ->and(serialize($input))->toBe($snapshot);

        foreach ($channels as $index => $channel) {
            $node = $result->arguments[0]->items[$index];

            if ($channel === null) {
                expect($node)->toBeInstanceOf(StringNode::class)
                    ->and($node->value)->toBe('none');
            } else {
                expect($node)->toBeInstanceOf(NumberNode::class);
            }
        }
    })->with([['lab', 'oklab'], ['oklab', 'lab']])->with([1, 2, 4, 6, 7])->with([false, true]);

    it('keeps ordinary Cartesian cross-space alpha syntax separate from native alpha', function (string $source, string $target, string $alpha, float $native, float $display) {
        $channels = $source === 'lab' ? '50 10 20' : '.5 .1 .2';
        $input    = (new Parser())->parseInlineExpression($source . '(' . $channels . ' / ' . $alpha . ')');
        $result   = $this->interop->toSpace([$input, new StringNode($target)]);

        expect($result)->toBeInstanceOf(ColorFunctionValue::class);
        /** @var ColorFunctionValue $result */
        expect($result->originAlpha)->toBe($native)
            ->and($result->arguments[0]->items[4]->value)->toBe($display);
    })->with([['lab', 'oklab'], ['oklab', 'lab']])->with([['70%', 1.0, 0.7], ['none', 0.0, 0.0]]);

    it('retains ordinary Cartesian cross-space CSS lightness and Iris precision', function (string $source, string $target, array $expected) {
        $channels = $source === 'lab' ? [50.0, 10.0, 20.0] : [0.5, 0.1, 0.2];
        $input    = new FunctionNode($source, [new NumberNode($channels[0]), new NumberNode($channels[1]), new NumberNode($channels[2]), new NumberNode(0.7)]);
        $result   = $this->interop->toSpace([$input, new StringNode($target)]);

        expect($result)->toBeInstanceOf(ColorFunctionValue::class);
        /** @var ColorFunctionValue $result */
        foreach ($expected as $index => $channel) {
            expect($result->arguments[0]->items[$index]->value)->toBe($channel);
        }
    })->with([
        ['lab', 'oklab', [57.01543491705545, 0.026246684345676535, 0.04928106691257811]],
        ['oklab', 'lab', [1.4550537969405575, -18.2907467578659, 43.08663443694197]],
    ]);

    it('retains ordinary Cartesian cross-space raw XYZ color mix precision', function (string $source, string $target, array $expected) {
        $input    = new FunctionNode($source, [new NumberNode(400.0), new NumberNode(-20.0), new NumberNode(300.0), new NumberNode(0.7)]);
        $snapshot = serialize($input);
        $result   = $this->interop->toSpace([$input, new StringNode($target)]);

        expect($result)->toBeInstanceOf(ColorFunctionValue::class);
        /** @var ColorFunctionValue $result */
        expect($result->name)->toBe('color-mix')
            ->and($result->originColorSpace)->toBe($target)
            ->and($result->originAlpha)->toBe(0.7)
            ->and(serialize($input))->toBe($snapshot);

        $nodes = $result->arguments[1]->items[0]->arguments[0]->items;

        foreach ($expected as $index => $channel) {
            expect($nodes[$index + 1]->value)->toBe($channel);
        }
    })->with([
        ['lab', 'oklab', [40.497149626341646, 45.52042522979762, 9.550414745812898]],
        ['oklab', 'lab', [85628462.828556, 58600129.706741035, -30947715.90544999]],
    ]);

    it('retains ordinary Cartesian cross-space invalid input diagnostics', function (string $source, string $target, string $channels) {
        $input    = (new Parser())->parseInlineExpression($source . '(' . $channels . ')');
        $snapshot = serialize($input);

        expect(fn() => $this->interop->toSpace([$input, new StringNode($target)]))
            ->toThrow(UnsupportedColorValueException::class);

        expect(serialize($input))->toBe($snapshot);
    })->with([['lab', 'oklab'], ['oklab', 'lab']])->with(['50px 10 20', '50 var(--a) 20', '50 10 20 / 2px']);

    it('preserves ordinary polar cross-space native fields across argument forms', function (string $source, string $target, string $form) {
        $channels = $source === 'lch' ? [50.0, 10.0, 20.0] : [0.5, 0.1, 20.0];
        $nodes    = [new NumberNode(50.0, '%'), new NumberNode($channels[1]), new NumberNode($channels[2], 'deg')];
        $alpha    = new NumberNode(0.7);

        if ($form === 'nested-slash') {
            $nodes[2] = new ListNode([$nodes[2], new StringNode('/'), $alpha], 'space');
        } else {
            if ($form !== 'fourth') {
                $nodes[] = new StringNode('/');
            }

            $nodes[] = $alpha;
        }

        $input    = new FunctionNode($source, $form === 'space' ? [new ListNode($nodes, 'space')] : $nodes);
        $snapshot = serialize($input);
        $expected = (new SassColor($source, $channels, 0.7))->toSpace($target);
        $result   = $this->interop->toSpace([$input, new StringNode($target)]);

        expect($result)->toBeInstanceOf(ColorFunctionValue::class);
        /** @var ColorFunctionValue $result */
        expect($result->name)->toBe($target)
            ->and($result->originColorSpace)->toBe($target)
            ->and($result->originChannels)->toBe($expected->channels)
            ->and($result->originAlpha)->toBe(0.7)
            ->and($result->originSrgbChannels)->toBeNull()
            ->and($result->literalRepresentation)->toBeNull()
            ->and($result->arguments[0]->items[4]->value ?? 1.0)->toBe($source === 'oklch' && $form === 'fourth' ? 1.0 : 0.7)
            ->and(serialize($input))->toBe($snapshot);
    })->with([['lch', 'oklch'], ['oklch', 'lch']])->with(['flat', 'space', 'fourth', 'nested-slash']);

    it('preserves ordinary polar cross-space explicit missing masks and nested alpha', function (string $source, string $target, int $mask, bool $nested) {
        $channels = $source === 'lch' ? [50.0, 10.0, 20.0] : [0.5, 0.1, 20.0];
        $nodes    = [];

        foreach ($channels as $index => $channel) {
            if (($mask & (1 << $index)) !== 0) {
                $channels[$index] = null;
                $nodes[] = new StringNode('none');
            } else {
                $nodes[] = new NumberNode($index === 0 ? 50.0 : $channel, match ($index) {
                    0 => '%',
                    2 => 'deg',
                    default => null,
                });
            }
        }

        $alpha = new NumberNode(0.7);

        if ($nested) {
            $nodes[2] = new ListNode([$nodes[2], new StringNode('/'), $alpha], 'space');
        } else {
            $nodes[] = new StringNode('/');
            $nodes[] = $alpha;
        }

        $input    = new FunctionNode($source, [new ListNode($nodes, 'space')]);
        $snapshot = serialize($input);
        $expected = (new SassColor($source, $channels, 0.7))->toSpace($target);
        $result   = $this->interop->toSpace([$input, new StringNode($target)]);

        expect($result)->toBeInstanceOf(ColorFunctionValue::class);
        /** @var ColorFunctionValue $result */
        expect($result->name)->toBe($target)
            ->and($result->originChannels)->toBe($expected->channels)
            ->and($result->originAlpha)->toBe(0.7)
            ->and(serialize($input))->toBe($snapshot);

        foreach ($channels as $index => $channel) {
            $node = $result->arguments[0]->items[$index];

            if ($channel === null || ($index === 2 && $channels[1] === null)) {
                expect($node)->toBeInstanceOf(StringNode::class)
                    ->and($node->value)->toBe('none');
            } else {
                expect($node)->toBeInstanceOf(NumberNode::class);
            }
        }
    })->with([['lch', 'oklch'], ['oklch', 'lch']])->with([0, 1, 2, 3, 4, 5, 6, 7])->with([false, true]);

    it('preserves ordinary polar cross-space alpha policies for full and partial input', function (string $source, string $target, bool $missing, bool $fourth, string $alpha, float $expectedDisplay, float $expectedNative) {
        $channels = $source === 'lch' ? [50.0, 10.0, 20.0] : [0.5, 0.1, 0.2];
        $nodes    = [];

        foreach ($channels as $channel) {
            $nodes[] = $missing ? new StringNode('none') : new NumberNode($channel);
        }

        if (! $fourth) {
            $nodes[] = new StringNode('/');
        }

        $nodes[]  = $alpha === 'none' ? new StringNode('none') : new NumberNode(70.0, '%');
        $input    = new FunctionNode($source, $fourth ? $nodes : [new ListNode($nodes, 'space')]);
        $snapshot = serialize($input);
        $result   = $this->interop->toSpace([$input, new StringNode($target)]);

        expect($result)->toBeInstanceOf(ColorFunctionValue::class);
        /** @var ColorFunctionValue $result */
        $items = $result->name === 'color-mix'
            ? $result->arguments[1]->items[0]->arguments[0]->items
            : $result->arguments[0]->items;
        $alphaIndex = $result->name === 'color-mix' ? 5 : 4;

        expect($result->originAlpha)->toBe($expectedNative)
            ->and($items[$alphaIndex]->value ?? 1.0)->toBe($expectedDisplay)
            ->and(serialize($input))->toBe($snapshot);
    })->with([
        ['lch', 'oklch', false, false, '70%', 1.0, 1.0],
        ['lch', 'oklch', false, true, '70%', 1.0, 1.0],
        ['lch', 'oklch', false, false, 'none', 0.0, 0.0],
        ['lch', 'oklch', false, true, 'none', 0.0, 0.0],
        ['lch', 'oklch', true, false, '70%', 0.7, 1.0],
        ['lch', 'oklch', true, true, '70%', 0.7, 1.0],
        ['lch', 'oklch', true, false, 'none', 0.0, 0.0],
        ['lch', 'oklch', true, true, 'none', 0.0, 0.0],
        ['oklch', 'lch', false, false, '70%', 1.0, 1.0],
        ['oklch', 'lch', false, true, '70%', 1.0, 1.0],
        ['oklch', 'lch', false, false, 'none', 0.0, 0.0],
        ['oklch', 'lch', false, true, 'none', 1.0, 0.0],
        ['oklch', 'lch', true, false, '70%', 0.7, 1.0],
        ['oklch', 'lch', true, true, '70%', 0.7, 1.0],
        ['oklch', 'lch', true, false, 'none', 0.0, 0.0],
        ['oklch', 'lch', true, true, 'none', 0.0, 0.0],
    ]);

    it('retains ordinary polar cross-space Iris precision and hue normalization', function (string $source, string $target, float $chroma, float $hue, array $expected) {
        $input  = new FunctionNode($source, [new ListNode([new NumberNode(50.0, '%'), new NumberNode($chroma), new NumberNode($hue), new StringNode('/'), new NumberNode(0.7)], 'space')]);
        $result = $this->interop->toSpace([$input, new StringNode($target)]);

        expect($result)->toBeInstanceOf(ColorFunctionValue::class);
        /** @var ColorFunctionValue $result */
        expect($result->name)->toBe($target);

        foreach ($expected as $index => $channel) {
            expect($result->arguments[0]->items[$index]->value)->toBe($channel);
        }
    })->with([
        ['lch', 'oklch', 10.0, 20.0, [57.16051894498687, 0.029153666106031643, 17.222592585429915]],
        ['oklch', 'lch', 0.1, -0.2, [40.74047946156943, 32.842709141761375, 0.4855339635561121]],
    ]);

    it('retains ordinary polar cross-space raw XYZ color mix precision', function (string $source, string $target, array $expected) {
        $input    = new FunctionNode($source, [new ListNode([new NumberNode(400.0), new NumberNode(-20.0), new NumberNode(300.0), new StringNode('/'), new NumberNode(0.7)], 'space')]);
        $snapshot = serialize($input);
        $result   = $this->interop->toSpace([$input, new StringNode($target)]);

        expect($result)->toBeInstanceOf(ColorFunctionValue::class);
        /** @var ColorFunctionValue $result */
        expect($result->name)->toBe('color-mix')
            ->and($result->originColorSpace)->toBe($target)
            ->and($result->originAlpha)->toBe(0.7)
            ->and(serialize($input))->toBe($snapshot);

        $nodes = $result->arguments[1]->items[0]->arguments[0]->items;

        foreach ($expected as $index => $channel) {
            expect($nodes[$index + 1]->value)->toBe($channel);
        }
    })->with([
        ['lch', 'oklch', [42.95947813742855, 46.08614769039739, 46.64025028090681]],
        ['oklch', 'lch', [57962353.26823506, 64677701.48652864, 54223088.730866134]],
    ]);

    it('preserves ordinary polar cross-space validation diagnostics', function (string $source, string $target, string $channels, string $exception, string $message) {
        $input    = (new Parser())->parseInlineExpression($source . '(' . $channels . ')');
        $snapshot = serialize($input);

        expect(fn() => $this->interop->toSpace([$input, new StringNode($target)]))
            ->toThrow($exception, $message);

        expect(serialize($input))->toBe($snapshot);
    })->with([
        ['lch', 'oklch', '50px 10 20 / .7', MissingFunctionArgumentsException::class, 'to-space() expects percentage values.'],
        ['lch', 'oklch', 'var(--l) 10 20 / .7', MissingFunctionArgumentsException::class, 'to-space() expects a percentage number.'],
        ['oklch', 'lch', '50px .1 20 / .7', UnsupportedColorValueException::class, "Unsupported color value 'oklch'."],
        ['oklch', 'lch', 'var(--l) .1 20 / .7', UnsupportedColorValueException::class, "Unsupported color value 'oklch'."],
    ]);

    it('preserves ordinary polar to Cartesian native fields across argument forms', function (string $source, string $target, string $form) {
        $channels = $source === 'lch' ? [50.0, 10.0, 210.0] : [0.5, 0.1, 210.0];
        $nodes    = [new NumberNode(50.0, '%'), new NumberNode($channels[1]), new NumberNode(210.0, 'deg')];
        $alpha    = new NumberNode(0.7);

        if ($form === 'nested-slash') {
            $nodes[2] = new ListNode([$nodes[2], new StringNode('/'), $alpha], 'space');
        } else {
            if ($form !== 'fourth') {
                $nodes[] = new StringNode('/');
            }

            $nodes[] = $alpha;
        }

        $input    = new FunctionNode($source, $form === 'space' ? [new ListNode($nodes, 'space')] : $nodes);
        $snapshot = serialize($input);
        $expected = (new SassColor($source, $channels, 0.7))->toSpace($target);
        $result   = $this->interop->toSpace([$input, new StringNode($target)]);

        expect($result)->toBeInstanceOf(ColorFunctionValue::class);
        /** @var ColorFunctionValue $result */
        expect($result->name)->toBe($target)
            ->and($result->originColorSpace)->toBe($target)
            ->and($result->originChannels)->toBe($expected->channels)
            ->and($result->originAlpha)->toBe(0.7)
            ->and($result->originSrgbChannels)->toBeNull()
            ->and($result->literalRepresentation)->toBeNull()
            ->and($result->arguments[0]->items[4]->value)->toBe(0.7)
            ->and(serialize($input))->toBe($snapshot);
    })->with([['lch', 'lab'], ['lch', 'oklab'], ['oklch', 'lab'], ['oklch', 'oklab']])->with(['flat', 'space', 'fourth', 'nested-slash']);

    it('preserves ordinary polar to Cartesian missing masks and presentation precision', function (string $source, string $target, int $mask, bool $nested, string $name, array $display) {
        $channels = $source === 'lch' ? [50.0, 10.0, 20.0] : [0.5, 0.1, 0.2];
        $nodes    = [];

        foreach ($channels as $index => $channel) {
            if (($mask & (1 << $index)) !== 0) {
                $channels[$index] = null;
                $nodes[] = new StringNode('none');
            } else {
                $nodes[] = new NumberNode($channel);
            }
        }

        $alpha = new NumberNode(0.7);

        if ($nested) {
            $nodes[2] = new ListNode([$nodes[2], new StringNode('/'), $alpha], 'space');
        } else {
            $nodes[] = new StringNode('/');
            $nodes[] = $alpha;
        }

        $input    = new FunctionNode($source, [new ListNode($nodes, 'space')]);
        $snapshot = serialize($input);
        $expected = (new SassColor($source, $channels, 0.7))->toSpace($target);
        $result   = $this->interop->toSpace([$input, new StringNode($target)]);

        expect($result)->toBeInstanceOf(ColorFunctionValue::class);
        /** @var ColorFunctionValue $result */
        expect($result->name)->toBe($name)
            ->and($result->originColorSpace)->toBe($target)
            ->and($result->originChannels)->toBe($expected->channels)
            ->and($result->originAlpha)->toBe(0.7)
            ->and(serialize($input))->toBe($snapshot);

        $items = $name === 'color-mix'
            ? $result->arguments[1]->items[0]->arguments[0]->items
            : $result->arguments[0]->items;

        $offset = $name === 'color-mix' ? 1 : 0;

        foreach ($display as $index => $value) {
            expect($items[$index + $offset]->value)->toBe($value);
        }
    })->with([
        ['lch', 'lab', 0, false, 'lab', [50.0, 9.396926207859085, 3.420201433256687]],
        ['lch', 'oklab', 0, false, 'oklab', [57.16051894498687, 0.02784646486332465, 0.008631954705488443]],
        ['lch', 'lab', 0, true, 'lab', [50.0, 9.396926207859085, 3.420201433256687]],
        ['lch', 'oklab', 0, true, 'oklab', [57.16051894498687, 0.02784646486332465, 0.008631954705488443]],
        ['lch', 'lab', 1, false, 'lab', ['none', 'none', 'none']],
        ['lch', 'oklab', 1, false, 'oklab', ['none', 0.3157711836014608, 0.05659598657738356]],
        ['lch', 'lab', 1, true, 'lab', ['none', 'none', 'none']],
        ['lch', 'oklab', 1, true, 'oklab', ['none', 0.3157711836014608, 0.05659598657738356]],
        ['lch', 'lab', 2, false, 'lab', [50.0, 0.0, 0.0]],
        ['lch', 'oklab', 2, false, 'oklab', [56.89655172413794, -1.1102230246251565e-16, 0.0]],
        ['lch', 'lab', 2, true, 'lab', [50.0, 0.0, 0.0]],
        ['lch', 'oklab', 2, true, 'oklab', [56.89655172413794, -1.1102230246251565e-16, 0.0]],
        ['lch', 'lab', 3, false, 'lab', ['none', 'none', 'none']],
        ['lch', 'oklab', 3, false, 'oklab', ['none', 0.0, 0.0]],
        ['lch', 'lab', 3, true, 'lab', ['none', 'none', 'none']],
        ['lch', 'oklab', 3, true, 'oklab', ['none', 0.0, 0.0]],
        ['lch', 'lab', 4, false, 'lab', [50.0, 10.0, 0.0]],
        ['lch', 'oklab', 4, false, 'oklab', [57.220592251092114, 0.029802371049227727, -0.0002712920134866903]],
        ['lch', 'lab', 4, true, 'lab', [50.0, 10.0, 0.0]],
        ['lch', 'oklab', 4, true, 'oklab', [57.220592251092114, 0.029802371049227727, -0.0002712920134866903]],
        ['lch', 'lab', 5, false, 'lab', ['none', 'none', 'none']],
        ['lch', 'oklab', 5, false, 'oklab', ['none', 0.20892304738624073, -0.01728185756144255]],
        ['lch', 'lab', 5, true, 'lab', ['none', 'none', 'none']],
        ['lch', 'oklab', 5, true, 'oklab', ['none', 0.20892304738624073, -0.01728185756144255]],
        ['lch', 'lab', 6, false, 'lab', [50.0, 'none', 'none']],
        ['lch', 'oklab', 6, false, 'oklab', [56.89655172413794, 'none', 'none']],
        ['lch', 'lab', 6, true, 'lab', [50.0, 'none', 'none']],
        ['lch', 'oklab', 6, true, 'oklab', [56.89655172413794, 'none', 'none']],
        ['lch', 'lab', 7, false, 'lab', ['none', 'none', 'none']],
        ['lch', 'oklab', 7, false, 'oklab', ['none', 'none', 'none']],
        ['lch', 'lab', 7, true, 'lab', ['none', 'none', 'none']],
        ['lch', 'oklab', 7, true, 'oklab', ['none', 'none', 'none']],
        ['oklch', 'lab', 0, false, 'lab', [40.744233578497024, 32.85203152035343, 0.5488803036936885]],
        ['oklch', 'oklab', 0, false, 'oklab', [50.0, 0.09999939076577921, 0.00034906514152238666]],
        ['oklch', 'lab', 0, true, 'lab', [40.744233578497024, 32.85203152035343, 0.5488803036936885]],
        ['oklch', 'oklab', 0, true, 'oklab', [50.0, 0.09999939076577921, 0.00034906514152238666]],
        ['oklch', 'lab', 1, false, 'lab', ['none', 0.33298417493110577, 0.007259269522136291]],
        ['oklch', 'oklab', 1, false, 'oklab', ['none', 0.09999939076577904, 0.0003490651415223732]],
        ['oklch', 'lab', 1, true, 'lab', ['none', 0.33298417493110577, 0.007259269522136291]],
        ['oklch', 'oklab', 1, true, 'oklab', ['none', 0.09999939076577904, 0.0003490651415223732]],
        ['oklch', 'lab', 2, false, 'lab', [0.0001129120370357839, 0.0, 0.0]],
        ['oklch', 'oklab', 2, false, 'oklab', [0.5, 0.0, 0.0]],
        ['oklch', 'lab', 2, true, 'lab', [0.0001129120370357839, 0.0, 0.0]],
        ['oklch', 'oklab', 2, true, 'oklab', [0.5, 0.0, 0.0]],
        ['oklch', 'lab', 3, false, 'lab', ['none', 0.0, 0.0]],
        ['oklch', 'oklab', 3, false, 'oklab', ['none', 0.0, 0.0]],
        ['oklch', 'lab', 3, true, 'lab', ['none', 0.0, 0.0]],
        ['oklch', 'oklab', 3, true, 'oklab', ['none', 0.0, 0.0]],
        ['oklch', 'lab', 4, false, 'lab', [-0.000367765253496799, 0.46453744122518237, 0.01105201648522458]],
        ['oklch', 'oklab', 4, false, 'oklab', [0.5, 0.1, 0.0]],
        ['oklch', 'lab', 4, true, 'lab', [-0.000367765253496799, 0.46453744122518237, 0.01105201648522458]],
        ['oklch', 'oklab', 4, true, 'oklab', [0.5, 0.1, 0.0]],
        ['oklch', 'lab', 5, false, 'lab', ['none', 0.3312262425279877, 0.006959574640852395]],
        ['oklch', 'oklab', 5, false, 'oklab', ['none', 0.1, 0.0]],
        ['oklch', 'lab', 5, true, 'lab', ['none', 0.3312262425279877, 0.006959574640852395]],
        ['oklch', 'oklab', 5, true, 'oklab', ['none', 0.1, 0.0]],
        ['oklch', 'lab', 6, false, 'lab', [0.0001129120370357839, 'none', 'none']],
        ['oklch', 'oklab', 6, false, 'oklab', [0.5, 'none', 'none']],
        ['oklch', 'lab', 6, true, 'lab', [0.0001129120370357839, 'none', 'none']],
        ['oklch', 'oklab', 6, true, 'oklab', [0.5, 'none', 'none']],
        ['oklch', 'lab', 7, false, 'lab', ['none', 'none', 'none']],
        ['oklch', 'oklab', 7, false, 'oklab', ['none', 'none', 'none']],
        ['oklch', 'lab', 7, true, 'lab', ['none', 'none', 'none']],
        ['oklch', 'oklab', 7, true, 'oklab', ['none', 'none', 'none']],
    ]);

    it('preserves ordinary polar to Cartesian fourth alpha policies', function (string $source, string $target, int $mask, string $alpha, float $display, float $native) {
        $channels = $source === 'lch' ? [50.0, 10.0, 20.0] : [0.5, 0.1, 0.2];
        $nodes    = [];

        foreach ($channels as $index => $channel) {
            $nodes[] = ($mask & (1 << $index)) !== 0 ? new StringNode('none') : new NumberNode($channel);
        }

        $nodes[]  = $alpha === 'none' ? new StringNode('none') : new NumberNode(70.0, '%');
        $input    = new FunctionNode($source, $nodes);
        $snapshot = serialize($input);
        $result   = $this->interop->toSpace([$input, new StringNode($target)]);

        expect($result)->toBeInstanceOf(ColorFunctionValue::class);
        /** @var ColorFunctionValue $result */
        $items = $result->name === 'color-mix'
            ? $result->arguments[1]->items[0]->arguments[0]->items
            : $result->arguments[0]->items;
        $alphaIndex = $result->name === 'color-mix' ? 5 : 4;

        expect($result->originAlpha)->toBe($native)
            ->and($items[$alphaIndex]->value ?? 1.0)->toBe($display)
            ->and(serialize($input))->toBe($snapshot);
    })->with([
        ['lch', 'lab', 0, '70%', 1.0, 1.0],
        ['lch', 'oklab', 0, '70%', 0.7, 1.0],
        ['lch', 'lab', 0, 'none', 0.0, 0.0],
        ['lch', 'oklab', 0, 'none', 0.0, 0.0],
        ['lch', 'lab', 2, '70%', 1.0, 1.0],
        ['lch', 'oklab', 2, '70%', 0.7, 1.0],
        ['lch', 'lab', 2, 'none', 0.0, 0.0],
        ['lch', 'oklab', 2, 'none', 0.0, 0.0],
        ['lch', 'lab', 7, '70%', 0.7, 1.0],
        ['lch', 'oklab', 7, '70%', 0.7, 1.0],
        ['lch', 'lab', 7, 'none', 0.0, 0.0],
        ['lch', 'oklab', 7, 'none', 0.0, 0.0],
        ['oklch', 'lab', 0, '70%', 0.7, 1.0],
        ['oklch', 'oklab', 0, '70%', 0.7, 1.0],
        ['oklch', 'lab', 0, 'none', 0.0, 0.0],
        ['oklch', 'oklab', 0, 'none', 0.0, 0.0],
        ['oklch', 'lab', 2, '70%', 1.0, 1.0],
        ['oklch', 'oklab', 2, '70%', 1.0, 1.0],
        ['oklch', 'lab', 2, 'none', 1.0, 0.0],
        ['oklch', 'oklab', 2, 'none', 1.0, 0.0],
        ['oklch', 'lab', 7, '70%', 0.7, 1.0],
        ['oklch', 'oklab', 7, '70%', 0.7, 1.0],
        ['oklch', 'lab', 7, 'none', 0.0, 0.0],
        ['oklch', 'oklab', 7, 'none', 0.0, 0.0],
    ]);

    it('preserves ordinary polar to Cartesian zero and missing range policies', function (string $source, string $target, string $case, int $mask, string $name, array $display) {
        $lightness = $case === 'high' ? 150.0 : 0.0;
        $chroma    = $case === 'zero-chroma' ? 0.0 : ($source === 'lch' ? 10.0 : 0.1);
        $channels  = [$source === 'lch' ? $lightness : $lightness / 100.0, $chroma, 210.0];
        $nodes     = [];

        foreach ([$lightness, $chroma, 210.0] as $index => $value) {
            if (($mask & (1 << $index)) !== 0) {
                $channels[$index] = null;
                $nodes[] = new StringNode('none');
            } else {
                $nodes[] = new NumberNode($value, match ($index) {
                    0 => '%',
                    2 => 'deg',
                    default => null,
                });
            }
        }

        $nodes[]  = new StringNode('/');
        $nodes[]  = new NumberNode(0.7);
        $input    = new FunctionNode($source, [new ListNode($nodes, 'space')]);
        $snapshot = serialize($input);
        $expected = (new SassColor($source, $channels, 0.7))->toSpace($target);
        $result   = $this->interop->toSpace([$input, new StringNode($target)]);

        expect($result)->toBeInstanceOf(ColorFunctionValue::class);
        /** @var ColorFunctionValue $result */
        expect($result->name)->toBe($name)
            ->and($result->originChannels)->toBe($expected->channels)
            ->and($result->originAlpha)->toBe(0.7)
            ->and(serialize($input))->toBe($snapshot);

        $items = $name === 'color-mix'
            ? $result->arguments[1]->items[0]->arguments[0]->items
            : $result->arguments[0]->items;

        $offset = $name === 'color-mix' ? 1 : 0;

        foreach ($display as $index => $value) {
            expect($items[$index + $offset]->value)->toBe($value);
        }
    })->with([
        ['lch', 'lab', 'zero', 0, 'lab', [0.0, -8.660254037844386, -5.000000000000001]],
        ['lch', 'oklab', 'zero', 0, 'oklab', [1.7377165687219018, -0.3241411338353651, -0.06411650980936623]],
        ['lch', 'lab', 'high', 0, 'color-mix', [2.6966637485829272, 2.936147157299506, 3.3618546641210916]],
        ['lch', 'oklab', 'high', 0, 'color-mix', [2.696663748582927, 2.936147157299504, 3.361854664121092]],
        ['lch', 'lab', 'high', 2, 'color-mix', [2.785366062369789, 2.930557833449506, 3.1915467225682614]],
        ['lch', 'oklab', 'high', 2, 'oklab', [143.10344827586206, -5.551115123125783e-16, 0.0]],
        ['lch', 'lab', 'high', 6, 'color-mix', [2.785366062369789, 2.930557833449506, 3.1915467225682614]],
        ['lch', 'oklab', 'high', 6, 'oklab', [143.10344827586206, 'none', 'none']],
        ['lch', 'lab', 'zero-chroma', 0, 'lab', [0.0, 'none', 'none']],
        ['lch', 'oklab', 'zero-chroma', 0, 'oklab', [0.0, 0.0, 0.0]],
        ['oklch', 'lab', 'zero', 0, 'color-mix', [-7.246215376975828e-06, -2.1315815311561847e-05, 0.0006065659541711042]],
        ['oklch', 'oklab', 'zero', 0, 'oklab', [2.656295322589486e-16, -0.08660254037844387, -0.050000000000000024]],
        ['oklch', 'lab', 'high', 0, 'color-mix', [2.9425788389763015, 3.443635717610294, 4.4754200260799255]],
        ['oklch', 'oklab', 'high', 0, 'color-mix', [2.942578838976306, 3.4436357176102943, 4.475420026079931]],
        ['oklch', 'lab', 'high', 2, 'lab', [158.0, 0.0, 0.0]],
        ['oklch', 'oklab', 'high', 2, 'oklab', [150.0, 0.0, 0.0]],
        ['oklch', 'lab', 'high', 6, 'lab', [158.0, 'none', 'none']],
        ['oklch', 'oklab', 'high', 6, 'oklab', [150.0, 'none', 'none']],
        ['oklch', 'lab', 'zero-chroma', 0, 'lab', [0.0, 0.0, 0.0]],
        ['oklch', 'oklab', 'zero-chroma', 0, 'oklab', [0.0, 0.0, 0.0]],
    ]);

    it('preserves ordinary polar to Cartesian validation order and diagnostics', function (string $source, string $target, string $channels, string $exception, string $message) {
        $input    = (new Parser())->parseInlineExpression($source . '(' . $channels . ')');
        $snapshot = serialize($input);

        expect(fn() => $this->interop->toSpace([$input, new StringNode($target)]))
            ->toThrow($exception, $message);

        expect(serialize($input))->toBe($snapshot);
    })->with([
        ['lch', 'lab', '50px 10 20 / .7', MissingFunctionArgumentsException::class, 'to-space() expects percentage values.'],
        ['lch', 'oklab', '50px 10 20 / .7', UnsupportedColorValueException::class, "Unsupported color value 'lch'."],
        ['lch', 'lab', 'var(--l) 10 20 / .7', MissingFunctionArgumentsException::class, 'to-space() expects a percentage number.'],
        ['lch', 'oklab', 'var(--l) 10 20 / .7', UnsupportedColorValueException::class, "Unsupported color value 'lch'."],
        ['oklch', 'lab', '50px 10 20 / .7', MissingFunctionArgumentsException::class, 'mix() expects percentage values.'],
        ['oklch', 'oklab', '50px 10 20 / .7', MissingFunctionArgumentsException::class, 'mix() expects percentage values.'],
        ['oklch', 'lab', 'var(--l) 10 20 / .7', MissingFunctionArgumentsException::class, 'mix() expects a percentage number.'],
        ['oklch', 'oklab', 'var(--l) 10 20 / .7', MissingFunctionArgumentsException::class, 'mix() expects a percentage number.'],
    ]);

    it('canonicalizes origin aliases without losing unchanged data or hints', function () {
        $input  = new ColorFunctionValue(new FunctionNode('calc', []), 'XYZ-D65', [0.1, null, 0.3], null, [0.2, 0.4, 0.6], 'hint');
        $result = $this->interop->toSpace([$input, new StringNode('XYZ-D65')]);

        expect($result)->toBeInstanceOf(ColorFunctionValue::class);
        /** @var ColorFunctionValue $result */
        expect($result->originColorSpace)->toBe('xyz')
            ->and($result->originChannels)->toBe([0.1, null, 0.3])
            ->and($result->originAlpha)->toBeNull()
            ->and($result->originSrgbChannels)->toBe([0.2, 0.4, 0.6])
            ->and($result->literalRepresentation)->toBe('hint')
            ->and($this->interop->toSpace([$result, new StringNode('xyz')]))->toBe($result);
    });

    it('retains missing channels and alpha when an ordinary modern function stays in its space', function () {
        $input = new FunctionNode('lab', [new ListNode([
            new StringNode('none'), new NumberNode(10), new NumberNode(20), new StringNode('/'), new StringNode('none'),
        ], 'space')], 17);

        $result = $this->interop->toSpace([$input, new StringNode('lab')]);

        expect($result)->toBeInstanceOf(ColorFunctionValue::class);
        /** @var ColorFunctionValue $result */
        expect($result->originChannels)->toBe([null, 10.0, 20.0])
            ->and($result->originAlpha)->toBeNull()
            ->and($result->line)->toBe(17);
    });

    it('carries missing polar groups and fills missing alpha across modern spaces', function () {
        $input = new FunctionNode('lch', [new ListNode([
            new NumberNode(50), new StringNode('none'), new StringNode('none'), new StringNode('/'), new StringNode('none'),
        ], 'space')]);

        $result = $this->interop->toSpace([$input, new StringNode('lab')]);

        expect($result)->toBeInstanceOf(ColorFunctionValue::class);
        /** @var ColorFunctionValue $result */
        expect($result->originColorSpace)->toBe('lab')
            ->and($result->originChannels)->toBe([50.0, null, null])
            ->and($result->originAlpha)->toBe(0.0);
    });

    it('retains precision and alpha through repeated modern conversions', function () {
        $input    = new ColorFunctionValue(new FunctionNode('calc', []), 'srgb', [0.1234567890123, 0.4567890123456, 0.6789012345678], 0.9999995);
        $oklch    = $this->interop->toSpace([$input, new StringNode('oklch')]);
        $lab      = $this->interop->toSpace([$oklch, new StringNode('lab')]);
        $restored = $this->interop->toSpace([$lab, new StringNode('srgb')]);

        expect($restored)->toBeInstanceOf(ColorFunctionValue::class);
        /** @var ColorFunctionValue $restored */
        expect($restored->originAlpha)->toBe(0.9999995);

        foreach ($input->originChannels as $index => $channel) {
            expect($restored->originChannels[$index])->toBeCloseTo($channel, 1e-8);
        }
    });

    it('converts computed native fields to RGB without evaluating display arguments', function (string $source, ?float $alpha) {
        $channels = match ($source) {
            'hsl'   => [210.0, 50.0, 40.0],
            'hwb'   => [210.0, 20.0, 40.0],
            'lab'   => [50.0, 10.0, 20.0],
            'lch'   => [50.0, 10.0, 210.0],
            'oklab' => [0.5, 0.1, 0.2],
            'oklch' => [0.5, 0.1, 210.0],
            default => [0.2, 0.4, 0.6],
        };

        $deferred = new FunctionInvocation(new FunctionReference('unavailable'), []);
        $input    = new ColorFunctionValue(new FunctionNode('calc', [$deferred]), $source, $channels, $alpha, literalRepresentation: 'stale');
        $snapshot = serialize($input);
        $expected = (new SassColor($source, $channels, $alpha))->toSpace('rgb');
        $result   = $this->interop->toSpace([$input, new StringNode('rgb')]);

        expect($result)->toBeInstanceOf(ColorFunctionValue::class);
        /** @var ColorFunctionValue $result */
        expect($result->originColorSpace)->toBe('rgb')
            ->and($result->originChannels)->toBe($expected->channels)
            ->and($result->originAlpha)->toBe($alpha ?? 0.0)
            ->and($result->originSrgbChannels)->toBeNull()
            ->and($result->literalRepresentation)->not->toBe('stale')
            ->and(serialize($input))->toBe($snapshot);
    })->with([
        'hsl', 'hwb', 'lab', 'lch', 'oklab', 'oklch', 'srgb', 'srgb-linear', 'display-p3',
        'display-p3-linear', 'a98-rgb', 'prophoto-rgb', 'rec2020', 'xyz', 'xyz-d50', 'xyz-d65',
    ])->with([null, 0.7, 1.0]);

    it('keeps computed HWB missing fields when the RGB presentation policy varies', function (int $mask, bool $explicitMissing) {
        $channels = [];

        foreach ([210.0, 20.0, 40.0] as $index => $channel) {
            $channels[] = ($mask & (1 << $index)) !== 0 ? null : $channel;
        }

        $syntax   = new FunctionNode('calc', $explicitMissing ? [new StringNode('none')] : []);
        $input    = new ColorFunctionValue($syntax, 'hwb', [$channels[0], $channels[1], $channels[2]], null);
        $snapshot = serialize($input);
        $expected = (new SassColor('hwb', [$channels[0], $channels[1], $channels[2]], null))->toSpace('rgb');
        $result   = $this->interop->toSpace([$input, new StringNode('rgb')]);

        expect($result)->toBeInstanceOf(ColorFunctionValue::class);
        /** @var ColorFunctionValue $result */
        expect($result->originChannels)->toBe($expected->channels)
            ->and($result->originAlpha)->toBe(0.0)
            ->and(serialize($input))->toBe($snapshot);
    })->with(range(0, 7))->with([false, true]);

    it('preserves the original HSL presentation when computed RGB is strictly outside gamut', function (string $name) {
        $arguments = [new StringNode('unresolved')];
        $input     = new ColorFunctionValue(new FunctionNode($name, $arguments, 29, true, 3), 'hsl', [210.0, 150.0, 40.0], null);
        $result    = $this->interop->toSpace([$input, new StringNode('rgb')]);

        expect($result)->toBeInstanceOf(ColorFunctionValue::class);
        /** @var ColorFunctionValue $result */
        expect($result->name)->toBe($name)
            ->and($result->arguments)->toBe($arguments)
            ->and($result->line)->toBe(29)
            ->and($result->modernSyntax)->toBeTrue()
            ->and($result->parenthesized)->toBe(3)
            ->and($result->originColorSpace)->toBe('rgb')
            ->and($result->originChannels[0])->toBeCloseTo(-51.0)
            ->and($result->originChannels[1])->toBeCloseTo(102.0)
            ->and($result->originChannels[2])->toBeCloseTo(255.0)
            ->and($result->originAlpha)->toBe(0.0);
    })->with(['hsl', 'hsla']);

    it('canonicalizes a computed RGB alias while preserving its existing syntax and hint', function () {
        $arguments = [new StringNode('unresolved')];
        $hint      = [1.2, -0.1, 0.5];
        $input     = new ColorFunctionValue(new FunctionNode('calc', $arguments, 19), 'RGB', [51.0, 102.0, 153.0], null, $hint, 'stale');
        $result    = $this->interop->toSpace([$input, new StringNode('rgb')]);

        expect($result)->toBeInstanceOf(ColorFunctionValue::class)->not->toBe($input);
        /** @var ColorFunctionValue $result */
        expect($result->arguments)->toBe($arguments)
            ->and($result->originColorSpace)->toBe('rgb')
            ->and($result->originChannels)->toBe([51.0, 102.0, 153.0])
            ->and($result->originAlpha)->toBeNull()
            ->and($result->originSrgbChannels)->toBe($hint)
            ->and($result->literalRepresentation)->toBe('stale');
    });

    it('preserves the existing fully missing HWB display choices during RGB conversion', function (string $form, string $css) {
        $input  = new ColorFunctionValue(new FunctionNode($form === 'hwb' ? 'hwb' : 'calc', $form === 'none' ? [new StringNode('none')] : []), 'hwb', [null, null, null], null);
        $result = $this->interop->toSpace([$input, new StringNode('rgb')]);

        expect($result)->toBeInstanceOf(ColorFunctionValue::class);
        /** @var ColorFunctionValue $result */
        expect($result->originChannels)->toBe([0.0, 0.0, 0.0])
            ->and($result->originAlpha)->toBe(0.0)
            ->and((new ValueSerializer())->serialize((new ValueFactory())->fromAst($result)))->toEqualCss($css);
    })->with([
        ['hwb', 'black'], ['calc', 'rgba(255, 0, 0, 0)'], ['none', 'rgba(0, 0, 0, 0)'],
    ]);

    it('preserves the separate raw missing and zero-filled CSS RGB projections', function (bool $explicitMissing, string $css) {
        $input  = new ColorFunctionValue(new FunctionNode('calc', $explicitMissing ? [new StringNode('none')] : []), 'display-p3', [null, 0.4, 0.6], null);
        $result = $this->interop->toSpace([$input, new StringNode('rgb')]);

        expect($result)->toBeInstanceOf(ColorFunctionValue::class);
        /** @var ColorFunctionValue $result */
        expect($result->originChannels[0])->toBe(0.0)
            ->and($result->originAlpha)->toBe(0.0)
            ->and((new ValueSerializer())->serialize((new ValueFactory())->fromAst($result)))->toEqualCss($css);
    })->with([
        [false, 'rgba(-18.9365182063%, 40.787760603%, 61.753899856%, 0)'],
        [true, 'rgba(0%, 40.787760603%, 61.753899856%, 0)'],
    ]);

    it('preserves computed RGB invalid-source validation order', function (string $name, array $channels, ?array $hint, string $exception, string $message) {
        $input = new ColorFunctionValue(new FunctionNode($name, []), 'unknown', $channels, null, $hint);

        expect(fn() => $this->interop->toSpace([$input, new StringNode('rgb')]))->toThrow($exception, $message);
    })->with([
        ['calc', [0.2, 0.4, 0.6], null, LogicException::class, 'Unsupported source color space "unknown".'],
        ['calc', [0.2, 0.4, 0.6], [0.2, 0.4, 0.6], UnsupportedColorSpaceException::class, "Unsupported color space 'unknown' in to-space()."],
        ['hwb', [null, null, null], null, UnsupportedColorSpaceException::class, "Unsupported color space 'unknown' in to-space()."],
    ]);

    it('keeps ordinary out-of-gamut HSL syntax when converting to RGB', function (string $name) {
        $input    = new FunctionNode($name, [new NumberNode(210.0), new NumberNode(150.0, '%'), new NumberNode(40.0, '%'), new NumberNode(0.7)], 29);
        $snapshot = serialize($input);
        $result   = $this->interop->toSpace([$input, new StringNode('rgb')]);

        expect($result)->toBeInstanceOf(ColorFunctionValue::class);
        /** @var ColorFunctionValue $result */
        expect($result->name)->toBe($name)
            ->and($result->arguments)->toBe($input->arguments)
            ->and($result->line)->toBe(29)
            ->and($result->originColorSpace)->toBe('rgb')
            ->and($result->originChannels[0])->toBeCloseTo(-51.0)
            ->and($result->originChannels[1])->toBeCloseTo(102.0)
            ->and($result->originChannels[2])->toBeCloseTo(255.0)
            ->and($result->originAlpha)->toBe(0.7)
            ->and(serialize($input))->toBe($snapshot);
    })->with(['hsl', 'hsla']);

    it('preserves the ordinary fully missing HWB display and native alpha in RGB', function (string $alpha, float $expectedAlpha) {
        $input  = (new Parser())->parseInlineExpression('hwb(none none none / ' . $alpha . ')');
        $result = $this->interop->toSpace([$input, new StringNode('rgb')]);

        expect($result)->toBeInstanceOf(ColorFunctionValue::class);
        /** @var ColorFunctionValue $result */
        expect($result->originChannels)->toBe([0.0, 0.0, 0.0])
            ->and($result->originAlpha)->toBe($expectedAlpha)
            ->and((new ValueSerializer())->serialize((new ValueFactory())->fromAst($result)))->toEqualCss('black');
    })->with([['none', 0.0], ['.7', 0.7]]);

    it('converts ordinary generic colors to RGB with complete native fields', function (string $source, ?float $alpha) {
        $input = new FunctionNode('color', [
            new StringNode($source), new NumberNode(0.2), new NumberNode(0.4), new NumberNode(0.6),
            new StringNode('/'), $alpha === null ? new StringNode('none') : new NumberNode($alpha),
        ]);

        $snapshot = serialize($input);
        $expected = (new SassColor($source, [0.2, 0.4, 0.6], $alpha))->toSpace('rgb');
        $result   = $this->interop->toSpace([$input, new StringNode('rgb')]);

        expect($result)->toBeInstanceOf(ColorFunctionValue::class)->not->toBe($input);
        /** @var ColorFunctionValue $result */
        expect($result->originColorSpace)->toBe('rgb')
            ->and($result->originChannels)->toBe($expected->channels)
            ->and($result->originAlpha)->toBe($alpha ?? 0.0)
            ->and($result->originSrgbChannels)->toBeNull()
            ->and(serialize($input))->toBe($snapshot);
    })->with([
        'srgb', 'srgb-linear', 'display-p3', 'display-p3-linear', 'a98-rgb',
        'prophoto-rgb', 'rec2020', 'xyz', 'xyz-d50', 'xyz-d65',
    ])->with([null, 0.7, 1.0]);

    it('preserves ordinary generic missing-channel RGB conversion independently of presentation', function (string $source, int $mask) {
        $nodes    = [new StringNode($source)];
        $channels = [];

        foreach ([0.2, 0.4, 0.6] as $index => $channel) {
            $missing = ($mask & (1 << $index)) !== 0;
            $channels[] = $missing ? null : $channel;
            $nodes[] = $missing ? new StringNode('none') : new NumberNode($channel);
        }

        $nodes[]  = new StringNode('/');
        $nodes[]  = new StringNode('none');
        $input    = new FunctionNode('color', [new ListNode($nodes, 'space')]);
        $snapshot = serialize($input);
        $expected = (new SassColor($source, [$channels[0], $channels[1], $channels[2]], null))->toSpace('rgb');
        $result   = $this->interop->toSpace([$input, new StringNode('rgb')]);

        expect($result)->toBeInstanceOf(ColorFunctionValue::class);
        /** @var ColorFunctionValue $result */
        expect($result->originChannels)->toBe($expected->channels)
            ->and($result->originAlpha)->toBe(0.0)
            ->and(serialize($input))->toBe($snapshot);
    })->with([
        'srgb', 'srgb-linear', 'display-p3', 'display-p3-linear', 'a98-rgb',
        'prophoto-rgb', 'rec2020', 'xyz', 'xyz-d50', 'xyz-d65',
    ])->with(range(0, 7));

    it('preserves the ordinary generic percentage-alpha display and native distinction', function (string $kind) {
        $input = $kind === 'flat'
            ? (new Parser())->parseInlineExpression('color(srgb .2 .4 .6 / 70%)')
            : new FunctionNode('color', [
                new StringNode('srgb'), new NumberNode(0.2), new NumberNode(0.4),
                new ListNode([new NumberNode(0.6), new StringNode('/'), new NumberNode(70.0, '%')], 'space'),
            ]);

        $result = $this->interop->toSpace([$input, new StringNode('rgb')]);

        expect($result)->toBeInstanceOf(ColorFunctionValue::class);
        /** @var ColorFunctionValue $result */
        expect($result->originChannels)->toBe([51.0, 102.0, 153.0])
            ->and($result->originAlpha)->toBe(1.0)
            ->and((new ValueSerializer())->serialize((new ValueFactory())->fromAst($result)))
            ->toEqualCss('rgba(51, 102, 153, 0.7)');
    })->with(['flat', 'nested']);

    it('preserves ordinary generic RGB display choices', function (string $expression, string $name, string $css) {
        $input    = (new Parser())->parseInlineExpression($expression);
        $snapshot = serialize($input);
        $result   = $this->interop->toSpace([$input, new StringNode('rgb')]);

        expect($result)->toBeInstanceOf(ColorFunctionValue::class);
        /** @var ColorFunctionValue $result */
        expect($result->name)->toBe($name)
            ->and($result->originAlpha)->toBe(0.0)
            ->and((new ValueSerializer())->serialize((new ValueFactory())->fromAst($result)))->toEqualCss($css)
            ->and(serialize($input))->toBe($snapshot);
    })->with([
        ['color(srgb 1.2 -.1 .5 / none)', 'hsla', 'hsla(332.3076923077, 144.4444444444%, 55%, 0)'],
        ['color(display-p3 .2 .4 .6 / none)', 'rgba', 'rgba(10.4056496546%, 40.5932474145%, 61.700195324%, 0)'],
        ['color(display-p3 none .4 .6 / none)', 'rgba', 'rgba(0%, 40.787760603%, 61.753899856%, 0)'],
        ['color(xyz-d50 none none none / none)', 'rgba', 'rgba(0, 0, 0, 0)'],
    ]);

    it('preserves CSS validation errors for ordinary generic RGB inputs', function (string $expression) {
        $input    = (new Parser())->parseInlineExpression($expression);
        $snapshot = serialize($input);

        expect(fn() => $this->interop->toSpace([$input, new StringNode('rgb')]))
            ->toThrow(UnsupportedColorValueException::class, "Unsupported color value 'srgb'.");
        expect(serialize($input))->toBe($snapshot);
    })->with([
        'color(srgb .2 .4)', 'color(srgb .2 .4 .6 .8)', 'color(srgb .2 .4 .6 .7)',
        'color(srgb .2px .4 .6)', 'color(srgb var(--channel) .4 .6)',
        'color(srgb .2 .4 .6 / 2px)', 'color(srgb .2 .4 .6 / var(--alpha))',
    ]);

    it('converts uppercase quoted generic space names without tightening the input contract', function () {
        $input = new FunctionNode('COLOR', [
            new StringNode('SRGB', true), new NumberNode(0.2), new NumberNode(0.4), new NumberNode(0.6),
        ]);

        $result = $this->interop->toSpace([$input, new StringNode('RGB')]);

        expect($result)->toBeInstanceOf(ColorFunctionValue::class);
        /** @var ColorFunctionValue $result */
        expect($result->originChannels)->toBe([51.0, 102.0, 153.0])
            ->and($result->originAlpha)->toBe(1.0)
            ->and((new ValueSerializer())->serialize((new ValueFactory())->fromAst($result)))->toEqualCss('#336699');
    });

    it('converts ordinary generic colors to HSL and HWB with complete native fields', function (string $source, string $target, ?float $alpha) {
        $input = new FunctionNode('color', [
            new StringNode($source), new NumberNode(0.2), new NumberNode(0.4), new NumberNode(0.6),
            new StringNode('/'), $alpha === null ? new StringNode('none') : new NumberNode($alpha),
        ]);

        $snapshot = serialize($input);
        $expected = (new SassColor($source, [0.2, 0.4, 0.6], $alpha))->toSpace($target);
        $result   = $this->interop->toSpace([$input, new StringNode($target)]);

        expect($result)->toBeInstanceOf(ColorFunctionValue::class)->not->toBe($input);
        /** @var ColorFunctionValue $result */
        expect($result->originColorSpace)->toBe($target)
            ->and($result->originChannels)->toBe($expected->channels)
            ->and($result->originAlpha)->toBe($alpha ?? 0.0)
            ->and($result->originSrgbChannels)->toBeNull()
            ->and(serialize($input))->toBe($snapshot);
    })->with([
        'srgb', 'srgb-linear', 'display-p3', 'display-p3-linear', 'a98-rgb',
        'prophoto-rgb', 'rec2020', 'xyz', 'xyz-d50', 'xyz-d65',
    ])->with(['hsl', 'hwb'])->with([null, 0.7, 1.0]);

    it('preserves every ordinary generic missing-channel mask across HSL and HWB', function (string $source, string $target, int $mask) {
        $nodes    = [new StringNode($source)];
        $channels = [];

        foreach ([0.2, 0.4, 0.6] as $index => $channel) {
            $missing = ($mask & (1 << $index)) !== 0;
            $channels[] = $missing ? null : $channel;
            $nodes[] = $missing ? new StringNode('none') : new NumberNode($channel);
        }

        $nodes[]  = new StringNode('/');
        $nodes[]  = new StringNode('none');
        $input    = new FunctionNode('color', [new ListNode($nodes, 'space')]);
        $snapshot = serialize($input);
        $expected = (new SassColor($source, [$channels[0], $channels[1], $channels[2]], null))->toSpace($target);
        $result   = $this->interop->toSpace([$input, new StringNode($target)]);

        expect($result)->toBeInstanceOf(ColorFunctionValue::class);
        /** @var ColorFunctionValue $result */
        expect($result->originChannels)->toBe($expected->channels)
            ->and($result->originAlpha)->toBe(0.0)
            ->and(serialize($input))->toBe($snapshot);
    })->with([
        'srgb', 'srgb-linear', 'display-p3', 'display-p3-linear', 'a98-rgb',
        'prophoto-rgb', 'rec2020', 'xyz', 'xyz-d50', 'xyz-d65',
    ])->with(['hsl', 'hwb'])->with(range(0, 7));

    it('keeps ordinary generic HSL and HWB percentage alpha separate from native alpha', function (string $target, bool $nested) {
        $nodes  = [new StringNode('srgb'), new NumberNode(0.2), new NumberNode(0.4)];
        $tail   = [new NumberNode(0.6), new StringNode('/'), new NumberNode(70.0, '%')];
        $input  = new FunctionNode('color', $nested ? [...$nodes, new ListNode($tail, 'space')] : [...$nodes, ...$tail]);
        $result = $this->interop->toSpace([$input, new StringNode($target)]);

        expect($result)->toBeInstanceOf(ColorFunctionValue::class);
        /** @var ColorFunctionValue $result */
        expect($result->originAlpha)->toBe(1.0)
            ->and((new ValueSerializer())->serialize((new ValueFactory())->fromAst($result)))
            ->toEqualCss('hsla(210, 50%, 40%, 0.7)');
    })->with(['hsl', 'hwb'])->with([false, true]);

    it('preserves ordinary generic HSL and HWB presentation policies', function (string $expression, string $target, string $css) {
        $input    = (new Parser())->parseInlineExpression($expression);
        $snapshot = serialize($input);
        $result   = $this->interop->toSpace([$input, new StringNode($target)]);

        expect($result)->toBeInstanceOf(ColorFunctionValue::class);
        /** @var ColorFunctionValue $result */
        expect($result->originAlpha)->toBe(0.0)
            ->and((new ValueSerializer())->serialize((new ValueFactory())->fromAst($result)))->toEqualCss($css)
            ->and(serialize($input))->toBe($snapshot);
    })->with([
        ['color(srgb none none none / none)', 'hsl', 'hsla(0, 0%, 0%, 0)'],
        ['color(srgb none none none / none)', 'hwb', 'red'],
        ['color(display-p3 none .4 .6 / none)', 'hsl', 'hsla(195.5900587131, 188.4524811032%, 21.4086908248%, 0)'],
        ['color(display-p3 none .4 .6 / none)', 'hwb', 'hsla(195.5900587131, 188.4524811032%, 21.4086908248%, 0)'],
    ]);

    it('preserves the raw NaN projection instead of rebuilding ordinary HWB from semantic zeros', function (string $source, string $target) {
        $input  = new FunctionNode('color', [new StringNode($source), new NumberNode(NAN), new NumberNode(0.4), new NumberNode(0.6)]);
        $result = $this->interop->toSpace([$input, new StringNode($target)]);

        expect($result)->toBeInstanceOf(ColorFunctionValue::class);
        /** @var ColorFunctionValue $result */
        expect($result->originChannels)->toBe([0.0, 0.0, 0.0])
            ->and((new ValueSerializer())->serialize((new ValueFactory())->fromAst($result)))->toEqualCss('hsl(0, 0%, 0%)');
    })->with(['srgb', 'display-p3'])->with(['hsl', 'hwb']);

    it('preserves raw ProPhoto white precision before the semantic powerless-hue policy', function () {
        $input  = (new Parser())->parseInlineExpression('color(prophoto-rgb 1 1 1)');
        $result = $this->interop->toSpace([$input, new StringNode('hwb')]);

        expect($result)->toBeInstanceOf(ColorFunctionValue::class);
        /** @var ColorFunctionValue $result */
        expect($result->arguments[0]->value)->toBe(254.99999999999991)
            ->and($result->arguments[1]->value)->toBe(254.99999999999997)
            ->and($result->arguments[2]->value)->toBe(254.99999999999997)
            ->and($result->originChannels)->toBe([0.0, 99.99999999999997, 1.4210854715202004e-14])
            ->and($result->literalRepresentation)->toBe('white');
    });

    it('preserves the fully missing ordinary HWB override before CSS alpha validation', function (string $alpha, float $expected) {
        $input  = (new Parser())->parseInlineExpression('color(srgb none none none / ' . $alpha . ')');
        $result = $this->interop->toSpace([$input, new StringNode('hwb')]);

        expect($result)->toBeInstanceOf(ColorFunctionValue::class);
        /** @var ColorFunctionValue $result */
        expect($result->originChannels)->toBe([0.0, 0.0, 0.0])
            ->and($result->originAlpha)->toBe($expected)
            ->and($result->literalRepresentation)->toBe('red');
    })->with([['2px', 1.0], ['70%', 1.0], ['none', 0.0]]);

    it('preserves distinct fully missing HSL and HWB symbolic-alpha errors', function (string $target, string $exception, string $message) {
        $input = (new Parser())->parseInlineExpression('color(srgb none none none / var(--alpha))');

        expect(fn() => $this->interop->toSpace([$input, new StringNode($target)]))->toThrow($exception, $message);
    })->with([
        ['hsl', UnsupportedColorValueException::class, "Unsupported color value 'srgb'."],
        ['hwb', MissingFunctionArgumentsException::class, 'to-space() expects number arguments.'],
    ]);

    it('preserves ordinary generic HSL and HWB CSS validation errors', function (string $expression, string $target) {
        $input    = (new Parser())->parseInlineExpression($expression);
        $snapshot = serialize($input);

        expect(fn() => $this->interop->toSpace([$input, new StringNode($target)]))
            ->toThrow(UnsupportedColorValueException::class, "Unsupported color value 'srgb'.");
        expect(serialize($input))->toBe($snapshot);
    })->with([
        'color(srgb .2 .4)', 'color(srgb .2 .4 .6 .8)', 'color(srgb .2 .4 .6 .7)',
        'color(srgb .2px .4 .6)', 'color(srgb var(--channel) .4 .6)',
        'color(srgb .2 .4 .6 / 2px)', 'color(srgb .2 .4 .6 / var(--alpha))',
    ])->with(['hsl', 'hwb']);

    it('converts ordinary legacy missing fields without losing native data', function (string $name, int $mask, ?float $alpha, string $target) {
        $source = match ($name) {
            'rgb', 'rgba' => 'rgb',
            'hsl', 'hsla' => 'hsl',
            default       => 'hwb',
        };

        $base     = $source === 'rgb' ? [10.0, 20.0, 30.0] : [210.0, 20.0, 30.0];
        $nodes    = [];
        $channels = [];

        foreach ($base as $index => $channel) {
            $missing    = ($mask & (1 << $index)) !== 0;
            $nodes[]    = $missing ? new StringNode('none') : new NumberNode($channel);
            $channels[] = $missing ? null : $channel;
        }

        $nodes[]  = new StringNode('/');
        $nodes[]  = $alpha === null ? new StringNode('none') : new NumberNode($alpha);
        $input    = new FunctionNode($name, [new ListNode($nodes, 'space')]);
        $snapshot = serialize($input);
        $expected = (new SassColor($source, [$channels[0], $channels[1], $channels[2]], $alpha))->toSpace($target);
        $result   = $this->interop->toSpace([$input, new StringNode($target)]);

        expect($result)->toBeInstanceOf(ColorFunctionValue::class)->not->toBe($input);
        /** @var ColorFunctionValue $result */
        expect($result->originColorSpace)->toBe($target)
            ->and($result->originChannels)->toBe($expected->channels)
            ->and($result->originAlpha)->toBe($expected->alpha)
            ->and($result->originSrgbChannels)->toBeNull()
            ->and(serialize($input))->toBe($snapshot);
    })->with(['rgb', 'rgba', 'hsl', 'hsla', 'hwb'])->with(range(0, 7))->with([null, 0.7, 1.0])->with(['rgb', 'hsl', 'hwb']);

    it('preserves ordinary legacy percentage channels independently of display alpha', function (string $expression, string $source, array $channels, string $target) {
        $input    = (new Parser())->parseInlineExpression($expression);
        $snapshot = serialize($input);
        $expected = (new SassColor($source, $channels, 1.0))->toSpace($target);
        $result   = $this->interop->toSpace([$input, new StringNode($target)]);

        expect($result)->toBeInstanceOf(ColorFunctionValue::class);
        /** @var ColorFunctionValue $result */
        expect($result->originChannels)->toBe($expected->channels)
            ->and($result->originAlpha)->toBe(1.0)
            ->and(serialize($input))->toBe($snapshot);
    })->with([
        ['rgb(20% 40% 60% / 70%)', 'rgb', [51.0, 102.0, 153.0]],
        ['rgba(20% 40% 60% / 70%)', 'rgb', [51.0, 102.0, 153.0]],
        ['hsl(210deg 50% 40% / 70%)', 'hsl', [210.0, 50.0, 40.0]],
        ['hsla(210deg 50% 40% / 70%)', 'hsl', [210.0, 50.0, 40.0]],
        ['hwb(210deg 20% 30% / 70%)', 'hwb', [210.0, 20.0, 30.0]],
    ])->with(['rgb', 'hsl', 'hwb']);

    it('preserves ordinary legacy presentation and early validation overrides', function (string $expression, string $target, string $css) {
        $input    = (new Parser())->parseInlineExpression($expression);
        $snapshot = serialize($input);
        $result   = $this->interop->toSpace([$input, new StringNode($target)]);

        expect($result)->toBeInstanceOf(ColorFunctionValue::class);
        expect((new ValueSerializer())->serialize((new ValueFactory())->fromAst($result)))->toEqualCss($css)
            ->and(serialize($input))->toBe($snapshot);
    })->with([
        ['rgb(10 none 30 / .7)', 'rgb', 'rgb(10 none 30/0.7)'],
        ['rgb(10 none 30 / .7)', 'hsl', 'hsla(260, 100%, 5.8823529412%, 0.7)'],
        ['rgb(10 none 30 / .7)', 'hwb', 'hsla(260, 100%, 5.8823529412%, 0.7)'],
        ['rgba(20% 40% 60% / 70%)', 'rgb', 'rgba(20% 40% 60%/70%)'],
        ['rgba(20% 40% 60% / 70%)', 'hsl', 'hsla(210, 50%, 40%, 0.7)'],
        ['rgba(20% 40% 60% / 70%)', 'hwb', 'hsla(210, 50%, 40%, 0.7)'],
        ['hsl(210 none none / .7)', 'rgb', 'rgba(0, 0, 0, 0.7)'],
        ['hsl(210 none none / .7)', 'hsl', 'hsl(210 none none/0.7)'],
        ['hsl(210 none none / .7)', 'hwb', 'red'],
        ['hsl(none none none / .7)', 'rgb', 'rgba(0, 0, 0, 0.7)'],
        ['hsl(none none none / .7)', 'hsl', 'hsl(none none none/0.7)'],
        ['hsl(none none none / .7)', 'hwb', 'red'],
        ['hwb(210 none none / .7)', 'rgb', 'rgba(0%, 50%, 100%, 0.7)'],
        ['hwb(210 none none / .7)', 'hsl', 'hsla(210, 0%, 0%, 0.7)'],
        ['hwb(210 none none / .7)', 'hwb', 'hwb(210 none none/0.7)'],
        ['hwb(none none none / .7)', 'rgb', 'black'],
        ['hwb(none none none / .7)', 'hsl', 'hsla(0, 0%, 0%, 0.7)'],
        ['hwb(none none none / .7)', 'hwb', 'hwb(none none none/0.7)'],
        ['rgb(300 -10 100 / .7)', 'rgb', 'hsla(338.7096774194, 140.9090909091%, 56.862745098%, 0.7)'],
        ['rgb(300 -10 100 / .7)', 'hsl', 'hsla(338.7096774194, 140.9090909091%, 56.862745098%, 0.7)'],
        ['rgb(300 -10 100 / .7)', 'hwb', 'hsla(338.7096774194, 140.9090909091%, 56.862745098%, 0.7)'],
        ['hsl(210 120% 150% / .7)', 'rgb', 'hsl(210 120% 150%/0.7)'],
        ['hsl(210 120% 150% / .7)', 'hsl', 'hsl(210 120% 150%/0.7)'],
        ['hsl(210 120% 150% / .7)', 'hwb', 'hsla(210, 120%, 150%, 0.7)'],
        ['hsl(210 none none / 2px)', 'hwb', 'red'],
        ['hwb(210 none none / 2px)', 'hwb', 'hwb(210 none none/2px)'],
        ['hwb(none none none / 2px)', 'rgb', 'black'],
        ['hwb(none none none / 2px)', 'hwb', 'hwb(none none none/2px)'],
    ]);

    it('retains ordinary legacy argument identity for preserved syntax', function (string $expression, string $target) {
        $input = (new Parser())->parseInlineExpression($expression);

        expect($input)->toBeInstanceOf(FunctionNode::class);

        /** @var FunctionNode $input */
        $snapshot = serialize($input);
        $result   = $this->interop->toSpace([$input, new StringNode($target)]);

        expect($result)->toBeInstanceOf(ColorFunctionValue::class);
        /** @var ColorFunctionValue $result */
        expect($result->name)->toBe($input->name)
            ->and($result->arguments)->toBe($input->arguments)
            ->and($result->line)->toBe($input->line)
            ->and(serialize($input))->toBe($snapshot);
    })->with([
        ['rgb(10 none 30 / .7)', 'rgb'],
        ['rgba(20% 40% 60% / 70%)', 'rgb'],
        ['hsl(210 120% 150% / .7)', 'hsl'],
        ['hsla(210 120% 150% / .7)', 'rgb'],
        ['hwb(210 none none / .7)', 'hwb'],
        ['hwb(none none none / .7)', 'hwb'],
    ]);

    it('preserves ordinary legacy error types and validation order', function (string $expression, string $target, string $exception, string $message) {
        $input    = (new Parser())->parseInlineExpression($expression);
        $snapshot = serialize($input);

        expect(fn() => $this->interop->toSpace([$input, new StringNode($target)]))->toThrow($exception, $message);
        expect(serialize($input))->toBe($snapshot);
    })->with([
        ['rgb(10px 20 30 / .7)', 'rgb', UnsupportedColorValueException::class, "Unsupported color value 'rgb'."],
        ['rgb(10px 20 30 / .7)', 'hsl', UnsupportedColorValueException::class, "Unsupported color value 'rgb'."],
        ['rgb(10px 20 30 / .7)', 'hwb', UnsupportedColorValueException::class, "Unsupported color value 'rgb'."],
        ['hsl(210 none none / 2px)', 'rgb', UnsupportedColorValueException::class, "Unsupported color value 'hsl'."],
        ['hsl(210 none none / 2px)', 'hsl', UnsupportedColorValueException::class, "Unsupported color value 'hsl'."],
        ['hwb(210 none none / 2px)', 'rgb', UnsupportedColorValueException::class, "Unsupported color value 'hwb'."],
        ['hwb(210 none none / 2px)', 'hsl', UnsupportedColorValueException::class, "Unsupported color value 'hwb'."],
        ['hwb(none none none / 2px)', 'hsl', UnsupportedColorValueException::class, "Unsupported color value 'hwb'."],
        ['hsl(var(--hue) none none / .7)', 'rgb', UnsupportedColorValueException::class, "Unsupported color value 'hsl'."],
        ['hsl(var(--hue) none none / .7)', 'hsl', UnsupportedColorValueException::class, "Unsupported color value 'hsl'."],
        ['hsl(var(--hue) none none / .7)', 'hwb', MissingFunctionArgumentsException::class, 'mix() expects number arguments.'],
        ['hsl(210 var(--s) 40% / .7)', 'rgb', UnsupportedColorValueException::class, "Unsupported color value 'hsl'."],
        ['hsl(210 var(--s) 40% / .7)', 'hsl', UnsupportedColorValueException::class, "Unsupported color value 'hsl'."],
        ['hsl(210 var(--s) 40% / .7)', 'hwb', MissingFunctionArgumentsException::class, 'mix() expects a percentage number.'],
        ['hwb(210 20% 30% / 2px)', 'rgb', UnsupportedColorValueException::class, "Unsupported color value 'hwb'."],
        ['hwb(210 20% 30% / 2px)', 'hsl', UnsupportedColorValueException::class, "Unsupported color value 'hwb'."],
        ['hwb(210 20% 30% / 2px)', 'hwb', UnsupportedColorValueException::class, "Unsupported color value 'hwb'."],
        ['hsl(210 50% 40% / var(--alpha))', 'rgb', UnsupportedColorValueException::class, "Unsupported color value 'hsl'."],
        ['hsl(210 50% 40% / var(--alpha))', 'hsl', UnsupportedColorValueException::class, "Unsupported color value 'hsl'."],
        ['hsl(210 50% 40% / var(--alpha))', 'hwb', MissingFunctionArgumentsException::class, 'mix() expects number arguments.'],
    ]);

    it('converts literal legacy targets with complete native channels and alpha', function (string $source, array $channels, float $alpha, string $kind, string $target) {
        $input    = $kind === 'color' ? new ColorNode($source, 17, 9) : new StringNode($source, $kind === 'quoted', 17, 9);
        $snapshot = serialize($input);
        $result   = $this->interop->toSpace([$input, new StringNode($target)]);

        if ($kind === 'color' && $target === 'rgb') {
            expect($result)->toBe($input)
                ->and(serialize($input))->toBe($snapshot);

            return;
        }

        $expected = (new SassColor('rgb', $channels, $alpha))->toSpace($target);

        expect($result)->toBeInstanceOf(ColorFunctionValue::class);
        /** @var ColorFunctionValue $result */
        expect($result->originColorSpace)->toBe($target)
            ->and($result->originChannels)->toBe($expected->channels)
            ->and($result->originAlpha)->toBe($alpha)
            ->and($result->originSrgbChannels)->toBeNull()
            ->and(serialize($input))->toBe($snapshot);
    })->with([
        ['red', [255.0, 0.0, 0.0], 1.0],
        ['ReBeccAPurple', [102.0, 51.0, 153.0], 1.0],
        ['#abc', [170.0, 187.0, 204.0], 1.0],
        ['#1234', [17.0, 34.0, 51.0], 68.0 / 255.0],
        ['transparent', [0.0, 0.0, 0.0], 0.0],
        ['#fff0', [255.0, 255.0, 255.0], 0.0],
    ])->with(['color', 'string', 'quoted'])->with(['rgb', 'hsl', 'hwb']);

    it('preserves the RGB snapshot of functional strings independently of their syntax', function (string $source, array $channels, float $alpha, bool $quoted, string $target) {
        $input    = new StringNode($source, $quoted, 17, 9);
        $snapshot = serialize($input);
        $expected = (new SassColor('rgb', $channels, $alpha))->toSpace($target);
        $result   = $this->interop->toSpace([$input, new StringNode($target)]);

        expect($result)->toBeInstanceOf(ColorFunctionValue::class);
        /** @var ColorFunctionValue $result */
        expect($result->originColorSpace)->toBe($target)
            ->and($result->originChannels)->toBe($expected->channels)
            ->and($result->originAlpha)->toBe($alpha)
            ->and($result->originSrgbChannels)->toBeNull()
            ->and(serialize($input))->toBe($snapshot);
    })->with([
        ['rgba(10, 20, 30, .7)', [10.0, 20.0, 30.0], 0.7],
        ['rgb(10 20 30 / 70%)', [10.0, 20.0, 30.0], 0.7],
        ['rgb(400 -20 300 / .7)', [255.0, 0.0, 255.0], 0.7],
        ['hsl(0 100% 50% / .7)', [255.0, 0.0, 0.0], 0.7],
        ['hwb(210 none none / none)', [0.0, 127.49999999999989, 255.0], 0.0],
        ['color(display-p3 .5 .1 .2 / .7)', [139.43137579991136, 4.752251440706125, 49.555109076752416], 0.7],
    ])->with([false, true])->with(['rgb', 'hsl', 'hwb']);

    it('keeps literal HWB black and white presentation separate from native alpha', function (string $source, float $alpha, string $name, array $channels, string $kind) {
        $input    = $kind === 'color' ? new ColorNode($source) : new StringNode($source, $kind === 'quoted');
        $snapshot = serialize($input);
        $result   = $this->interop->toSpace([$input, new StringNode('hwb')]);

        expect($result)->toBeInstanceOf(ColorFunctionValue::class);
        /** @var ColorFunctionValue $result */
        expect($result->originColorSpace)->toBe('hwb')
            ->and($result->originChannels)->toBe($channels)
            ->and($result->originAlpha)->toBe($alpha)
            ->and($result->literalRepresentation)->toBe($name);
        expect((new ValueSerializer())->serialize((new ValueFactory())->fromAst($result)))->toEqualCss($name)
            ->and(serialize($input))->toBe($snapshot);
    })->with([
        ['#0000', 0.0, 'black', [0.0, 0.0, 100.0]],
        ['#00000001', 1.0 / 255.0, 'black', [0.0, 0.0, 100.0]],
        ['transparent', 0.0, 'black', [0.0, 0.0, 100.0]],
        ['#fff0', 0.0, 'white', [0.0, 100.0, 0.0]],
        ['#fffffffe', 254.0 / 255.0, 'white', [0.0, 100.0, 0.0]],
    ])->with(['color', 'string', 'quoted']);

    it('preserves literal legacy CSS projection and precision', function (string $source, string $target, string $css, bool $quoted) {
        $input  = new StringNode($source, $quoted);
        $result = $this->interop->toSpace([$input, new StringNode($target)]);

        expect((new ValueSerializer())->serialize((new ValueFactory())->fromAst($result)))->toEqualCss($css);
    })->with([
        ['#1234', 'rgb', 'rgba(17, 34, 51, 0.2666666667)'],
        ['#1234', 'hsl', 'hsla(210, 50%, 13.3333333333%, 0.2666666667)'],
        ['#1234', 'hwb', 'hsla(210, 50%, 13.3333333333%, 0.2666666667)'],
        ['rgba(10, 20, 30, .7)', 'hsl', 'hsla(210, 50%, 7.8431372549%, 0.7)'],
        ['hwb(210 none none / none)', 'rgb', 'rgba(0%, 50%, 100%, 0)'],
        ['hwb(210 none none / none)', 'hwb', 'hsla(210, 100%, 50%, 0)'],
        ['hsl(0 100% 0% / .7)', 'hsl', 'hsla(0, 0%, 0%, 0.7)'],
        ['hsl(0 100% 0% / .7)', 'hwb', 'black'],
        ['color(display-p3 .5 .1 .2 / .7)', 'rgb', 'rgba(54.6789709019%, 1.863628016%, 19.4333761085%, 0.7)'],
        ['color(display-p3 .5 .1 .2 / .7)', 'hwb', 'hsla(340.0401771919, 93.4080567514%, 28.2712994589%, 0.7)'],
    ])->with([false, true]);

    it('preserves ColorNode RGB identity before parsing literal data', function (string $source) {
        $input    = new ColorNode($source, 17, 9);
        $snapshot = serialize($input);

        expect($this->interop->toSpace([$input, new StringNode('RGB')]))->toBe($input)
            ->and(serialize($input))->toBe($snapshot);
    })->with(['red', '#1234', 'var(--color)', 'unknown', 'rgb(10 20)', '']);

    it('preserves literal string deferral and validation errors', function (string $source, bool $quoted, string $exception, string $message, string $target) {
        $input    = new StringNode($source, $quoted);
        $snapshot = serialize($input);

        expect(fn() => $this->interop->toSpace([$input, new StringNode($target)]))->toThrow($exception, $message)
            ->and(serialize($input))->toBe($snapshot);
    })->with([
        ['unknown', false, UnsupportedColorValueException::class, "Unsupported color value 'unknown'."],
        ['unknown', true, UnsupportedColorValueException::class, "Unsupported color value 'unknown'."],
        ['#12', false, UnsupportedColorValueException::class, "Unsupported color value '#12'."],
        ['#12', true, UnsupportedColorValueException::class, "Unsupported color value '#12'."],
        ['var(--color)', false, DeferToCssFunctionException::class, 'color should be emitted as a CSS function.'],
        ['var(--color)', true, UnsupportedColorValueException::class, "Unsupported color value 'var'."],
        ['rgb(10 20)', false, DeferToCssFunctionException::class, 'color should be emitted as a CSS function.'],
        ['rgb(10 20)', true, UnsupportedColorValueException::class, "Unsupported color value 'rgb'."],
        ['color(unknown .1 .2 .3)', false, DeferToCssFunctionException::class, 'color should be emitted as a CSS function.'],
        ['color(unknown .1 .2 .3)', true, UnsupportedColorValueException::class, "Unsupported color value 'unknown'."],
    ])->with(['rgb', 'hsl', 'hwb']);

    it('converts string RGB literals with complete native data', function (string $source, array $channels, string $css) {
        $input    = new StringNode($source);
        $snapshot = serialize($input);
        $result   = $this->interop->toSpace([$input, new StringNode('rgb')]);

        expect($result)->toBeInstanceOf(ColorFunctionValue::class);
        /** @var ColorFunctionValue $result */
        expect($result->originColorSpace)->toBe('rgb')
            ->and($result->originChannels)->toBe($channels)
            ->and($result->originAlpha)->toBe(1.0);
        expect((new ValueSerializer())->serialize((new ValueFactory())->fromAst($result)))->toEqualCss($css)
            ->and(serialize($input))->toBe($snapshot);
    })->with([
        ['red', [255.0, 0.0, 0.0], 'red'],
        ['#abc', [170.0, 187.0, 204.0], '#aabbcc'],
    ]);

    it('converts ordinary perceptual missing fields to HSL and HWB with complete native data', function (string $source, int $mask, ?float $alpha, string $target) {
        $base = match ($source) {
            'lab'   => [50.0, 10.0, 20.0],
            'lch'   => [50.0, 10.0, 210.0],
            'oklab' => [0.5, 0.1, 0.2],
            default => [0.5, 0.1, 210.0],
        };

        $nodes    = [];
        $channels = [];

        foreach ($base as $index => $channel) {
            $missing    = ($mask & (1 << $index)) !== 0;
            $nodes[]    = $missing ? new StringNode('none') : new NumberNode($channel);
            $channels[] = $missing ? null : $channel;
        }

        $nodes[]  = new StringNode('/');
        $nodes[]  = $alpha === null ? new StringNode('none') : new NumberNode($alpha);
        $input    = new FunctionNode($source, [new ListNode($nodes, 'space')]);
        $snapshot = serialize($input);
        $expected = (new SassColor($source, [$channels[0], $channels[1], $channels[2]], $alpha))->toSpace($target);
        $result   = $this->interop->toSpace([$input, new StringNode($target)]);

        expect($result)->toBeInstanceOf(ColorFunctionValue::class)->not->toBe($input);
        /** @var ColorFunctionValue $result */
        expect($result->originColorSpace)->toBe($target)
            ->and($result->originChannels)->toBe($expected->channels)
            ->and($result->originAlpha)->toBe($alpha ?? 0.0)
            ->and($result->originSrgbChannels)->toBeNull()
            ->and(serialize($input))->toBe($snapshot);
    })->with(['lab', 'lch', 'oklab', 'oklch'])->with(range(0, 7))->with([null, 0.7, 1.0])->with(['hsl', 'hwb']);

    it('preserves ordinary perceptual percentage units and separate alpha in HSL and HWB', function (string $expression, string $source, array $channels, string $target) {
        $input    = (new Parser())->parseInlineExpression($expression);
        $snapshot = serialize($input);
        $expected = (new SassColor($source, $channels, 1.0))->toSpace($target);
        $result   = $this->interop->toSpace([$input, new StringNode($target)]);

        expect($result)->toBeInstanceOf(ColorFunctionValue::class);
        /** @var ColorFunctionValue $result */
        expect($result->originChannels)->toBe($expected->channels)
            ->and($result->originAlpha)->toBe(1.0)
            ->and($result->arguments[3]->value)->toBe(0.7)
            ->and(serialize($input))->toBe($snapshot);
    })->with([
        ['lab(50% 10% 20% / 70%)', 'lab', [50.0, 12.5, 25.0]],
        ['lch(50% 10% 210deg / 70%)', 'lch', [50.0, 15.0, 210.0]],
        ['oklab(50% 10% 20% / 70%)', 'oklab', [0.5, 0.04, 0.08]],
        ['oklch(50% 10% 210deg / 70%)', 'oklch', [0.5, 0.04, 210.0]],
    ])->with(['hsl', 'hwb']);

    it('preserves ordinary perceptual HSL and HWB presentation overrides', function (string $expression, string $target, string $css) {
        $input    = (new Parser())->parseInlineExpression($expression);
        $snapshot = serialize($input);
        $result   = $this->interop->toSpace([$input, new StringNode($target)]);

        expect($result)->toBeInstanceOf(ColorFunctionValue::class);
        expect((new ValueSerializer())->serialize((new ValueFactory())->fromAst($result)))->toEqualCss($css)
            ->and(serialize($input))->toBe($snapshot);
    })->with([
        ['lab(none 10 20 / .7)', 'hsl', 'hsla(202.3360586822, 2611.6732959099%, 0%, 0.7)'],
        ['lab(none 10 20 / .7)', 'hwb', 'hsla(202.3360586822, 2611.6732959099%, -0.4679195266%, 0.7)'],
        ['oklab(none .1 .2 / .7)', 'hsl', 'hsla(261.3042183904, 204.5119142056%, 0%, 0.7)'],
        ['oklab(none .1 .2 / .7)', 'hwb', 'hsla(261.3042183904, 204.5119142056%, -6.5129816271%, 0.7)'],
        ['lch(50 10 none / .7)', 'hsl', 'hsla(0, 9.1134298052%, 48.7668144916%, 0.7)'],
        ['lch(50 10 none / .7)', 'hwb', 'hsla(0, 9.1134298052%, 48.7668144916%, 0.7)'],
        ['oklch(none .1 210 / .7)', 'hsl', 'hsla(221.7487198664, 266.6061126985%, 0%, 0.7)'],
        ['oklch(none .1 210 / .7)', 'hwb', 'hsla(221.7487198664, 266.6061126985%, 0.2273359665%, 0.7)'],
        ['lch(none none 210 / .7)', 'hsl', 'hsla(0, 0%, 0%, 0.7)'],
        ['lch(none none 210 / .7)', 'hwb', 'red'],
        ['oklch(none none 210 / .7)', 'hsl', 'hsla(0, 0%, 0%, 0.7)'],
        ['oklch(none none 210 / .7)', 'hwb', 'red'],
        ['lab(none none none / .7)', 'hsl', 'hsla(0, 0%, 0%, 0.7)'],
        ['lab(none none none / .7)', 'hwb', 'red'],
        ['oklab(none none none / .7)', 'hsl', 'hsla(0, 0%, 0%, 0.7)'],
        ['oklab(none none none / .7)', 'hwb', 'red'],
        ['lch(50 none 210 / .7)', 'hsl', 'hsla(0, 0%, 46.6326609284%, 0.7)'],
        ['lch(50 none 210 / .7)', 'hwb', 'hsla(0, 0%, 46.6326609284%, 0.7)'],
        ['oklch(.5 .1 none / .7)', 'hsl', 'hsla(0, 32.9368992579%, 42.5671479185%, 0.7)'],
        ['oklch(.5 .1 none / .7)', 'hwb', 'hsla(0, 32.9368992579%, 42.5671479185%, 0.7)'],
        ['lab(50 10 20 / .7)', 'hsl', 'hsla(27.7002661474, 25.4907785484%, 44.9180671894%, 0.7)'],
        ['lab(50 10 20 / .7)', 'hwb', 'hsla(27.7002661474, 25.4907785484%, 44.9180671894%, 0.7)'],
        ['lch(50 10 210 / .7)', 'hsl', 'hsla(187.3132545682, 12.4440651424%, 44.314647742%, 0.7)'],
        ['lch(50 10 210 / .7)', 'hwb', 'hsla(187.3132545682, 12.4440651424%, 44.314647742%, 0.7)'],
        ['oklab(.5 .1 .2 / .7)', 'hsl', 'hsla(27.4819164146, 218.3785318214%, 22.0666206754%, 0.7)'],
        ['oklab(.5 .1 .2 / .7)', 'hwb', 'hsla(27.4819164146, 218.3785318214%, 22.0666206754%, 0.7)'],
        ['oklch(.5 .1 210 / .7)', 'hsl', 'hsla(186.020902082, 176.7260809469%, 18.4949919067%, 0.7)'],
        ['oklch(.5 .1 210 / .7)', 'hwb', 'hsla(186.020902082, 176.7260809469%, 18.4949919067%, 0.7)'],
    ]);

    it('preserves ordinary perceptual CSS validation errors for HSL and HWB', function (string $source, string $arguments, string $target) {
        $input    = (new Parser())->parseInlineExpression($source . '(' . $arguments . ')');
        $snapshot = serialize($input);

        expect(fn() => $this->interop->toSpace([$input, new StringNode($target)]))
            ->toThrow(UnsupportedColorValueException::class, "Unsupported color value '$source'.");
        expect(serialize($input))->toBe($snapshot);
    })->with(['lab', 'lch', 'oklab', 'oklch'])->with(['50% 10', '50% 10px 20', '50% 10 20 / 2px'])->with(['hsl', 'hwb']);

    it('rejects unsupported perceptual suffixes for HSL and HWB at the color argument boundary', function (string $source, string $target) {
        $input = new FunctionNode($source, [new NumberNode(50.0), new NumberNode(10.0), new NumberNode(20.0)]);

        expect(fn() => $this->interop->toSpace([$input, new StringNode($target)]))
            ->toThrow(MissingFunctionArgumentsException::class, 'to-space() expects color arguments.');
    })->with(['laba', 'lcha', 'oklaba', 'oklcha'])->with(['hsl', 'hwb']);

    it('preserves early perceptual HWB red output before CSS alpha validation', function (string $source, string $channels) {
        $input    = (new Parser())->parseInlineExpression($source . '(' . $channels . ' / 2px)');
        $snapshot = serialize($input);
        $result   = $this->interop->toSpace([$input, new StringNode('hwb')]);

        expect($result)->toBeInstanceOf(ColorFunctionValue::class);
        /** @var ColorFunctionValue $result */
        expect($result->originColorSpace)->toBe('hwb')
            ->and($result->originChannels)->toBe([0.0, 0.0, 0.0])
            ->and($result->originAlpha)->toBe(1.0);
        expect((new ValueSerializer())->serialize((new ValueFactory())->fromAst($result)))->toEqualCss('red')
            ->and(serialize($input))->toBe($snapshot);
    })->with([['lab', 'none none none'], ['lch', 'none none 210'], ['oklab', 'none none none'], ['oklch', 'none none 210']]);

    it('preserves native alpha errors after an early perceptual HWB override', function (string $source, string $channels) {
        $input    = (new Parser())->parseInlineExpression($source . '(' . $channels . ' / var(--alpha))');
        $snapshot = serialize($input);

        expect(fn() => $this->interop->toSpace([$input, new StringNode('hwb')]))
            ->toThrow(MissingFunctionArgumentsException::class, 'to-space() expects number arguments.');
        expect(serialize($input))->toBe($snapshot);
    })->with([['lab', 'none none none'], ['lch', 'none none 210'], ['oklab', 'none none none'], ['oklch', 'none none 210']]);

    it('preserves HSL alpha validation for perceptual channels that bypass it in HWB', function (string $source, string $channels) {
        $input = (new Parser())->parseInlineExpression($source . '(' . $channels . ' / 2px)');

        expect(fn() => $this->interop->toSpace([$input, new StringNode('hsl')]))
            ->toThrow(UnsupportedColorValueException::class, "Unsupported color value '$source'.");
    })->with([['lab', 'none none none'], ['lch', 'none none 210'], ['oklab', 'none none none'], ['oklch', 'none none 210']]);

    it('preserves the remaining ordinary legacy HWB conversion paths', function (string $expression) {
        $input    = (new Parser())->parseInlineExpression($expression);
        $snapshot = serialize($input);
        $result   = $this->interop->toSpace([$input, new StringNode('hwb')]);

        expect($result)->toBeInstanceOf(ColorFunctionValue::class);
        expect((new ValueSerializer())->serialize((new ValueFactory())->fromAst($result)))
            ->toEqualCss('hsla(210, 50%, 40%, 0.7)')
            ->and(serialize($input))->toBe($snapshot);
    })->with(['rgb(51 102 153 / .7)', 'hsl(210 50% 40% / .7)', 'rgba(20% 40% 60% / .7)']);

    it('converts ordinary LCH and OKLCH missing fields to RGB with complete native data', function (string $source, int $mask, ?float $alpha) {
        $base     = $source === 'lch' ? [50.0, 10.0, 210.0] : [0.5, 0.1, 210.0];
        $nodes    = [];
        $channels = [];

        foreach ($base as $index => $channel) {
            $missing = ($mask & (1 << $index)) !== 0;
            $nodes[] = $missing ? new StringNode('none') : new NumberNode($channel);
            $channels[] = $missing ? null : $channel;
        }

        $nodes[]  = new StringNode('/');
        $nodes[]  = $alpha === null ? new StringNode('none') : new NumberNode($alpha);
        $input    = new FunctionNode($source, [new ListNode($nodes, 'space')]);
        $snapshot = serialize($input);
        $expected = (new SassColor($source, [$channels[0], $channels[1], $channels[2]], $alpha))->toSpace('rgb');
        $result   = $this->interop->toSpace([$input, new StringNode('rgb')]);

        expect($result)->toBeInstanceOf(ColorFunctionValue::class)->not->toBe($input);
        /** @var ColorFunctionValue $result */
        expect($result->originColorSpace)->toBe('rgb')
            ->and($result->originChannels)->toBe($expected->channels)
            ->and($result->originAlpha)->toBe($alpha ?? 0.0)
            ->and($result->originSrgbChannels)->toBeNull()
            ->and(serialize($input))->toBe($snapshot);
    })->with(['lch', 'oklch'])->with(range(0, 7))->with([null, 0.7, 1.0]);

    it('preserves ordinary polar raw units and separate percentage alpha', function (string $expression, string $source, array $channels) {
        $input    = (new Parser())->parseInlineExpression($expression);
        $expected = (new SassColor($source, $channels, 1.0))->toSpace('rgb');
        $result   = $this->interop->toSpace([$input, new StringNode('rgb')]);

        expect($result)->toBeInstanceOf(ColorFunctionValue::class);
        /** @var ColorFunctionValue $result */
        expect($result->originChannels)->toBe($expected->channels)
            ->and($result->originAlpha)->toBe(1.0)
            ->and($result->arguments[3]->value)->toBe(0.7);
    })->with([
        ['lch(50% 10% 210deg / 70%)', 'lch', [50.0, 15.0, 210.0]],
        ['oklch(50% 10% 210deg / 70%)', 'oklch', [0.5, 0.04, 210.0]],
        ['oklch(50 .1 210 / 70%)', 'oklch', [50.0, 0.1, 210.0]],
    ]);

    it('preserves ordinary polar RGB presentation independently of native conversion', function (string $expression, string $css) {
        $input    = (new Parser())->parseInlineExpression($expression);
        $snapshot = serialize($input);
        $result   = $this->interop->toSpace([$input, new StringNode('rgb')]);

        expect($result)->toBeInstanceOf(ColorFunctionValue::class);
        expect((new ValueSerializer())->serialize((new ValueFactory())->fromAst($result)))->toEqualCss($css)
            ->and(serialize($input))->toBe($snapshot);
    })->with([
        ['lch(50 10 210 / .7)', 'rgba(38.8001041094%, 48.4848826609%, 49.8291913746%, 0.7)'],
        ['oklch(.5 .1 210 / .7)', 'hsla(186.020902082, 176.7260809469%, 18.4949919067%, 0.7)'],
        ['lch(none 10 210 / none)', 'hsla(7.9642990736, 326.3478795949%, -2.0233699242%, 0)'],
        ['lch(50 none 210 / .7)', 'rgba(46.6326609284%, 46.6326609284%, 46.6326609284%, 0.7)'],
        ['oklch(.5 .1 none / none)', 'rgba(56.5874465454%, 28.5468492916%, 37.9666688206%, 0)'],
        ['lch(none none none / .7)', 'rgba(0, 0, 0, 0.7)'],
        ['lch(50 -10 210 / .7)', 'rgba(53.3123679172%, 44.5702930418%, 43.4642993534%, 0.7)'],
        ['oklch(.5 -.1 210 / .7)', 'rgba(0.5735362037%, -0.0730237767%, -0.6735466934%, 0.7)'],
        ['lch(50 0 210 / .7)', 'rgba(46.6326609284%, 46.6326609284%, 46.6326609284%, 0.7)'],
        ['oklch(.5 0 210 / .7)', 'rgba(0.0001615%, 0.0001615%, 0.0001615%, 0.7)'],
        ['lch(50 1e-8 210 / .7)', 'rgba(46.6326609212%, 46.6326609303%, 46.6326609315%, 0.7)'],
        ['oklch(.5 1e-8 210 / .7)', 'rgba(0.000161498%, 0.0001615006%, 0.0001615011%, 0.7)'],
        ['lch(150 10 210 / .7)', 'hsla(7.2446253588, 11.6924525271%, 156.9786904391%, 0.7)'],
        ['oklch(1.5 .1 210 / .7)', 'hsla(9.2581603436, 41.4746926404%, 160.9165480068%, 0.7)'],
    ]);

    it('decodes ordinary polar hue units before RGB conversion', function (string $source, float $hue, string $unit) {
        $channels = $source === 'lch' ? [50.0, 10.0, 90.0] : [0.5, 0.1, 90.0];

        $input = new FunctionNode($source, [
            new NumberNode($channels[0]), new NumberNode($channels[1]), new NumberNode($hue, $unit),
        ]);

        $snapshot = serialize($input);
        $expected = (new SassColor($source, $channels))->toSpace('rgb');
        $result   = $this->interop->toSpace([$input, new StringNode('rgb')]);

        expect($result)->toBeInstanceOf(ColorFunctionValue::class);
        /** @var ColorFunctionValue $result */
        expect($result->originChannels)->toBe($expected->channels)
            ->and($result->originAlpha)->toBe(1.0)
            ->and(serialize($input))->toBe($snapshot);
    })->with(['lch', 'oklch'])->with([[90.0, 'deg'], [1.5707963267948966, 'rad'], [100.0, 'grad'], [0.25, 'turn']]);

    it('preserves CSS validation errors for ordinary polar RGB inputs', function (string $source, string $arguments) {
        $input    = (new Parser())->parseInlineExpression($source . '(' . $arguments . ')');
        $snapshot = serialize($input);

        expect(fn() => $this->interop->toSpace([$input, new StringNode('rgb')]))
            ->toThrow(UnsupportedColorValueException::class, "Unsupported color value '$source'.");
        expect(serialize($input))->toBe($snapshot);
    })->with(['lch', 'oklch'])->with([
        '50% 10', '50% 10px 210', '50% 10 210px', '50% var(--channel) 210',
        '50% 10 210 / 2px', '50% 10 210 / var(--alpha)',
    ]);

    it('rejects unsupported polar suffixes at the color argument boundary', function (string $name) {
        $input = new FunctionNode($name, [new NumberNode(50.0), new NumberNode(10.0), new NumberNode(210.0)]);

        expect(fn() => $this->interop->toSpace([$input, new StringNode('rgb')]))
            ->toThrow(MissingFunctionArgumentsException::class, 'to-space() expects color arguments.');
    })->with(['lcha', 'oklcha']);

    it('preserves ordinary polar fourth alpha in RGB syntax and native fields', function (string $source, NumberNode $alpha, float $nativeAlpha) {
        $channels = $source === 'lch' ? [50.0, 10.0, 210.0] : [0.5, 0.1, 210.0];

        $input = new FunctionNode($source, [
            new NumberNode($channels[0]), new NumberNode($channels[1]), new NumberNode($channels[2]), $alpha,
        ]);

        $snapshot = serialize($input);
        $expected = (new SassColor($source, $channels, $nativeAlpha))->toSpace('rgb');
        $result   = $this->interop->toSpace([$input, new StringNode('rgb')]);

        expect($result)->toBeInstanceOf(ColorFunctionValue::class);
        /** @var ColorFunctionValue $result */
        expect($result->originChannels)->toBe($expected->channels)
            ->and($result->originAlpha)->toBe($nativeAlpha)
            ->and($result->arguments[3]->value)->toBe(0.7)
            ->and(serialize($input))->toBe($snapshot);
    })->with(['lch', 'oklch'])->with([[new NumberNode(0.7), 0.7], [new NumberNode(70.0, '%'), 1.0]]);

    it('preserves the remaining ordinary legacy RGB projection paths', function (string $expression, string $css) {
        $input    = (new Parser())->parseInlineExpression($expression);
        $snapshot = serialize($input);
        $result   = $this->interop->toSpace([$input, new StringNode('rgb')]);

        expect($result)->toBeInstanceOf(ColorFunctionValue::class);
        expect((new ValueSerializer())->serialize((new ValueFactory())->fromAst($result)))->toEqualCss($css)
            ->and(serialize($input))->toBe($snapshot);
    })->with([
        ['hsl(210 50% 40% / .7)', 'rgba(51, 102, 153, 0.7)'],
        ['hwb(210 20% 30% / .7)', 'rgba(20%, 45%, 70%, 0.7)'],
        ['rgb(300 -10 100 / .7)', 'hsla(338.7096774194, 140.9090909091%, 56.862745098%, 0.7)'],
    ]);

    it('converts ordinary Lab and OKLab missing fields to RGB with complete native data', function (string $source, int $mask, ?float $alpha) {
        $base     = $source === 'lab' ? [50.0, 10.0, 20.0] : [0.5, 0.1, 0.2];
        $nodes    = [];
        $channels = [];

        foreach ($base as $index => $channel) {
            $missing    = ($mask & (1 << $index)) !== 0;
            $nodes[]    = $missing ? new StringNode('none') : new NumberNode($channel);
            $channels[] = $missing ? null : $channel;
        }

        $nodes[]  = new StringNode('/');
        $nodes[]  = $alpha === null ? new StringNode('none') : new NumberNode($alpha);
        $input    = new FunctionNode($source, [new ListNode($nodes, 'space')]);
        $snapshot = serialize($input);
        $expected = (new SassColor($source, [$channels[0], $channels[1], $channels[2]], $alpha))->toSpace('rgb');
        $result   = $this->interop->toSpace([$input, new StringNode('rgb')]);

        expect($result)->toBeInstanceOf(ColorFunctionValue::class)->not->toBe($input);
        /** @var ColorFunctionValue $result */
        expect($result->originColorSpace)->toBe('rgb')
            ->and($result->originChannels)->toBe($expected->channels)
            ->and($result->originAlpha)->toBe($alpha ?? 0.0)
            ->and($result->originSrgbChannels)->toBeNull()
            ->and(serialize($input))->toBe($snapshot);
    })->with(['lab', 'oklab'])->with(range(0, 7))->with([null, 0.7, 1.0]);

    it('preserves ordinary Lab and OKLab raw units and separate percentage alpha', function (string $expression, string $source, array $channels) {
        $input    = (new Parser())->parseInlineExpression($expression);
        $expected = (new SassColor($source, $channels, 1.0))->toSpace('rgb');
        $result   = $this->interop->toSpace([$input, new StringNode('rgb')]);

        expect($result)->toBeInstanceOf(ColorFunctionValue::class);
        /** @var ColorFunctionValue $result */
        expect($result->originChannels)->toBe($expected->channels)
            ->and($result->originAlpha)->toBe(1.0)
            ->and($result->arguments[3]->value)->toBe(0.7);
    })->with([
        ['lab(50% 10% 20% / 70%)', 'lab', [50.0, 12.5, 25.0]],
        ['oklab(50% 10% 20% / 70%)', 'oklab', [0.5, 0.04, 0.08]],
        ['oklab(50 .1 .2 / 70%)', 'oklab', [50.0, 0.1, 0.2]],
    ]);

    it('preserves ordinary Cartesian RGB presentation independently of native conversion', function (string $expression, string $css) {
        $input    = (new Parser())->parseInlineExpression($expression);
        $snapshot = serialize($input);
        $result   = $this->interop->toSpace([$input, new StringNode('rgb')]);

        expect($result)->toBeInstanceOf(ColorFunctionValue::class);
        expect((new ValueSerializer())->serialize((new ValueFactory())->fromAst($result)))->toEqualCss($css)
            ->and(serialize($input))->toBe($snapshot);
    })->with([
        ['lab(50 10 20 / .7)', 'rgba(56.3680322249%, 44.040338116%, 33.4681021539%, 0.7)'],
        ['lab(none 10 20 / none)', 'hsla(202.3360586822, 2611.6732959099%, -0.4679195266%, 0)'],
        ['oklab(.5 .1 .2 / none)', 'hsla(27.4819164146, 218.3785318214%, 22.0666206754%, 0)'],
        ['lab(none none none / .7)', 'rgba(0, 0, 0, 0.7)'],
    ]);

    it('preserves CSS validation errors for ordinary Lab and OKLab RGB inputs', function (string $source, string $arguments) {
        $input    = (new Parser())->parseInlineExpression($source . '(' . $arguments . ')');
        $snapshot = serialize($input);

        expect(fn() => $this->interop->toSpace([$input, new StringNode('rgb')]))
            ->toThrow(UnsupportedColorValueException::class, "Unsupported color value '$source'.");
        expect(serialize($input))->toBe($snapshot);
    })->with(['lab', 'oklab'])->with([
        '50% 10', '50% 10px 20', '50% var(--channel) 20',
        '50% 10 20 / 2px', '50% 10 20 / var(--alpha)',
    ]);

    it('rejects unsupported Cartesian suffixes at the color argument boundary', function (string $name) {
        $input = new FunctionNode($name, [new NumberNode(50.0), new NumberNode(10.0), new NumberNode(20.0)]);

        expect(fn() => $this->interop->toSpace([$input, new StringNode('rgb')]))
            ->toThrow(MissingFunctionArgumentsException::class, 'to-space() expects color arguments.');
    })->with(['laba', 'oklaba']);

    it('preserves the remaining perceptual legacy conversion paths', function (string $expression, string $target, string $css) {
        $input    = (new Parser())->parseInlineExpression($expression);
        $snapshot = serialize($input);
        $result   = $this->interop->toSpace([$input, new StringNode($target)]);

        expect($result)->toBeInstanceOf(ColorFunctionValue::class);
        expect((new ValueSerializer())->serialize((new ValueFactory())->fromAst($result)))->toEqualCss($css)
            ->and(serialize($input))->toBe($snapshot);
    })->with([
        ['lab(50 10 20 / .7)', 'hsl', 'hsla(27.7002661474, 25.4907785484%, 44.9180671894%, 0.7)'],
        ['oklab(.5 .1 .2 / .7)', 'hsl', 'hsla(27.4819164146, 218.3785318214%, 22.0666206754%, 0.7)'],
        ['lch(50 10 210 / .7)', 'rgb', 'rgba(38.8001041094%, 48.4848826609%, 49.8291913746%, 0.7)'],
        ['oklch(.5 .1 210 / .7)', 'rgb', 'hsla(186.020902082, 176.7260809469%, 18.4949919067%, 0.7)'],
    ]);

    it('preserves ordinary percentage RGB fields and syntax in same-space conversion', function () {
        $input = new FunctionNode('rgb', [
            new NumberNode(20.0, '%'), new NumberNode(40.0, '%'), new NumberNode(60.0, '%'),
            new StringNode('/'), new NumberNode(0.7),
        ]);

        $result = $this->interop->toSpace([$input, new StringNode('rgb')]);

        expect($result)->toBeInstanceOf(ColorFunctionValue::class);
        /** @var ColorFunctionValue $result */
        expect($result->arguments)->toBe($input->arguments)
            ->and($result->originChannels)->toBe([51.0, 102.0, 153.0])
            ->and($result->originAlpha)->toBe(0.7);
    });

    it('converts computed native fields to HSL and HWB without evaluating display arguments', function (string $source, string $target, ?float $alpha) {
        $channels = match ($source) {
            'rgb'   => [51.0, 102.0, 153.0],
            'hsl'   => [210.0, 50.0, 40.0],
            'hwb'   => [210.0, 20.0, 40.0],
            'lab'   => [50.0, 10.0, 20.0],
            'lch'   => [50.0, 10.0, 210.0],
            'oklab' => [0.5, 0.1, 0.2],
            'oklch' => [0.5, 0.1, 210.0],
            default => [0.2, 0.4, 0.6],
        };

        $deferred = new FunctionInvocation(new FunctionReference('unavailable'), []);
        $input    = new ColorFunctionValue(new FunctionNode('calc', [$deferred]), $source, $channels, $alpha);
        $snapshot = serialize($input);
        $expected = (new SassColor($source, $channels, $alpha))->toSpace($target);
        $result   = $this->interop->toSpace([$input, new StringNode($target)]);

        expect($result)->toBeInstanceOf(ColorFunctionValue::class);
        /** @var ColorFunctionValue $result */
        expect($result->originColorSpace)->toBe($target)
            ->and($result->originChannels)->toBe($expected->channels)
            ->and($result->originAlpha)->toBe($expected->alpha)
            ->and($result->originSrgbChannels)->toBeNull()
            ->and(serialize($input))->toBe($snapshot);

        if ($source === $target) {
            expect($result)->toBe($input);
        }
    })->with([
        'rgb', 'hsl', 'hwb', 'lab', 'lch', 'oklab', 'oklch', 'srgb', 'srgb-linear', 'display-p3',
        'display-p3-linear', 'a98-rgb', 'prophoto-rgb', 'rec2020', 'xyz', 'xyz-d50', 'xyz-d65',
    ])->with(['hsl', 'hwb'])->with([null, 0.7, 1.0]);

    it('preserves computed missing fields and precise hints across HSL and HWB targets', function (string $source, string $target, int $mask) {
        $channels = [];

        foreach ([0.2, 0.4, 0.6] as $index => $channel) {
            $channels[] = ($mask & (1 << $index)) !== 0 ? null : $channel;
        }

        $hint     = [0.1234567890123, 0.4567890123456, 0.6789012345678];
        $input    = new ColorFunctionValue(new FunctionNode('calc', []), $source, [$channels[0], $channels[1], $channels[2]], null, $hint);
        $snapshot = serialize($input);
        $expected = (new SassColor($source, [$channels[0], $channels[1], $channels[2]], null, originSrgbChannels: $hint))->toSpace($target);
        $result   = $this->interop->toSpace([$input, new StringNode($target)]);

        expect($result)->toBeInstanceOf(ColorFunctionValue::class);
        /** @var ColorFunctionValue $result */
        expect($result->originChannels)->toBe($expected->channels)
            ->and($result->originAlpha)->toBe($expected->alpha)
            ->and($result->originSrgbChannels)->toBe($source === $target ? $hint : null)
            ->and(serialize($input))->toBe($snapshot);
    })->with(['hwb', 'lab', 'display-p3'])->with(['hsl', 'hwb'])->with(range(0, 7));

    it('preserves the Cartesian missing-lightness HSL display override for computed colors', function (string $source) {
        $channels = $source === 'lab' ? [50.0, 10.0, 20.0] : [0.5, 0.1, 0.2];
        $input    = new ColorFunctionValue(new FunctionNode($source, [new StringNode('none'), new NumberNode(10.0), new NumberNode(20.0)]), $source, $channels, 0.7);
        $snapshot = serialize($input);
        $expected = (new SassColor($source, $channels, 0.7))->toSpace('hsl');
        $result   = $this->interop->toSpace([$input, new StringNode('hsl')]);

        expect($result)->toBeInstanceOf(ColorFunctionValue::class);
        /** @var ColorFunctionValue $result */
        expect($result->arguments[2]->value)->toBe(0.0)
            ->and($result->originChannels)->toBe($expected->channels)
            ->and($result->originChannels[2])->not->toBe(0.0)
            ->and(serialize($input))->toBe($snapshot);
    })->with(['lab', 'oklab']);

    it('preserves the polar missing-hue HSL display override independently of computed channels', function (string $source, string $target) {
        $channels = $source === 'lch' ? [50.0, 10.0, 210.0] : [0.5, 0.1, 210.0];
        $input    = new ColorFunctionValue(new FunctionNode($source, [new NumberNode(50.0), new NumberNode(10.0), new StringNode('none')]), $source, $channels, 0.7);
        $expected = (new SassColor($source, $channels, 0.7))->toSpace($target);
        $result   = $this->interop->toSpace([$input, new StringNode($target)]);

        expect($result)->toBeInstanceOf(ColorFunctionValue::class);
        /** @var ColorFunctionValue $result */
        expect($result->arguments[0]->value)->toBe(0.0)
            ->and($result->originColorSpace)->toBe($target)
            ->and($result->originChannels)->toBe($expected->channels)
            ->and($result->originAlpha)->toBe(0.7);
    })->with(['lch', 'oklch'])->with(['hsl', 'hwb']);

    it('preserves the HWB missing-white-black display override without reading native fields from it', function () {
        $input  = new ColorFunctionValue(new FunctionNode('hwb', [new NumberNode(730.0), new StringNode('none'), new StringNode('none')]), 'hwb', [210.0, 20.0, 40.0], null);
        $result = $this->interop->toSpace([$input, new StringNode('hsl')]);

        expect($result)->toBeInstanceOf(ColorFunctionValue::class);
        /** @var ColorFunctionValue $result */
        expect($result->arguments[0]->value)->toBe(10.0)
            ->and($result->arguments[1]->value)->toBe(0.0)
            ->and($result->arguments[2]->value)->toBe(0.0)
            ->and($result->originChannels[0])->toBeCloseTo(210.0)
            ->and($result->originChannels[1])->toBeCloseTo(50.0)
            ->and($result->originChannels[2])->toBeCloseTo(40.0)
            ->and($result->originAlpha)->toBe(0.0);
    });

    it('keeps the HSL missing-saturation-lightness red presentation for a computed HWB result', function (string $name) {
        $input    = new ColorFunctionValue(new FunctionNode($name, [new NumberNode(210.0), new StringNode('none'), new StringNode('none')]), 'lab', [50.0, 10.0, 20.0], null);
        $expected = (new SassColor('lab', [50.0, 10.0, 20.0], null))->toSpace('hwb');
        $result   = $this->interop->toSpace([$input, new StringNode('hwb')]);

        expect($result)->toBeInstanceOf(ColorFunctionValue::class);
        /** @var ColorFunctionValue $result */
        expect($result->literalRepresentation)->toBe('red')
            ->and($result->originChannels)->toBe($expected->channels)
            ->and($result->originAlpha)->toBe(0.0);
    })->with(['hsl', 'hsla']);

    it('preserves canonical legacy aliases with their original arguments and nullable alpha', function (string $source, string $target) {
        $arguments = $target === 'hwb'
            ? [new NumberNode(210.0), new StringNode('none'), new StringNode('none')]
            : [new FunctionInvocation(new FunctionReference('unavailable'), [])];

        $hint   = [1.2, -0.1, 0.5];
        $input  = new ColorFunctionValue(new FunctionNode($target === 'hwb' ? 'hwb' : 'calc', $arguments, 19), $source, [210.0, null, null], null, $hint, 'stale');
        $result = $this->interop->toSpace([$input, new StringNode($target)]);

        expect($result)->toBeInstanceOf(ColorFunctionValue::class)->not->toBe($input);
        /** @var ColorFunctionValue $result */
        expect($result->arguments)->toBe($arguments)
            ->and($result->line)->toBe(19)
            ->and($result->originColorSpace)->toBe($target)
            ->and($result->originChannels)->toBe([210.0, null, null])
            ->and($result->originAlpha)->toBeNull()
            ->and($result->originSrgbChannels)->toBe($hint)
            ->and($result->literalRepresentation)->toBe('stale');
    })->with([['HSL', 'hsl'], ['HWB', 'hwb']]);

    it('preserves invalid computed source errors for HSL and HWB projections', function (string $target, string $exception, string $message) {
        $input = new ColorFunctionValue(new FunctionNode('calc', []), 'unknown', [0.2, 0.4, 0.6], null);

        expect(fn() => $this->interop->toSpace([$input, new StringNode($target)]))->toThrow($exception, $message);
    })->with([
        ['hsl', LogicException::class, 'Unsupported source color space "unknown".'],
        ['hwb', UnsupportedColorSpaceException::class, "Unsupported color space 'unknown' in to-space()."],
    ]);

    it('validates computed legacy presentation operands before an invalid native source', function (string $name, array $arguments, string $target, string $message) {
        $input = new ColorFunctionValue(new FunctionNode($name, $arguments), 'unknown', [0.2, 0.4, 0.6], null);

        expect(fn() => $this->interop->toSpace([$input, new StringNode($target)]))->toThrow(MissingFunctionArgumentsException::class, $message);
    })->with([
        ['hwb', [new StringNode('invalid'), new StringNode('none'), new StringNode('none')], 'hsl', 'to-space() expects number arguments'],
        ['hsl', [new NumberNode(210.0), new NumberNode(2.0, 'px'), new NumberNode(40.0)], 'hwb', 'mix() expects percentage values'],
    ]);

    it('preserves the invalid computed source diagnostic in the remaining perceptual fallback', function (string $target) {
        $input = new ColorFunctionValue(new FunctionNode('calc', []), 'unknown', [0.2, 0.4, 0.6], null);

        expect(fn() => $this->interop->toSpace([$input, new StringNode($target)]))
            ->toThrow(UnsupportedColorSpaceException::class, "Unsupported color space 'unknown' in to-space().");
    })->with(['lab', 'lch', 'oklab', 'oklch']);

    it('preserves same-space legacy computed values without interpreting output', function (string $space) {
        $color = new ColorFunctionValue(new FunctionNode('calc', []), $space, [210.0, null, null], null, [1.2, -0.1, 0.5], 'hint');

        expect($this->interop->toSpace([$color, new StringNode($space)]))->toBe($color)
            ->and($color->originChannels)->toBe([210.0, null, null])
            ->and($color->originAlpha)->toBeNull()
            ->and($color->literalRepresentation)->toBe('hint');
    })->with(['rgb', 'hsl', 'hwb']);

    it('keeps the requested native space when output uses another color function', function (string $target, array $expected) {
        $input  = new ColorFunctionValue(new FunctionNode('calc', []), 'srgb', [0.2, 0.4, 0.6], 0.9999995);
        $result = $this->interop->toSpace([$input, new StringNode($target)]);

        expect($result)->toBeInstanceOf(ColorFunctionValue::class);
        /** @var ColorFunctionValue $result */
        expect($result->originColorSpace)->toBe($target)
            ->and($result->originAlpha)->toBe(0.9999995)
            ->and($result->originSrgbChannels)->toBeNull();

        foreach ($expected as $index => $channel) {
            expect($result->originChannels[$index])->toBeCloseTo($channel, 1e-8);
        }
    })->with([
        ['rgb', [51.0, 102.0, 153.0]],
        ['hsl', [210.0, 50.0, 40.0]],
        ['hwb', [210.0, 20.0, 40.0]],
    ]);

    it('converts precise srgb fields without copying a stale literal hint', function () {
        $input  = new ColorFunctionValue(new FunctionNode('calc', []), 'hwb', [210.0, 20.0, 40.0], null, [1.2, -0.1, 0.5], '#369');
        $result = $this->interop->toSpace([$input, new StringNode('rgb')]);

        expect($result)->toBeInstanceOf(ColorFunctionValue::class);
        /** @var ColorFunctionValue $result */
        expect($result->originChannels)->toBe([306.0, -25.5, 127.5])
            ->and($result->originAlpha)->toBe(0.0)
            ->and($result->literalRepresentation)->toBeNull()
            ->and($input->originAlpha)->toBeNull();
    });

    it('converts missing numeric legacy components to zero only across spaces', function () {
        $input  = new ColorFunctionValue(new FunctionNode('calc', []), 'hsl', [210.0, null, null], null);
        $result = $this->interop->toSpace([$input, new StringNode('hwb')]);
        $value  = (new ValueFactory())->fromAst($result);

        expect($value)->toBeInstanceOf(SassColor::class);
        /** @var SassColor $value */
        expect($value->space)->toBe('hwb')
            ->and($value->channels)->toBe([0.0, 0.0, 0.0])
            ->and($value->alpha)->toBe(0.0)
            ->and($input->originChannels)->toBe([210.0, null, null]);
    });

    it('keeps native rgb fields when out of gamut output stays in hsl', function () {
        $input  = new ColorFunctionValue(new FunctionNode('hsl', [new NumberNode(210), new NumberNode(150, '%'), new NumberNode(40, '%')]), 'hsl', [210.0, 150.0, 40.0], 0.7);
        $result = $this->interop->toSpace([$input, new StringNode('rgb')]);

        expect($result)->toBeInstanceOf(ColorFunctionValue::class);
        /** @var ColorFunctionValue $result */
        expect($result->name)->toBe('hsl')
            ->and($result->originColorSpace)->toBe('rgb')
            ->and($result->originChannels[0])->toBeCloseTo(-51.0)
            ->and($result->originChannels[1])->toBeCloseTo(102.0)
            ->and($result->originChannels[2])->toBeCloseTo(255.0)
            ->and($result->originAlpha)->toBe(0.7);
    });

    it('preserves native fields through repeated legacy conversions', function () {
        $input     = new ColorFunctionValue(new FunctionNode('calc', []), 'rgb', [51.25, 102.5, 153.75], 0.1234567890123);
        $converted = $this->interop->toSpace([$input, new StringNode('hwb')]);
        $restored  = $this->interop->toSpace([$converted, new StringNode('rgb')]);

        expect($restored)->toBeInstanceOf(ColorFunctionValue::class);
        /** @var ColorFunctionValue $restored */
        expect($restored->originAlpha)->toBe(0.1234567890123);

        foreach ($input->originChannels as $index => $channel) {
            expect($restored->originChannels[$index])->toBeCloseTo($channel, 1e-8);
        }
    });

    it('reads the third channel and alpha from an ordinary nested slash group', function (string $target, array $expected) {
        $input = new FunctionNode('lab', [new ListNode([
            new StringNode('none'),
            new NumberNode(10),
            new ListNode([new NumberNode(20), new StringNode('/'), new NumberNode(0.7)], 'space'),
        ], 'space')]);

        $result = $this->interop->toSpace([$input, new StringNode($target)]);

        expect($result)->toBeInstanceOf(ColorFunctionValue::class);
        /** @var ColorFunctionValue $result */
        expect($result->originAlpha)->toBe(0.7);

        foreach ($expected as $index => $channel) {
            expect($result->originChannels[$index])->toBeCloseTo($channel, 1e-8);
        }
    })->with([
        ['rgb', [29.9691549788, -9.1540754586, -32.3555445644]],
        ['hsl', [202.3360586822, 2611.6732959099, 0.0]],
        ['hwb', [22.3360586822, -12.6884488488, 88.2473902044]],
    ]);

    it('retains explicit missing alpha when an ordinary rgb function stays in rgb', function () {
        $input  = new FunctionNode('rgba', [new NumberNode(10), new StringNode('none'), new NumberNode(30), new StringNode('none')]);
        $result = $this->interop->toSpace([$input, new StringNode('rgb')]);

        expect($result)->toBeInstanceOf(ColorFunctionValue::class);
        /** @var ColorFunctionValue $result */
        expect($result->originChannels)->toBe([10.0, null, 30.0])
            ->and($result->originAlpha)->toBeNull();
    });

    it('uses the same native values for percentage and unitless oklch and oklab channels', function (string $name, array $percent, array $absolute) {
        $factory = new ValueFactory();
        $first   = $factory->fromAst($this->interop->toSpace([new FunctionNode($name, $percent), new StringNode('xyz')]));
        $second  = $factory->fromAst($this->interop->toSpace([new FunctionNode($name, $absolute), new StringNode('xyz')]));

        expect($first)->toBeInstanceOf(SassColor::class)
            ->and($second)->toBeInstanceOf(SassColor::class);
        /** @var SassColor $first */
        /** @var SassColor $second */
        expect($first->space)->toBe('xyz')
            ->and($first->channels)->toBe($second->channels);
    })->with([
        'oklch' => ['oklch', [new NumberNode(50, '%'), new NumberNode(25, '%'), new NumberNode(120, 'deg')], [new NumberNode(0.5), new NumberNode(0.1), new NumberNode(120, 'deg')]],
        'oklab' => ['oklab', [new NumberNode(50, '%'), new NumberNode(25, '%'), new NumberNode(-25, '%')], [new NumberNode(0.5), new NumberNode(0.1), new NumberNode(-0.1)]],
    ]);

    it('converts legacy computed channels without reconstructing them from hsl output', function () {
        $color = new ColorFunctionValue(new FunctionNode('calc', []), 'hwb', [210.0, 20.0, 40.0], 0.9999995);
        $result = $this->interop->toSpace([$color, new StringNode('rgb')]);

        expect($result)->toBeInstanceOf(ColorFunctionValue::class);
        /** @var ColorFunctionValue $result */
        expect($result->originChannels[0])->toBeCloseTo(51.0)
            ->and($result->originChannels[1])->toBeCloseTo(102.0)
            ->and($result->originChannels[2])->toBeCloseTo(153.0)
            ->and($result->originAlpha)->toBe(0.9999995);
    });

    it('keeps computed rgb identity and uses precise srgb only for an actual conversion', function () {
        $rgb = new ColorFunctionValue(new FunctionNode('hsl', []), 'rgb', [300.5, -20.25, 30.75], null);
        $hwb = new ColorFunctionValue(new FunctionNode('rgb', []), 'hwb', [210.0, 20.0, 40.0], null, [1.2, -0.1, 0.5]);
        $modern = new ColorFunctionValue(new FunctionNode('hsl', []), 'srgb', [1.2, -0.1, 0.5], null);
        $identity = $this->interop->toSpace([$rgb, new StringNode('rgb')]);

        expect($identity)->toBe($rgb)
            ->and($rgb->originChannels)->toBe([300.5, -20.25, 30.75])
            ->and($rgb->originAlpha)->toBeNull();

        foreach ([$hwb, $modern] as $input) {
            $result = $this->interop->toSpace([$input, new StringNode('rgb')]);

            expect($result)->toBeInstanceOf(ColorFunctionValue::class);
            /** @var ColorFunctionValue $result */
            expect($result->originChannels[0])->toBeCloseTo(306.0)
                ->and($result->originChannels[1])->toBeCloseTo(-25.5)
                ->and($result->originChannels[2])->toBeCloseTo(127.5)
                ->and($result->originAlpha)->toBe(0.0);
        }
    });

    it('converts computed fields and missing components independently of presentation', function (string $target) {
        $input    = new ColorFunctionValue(new FunctionNode('calc', []), 'display-p3', [null, 0.2, 1.2], null);
        $result   = (new ValueFactory())->fromAst($this->interop->toSpace([$input, new StringNode($target)]));
        $expected = (new SassColor('display-p3', [null, 0.2, 1.2], null))->toSpace($target);

        expect($result)->toBeInstanceOf(SassColor::class);
        /** @var SassColor $result */
        expect($result->space)->toBe($target)
            ->and($result->alpha)->toBe(0.0)
            ->and($result->channels)->toBe($expected->channels)
            ->and($input->originChannels)->toBe([null, 0.2, 1.2]);
    })->with(['srgb', 'xyz', 'xyz-d50']);

    it('preserves same-space computed values and detects missing channels from their fields', function () {
        $present = new ColorFunctionValue(new FunctionNode('color', []), 'display-p3', [0.1, 0.2, 0.3], null);
        $missing = new ColorFunctionValue(new FunctionNode('rgb', [new NumberNode(100)]), 'display-p3', [null, null, null], null);
        $result  = (new ValueFactory())->fromAst($this->interop->toSpace([$missing, new StringNode('xyz')]));

        expect($this->interop->toSpace([$present, new StringNode('display-p3')]))->toBe($present)
            ->and($result)->toBeInstanceOf(SassColor::class);
        /** @var SassColor $result */
        expect($result->channels)->toBe([null, null, null])
            ->and($result->alpha)->toBe(0.0);
    });

    it('converts an ordinary hwb function to its existing hsl presentation', function () {
        $input  = new FunctionNode('hwb', [new NumberNode(210), new NumberNode(20, '%'), new NumberNode(40, '%')]);
        $result = $this->interop->toSpace([$input, new StringNode('hwb')]);

        expect($result)->toBeInstanceOf(FunctionNode::class)
            ->and($result->name)->toBe('hsl')
            ->and($result->arguments[0]->value)->toBeCloseTo(210.0)
            ->and($result->arguments[1]->value)->toBeCloseTo(50.0)
            ->and($result->arguments[2]->value)->toBeCloseTo(40.0);
    });

    it('builds out of range color mix output from computed native fields', function () {
        $input  = new ColorFunctionValue(new FunctionNode('calc', []), 'rgb', [3000.0, 2000.0, 1000.0], 0.7);
        $result = $this->interop->toSpace([$input, new StringNode('lab')]);

        expect($result)->toBeInstanceOf(FunctionNode::class)
            ->and($result->name)->toBe('color-mix')
            ->and($result->arguments[1])->toBeInstanceOf(ListNode::class);

        /** @var ListNode $argument */
        $argument = $result->arguments[1];
        $color    = (new ValueFactory())->fromAst($argument->items[0]);
        $expected = (new SassColor('rgb', [3000.0, 2000.0, 1000.0], 0.7))->toSpace('lab')->toSpace('xyz');

        expect($color)->toBeInstanceOf(SassColor::class);
        /** @var SassColor $color */
        expect($color->space)->toBe('xyz')
            ->and($color->channels[0])->toBeCloseTo($expected->channels[0])
            ->and($color->channels[1])->toBeCloseTo($expected->channels[1])
            ->and($color->channels[2])->toBeCloseTo($expected->channels[2]);
    });

    it('checks computed lightness without reading color mix output arguments', function (string $space, float $lightness) {
        $input  = new ColorFunctionValue(new FunctionNode('color-mix', []), $space, [$lightness, 0.1, 20.0], 0.7);
        $result = $this->interop->toSpace([$input, new StringNode($space)]);

        expect($result)->toBeInstanceOf(FunctionNode::class)
            ->and($result->name)->toBe('color-mix')
            ->and($result)->not->toBe($input);
    })->with([
        ['lab', 200.0],
        ['lch', -20.0],
        ['oklab', 2.0],
        ['oklch', -0.2],
    ]);

    it('preserves computed missing lightness in a same space conversion', function () {
        $input = new ColorFunctionValue(new FunctionNode('color-mix', []), 'oklch', [null, 0.1, 20.0], null);

        expect($this->interop->toSpace([$input, new StringNode('oklch')]))->toBe($input);
    });

    it('preserves missing lightness and hue when converting native oklch to lch', function () {
        $result = $this->interop->toSpace([
            new FunctionNode('oklch', [new ListNode([
                new StringNode('none'),
                new NumberNode(0.0),
                new StringNode('none'),
            ], 'space')]),
            new StringNode('lch'),
        ]);

        expect($result)->toBeInstanceOf(FunctionNode::class)
            ->and($result->name)->toBe('lch')
            ->and($result->arguments[0])->toBeInstanceOf(ListNode::class)
            ->and($result->arguments[0]->items[0])->toBeInstanceOf(StringNode::class)
            ->and($result->arguments[0]->items[0]->value)->toBe('none')
            ->and($result->arguments[0]->items[2])->toBeInstanceOf(StringNode::class)
            ->and($result->arguments[0]->items[2]->value)->toBe('none');
    });

    it('preserves semantic missing lightness when converting hsl to lch', function () {
        $result = $this->interop->toSpace([
            new FunctionNode('hsl', [new ListNode([
                new NumberNode(120.0, 'deg'),
                new NumberNode(50.0, '%'),
                new StringNode('none'),
            ], 'space')]),
            new StringNode('lch'),
        ]);

        expect($result)->toBeInstanceOf(FunctionNode::class)
            ->and($result->name)->toBe('lch')
            ->and($result->arguments[0])->toBeInstanceOf(ListNode::class)
            ->and($result->arguments[0]->items[0])->toBeInstanceOf(StringNode::class)
            ->and($result->arguments[0]->items[0]->value)->toBe('none');
    });

    it('preserves all missing generic channels when converting to perceptual spaces', function () {
        foreach (['lab', 'lch', 'oklab', 'oklch'] as $space) {
            $result = $this->interop->toSpace([
                new FunctionNode('color', [new ListNode([
                    new StringNode('a98-rgb'),
                    new StringNode('none'),
                    new StringNode('none'),
                    new StringNode('none'),
                ], 'space')]),
                new StringNode($space),
            ]);

            expect($result)->toBeInstanceOf(FunctionNode::class)
                ->and($result->name)->toBe($space)
                ->and($result->arguments[0])->toBeInstanceOf(ListNode::class)
                ->and($result->arguments[0]->items[0])->toBeInstanceOf(StringNode::class)
                ->and($result->arguments[0]->items[0]->value)->toBe('none')
                ->and($result->arguments[0]->items[1])->toBeInstanceOf(StringNode::class)
                ->and($result->arguments[0]->items[1]->value)->toBe('none')
                ->and($result->arguments[0]->items[2])->toBeInstanceOf(StringNode::class)
                ->and($result->arguments[0]->items[2]->value)->toBe('none');
        }
    });

    it('preserves all missing functional channels when converting to a generic space', function () {
        $result = $this->interop->toSpace([
            new FunctionNode('lab', [new ListNode([
                new StringNode('none'),
                new StringNode('none'),
                new StringNode('none'),
            ], 'space')]),
            new StringNode('prophoto-rgb'),
        ]);

        expect($result)->toBeInstanceOf(FunctionNode::class)
            ->and($result->name)->toBe('color')
            ->and($result->arguments[0])->toBeInstanceOf(ListNode::class)
            ->and($result->arguments[0]->items[1])->toBeInstanceOf(StringNode::class)
            ->and($result->arguments[0]->items[1]->value)->toBe('none')
            ->and($result->arguments[0]->items[2])->toBeInstanceOf(StringNode::class)
            ->and($result->arguments[0]->items[2]->value)->toBe('none')
            ->and($result->arguments[0]->items[3])->toBeInstanceOf(StringNode::class)
            ->and($result->arguments[0]->items[3]->value)->toBe('none');
    });

    it('gamma-encodes ProPhoto RGB output channels', function () {
        $result = $this->interop->toSpace([
            new FunctionNode('color', [new ListNode([
                new StringNode('xyz-d50'),
                new NumberNode(0.5),
                new NumberNode(0.5),
                new NumberNode(0.5),
            ], 'space')]),
            new StringNode('prophoto-rgb'),
        ]);

        expect($result)->toBeInstanceOf(FunctionNode::class)
            ->and($result->arguments[0])->toBeInstanceOf(ListNode::class)
            ->and($result->arguments[0]->items[1])->toBeInstanceOf(NumberNode::class)
            ->and($result->arguments[0]->items[1]->value)->toBeGreaterThan(0.5);
    });

    it('converts native oklch with present channels to numeric lch lightness and hue', function () {
        $result = $this->interop->toSpace([
            new FunctionNode('oklch', [new ListNode([
                new NumberNode(62.0, '%'),
                new NumberNode(0.12),
                new NumberNode(210.0, 'deg'),
            ], 'space')]),
            new StringNode('lch'),
        ]);

        expect($result)->toBeInstanceOf(FunctionNode::class)
            ->and($result->name)->toBe('lch')
            ->and($result->arguments[0])->toBeInstanceOf(ListNode::class)
            ->and($result->arguments[0]->items[0])->toBeInstanceOf(NumberNode::class)
            ->and($result->arguments[0]->items[2])->toBeInstanceOf(NumberNode::class);
    });

    it('serializes zero-chroma oklch conversions with missing hue', function () {
        $result = $this->interop->toSpace([
            new ColorNode('#808080'),
            new StringNode('oklch'),
        ]);

        expect($result)->toBeInstanceOf(FunctionNode::class)
            ->and($result->name)->toBe('oklch')
            ->and($result->arguments[0])->toBeInstanceOf(ListNode::class)
            ->and($result->arguments[0]->items[2])->toBeInstanceOf(StringNode::class)
            ->and($result->arguments[0]->items[2]->value)->toBe('none');
    });

    it('converts ProPhoto RGB through XYZ D50 to XYZ D65', function () {
        $color = new FunctionNode('color', [new ListNode([
            new StringNode('prophoto-rgb'),
            new NumberNode(0.5),
            new NumberNode(0.25),
            new NumberNode(0.75),
        ])]);

        $xyzD50 = $this->interop->toSpace([$color, new StringNode('xyz-d50')]);
        $xyzD65 = $this->interop->toSpace([$color, new StringNode('xyz')]);

        expect($xyzD50)->toBeInstanceOf(FunctionNode::class)
            ->and($xyzD50->name)->toBe('color')
            ->and($xyzD65)->toBeInstanceOf(FunctionNode::class)
            ->and($xyzD65->name)->toBe('color');
    });

    it('converts out-of-range ProPhoto RGB through XYZ D65', function () {
        $color = new FunctionNode('color', [new ListNode([
            new StringNode('prophoto-rgb'),
            new NumberNode(-0.5),
            new NumberNode(1.5),
            new NumberNode(2.0),
        ])]);

        $result = $this->interop->toSpace([$color, new StringNode('xyz')]);

        expect($result)->toBeInstanceOf(FunctionNode::class)
            ->and($result->name)->toBe('color');
    });

    it('uses Dart Sass A98 RGB matrix for far out-of-range values', function () {
        $color = new FunctionNode('color', [new ListNode([
            new StringNode('a98-rgb'),
            new NumberNode(-999999.0),
            new NumberNode(0.0),
            new NumberNode(0.0),
        ])]);

        $result = $this->interop->toSpace([$color, new StringNode('xyz')]);

        expect($result)->toBeInstanceOf(FunctionNode::class)
            ->and($result->arguments[0])->toBeInstanceOf(ListNode::class);

        /** @var FunctionNode $result */
        /** @var ListNode $channels */
        $channels = $result->arguments[0];

        expect($channels->items[1])->toBeInstanceOf(NumberNode::class)
            ->and($channels->items[3])->toBeInstanceOf(NumberNode::class);

        /** @var NumberNode $x */
        $x = $channels->items[1];
        /** @var NumberNode $z */
        $z = $channels->items[3];

        expect($x->value)->toBeCloseTo(-9041452038524.758, 6)
            ->and($z->value)->toBeCloseTo(-423818064305.84784, 6);
    });

    it('preserves unclamped legacy RGB values and missing channels in XYZ output', function () {
        $outOfRange = new FunctionNode('rgb', [new ListNode([
            new NumberNode(-50.0),
            new NumberNode(100.0),
            new NumberNode(400.0),
        ], 'space')]);
        $missingRed = new FunctionNode('rgb', [new ListNode([
            new StringNode('none'),
            new NumberNode(20.0),
            new NumberNode(30.0),
        ], 'space')]);

        $xyz        = $this->interop->toSpace([$outOfRange, new StringNode('xyz')]);
        $xyzMissing = $this->interop->toSpace([$missingRed, new StringNode('xyz')]);

        expect($xyz)->toBeInstanceOf(FunctionNode::class)
            ->and($xyzMissing)->toBeInstanceOf(FunctionNode::class);

        /** @var FunctionNode $xyz */
        /** @var ListNode $xyzChannels */
        $xyzChannels = $xyz->arguments[0];
        /** @var FunctionNode $xyzMissing */
        /** @var ListNode $missingChannels */
        $missingChannels = $xyzMissing->arguments[0];

        expect($xyzChannels->items[1])->toBeInstanceOf(NumberNode::class)
            ->and($xyzChannels->items[1]->value)->toBeCloseTo(0.5403326817)
            ->and($missingChannels->items[1])->toBeInstanceOf(StringNode::class)
            ->and($missingChannels->items[1]->value)->toBe('none');
    });

    it('converts colors to xyz-d50 and wide-gamut generic spaces', function () {
        $xyzD50          = $this->interop->toSpace([new ColorNode('#036'), new StringNode('xyz-d50')]);
        $displayP3Linear = $this->interop->toSpace([new ColorNode('#036'), new StringNode('display-p3-linear')]);
        $a98             = $this->interop->toSpace([new ColorNode('#036'), new StringNode('a98-rgb')]);
        $prophoto        = $this->interop->toSpace([new ColorNode('#036'), new StringNode('prophoto-rgb')]);
        $rec2020         = $this->interop->toSpace([new ColorNode('#036'), new StringNode('rec2020')]);

        expect($xyzD50)->toBeInstanceOf(FunctionNode::class)
            ->and($xyzD50->name)->toBe('color')
            ->and($xyzD50->arguments[0])->toBeInstanceOf(ListNode::class)
            ->and($xyzD50->arguments[0]->items[0]->value)->toBe('xyz-d50')
            ->and($displayP3Linear)->toBeInstanceOf(FunctionNode::class)
            ->and($displayP3Linear->arguments[0]->items[0]->value)->toBe('display-p3-linear')
            ->and($a98)->toBeInstanceOf(FunctionNode::class)
            ->and($a98->arguments[0]->items[0]->value)->toBe('a98-rgb')
            ->and($prophoto)->toBeInstanceOf(FunctionNode::class)
            ->and($prophoto->arguments[0]->items[0]->value)->toBe('prophoto-rgb')
            ->and($rec2020)->toBeInstanceOf(FunctionNode::class)
            ->and($rec2020->arguments[0]->items[0]->value)->toBe('rec2020');
    });

    it('rejects unknown gamut mapping methods and no-ops unbounded target spaces', function () {
        expect(fn() => $this->interop->toGamut([
            new ColorNode('#036'),
            new StringNode('rgb'),
            new StringNode('weird'),
        ], []))->toThrow(UnsupportedColorValueException::class, 'Unknown gamut mapping method "weird"')
            ->and($this->interop->toGamut([
                new ColorNode('#036'),
                new StringNode('oklch'),
            ], []))->toBeInstanceOf(ColorNode::class);
    });

    it('clips out-of-gamut srgb colors in to-gamut', function () {
        $color = new FunctionNode('color', [new ListNode([
            new StringNode('srgb'),
            new NumberNode(1.2),
            new NumberNode(0.1),
            new NumberNode(0.0),
        ], 'space')]);

        $result = $this->interop->toGamut([
            $color,
            new StringNode('rgb'),
            new StringNode('clip'),
        ], []);

        expect($result)->toBeInstanceOf(FunctionNode::class)
            ->and($result)->not->toBe($color);
    });

    it('maps out-of-gamut srgb colors with local-minde', function () {
        $color = new FunctionNode('color', [new ListNode([
            new StringNode('srgb'),
            new NumberNode(1.2),
            new NumberNode(0.1),
            new NumberNode(0.0),
        ], 'space')]);

        $result = $this->interop->toGamut([
            $color,
            new StringNode('rgb'),
            new StringNode('local-minde'),
        ], []);

        expect($result)->toBeInstanceOf(FunctionNode::class)
            ->and($result)->not->toBe($color);
    });

    it('preserves negative unclamped lab channels when converting to hwb', function () {
        $result = $this->interop->toSpace([
            new FunctionNode('lab', [new ListNode([
                new NumberNode(-50.0, '%'),
                new NumberNode(-150.0),
                new NumberNode(150.0),
            ], 'space')]),
            new StringNode('hwb'),
        ]);

        expect($result)->toBeInstanceOf(FunctionNode::class)
            ->and($result->name)->toBe('hsl')
            ->and($result->arguments[2])->toBeInstanceOf(NumberNode::class)
            ->and($result->arguments[2]->value)->toBeLessThan(0.0);
    });

    it('preserves missing lch channel semantics when converting to hwb', function () {
        $missingHue = $this->interop->toSpace([
            new FunctionNode('lch', [new ListNode([
                new NumberNode(10.0, '%'),
                new NumberNode(20.0),
                new StringNode('none'),
            ], 'space')]),
            new StringNode('hwb'),
        ]);
        $missingNonHue = $this->interop->toSpace([
            new FunctionNode('oklch', [new ListNode([
                new StringNode('none'),
                new StringNode('none'),
                new NumberNode(10.0, 'deg'),
            ], 'space')]),
            new StringNode('hwb'),
        ]);

        expect($missingHue)->toBeInstanceOf(FunctionNode::class)
            ->and($missingHue->arguments[0])->toBeInstanceOf(NumberNode::class)
            ->and($missingHue->arguments[0]->value)->toBe(0.0)
            ->and($missingNonHue)->toBeInstanceOf(ColorFunctionValue::class)
            ->and($missingNonHue->originColorSpace)->toBe('hwb')
            ->and($missingNonHue->originChannels)->toBe([0.0, 0.0, 0.0])
            ->and($missingNonHue->literalRepresentation)->toBe('red');
    });

    it('converts missing oklch channels directly to oklab coordinates', function () {
        $result = $this->interop->toSpace([
            new FunctionNode('oklch', [new ListNode([
                new StringNode('none'),
                new NumberNode(0.1),
                new NumberNode(30.0, 'deg'),
            ], 'space')]),
            new StringNode('oklab'),
        ]);

        expect($result)->toBeInstanceOf(FunctionNode::class)
            ->and($result->arguments[0])->toBeInstanceOf(ListNode::class);

        /** @var ListNode $channels */
        $channels = $result->arguments[0];

        expect($channels->items[0])->toBeInstanceOf(StringNode::class)
            ->and($channels->items[0]->value)->toBe('none')
            ->and($channels->items[1])->toBeInstanceOf(NumberNode::class)
            ->and($channels->items[1]->value)->toBeCloseTo(0.0866025404)
            ->and($channels->items[2])->toBeInstanceOf(NumberNode::class)
            ->and($channels->items[2]->value)->toBeCloseTo(0.05);
    });

    it('preserves missing lch lightness when converting to oklab', function () {
        $result = $this->interop->toSpace([
            new FunctionNode('lch', [new ListNode([
                new StringNode('none'),
                new NumberNode(20.0),
                new NumberNode(30.0, 'deg'),
            ], 'space')]),
            new StringNode('oklab'),
        ]);

        expect($result)->toBeInstanceOf(FunctionNode::class)
            ->and($result->arguments[0])->toBeInstanceOf(ListNode::class);

        /** @var ListNode $channels */
        $channels = $result->arguments[0];

        expect($channels->items[0])->toBeInstanceOf(StringNode::class)
            ->and($channels->items[0]->value)->toBe('none')
            ->and($channels->items[1])->toBeInstanceOf(NumberNode::class)
            ->and($channels->items[1]->value)->toBeCloseTo(0.4083922377)
            ->and($channels->items[2])->toBeInstanceOf(NumberNode::class)
            ->and($channels->items[2]->value)->toBeCloseTo(0.0807817404);
    });

    it('builds a color-mix node when native oklch lightness is out of range', function () {
        $result = $this->interop->toSpace([
            new FunctionNode('oklch', [new ListNode([
                new NumberNode(150.0, '%'),
                new NumberNode(0.1),
                new NumberNode(30.0, 'deg'),
            ], 'space')]),
            new StringNode('oklch'),
        ]);

        expect($result)->toBeInstanceOf(FunctionNode::class)
            ->and($result->name)->toBe('color-mix');

        /** @var ListNode $space */
        $space = $result->arguments[0];
        /** @var ListNode $mix */
        $mix   = $result->arguments[1];

        expect($space->items[1])->toBeInstanceOf(StringNode::class)
            ->and($space->items[1]->value)->toBe('oklch')
            ->and($mix->items[0])->toBeInstanceOf(FunctionNode::class)
            ->and($mix->items[1])->toBeInstanceOf(NumberNode::class)
            ->and($mix->items[1]->value)->toBe(100)
            ->and($result->arguments[2])->toBeInstanceOf(StringNode::class)
            ->and($result->arguments[2]->value)->toBe('black');
    });

    it('builds a color-mix node for out-of-range lch lightness in to-gamut', function () {
        $result = $this->interop->toGamut([
            new FunctionNode('lch', [new ListNode([
                new NumberNode(150.0, '%'),
                new NumberNode(30.0),
                new NumberNode(40.0, 'deg'),
            ], 'space')]),
            new StringNode('lch'),
        ], []);

        expect($result)->toBeInstanceOf(FunctionNode::class)
            ->and($result->name)->toBe('color-mix');

        /** @var ListNode $mix */
        $mix      = $result->arguments[1];
        /** @var FunctionNode $inner */
        $inner    = $mix->items[0];
        /** @var ListNode $channels */
        $channels = $inner->arguments[0];

        expect($channels->items[0])->toBeInstanceOf(StringNode::class)
            ->and($channels->items[0]->value)->toBe('xyz')
            ->and($channels->items[1])->toBeInstanceOf(NumberNode::class)
            ->and($channels->items[1]->value)->toBeCloseTo(3.025098972946619, 6);
    });

    it('builds a color-mix node when converting out-of-range lch lightness to lab', function () {
        $result = $this->interop->toSpace([
            new FunctionNode('lch', [new ListNode([
                new NumberNode(150.0, '%'),
                new NumberNode(30.0),
                new NumberNode(40.0, 'deg'),
            ], 'space')]),
            new StringNode('lab'),
        ]);

        expect($result)->toBeInstanceOf(FunctionNode::class)
            ->and($result->name)->toBe('color-mix');

        /** @var ListNode $space */
        $space = $result->arguments[0];

        expect($space->items[1])->toBeInstanceOf(StringNode::class)
            ->and($space->items[1]->value)->toBe('lab');
    });

    it('normalizes hue angles expressed in turns, radians, and gradians', function () {
        $halfTurn = $this->interop->toSpace([
            new FunctionNode('hsl', [new ListNode([
                new NumberNode(0.5, 'turn'),
                new NumberNode(50.0, '%'),
                new NumberNode(50.0, '%'),
            ], 'space')]),
            new StringNode('lch'),
        ]);
        $radian = $this->interop->toSpace([
            new FunctionNode('hsl', [new ListNode([
                new NumberNode(1.0, 'rad'),
                new NumberNode(50.0, '%'),
                new NumberNode(50.0, '%'),
            ], 'space')]),
            new StringNode('lch'),
        ]);
        $gradian = $this->interop->toSpace([
            new FunctionNode('hsl', [new ListNode([
                new NumberNode(200.0, 'grad'),
                new NumberNode(50.0, '%'),
                new NumberNode(50.0, '%'),
            ], 'space')]),
            new StringNode('lch'),
        ]);

        /** @var ListNode $halfChannels */
        $halfChannels = $halfTurn->arguments[0];
        /** @var ListNode $radChannels */
        $radChannels  = $radian->arguments[0];
        /** @var ListNode $gradChannels */
        $gradChannels = $gradian->arguments[0];

        expect($halfTurn)->toBeInstanceOf(FunctionNode::class)
            ->and($halfTurn->name)->toBe('lch')
            ->and($halfChannels->items[0])->toBeInstanceOf(NumberNode::class)
            ->and($halfChannels->items[0]->value)->toBeCloseTo(70.70400391007473)
            ->and($halfChannels->items[2])->toBeInstanceOf(NumberNode::class)
            ->and($halfChannels->items[2]->unit)->toBe('deg')
            ->and($halfChannels->items[2]->value)->toBeCloseTo(196.83909590479425)
            ->and($halfChannels->items[0]->value)->toBeCloseTo($gradChannels->items[0]->value)
            ->and($halfChannels->items[2]->value)->toBeCloseTo($gradChannels->items[2]->value)
            ->and($radChannels->items[2])->toBeInstanceOf(NumberNode::class)
            ->and($radChannels->items[2]->value)->toBeCloseTo(98.2199188313553);
    });

    it('converts semantically missing hsl lightness to zeroed lab and oklab channels', function () {
        $lab = $this->interop->toSpace([
            new FunctionNode('hsl', [new ListNode([
                new NumberNode(120.0, 'deg'),
                new NumberNode(50.0, '%'),
                new StringNode('none'),
            ], 'space')]),
            new StringNode('lab'),
        ]);

        $oklab = $this->interop->toSpace([
            new FunctionNode('hsl', [new ListNode([
                new NumberNode(120.0, 'deg'),
                new NumberNode(50.0, '%'),
                new StringNode('none'),
            ], 'space')]),
            new StringNode('oklab'),
        ]);

        /** @var ListNode $labChannels */
        $labChannels   = $lab->arguments[0];
        /** @var ListNode $oklabChannels */
        $oklabChannels = $oklab->arguments[0];

        expect($lab)->toBeInstanceOf(FunctionNode::class)
            ->and($lab->name)->toBe('lab')
            ->and($labChannels->items[0])->toBeInstanceOf(StringNode::class)
            ->and($labChannels->items[0]->value)->toBe('none')
            ->and($labChannels->items[1])->toBeInstanceOf(NumberNode::class)
            ->and($labChannels->items[1]->value)->toBe(0.0)
            ->and($labChannels->items[2])->toBeInstanceOf(NumberNode::class)
            ->and($labChannels->items[2]->value)->toBe(0.0)
            ->and($oklab)->toBeInstanceOf(FunctionNode::class)
            ->and($oklab->name)->toBe('oklab')
            ->and($oklabChannels->items[0])->toBeInstanceOf(StringNode::class)
            ->and($oklabChannels->items[0]->value)->toBe('none')
            ->and($oklabChannels->items[1])->toBeInstanceOf(NumberNode::class)
            ->and($oklabChannels->items[1]->value)->toBe(0.0)
            ->and($oklabChannels->items[2])->toBeInstanceOf(NumberNode::class)
            ->and($oklabChannels->items[2]->value)->toBe(0.0);
    });

    it('serializes ColorNode conversions through hwb', function () {
        $hsl = $this->interop->toSpace([
            new ColorNode('#036'),
            new StringNode('hwb'),
        ]);

        $black = $this->interop->toSpace([
            new ColorNode('black'),
            new StringNode('hwb'),
        ]);

        $white = $this->interop->toSpace([
            new ColorNode('white'),
            new StringNode('hwb'),
        ]);

        expect($hsl)->toBeInstanceOf(FunctionNode::class)
            ->and($hsl->name)->toBe('hsl')
            ->and($hsl->arguments[0])->toBeInstanceOf(NumberNode::class)
            ->and($hsl->arguments[0]->value)->toBe(210.0)
            ->and($hsl->arguments[1])->toBeInstanceOf(NumberNode::class)
            ->and($hsl->arguments[1]->value)->toBe(100.0)
            ->and($hsl->arguments[2])->toBeInstanceOf(NumberNode::class)
            ->and($hsl->arguments[2]->value)->toBe(20.0)
            ->and($black)->toBeInstanceOf(ColorFunctionValue::class)
            ->and($black->originColorSpace)->toBe('hwb')
            ->and($black->originChannels)->toBe([0.0, 0.0, 100.0])
            ->and($black->literalRepresentation)->toBe('black')
            ->and($white)->toBeInstanceOf(ColorFunctionValue::class)
            ->and($white->originColorSpace)->toBe('hwb')
            ->and($white->originChannels)->toBe([0.0, 100.0, 0.0])
            ->and($white->literalRepresentation)->toBe('white');
    });

    it('converts ColorNodes to generic rgb-family spaces', function () {
        $srgb = $this->interop->toSpace([
            new ColorNode('#036'),
            new StringNode('srgb'),
        ]);

        $linear = $this->interop->toSpace([
            new ColorNode('#036'),
            new StringNode('srgb-linear'),
        ]);

        $p3 = $this->interop->toSpace([
            new ColorNode('#036'),
            new StringNode('display-p3'),
        ]);

        /** @var ListNode $srgbChannels */
        $srgbChannels   = $srgb->arguments[0];
        /** @var ListNode $linearChannels */
        $linearChannels = $linear->arguments[0];
        /** @var ListNode $p3Channels */
        $p3Channels     = $p3->arguments[0];

        expect($srgb)->toBeInstanceOf(FunctionNode::class)
            ->and($srgb->name)->toBe('color')
            ->and($srgbChannels->items[0])->toBeInstanceOf(StringNode::class)
            ->and($srgbChannels->items[0]->value)->toBe('srgb')
            ->and($srgbChannels->items[1])->toBeInstanceOf(NumberNode::class)
            ->and($srgbChannels->items[1]->value)->toBeCloseTo(0.0)
            ->and($srgbChannels->items[2])->toBeInstanceOf(NumberNode::class)
            ->and($srgbChannels->items[2]->value)->toBeCloseTo(0.2)
            ->and($srgbChannels->items[3])->toBeInstanceOf(NumberNode::class)
            ->and($srgbChannels->items[3]->value)->toBeCloseTo(0.4)
            ->and($linearChannels->items[0])->toBeInstanceOf(StringNode::class)
            ->and($linearChannels->items[0]->value)->toBe('srgb-linear')
            ->and($linearChannels->items[2])->toBeInstanceOf(NumberNode::class)
            ->and($linearChannels->items[2]->value)->toBeCloseTo(0.033104766570885055)
            ->and($p3Channels->items[0])->toBeInstanceOf(StringNode::class)
            ->and($p3Channels->items[0]->value)->toBe('display-p3')
            ->and($p3Channels->items[1])->toBeInstanceOf(NumberNode::class)
            ->and($p3Channels->items[1]->value)->toBeCloseTo(0.06909232748693148);
    });

    it('rejects unsupported generic color spaces', function () {
        $unknown = new FunctionNode('color', [new ListNode([
            new StringNode('foo'),
            new NumberNode(1.0),
            new NumberNode(2.0),
            new NumberNode(3.0),
        ], 'space')]);

        expect(fn() => $this->interop->toSpace([$unknown, new StringNode('srgb')]))
            ->toThrow(UnsupportedColorValueException::class, "Unsupported color value 'foo'.")
            ->and(fn() => $this->interop->toSpace([$unknown, new StringNode('lch')]))
            ->toThrow(UnsupportedColorValueException::class, "Unsupported color value 'foo'.");
    });

    it('preserves computed color identity when color-mix presentation has no operands', function () {
        $input    = new ColorFunctionValue(new FunctionNode('color-mix', []), 'srgb', [0.2, 0.4, 0.6], 0.7);
        $snapshot = serialize($input);
        $result   = $this->interop->toGamut([$input, new StringNode('xyz')], []);

        expect($result)->toBe($input)
            ->and($result->originChannels)->toBe([0.2, 0.4, 0.6])
            ->and($result->originAlpha)->toBe(0.7)
            ->and(serialize($input))->toBe($snapshot);
    });

    it('unwraps out-of-gamut color-mix nodes when targeting unbounded spaces', function () {
        $mix = new FunctionNode('color-mix', [
            new ListNode([
                new StringNode('in'),
                new StringNode('srgb'),
            ], 'space'),
            new ListNode([
                new FunctionNode('color', [new ListNode([
                    new StringNode('srgb'),
                    new NumberNode(1.0),
                    new NumberNode(0.0),
                    new NumberNode(0.0),
                ], 'space')]),
                new NumberNode(100.0, '%'),
            ], 'space'),
            new StringNode('50%'),
        ]);

        $result = $this->interop->toGamut([
            $mix,
            new StringNode('xyz'),
        ], []);

        expect($result)->toBeInstanceOf(FunctionNode::class)
            ->and($result)->not->toBe($mix)
            ->and($result->name)->toBe('color');
    });

    it('applies local-minde gamut mapping from wide-gamut sources', function () {
        $a98 = $this->interop->toGamut([
            new FunctionNode('color', [new ListNode([
                new StringNode('a98-rgb'),
                new NumberNode(0.9),
                new NumberNode(-0.4),
                new NumberNode(0.2),
            ], 'space')]),
            new StringNode('srgb'),
            new StringNode('local-minde'),
        ], []);

        $p3 = $this->interop->toGamut([
            new FunctionNode('color', [new ListNode([
                new StringNode('display-p3'),
                new NumberNode(1.4),
                new NumberNode(-0.4),
                new NumberNode(0.3),
            ], 'space')]),
            new StringNode('srgb'),
            new StringNode('local-minde'),
        ], []);

        /** @var ListNode $a98Channels */
        $a98Channels = $a98->arguments[0];
        /** @var ListNode $p3Channels */
        $p3Channels  = $p3->arguments[0];

        expect($a98)->toBeInstanceOf(FunctionNode::class)
            ->and($a98->name)->toBe('color')
            ->and($a98Channels->items[1])->toBeInstanceOf(NumberNode::class)
            ->and($a98Channels->items[1]->value)->toBeCloseTo(0.7877692658)
            ->and($a98Channels->items[2])->toBeInstanceOf(NumberNode::class)
            ->and($a98Channels->items[2]->value)->toBeCloseTo(0.0)
            ->and($p3)->toBeInstanceOf(FunctionNode::class)
            ->and($p3->name)->toBe('color')
            ->and($p3Channels->items[1])->toBeInstanceOf(NumberNode::class)
            ->and($p3Channels->items[1]->value)->toBeCloseTo(0.9439230801);
    });

    it('maps into HSL gamut without clipping its hue', function () {
        $result = $this->interop->toGamut([
            new FunctionNode('color', [new ListNode([
                new StringNode('display-p3'),
                new NumberNode(0.9),
                new NumberNode(-0.2),
                new NumberNode(-0.1),
            ], 'space')]),
            new StringNode('hsl'),
            new StringNode('local-minde'),
        ], []);

        /** @var ListNode $channels */
        $channels = $result->arguments[0];

        expect($result)->toBeInstanceOf(FunctionNode::class)
            ->and($result->name)->toBe('color')
            ->and($channels->items[0])->toBeInstanceOf(StringNode::class)
            ->and($channels->items[0]->value)->toBe('display-p3')
            ->and($channels->items[1])->toBeInstanceOf(NumberNode::class)
            ->and($channels->items[1]->value)->toBeCloseTo(0.7868736729)
            ->and($channels->items[2])->toBeInstanceOf(NumberNode::class)
            ->and($channels->items[2]->value)->toBeCloseTo(0.1659994780)
            ->and($channels->items[3])->toBeInstanceOf(NumberNode::class)
            ->and($channels->items[3]->value)->toBeCloseTo(0.1553233755);
    });

    it('preserves missing alpha when clipping in the original space', function () {
        $input    = new ColorFunctionValue(new FunctionNode('calc', []), 'srgb', [1.2, -0.1, 0.4], null);
        $snapshot = serialize($input);
        $result   = $this->interop->toGamut([$input], ['method' => new StringNode('clip')]);

        expect($result)->toBeInstanceOf(ColorFunctionValue::class);
        /** @var ColorFunctionValue $result */
        expect($result->originChannels)->toBe([1.0, 0.0, 0.4])
            ->and($result->originAlpha)->toBeNull()
            ->and(serialize($input))->toBe($snapshot);
    });

    it('resolves missing alpha for a different bounded space even when mapping leaves channels unchanged', function () {
        $srgb   = [0.2, 0.4, 0.6];
        $input  = new ColorFunctionValue(new FunctionNode('calc', []), 'rgb', [51.0, 102.0, 153.0], null, $srgb);
        $result = $this->interop->toGamut([$input], ['space' => new StringNode('display-p3'), 'method' => new StringNode('clip')]);

        expect($result)->toBeInstanceOf(ColorFunctionValue::class);
        /** @var ColorFunctionValue $result */
        expect($result->originChannels)->toBe([51.0, 102.0, 153.0])
            ->and($result->originAlpha)->toBe(0.0)
            ->and($result->originSrgbChannels)->toBe($srgb)
            ->and($input->originAlpha)->toBeNull();
    });

    it('keeps out-of-range unbounded result metadata instead of returning a CSS-only color mix', function () {
        $input  = new ColorFunctionValue(new FunctionNode('calc', []), 'lab', [200.0, 10.0, 20.0], null);
        $result = $this->interop->toGamut([$input], ['space' => new StringNode('lab')]);

        expect($result)->toBeInstanceOf(ColorFunctionValue::class);
        /** @var ColorFunctionValue $result */
        expect($result->originColorSpace)->toBe('lab')
            ->and($result->originChannels)->toBe([200.0, 10.0, 20.0])
            ->and($result->originAlpha)->toBeNull();
    });
    it('reads ordinary generic AST input without requiring computed metadata', function (string $target, string $expected) {
        $input  = new FunctionNode('color', [new StringNode('a98-rgb'), new StringNode('none'), new NumberNode(0.2), new NumberNode(0.3)]);
        $result = $this->interop->toSpace([$input, new StringNode($target)]);

        expect((new ValueSerializer())->serialize((new ValueFactory())->fromAst($result)))->toBe($expected);
    })->with([
        ['rgb', 'rgb(0%, 18.6411238981%, 29.8707020405%)'],
        ['hsl', 'hsl(196.5051304863, 215.7701724503%, 9.4596338244%)'],
    ]);

    it('rejects an unsupported ordinary generic input through the existing boundary', function (string $target) {
        $input = new FunctionNode('color', [new StringNode('unknown'), new NumberNode(0.1), new NumberNode(0.2), new NumberNode(0.3)]);

        expect(fn() => $this->interop->toSpace([$input, new StringNode($target)]))->toThrow(UnsupportedColorValueException::class);
    })->with(['rgb', 'lch']);

    it('keeps numeric RGB preparation distinct from semantic HSL conversion', function (string $space, string $target, string $expected) {
        $source = '@use "sass:color"; a { b: color.to-space(color(' . $space . ' none 0.2 0.3), ' . $target . '); }';

        /** @lang text */
        $expectedCss = <<<CSS
        a {
          b: $expected
        }
        CSS;

        expect((new Compiler())->compileString($source))->toEqualCss($expectedCss);
    })->with([
        ['a98-rgb', 'rgb', 'rgb(0%, 18.6411238981%, 29.8707020405%);'],
        ['a98-rgb', 'hsl', 'hsl(196.5051304863, 215.7701724503%, 9.4596338244%);'],
        ['xyz', 'rgb', 'rgb(0%, 65.5843037912%, 56.2293801732%);'],
        ['xyz', 'hsl', 'hsl(355.8794204538, 2697.9214173204%, -2.5244914397%);'],
    ]);
});
