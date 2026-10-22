<?php

declare(strict_types=1);

use Bugo\SCSS\Builtins\Color\Support\LegacyColorArguments;
use Bugo\SCSS\Exceptions\InvalidColorChannelsException;
use Bugo\SCSS\Exceptions\MissingFunctionArgumentsException;
use Bugo\SCSS\Nodes\ColorNode;
use Bugo\SCSS\Nodes\FunctionNode;
use Bugo\SCSS\Nodes\ListNode;
use Bugo\SCSS\Nodes\NumberNode;
use Bugo\SCSS\Nodes\StringNode;

use const INF;
use const NAN;

describe('Legacy color argument binding', function () {
    it('binds a channel list without copying its nodes', function (string $name) {
        $input = new ListNode([new NumberNode(10), new NumberNode(20), new NumberNode(30)], 'space');

        expect(LegacyColorArguments::bind($name, [$input], [], $name))->toBe([$input])
            ->and(LegacyColorArguments::bind($name, [], ['channels' => $input], $name))->toBe([$input]);
    })->with(['rgb', 'rgba', 'hsl', 'hsla', 'hwb']);

    it('binds named channels in declaration order with optional alpha', function (string $name, array $names) {
        $first  = new NumberNode(10);
        $second = new NumberNode(20);
        $third  = new NumberNode(30);
        $alpha  = new NumberNode(0.5);
        $named  = [$names[2] => $third, $names[1] => $second];

        expect(LegacyColorArguments::bind($name, [$first], $named, $name))->toBe([$first, $second, $third])
            ->and(LegacyColorArguments::bind($name, [$first], ['alpha' => $alpha, ...$named], $name))
            ->toBe([$first, $second, $third, $alpha]);
    })->with([
        ['rgb', ['red', 'green', 'blue']], ['rgba', ['red', 'green', 'blue']],
        ['hsl', ['hue', 'saturation', 'lightness']], ['hsla', ['hue', 'saturation', 'lightness']],
        ['hwb', ['hue', 'whiteness', 'blackness']],
    ]);

    it('binds the color and alpha overload independently of named argument order', function (string $name) {
        $color = new ColorNode('red');
        $alpha = new NumberNode(0.5);

        expect(LegacyColorArguments::bind($name, [], ['alpha' => $alpha, 'color' => $color], $name))->toBe([$color, $alpha])
            ->and(LegacyColorArguments::bind($name, [$color], ['alpha' => $alpha], $name))->toBe([$color, $alpha]);
    })->with(['rgb', 'rgba']);

    it('rejects missing required arguments without compacting holes', function (array $positional, array $named, string $parameter) {
        expect(fn() => LegacyColorArguments::bind('rgb', $positional, $named, 'rgb'))
            ->toThrow(MissingFunctionArgumentsException::class, "required argument '$parameter'");
    })->with([
        [[], [], 'channels'],
        [[], ['alpha' => new NumberNode(0.5)], 'channels'],
        [[], ['red' => new NumberNode(10), 'blue' => new NumberNode(30), 'alpha' => new NumberNode(0.5)], 'green'],
        [[1 => new NumberNode(0.5)], ['alpha' => new NumberNode(0.5)], 'color'],
    ]);

    it('rejects positional and named duplicates', function () {
        expect(fn() => LegacyColorArguments::bind('rgb', [new ColorNode('red')], ['channels' => new ColorNode('blue')], 'rgb'))
            ->toThrow(MissingFunctionArgumentsException::class);

        expect(fn() => LegacyColorArguments::bind('hsl', [new NumberNode(10), new NumberNode(20), new NumberNode(30)], ['hue' => new NumberNode(40)], 'hsl'))
            ->toThrow(InvalidColorChannelsException::class, 'Argument $hue was passed both by position and by name.');

        $channels = new ListNode([], 'space');

        expect(fn() => LegacyColorArguments::bind('hwb', [$channels], ['channels' => $channels], 'hwb', true))
            ->toThrow(InvalidColorChannelsException::class, 'Argument $channels was passed both by position and by name.');
    });

    it('allows two HSL arguments only when var or attr can supply more channels', function () {
        $number    = new NumberNode(10);
        $variable  = new FunctionNode('var', [new StringNode('--channels')]);
        $attribute = new FunctionNode('attr', [new StringNode('data-color')]);

        expect(LegacyColorArguments::bind('hsl', [$variable, $number], [], 'hsl'))->toBe([$variable, $number])
            ->and(LegacyColorArguments::bind('hsla', [$number], ['saturation' => $attribute], 'hsla'))->toBe([$number, $attribute]);

        foreach (['var(--channels)', 'attr(data-color)'] as $value) {
            $string = new StringNode($value);

            expect(LegacyColorArguments::bind('hsl', [$string, $number], [], 'hsl'))->toBe([$string, $number]);
        }

        foreach ([$number, new StringNode('var(--channels)', true), new StringNode('env(color)'), new FunctionNode('calc', [$variable])] as $value) {
            expect(fn() => LegacyColorArguments::bind('hsla', [$number, $value], [], 'hsla'))
                ->toThrow(MissingFunctionArgumentsException::class, "required argument 'lightness'");
        }
    });

    it('reads RGB channels with constructor units and bounds', function (int|float $value, ?string $unit, float $expected) {
        $node = new NumberNode($value, $unit);

        expect(LegacyColorArguments::rgbChannel($node, 'green', 'rgb'))->toBeCloseTo($expected, 1e-12)
            ->and($node->value)->toBe($value)
            ->and($node->unit)->toBe($unit);
    })->with([
        [12.5, null, 12.5], [50, '%', 127.5], [20, '', 20.0],
        [-10, null, 0.0], [300, null, 255.0], [200, '%', 255.0],
        [INF, null, 255.0], [-INF, '%', 0.0],
    ]);

    it('reads alpha with an opaque default and preserves pre-output precision', function () {
        expect(LegacyColorArguments::alpha(null, 'rgba'))->toBe(1.0)
            ->and(LegacyColorArguments::alpha(new NumberNode(25, '%'), 'rgba'))->toBe(0.25)
            ->and(LegacyColorArguments::alpha(new NumberNode(0.9999999999), 'rgba'))->toBe(0.9999999999)
            ->and(LegacyColorArguments::alpha(new NumberNode(150, '%'), 'rgba'))->toBe(1.0)
            ->and(LegacyColorArguments::alpha(new NumberNode(-0.5), 'rgba'))->toBe(0.0)
            ->and(LegacyColorArguments::alpha(new NumberNode(NAN), 'rgba'))->toBe(0.0);
    });

    it('rejects incompatible RGB and alpha units with the channel name', function (string $unit) {
        expect(fn() => LegacyColorArguments::rgbChannel(new NumberNode(10, $unit), 'blue', 'rgb'))
            ->toThrow(InvalidColorChannelsException::class, '$blue: Expected')
            ->and(fn() => LegacyColorArguments::alpha(new NumberNode(10, $unit), 'rgba'))
            ->toThrow(InvalidColorChannelsException::class, '$alpha: Expected');
    })->with(['px', 'deg', 'turn', 'px*px', 'px/s', '%*%']);

    it('rejects non-numeric scalar inputs without changing their nodes', function () {
        $node = new StringNode('none', true);

        expect(fn() => LegacyColorArguments::rgbChannel($node, 'red', 'rgb'))
            ->toThrow(MissingFunctionArgumentsException::class, 'rgb() expects number arguments.')
            ->and(fn() => LegacyColorArguments::alpha($node, 'rgba'))
            ->toThrow(MissingFunctionArgumentsException::class, 'rgba() expects number arguments.')
            ->and($node->value)->toBe('none')
            ->and($node->quoted)->toBeTrue();
    });

    it('reads HWB percentages without clamping raw native channels', function () {
        $node = new NumberNode(-20, '%');

        expect(LegacyColorArguments::hwbChannel($node, 'whiteness', 'hwb'))->toBe(-20.0)
            ->and($node->value)->toBe(-20)
            ->and($node->unit)->toBe('%')
            ->and(fn() => LegacyColorArguments::hwbChannel(new NumberNode(20), 'blackness', 'hwb'))
            ->toThrow(InvalidColorChannelsException::class, '$blackness: Expected 20 to have unit "%".')
            ->and(fn() => LegacyColorArguments::hwbChannel(new StringNode('none'), 'whiteness', 'hwb'))
            ->toThrow(MissingFunctionArgumentsException::class);
    });

    it('rejects excess positional and unknown named arguments', function () {
        $channels = [new NumberNode(10), new NumberNode(20), new NumberNode(30)];

        expect(fn() => LegacyColorArguments::bind('rgb', [...$channels, new NumberNode(0.5), new NumberNode(1)], [], 'rgb'))
            ->toThrow(InvalidColorChannelsException::class, 'Only 4 arguments allowed, but 5 were passed.')
            ->and(fn() => LegacyColorArguments::bind('rgb', $channels, ['bogus' => new NumberNode(1)], 'rgb'))
            ->toThrow(InvalidColorChannelsException::class, 'No argument named $bogus.')
            ->and(fn() => LegacyColorArguments::bind('hwb', $channels, [], 'hwb', true))
            ->toThrow(InvalidColorChannelsException::class, 'Only 1 argument allowed, but 3 were passed.');
    });
});
