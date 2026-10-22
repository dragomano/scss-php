<?php

declare(strict_types=1);

use Bugo\SCSS\Builtins\Color\Support\ColorModificationArguments;
use Bugo\SCSS\Exceptions\InvalidColorChannelsException;
use Bugo\SCSS\Exceptions\MissingFunctionArgumentsException;
use Bugo\SCSS\Exceptions\UnknownColorChannelException;
use Bugo\SCSS\Exceptions\UnsupportedColorSpaceException;
use Bugo\SCSS\Nodes\AstNode;
use Bugo\SCSS\Nodes\FunctionNode;
use Bugo\SCSS\Nodes\NullNode;
use Bugo\SCSS\Nodes\NumberNode;
use Bugo\SCSS\Nodes\StringNode;

describe('ColorModificationArguments', function () {
    it('canonicalizes unquoted space names', function (string $input, string $expected) {
        expect(ColorModificationArguments::space(new StringNode($input), 'color.change'))->toBe($expected);
    })->with([['RGB', 'rgb'], ['xyz-d65', 'xyz'], ['display-p3', 'display-p3']]);

    it('rejects invalid space arguments', function () {
        expect(fn() => ColorModificationArguments::space(new NumberNode(1), 'color.change'))
            ->toThrow(MissingFunctionArgumentsException::class, 'color.change() expects string arguments.')
            ->and(fn() => ColorModificationArguments::space(new StringNode('rgb', true), 'color.change'))
            ->toThrow(InvalidColorChannelsException::class, '$space: Expected an unquoted color space name.')
            ->and(fn() => ColorModificationArguments::space(new StringNode('bogus'), 'color.change'))
            ->toThrow(UnsupportedColorSpaceException::class);
    });

    it('reads channels in order without changing the supplied nodes', function () {
        $red       = new NumberNode(10, '%');
        $none      = new StringNode('none');
        $arguments = ['red' => $red, 'alpha' => $none];

        expect(ColorModificationArguments::parse($arguments, 'rgb', 'change', 'color.change'))
            ->toBe(['red' => 25.5, 'alpha' => null])
            ->and($arguments)->toBe(['red' => $red, 'alpha' => $none])
            ->and($red->value)->toBe(10)
            ->and($red->unit)->toBe('%')
            ->and(ColorModificationArguments::parse([], 'lab', 'adjust', 'color.adjust'))->toBe([]);
    });

    it('preserves explicit missing numeric channels only in change mode', function () {
        expect(ColorModificationArguments::parse(['lightness' => new StringNode('none')], 'oklab', 'change', 'color.change'))
            ->toBe(['lightness' => null]);
    });

    it('rejects non-numeric channel values with the caller context', function (string $mode, AstNode $node) {
        expect(fn() => ColorModificationArguments::parse(['alpha' => $node], 'lab', $mode, 'color.' . $mode))
            ->toThrow(MissingFunctionArgumentsException::class, 'color.' . $mode . '() expects number arguments.');
    })->with(['change', 'adjust', 'scale'])->with([
        [new NullNode()], [new StringNode('none', true)], [new StringNode('abc')], [new FunctionNode('var', [new StringNode('--alpha')])],
    ]);

    it('rejects none in adjust and scale mode', function (string $mode, string $channel) {
        expect(fn() => ColorModificationArguments::parse([$channel => new StringNode('none')], 'rgb', $mode, 'color.' . $mode))
            ->toThrow(MissingFunctionArgumentsException::class);
    })->with(['adjust', 'scale'])->with(['red', 'alpha']);

    it('rejects unknown channels before reading their values', function () {
        expect(fn() => ColorModificationArguments::parse(['bogus' => new NullNode()], 'lab', 'change', 'color.change'))
            ->toThrow(UnknownColorChannelException::class, "Unknown lab channel 'bogus'.");
    });

    it('rejects a non-scalable channel even if the supplied value is missing', function () {
        expect(fn() => ColorModificationArguments::parse(['hue' => new StringNode('none')], 'lch', 'scale', 'color.scale'))
            ->toThrow(InvalidColorChannelsException::class, '$hue: Channel isn\'t scalable.');
    });
});
