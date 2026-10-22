<?php

declare(strict_types=1);

use Bugo\Iris\Converters\ModelConverter;
use Bugo\Iris\Converters\SpaceConverter;
use Bugo\Iris\LiteralParser;
use Bugo\Iris\Serializers\LiteralSerializer;
use Bugo\SCSS\Builtins\Color\ColorAstParser;
use Bugo\SCSS\Builtins\Color\Conversion\AstColorReader;
use Bugo\SCSS\Builtins\Color\Conversion\ColorNodeConverter;
use Bugo\SCSS\Builtins\Color\Conversion\CssColorFunctionConverter;
use Bugo\SCSS\Builtins\Color\Support\ColorArgumentParser;
use Bugo\SCSS\Builtins\Color\Support\ColorFunctionArgumentList;
use Bugo\SCSS\Builtins\Color\Support\ColorModuleContext;
use Bugo\SCSS\Exceptions\MissingFunctionArgumentsException;
use Bugo\SCSS\Exceptions\UnsupportedColorSpaceException;
use Bugo\SCSS\Exceptions\UnsupportedColorValueException;
use Bugo\SCSS\Nodes\ColorNode;
use Bugo\SCSS\Nodes\FunctionNode;
use Bugo\SCSS\Nodes\ListNode;
use Bugo\SCSS\Nodes\NumberNode;
use Bugo\SCSS\Nodes\StringNode;
use Bugo\SCSS\Runtime\ColorFunctionValue;

use const INF as FLOAT_INF;
use const M_PI as FLOAT_PI;

describe('Native AST color reader', function () {
    beforeEach(function () {
        $context = new ColorModuleContext(
            errorCtx: static fn(string $name): string => $name,
            isGlobalBuiltinCall: static fn(): bool => false,
            warn: static function (): void {},
        );

        $spaceConverter = new SpaceConverter();
        $arguments      = new ColorFunctionArgumentList();
        $argumentParser = new ColorArgumentParser($spaceConverter, $context);
        $converter      = new ColorNodeConverter(
            argumentParser: $argumentParser,
            arguments: $arguments,
            colorAstParser: new ColorAstParser(),
            context: $context,
            cssColorFunctionConverter: new CssColorFunctionConverter($spaceConverter, arguments: $arguments),
            literalParser: new LiteralParser(),
            literalSerializer: new LiteralSerializer(),
            modelConverter: new ModelConverter(),
            spaceConverter: $spaceConverter,
        );

        $this->reader = new AstColorReader($converter, $argumentParser, $arguments, $context);
    });

    it('reads complete metadata before output syntax', function (string $name) {
        $syntax = new FunctionNode($name, [new StringNode('unresolved')]);
        $input  = new ColorFunctionValue($syntax, 'XYZ-D65', [null, -0.2, 1.4], null, [0.1, 0.2, 0.3]);

        foreach ([$this->reader->readForModification($input, 'xyz'), $this->reader->readForConversion($input)] as $native) {
            expect($native->space)->toBe('xyz')
                ->and($native->channels)->toBe([null, -0.2, 1.4])
                ->and($native->alpha)->toBeNull()
                ->and($native->originSrgbChannels)->toBe([0.1, 0.2, 0.3]);
        }

        expect($this->reader->channelsForConversion($input))->toBe(['xyz', [null, -0.2, 1.4]])
            ->and($input->arguments)->toBe($syntax->arguments);
    })->with(['rgb', 'lab', 'color', 'calc', 'color-mix']);

    it('projects numeric syntax without constructor clamps', function (
        string $name,
        string $space,
        array $values,
        array $units,
        array $expected,
    ) {
        $nodes = [];

        foreach ($values as $index => $value) {
            $nodes[] = new NumberNode($value, $units[$index]);
        }

        $input  = new FunctionNode($name, [new ListNode($nodes, 'space')]);
        $native = $this->reader->channelsForConversion($input);

        expect($native)->not->toBeNull()->and($native[0])->toBe($space);

        foreach ($expected as $index => $value) {
            expect($native[1][$index])->toBeCloseTo($value);
        }

        expect($input->arguments[0]->items)->toBe($nodes);
    })->with([
        ['rgba', 'rgb', [10, 20, 30], ['%', '%', '%'], [25.5, 51.0, 76.5]],
        ['hsla', 'hsl', [0.5, -20, 150], ['turn', '%', '%'], [180.0, -20.0, 150.0]],
        ['hwba', 'hwb', [90, 80, 80], ['deg', '%', '%'], [90.0, 80.0, 80.0]],
        ['laba', 'lab', [-10, 10, -20], ['%', '%', '%'], [-10.0, 12.5, -25.0]],
        ['lcha', 'lch', [120, 10, FLOAT_PI], ['%', '%', 'rad'], [120.0, 15.0, 180.0]],
        ['oklaba', 'oklab', [50, 10, -10], ['%', '%', '%'], [0.5, 0.04, -0.04]],
        ['oklcha', 'oklch', [50, 10, 100], ['%', '%', 'grad'], [0.5, 0.04, 90.0]],
        ['hsl', 'hsl', [360, 50, 40], ['', '', ''], [360.0, 50.0, 40.0]],
    ]);

    it('retains generic conversion spaces and raw fractions', function (string $space, string $expectedSpace) {
        $input = new FunctionNode('color', [new StringNode($space), new NumberNode(120, '%'), new StringNode('none'), new NumberNode(-0.2)]);

        expect($this->reader->channelsForConversion($input))->toBe([$expectedSpace, [1.2, null, -0.2]])
            ->and($this->reader->readForConversion($input)->space)->toBe($space === 'xyz-d65' ? 'xyz' : $space);
    })->with([['xyz-d65', 'xyz-d65'], ['srgb', 'srgb'], ['display-p3-linear', 'display-p3-linear']]);

    it('preserves the separate modification and conversion unit policies', function () {
        $input        = new FunctionNode('rgb', [new NumberNode(10, 'px'), new NumberNode(20), new NumberNode(30), new NumberNode(25, '%')]);
        $modification = $this->reader->readForModification($input, 'rgb');
        $conversion   = $this->reader->readForConversion($input);

        expect($modification->channels)->toBe([10.0, 20.0, 30.0])
            ->and($modification->alpha)->toBe(0.25)
            ->and($conversion->channels)->toBe([null, 20.0, 30.0])
            ->and($conversion->alpha)->toBe(1.0);
    });

    it('retains the established conversion alpha extraction', function () {
        $input = new FunctionNode('rgb', [new NumberNode(1), new NumberNode(2), new NumberNode(3), new NumberNode(0.25, '%')]);

        expect($this->reader->readForConversion($input)->alpha)->toBe(0.25)
            ->and($this->reader->readForModification($input, 'rgb')->alpha)->toBe(0.0025);
    });

    it('reads missing channels and slash alpha without filling them', function () {
        $input = new FunctionNode('color', [new ListNode([
            new StringNode('srgb'), new StringNode('none'), new NumberNode(20, '%'), new NumberNode(2),
            new StringNode('/'), new StringNode('none'),
        ], 'space')]);

        foreach ([$this->reader->readForModification($input, 'srgb'), $this->reader->readForConversion($input)] as $native) {
            expect($native->channels)->toBe([null, 0.2, 2.0])->and($native->alpha)->toBeNull();
        }
    });

    it('keeps omitted and generic fourth alpha distinct', function () {
        $input = new FunctionNode('color', [new StringNode('srgb'), new NumberNode(0.1), new NumberNode(0.2), new NumberNode(0.3), new NumberNode(0.4)]);

        expect($this->reader->readForModification($input, 'srgb')->alpha)->toBe(1.0)
            ->and($this->reader->readForConversion($input)->alpha)->toBe(1.0)
            ->and($this->reader->readForModification(new FunctionNode('rgb', []), 'rgb')->channels)->toBe([null, null, null]);
    });

    it('uses the existing literal input boundary', function () {
        foreach ([$this->reader->readForModification(new ColorNode('#336699'), 'rgb'), $this->reader->readForConversion(new StringNode('rebeccapurple'))] as $native) {
            expect($native->space)->toBe('rgb')->and($native->alpha)->toBe(1.0)->and($native->originSrgbChannels)->toBeNull();
        }
        expect($this->reader->readForConversion(new ColorNode('#336699'))->channels)->toBe([51.0, 102.0, 153.0]);
    });

    it('reads channels without evaluating malformed alpha', function () {
        $input = new FunctionNode('hsl', [new NumberNode(10, 'px'), new StringNode('symbolic'), new NumberNode(40), new StringNode('invalid')]);

        expect($this->reader->channelsForConversion($input))->toBe(['hsl', [null, null, 40.0]])
            ->and(fn() => $this->reader->readForConversion($input))->toThrow(MissingFunctionArgumentsException::class);
    });

    it('retains the existing missing keyword policy while rejecting symbolic channels', function () {
        $symbolic = new FunctionNode('rgb', [new StringNode('symbolic'), new NumberNode(2), new NumberNode(3)]);
        $quotedNone = new FunctionNode('rgb', [new StringNode('none', true), new NumberNode(2), new NumberNode(3)]);

        expect(fn() => $this->reader->readForModification($symbolic, 'rgb'))->toThrow(MissingFunctionArgumentsException::class)
            ->and($this->reader->readForModification($quotedNone, 'rgb')->channels)->toBe([null, 2.0, 3.0]);
    });

    it('retains distinct non-finite hue policies', function () {
        $input = new FunctionNode('hsl', [new NumberNode(FLOAT_INF, 'deg'), new NumberNode(50), new NumberNode(40)]);

        expect($this->reader->readForModification($input, 'hsl')->channels[0])->toBe(0.0)
            ->and($this->reader->channelsForConversion($input)[1][0])->toBe(FLOAT_INF);
    });

    it('returns no syntax projection for unsupported functions and generic spaces', function () {
        expect($this->reader->channelsForConversion(new FunctionNode('custom', [])))->toBeNull()
            ->and($this->reader->channelsForConversion(new FunctionNode('color', [new StringNode('lab')])))->toBeNull()
            ->and(fn() => $this->reader->readForConversion(new FunctionNode('custom', [])))->toThrow(UnsupportedColorValueException::class)
            ->and(fn() => $this->reader->readForModification(new FunctionNode('color', [new StringNode('unknown')]), 'unknown'))
            ->toThrow(UnsupportedColorSpaceException::class);
    });
});
