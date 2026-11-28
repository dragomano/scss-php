<?php

declare(strict_types=1);

use Bugo\SCSS\Builtins\Color\Support\ColorChannelDecoder;
use Bugo\SCSS\Builtins\Color\Support\ColorChannelSchema;
use Bugo\SCSS\Builtins\SassColorModule;
use Bugo\SCSS\Exceptions\InvalidColorChannelsException;
use Bugo\SCSS\Exceptions\MissingFunctionArgumentsException;
use Bugo\SCSS\Exceptions\SassArgumentException;
use Bugo\SCSS\Values\SassColor;
use Bugo\SCSS\Values\SassCssFunction;
use Bugo\SCSS\Values\SassList;
use Bugo\SCSS\Values\SassNull;
use Bugo\SCSS\Values\SassNumber;
use Bugo\SCSS\Values\SassSlashOperator;
use Bugo\SCSS\Values\SassString;
use Bugo\SCSS\Values\SassValue;

use const INF as INFINITY;
use const NAN as NOT_A_NUMBER;
use const PHP_INT_MAX as MAX_INTEGER;

function evaluateModernColor(string $name, array $items, ?SassValue $alpha = null): SassValue
{
    $channels = $alpha === null ? $items : [...$items, new SassSlashOperator(), $alpha];

    return (new SassColorModule())->call(
        $name,
        [new SassList($channels)],
        [],
    );
}

describe('Modern color constructor arguments', function () {
    it('rejects an empty channel input before reading its final division operand', function () {
        expect(fn() => evaluateModernColor('lab', [], null))
            ->toThrow(InvalidColorChannelsException::class);
    });

    it(
        'binds the declared positional or keyword argument to the same native color',
        function (string $name, string $parameter) {
            $channels = [new SassNumber(50), new SassNumber(10), new SassNumber(20)];
            $input = new SassList($name === 'color' ? [
                new SassString('srgb'),
                ...$channels,
            ] : $channels);
            $snapshot = serialize($input);
            $module = new SassColorModule();

            expect($module->call($name, [$input], []))->toEqual($module->call(
                $name,
                [],
                [$parameter => $input],
            ), )
                ->and(serialize($input))->toBe($snapshot);
        },
    )->with([
        ['lab', 'channels'], ['lch', 'channels'], ['oklab', 'channels'], [
            'oklch',
            'channels',
        ], ['color', 'description'],
    ]);

    it('rejects invalid bindings', function (array $positional, array $named, string $message) {
        expect(fn() => (new SassColorModule())->call('lab', $positional, $named))
            ->toThrow(SassArgumentException::class, $message);
    })->with([
        [[], [], "required argument 'channels'"],
        [[], ['color' => new SassNumber(1)], "required argument 'channels'"],
        [[new SassNumber(1), new SassNumber(2)],
            [],
            'Only 1 argument allowed, but 2 were passed.',
        ],
        [[new SassNumber(1)], ['channels' => new SassNumber(
            2,
        )], 'Argument $channels was passed both by position and by name.'],
        [[new SassNumber(1)], ['bogus' => new SassNumber(2)], 'No argument named $bogus.'],
        [[], ['channels' => new SassNumber(1), 'alpha' => new SassNumber(
            2,
        )], 'No argument named $alpha.'],
    ]);

    it(
        'decodes native fields without a runtime or output representation',
        function (string $name, array $items, ?SassNumber $alpha, array $expected) {
            $snapshot = serialize($items);

            $color = evaluateModernColor(
                $name,
                $items,
                $alpha,
            );

            expect($color)->toBeInstanceOf(SassColor::class);
            /** @var SassColor $color */
            expect([$color->space, $color->channels, $color->alpha])->toEqual($expected)
                ->and(serialize($items))->toBe($snapshot);
        },
    )->with([
        [
            'lab',
            [new SassNumber(120, '%'), new SassNumber(20, '%'), new SassNumber(-40, '%')],
            new SassNumber(50, '%'),
            ['lab', [100.0, 25.0, -50.0], 0.5],
        ],
        [
            'lch',
            [new SassNumber(-10), new SassNumber(-20), new SassNumber(-0.5, 'turn')],
            null,
            ['lch', [0.0, 0.0, 180.0], 1.0],
        ],
        [
            'oklab',
            [new SassNumber(50, '%'), new SassNumber(25, '%'), new SassNumber(-25, '%')],
            new SassNumber(2),
            ['oklab', [0.5, 0.1, -0.1], 1.0],
        ],
        [
            'oklch',
            [new SassNumber(0.5), new SassNumber(25, '%'), new SassNumber(500, 'grad')],
            new SassNumber(-1),
            ['oklch', [0.5, 0.1, 90.0], 0.0],
        ],
        [
            'color',
            [
                new SassString('XYZ-D65'),
                new SassNumber(120, '%'),
                new SassNumber(-10, '%'),
                new SassNumber(0.3),
            ],
            null,
            ['xyz', [1.2, -0.1, 0.3], 1.0],
        ],
        [
            'lab',
            [new SassNumber(INFINITY), new SassNumber(-INFINITY), new SassNumber(NOT_A_NUMBER)],
            new SassNumber(NOT_A_NUMBER),
            ['lab', [100.0, -INFINITY, 0.0], 0.0],
        ],
        [
            'color',
            [
                new SassString('srgb'),
                new SassNumber(INFINITY),
                new SassNumber(-INFINITY),
                new SassNumber(NOT_A_NUMBER),
            ],
            new SassNumber(INFINITY),
            ['srgb', [INFINITY, -INFINITY, 0.0], 1.0],
        ],
        [
            'lch',
            [new SassNumber(50), new SassNumber(10), new SassNumber(INFINITY)],
            new SassNumber(-INFINITY),
            ['lch', [50.0, 10.0, 0.0], 0.0],
        ],
    ]);

    it('preserves missing channels and alpha without changing raw data bounds', function () {
        $none = new SassString('none');

        expect(evaluateModernColor('oklch', [$none, $none, $none], $none))
            ->toEqual(new SassColor('oklch', [null, null, null], null))
            ->and((new SassColor('oklch', [2.0, -0.5, null], null))->channels)->toBe(
                [2.0, -0.5, null],
            );
    });

    it(
        'validates channel units while retaining the original error payload',
        function (string $type, string $channel) {
            expect(fn() => ColorChannelDecoder::decodeConstructor(
                MAX_INTEGER,
                'px',
                $type,
                $channel,
            ), )
                ->toThrow(InvalidColorChannelsException::class, (string) MAX_INTEGER . 'px');
        },
    )->with([
        ['percent', 'lightness'], ['fraction01', 'lightness'], ['lab-ab', 'a'], [
            'oklab-ab',
            'b',
        ],
        ['lch-c', 'chroma'], ['oklch-c', 'chroma'], ['hue', 'hue'], ['unit01', 'x'], [
            'alpha',
            'alpha',
        ],
    ]);

    it('rejects quoted none in channels and alpha', function () {
        $number = new SassNumber(10);
        $quoted = new SassString('none', quoted: true);

        expect(fn() => evaluateModernColor('lab', [$quoted, $number, $number], null))
            ->toThrow(MissingFunctionArgumentsException::class)
            ->and(fn() => evaluateModernColor('lab', [$number, $number, $number], $quoted))
            ->toThrow(MissingFunctionArgumentsException::class);
    });

    it('defers compound operands without changing their identity or native data', function () {
        $items    = [new SassNumber(50), new SassNumber(10), new SassString('none')];
        $alpha    = new SassNumber(
            1,
            'px*px',
            false,
        );
        $snapshot = serialize([$items, $alpha]);

        expect(evaluateModernColor('lab', $items, $alpha))
            ->toBeInstanceOf(SassCssFunction::class)
            ->and(serialize([$items, $alpha]))->toBe($snapshot);
    });

    it('validates numeric alpha before deferring a special channel', function () {
        $items = [
            new SassNumber(50),
            new SassNumber(10),
            new SassCssFunction('var', [new SassString('--b')]),
        ];

        expect(fn() => evaluateModernColor('lab', $items, new SassNumber(1, 'px')))
            ->toThrow(InvalidColorChannelsException::class, '$alpha: Expected')
            ->and(fn() => evaluateModernColor('lab', $items, new SassString('none', true)))
            ->toThrow(MissingFunctionArgumentsException::class);
    });

    it('validates channel types before allowing symbolic alpha', function () {
        $alpha = new SassCssFunction('var', [new SassString('--a')]);
        $items = [new SassNumber(50), new SassNumber(10), new SassString('none', true)];

        expect(fn() => evaluateModernColor('lab', $items, $alpha))
            ->toThrow(MissingFunctionArgumentsException::class);
    });

    it('rejects computed color channels independently of display name', function () {
        $color = new SassColor(
            'lab',
            [50.0, 10.0, 20.0],
            1.0,
        );

        expect(fn() => evaluateModernColor(
            'lab',
            [
                $color,
                new SassNumber(10),
                new SassNumber(20),
            ],
            null,
        ), )
            ->toThrow(MissingFunctionArgumentsException::class);
    });

    it('rejects a description with no channels', function () {
        expect(fn() => evaluateModernColor('color', [new SassString('srgb')], null))
            ->toThrow(
                InvalidColorChannelsException::class,
                'Expected 3 srgb channels, but 0 were passed.',
            );
    });

    it(
        'uses the shared channel schema for diagnostic names',
        function (string $space, array $names) {
            expect((new ColorChannelSchema())->channelNamesForSpace($space))->toBe($names);
        },
    )->with([
        ['lab', ['lightness', 'a', 'b']], ['lch', ['lightness', 'chroma', 'hue']],
        ['rgb', ['red', 'green', 'blue']], ['hsl', ['hue', 'saturation', 'lightness']],
        ['hwb', ['hue', 'whiteness', 'blackness']], ['srgb', ['red', 'green', 'blue']], [
            'xyz',
            ['x', 'y', 'z'],
        ],
    ]);

    it(
        'defers a whole-channel substitution before scalar alpha validation without mutating operands',
        function (string $name) {
            $variable = new SassCssFunction('var', [new SassString('--all')]);
            $alpha    = SassNull::instance();
            $snapshot = serialize([$variable, $alpha]);

            expect(evaluateModernColor($name, [$variable], $alpha))
                ->toBeInstanceOf(SassCssFunction::class)
                ->and(serialize([$variable, $alpha]))->toBe($snapshot);
        },
    )->with(['lab', 'lch', 'oklab', 'oklch', 'color']);

    it('validates alpha when a dynamic color description has additional channels', function () {
        $variable = new SassCssFunction('var', [new SassString('--space')]);
        $items    = [$variable, new SassNumber(10), new SassNumber(20)];
        $snapshot = serialize($items);

        expect(fn() => evaluateModernColor('color', $items, SassNull::instance()))
            ->toThrow(MissingFunctionArgumentsException::class)
            ->and(fn() => evaluateModernColor('color', $items, new SassNumber(1, 'px')))
            ->toThrow(InvalidColorChannelsException::class, '$alpha: Expected')
            ->and(evaluateModernColor('color', $items, null))
            ->toBeInstanceOf(SassCssFunction::class)
            ->and(serialize($items))->toBe($snapshot);
    });

    it('decodes a final singleton channel only in the presence of slash alpha', function () {
        $number   = new SassNumber(20);
        $items    = [
            new SassNumber(50),
            new SassNumber(10),
            new SassList([$number, new SassList()]),
        ];
        $snapshot = serialize($items);

        expect(evaluateModernColor('lab', $items, new SassNumber(0.5)))->toEqual(new SassColor(
            'lab',
            [50.0, 10.0, 20.0],
            0.5,
        ), )
            ->and(fn() => evaluateModernColor('lab', $items, null))->toThrow(
                MissingFunctionArgumentsException::class,
            )
            ->and(serialize($items))->toBe($snapshot);
    });
});
