<?php

declare(strict_types=1);

use Bugo\SCSS\Builtins\Color\Conversion\ColorValueConverter;
use Bugo\SCSS\Values\NamedColorCompressor;
use Bugo\SCSS\Values\SassArgumentList;
use Bugo\SCSS\Values\SassColor;
use Bugo\SCSS\Values\SassCssFunction;
use Bugo\SCSS\Values\SassList;
use Bugo\SCSS\Values\SassMap;
use Bugo\SCSS\Values\SassNumber;
use Bugo\SCSS\Values\SassString;
use Bugo\SCSS\Values\SassValue;

describe('NamedColorCompressor', function () {
    it(
        'compresses only unquoted named colors',
        function (SassValue $value, SassValue $expected) {
            expect((new NamedColorCompressor())->compress($value))->toEqual($expected);
        },
    )->with([
        'named color node' => [
            (new ColorValueConverter())->fromLiteral('RED'),
            (new ColorValueConverter())->fromLiteral('#f00'),
        ],
        'hex color node'   => [
            (new ColorValueConverter())->fromLiteral('#123456'),
            (new ColorValueConverter())->fromLiteral('#123456'),
        ],
        'unquoted name'    => [
            new SassString('Blue'),
            (new ColorValueConverter())->fromLiteral('#00f'),
        ],
        'quoted name'      => [new SassString('red', true), new SassString('red', true)],
        'interpolation'    => [new SassString('red#{1}'), new SassString('red#{1}')],
        'unknown name'     => [new SassString('unknown'), new SassString('unknown')],
        'empty string'     => [new SassString(''), new SassString('')],
        'number'           => [new SassNumber(3), new SassNumber(3)],
    ]);

    it('compresses named colors recursively for output', function () {
        $value = new SassCssFunction('rgb', [
            new SassList([
                new SassString('red'),
                new SassArgumentList(
                    [new SassString('blue', true)],
                    'comma',
                    false,
                    ['tone' => new SassString('green')],
                ),
            ], 'comma'),
            new SassMap([
                ['key' => new SassString('primary'), 'value' => new SassString('navy')],
            ]),
        ]);

        $compressed = (new NamedColorCompressor())->compress($value);

        expect($compressed)->toBeInstanceOf(SassCssFunction::class);

        /** @var SassCssFunction $compressed */
        $arguments = $compressed->arguments;

        expect($arguments[0])->toBeInstanceOf(SassList::class)
            ->and($arguments[1])->toBeInstanceOf(SassMap::class);

        /** @var SassList $list */
        $list = $arguments[0];

        expect($list->items[0])->toBeInstanceOf(SassColor::class)
            ->and($list->items[1])->toBeInstanceOf(SassArgumentList::class);

        /** @var SassColor $firstListItem */
        $firstListItem = $list->items[0];

        expect($firstListItem->representation)->toBe('#f00');

        /** @var SassArgumentList $argumentList */
        $argumentList = $list->items[1];

        expect($argumentList->items[0])->toBeInstanceOf(SassString::class)
            ->and($argumentList->keywords['tone'])->toBeInstanceOf(SassColor::class);

        /** @var SassString $quotedItem */
        $quotedItem = $argumentList->items[0];

        expect($quotedItem->value)->toBe('blue');

        /** @var SassColor $keywordTone */
        $keywordTone = $argumentList->keywords['tone'];

        expect($keywordTone->representation)->toBe('#008000');

        /** @var SassMap $map */
        $map = $arguments[1];

        $navy = $map->pairs[0]['value'];
        expect($navy)->toBeInstanceOf(SassColor::class)
            ->and($navy->representation)->toBe('#000080');
    });
});
