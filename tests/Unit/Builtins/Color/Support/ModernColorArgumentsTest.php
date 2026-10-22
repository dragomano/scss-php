<?php

declare(strict_types=1);

use Bugo\SCSS\Builtins\Color\Support\ColorChannelDecoder;
use Bugo\SCSS\Builtins\Color\Support\ColorChannelSchema;
use Bugo\SCSS\Builtins\Color\Support\ModernColorArguments;
use Bugo\SCSS\Exceptions\DeferToCssFunctionException;
use Bugo\SCSS\Exceptions\InvalidColorChannelsException;
use Bugo\SCSS\Exceptions\MissingFunctionArgumentsException;
use Bugo\SCSS\Exceptions\SassArgumentException;
use Bugo\SCSS\Nodes\FunctionNode;
use Bugo\SCSS\Nodes\ListNode;
use Bugo\SCSS\Nodes\MapNode;
use Bugo\SCSS\Nodes\NullNode;
use Bugo\SCSS\Nodes\NumberNode;
use Bugo\SCSS\Nodes\StringNode;
use Bugo\SCSS\Runtime\ColorFunctionValue;
use Bugo\SCSS\Values\SassColor;

use const INF as INFINITY;
use const NAN as NOT_A_NUMBER;
use const PHP_INT_MAX as MAX_INTEGER;

describe('ModernColorArguments', function () {
    it('rejects an empty channel input before reading its final division operand', function () {
        expect(fn() => ModernColorArguments::decode('lab', [], null, 'lab'))
            ->toThrow(InvalidColorChannelsException::class, 'Expected 3 lab channels, but 0 were passed.');
    });

    it('binds one declared argument without changing its identity', function (string $name, string $parameter) {
        $input = new ListNode([new NumberNode(50), new NumberNode(10), new NumberNode(20)], 'space');

        expect(ModernColorArguments::supportsFunction($name))->toBeTrue()
            ->and(ModernColorArguments::bind($name, [$input], [], $name))->toBe($input)
            ->and(ModernColorArguments::bind($name, [], [$parameter => $input], $name))->toBe($input);
    })->with([
        ['lab', 'channels'], ['lch', 'channels'], ['oklab', 'channels'], ['oklch', 'channels'], ['color', 'description'],
    ]);

    it('keeps legacy functions outside the modern constructor contract', function () {
        expect(ModernColorArguments::supportsFunction('rgb'))->toBeFalse()
            ->and(ModernColorArguments::supportsFunction('adjust'))->toBeFalse();
    });

    it('rejects invalid bindings', function (array $positional, array $named, string $message) {
        expect(fn() => ModernColorArguments::bind('lab', $positional, $named, 'lab'))
            ->toThrow(SassArgumentException::class, $message);
    })->with([
        [[], [], "required argument 'channels'"],
        [[], ['color' => new NumberNode(1)], "required argument 'channels'"],
        [[new NumberNode(1), new NumberNode(2)], [], 'Only 1 argument allowed, but 2 were passed.'],
        [[new NumberNode(1)], ['channels' => new NumberNode(2)], 'Argument $channels was passed both by position and by name.'],
        [[new NumberNode(1)], ['bogus' => new NumberNode(2)], 'No argument named $bogus.'],
        [[], ['channels' => new NumberNode(1), 'alpha' => new NumberNode(2)], 'No argument named $alpha.'],
    ]);

    it('decodes native fields without a runtime or output representation', function (string $name, array $items, ?NumberNode $alpha, array $expected) {
        $snapshot = serialize($items);

        expect(ModernColorArguments::decode($name, $items, $alpha, $name))->toBe($expected)
            ->and(serialize($items))->toBe($snapshot);
    })->with([
        ['lab', [new NumberNode(120, '%'), new NumberNode(20, '%'), new NumberNode(-40, '%')], new NumberNode(50, '%'), ['lab', [100.0, 25.0, -50.0], 0.5]],
        ['lch', [new NumberNode(-10), new NumberNode(-20), new NumberNode(-0.5, 'turn')], null, ['lch', [0.0, 0.0, 180.0], 1.0]],
        ['oklab', [new NumberNode(50, '%'), new NumberNode(25, '%'), new NumberNode(-25, '%')], new NumberNode(2), ['oklab', [0.5, 0.1, -0.1], 1.0]],
        ['oklch', [new NumberNode(0.5), new NumberNode(25, '%'), new NumberNode(500, 'grad')], new NumberNode(-1), ['oklch', [0.5, 0.1, 90.0], 0.0]],
        ['color', [new StringNode('XYZ-D65'), new NumberNode(120, '%'), new NumberNode(-10, '%'), new NumberNode(0.3)], null, ['xyz', [1.2, -0.1, 0.3], 1.0]],
        ['lab', [new NumberNode(INFINITY), new NumberNode(-INFINITY), new NumberNode(NOT_A_NUMBER)], new NumberNode(NOT_A_NUMBER), ['lab', [100.0, -INFINITY, 0.0], 0.0]],
        ['color', [new StringNode('srgb'), new NumberNode(INFINITY), new NumberNode(-INFINITY), new NumberNode(NOT_A_NUMBER)], new NumberNode(INFINITY), ['srgb', [INFINITY, -INFINITY, 0.0], 1.0]],
        ['lch', [new NumberNode(50), new NumberNode(10), new NumberNode(INFINITY)], new NumberNode(-INFINITY), ['lch', [50.0, 10.0, 0.0], 0.0]],
    ]);

    it('preserves missing channels and alpha without changing raw data bounds', function () {
        $none = new StringNode('none');

        expect(ModernColorArguments::decode('oklch', [$none, $none, $none], $none, 'oklch'))
            ->toBe(['oklch', [null, null, null], null])
            ->and((new SassColor('oklch', [2.0, -0.5, null], null))->channels)->toBe([2.0, -0.5, null]);
    });

    it('validates channel units while retaining the original error payload', function (string $type, string $channel) {
        expect(fn() => ColorChannelDecoder::decodeConstructor(MAX_INTEGER, 'px', $type, $channel))
            ->toThrow(InvalidColorChannelsException::class, (string) MAX_INTEGER . 'px');
    })->with([
        ['percent', 'lightness'], ['fraction01', 'lightness'], ['lab-ab', 'a'], ['oklab-ab', 'b'],
        ['lch-c', 'chroma'], ['oklch-c', 'chroma'], ['hue', 'hue'], ['unit01', 'x'], ['alpha', 'alpha'],
    ]);

    it('rejects quoted none in channels and alpha', function () {
        $number = new NumberNode(10);
        $quoted = new StringNode('none', quoted: true);

        expect(fn() => ModernColorArguments::decode('lab', [$quoted, $number, $number], null, 'lab'))
            ->toThrow(MissingFunctionArgumentsException::class)
            ->and(fn() => ModernColorArguments::decode('lab', [$number, $number, $number], $quoted, 'lab'))
            ->toThrow(MissingFunctionArgumentsException::class);
    });

    it('defers compound operands without changing their identity or native data', function () {
        $items    = [new NumberNode(50), new NumberNode(10), new StringNode('none')];
        $alpha    = new NumberNode(1, 'px*px', false);
        $snapshot = serialize([$items, $alpha]);

        expect(fn() => ModernColorArguments::decode('lab', $items, $alpha, 'lab'))
            ->toThrow(DeferToCssFunctionException::class)
            ->and(serialize([$items, $alpha]))->toBe($snapshot);
    });

    it('validates numeric alpha before deferring a special channel', function () {
        $items = [new NumberNode(50), new NumberNode(10), new FunctionNode('var', [new StringNode('--b')])];

        expect(fn() => ModernColorArguments::decode('lab', $items, new NumberNode(1, 'px'), 'lab'))
            ->toThrow(InvalidColorChannelsException::class, '$alpha: Expected')
            ->and(fn() => ModernColorArguments::decode('lab', $items, new StringNode('none', true), 'lab'))
            ->toThrow(MissingFunctionArgumentsException::class);
    });

    it('validates channel types before allowing symbolic alpha', function () {
        $alpha = new FunctionNode('var', [new StringNode('--a')]);
        $items = [new NumberNode(50), new NumberNode(10), new StringNode('none', true)];

        expect(fn() => ModernColorArguments::decode('lab', $items, $alpha, 'lab'))
            ->toThrow(MissingFunctionArgumentsException::class);
    });

    it('rejects computed color channels independently of display name', function () {
        $color = new ColorFunctionValue(new FunctionNode('calc', []), 'lab', [50.0, 10.0, 20.0], 1.0);

        expect(fn() => ModernColorArguments::decode('lab', [$color, new NumberNode(10), new NumberNode(20)], null, 'lab'))
            ->toThrow(MissingFunctionArgumentsException::class);
    });

    it('rejects a description with no channels', function () {
        expect(fn() => ModernColorArguments::decode('color', [new StringNode('srgb')], null, 'color'))
            ->toThrow(InvalidColorChannelsException::class, 'Expected 3 srgb channels, but 0 were passed.');
    });

    it('uses the shared channel schema for diagnostic names', function (string $space, array $names) {
        expect((new ColorChannelSchema())->channelNamesForSpace($space))->toBe($names);
    })->with([
        ['lab', ['lightness', 'a', 'b']], ['lch', ['lightness', 'chroma', 'hue']],
        ['rgb', ['red', 'green', 'blue']], ['hsl', ['hue', 'saturation', 'lightness']],
        ['hwb', ['hue', 'whiteness', 'blackness']], ['srgb', ['red', 'green', 'blue']], ['xyz', ['x', 'y', 'z']],
    ]);

    it('defers a whole-channel substitution before scalar alpha validation without mutating operands', function (string $name) {
        $variable = new FunctionNode('var', [new StringNode('--all')]);
        $alpha    = new NullNode();
        $snapshot = serialize([$variable, $alpha]);

        expect(fn() => ModernColorArguments::decode($name, [$variable], $alpha, $name))
            ->toThrow(DeferToCssFunctionException::class)
            ->and(serialize([$variable, $alpha]))->toBe($snapshot);
    })->with(['lab', 'lch', 'oklab', 'oklch', 'color']);

    it('validates alpha when a dynamic color description has additional channels', function () {
        $variable = new FunctionNode('var', [new StringNode('--space')]);
        $items    = [$variable, new NumberNode(10), new NumberNode(20)];
        $snapshot = serialize($items);

        expect(fn() => ModernColorArguments::decode('color', $items, new NullNode(), 'color'))
            ->toThrow(MissingFunctionArgumentsException::class)
            ->and(fn() => ModernColorArguments::decode('color', $items, new NumberNode(1, 'px'), 'color'))
            ->toThrow(InvalidColorChannelsException::class, '$alpha: Expected')
            ->and(fn() => ModernColorArguments::decode('color', $items, null, 'color'))
            ->toThrow(DeferToCssFunctionException::class)
            ->and(serialize($items))->toBe($snapshot);
    });

    it('decodes a final singleton channel only in the presence of slash alpha', function () {
        $number   = new NumberNode(20);
        $items    = [new NumberNode(50), new NumberNode(10), new ListNode([$number, new MapNode(isEmptyList: true)])];
        $snapshot = serialize($items);

        expect(ModernColorArguments::decode('lab', $items, new NumberNode(0.5), 'lab'))->toBe(['lab', [50.0, 10.0, 20.0], 0.5])
            ->and(fn() => ModernColorArguments::decode('lab', $items, null, 'lab'))->toThrow(MissingFunctionArgumentsException::class)
            ->and(serialize($items))->toBe($snapshot);
    });
});
