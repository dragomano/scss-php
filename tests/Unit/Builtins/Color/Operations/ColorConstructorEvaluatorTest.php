<?php

declare(strict_types=1);

use Bugo\SCSS\Builtins\SassColorModule;
use Bugo\SCSS\Compiler;
use Bugo\SCSS\Exceptions\InvalidColorChannelsException;
use Bugo\SCSS\Exceptions\MissingFunctionArgumentsException;
use Bugo\SCSS\Exceptions\UnsupportedColorSpaceException;
use Bugo\SCSS\Output\ValueSerializer;
use Bugo\SCSS\Runtime\BuiltinCallContext;
use Bugo\SCSS\Values\SassCalculation;
use Bugo\SCSS\Values\SassColor;
use Bugo\SCSS\Values\SassCssFunction;
use Bugo\SCSS\Values\SassList;
use Bugo\SCSS\Values\SassNull;
use Bugo\SCSS\Values\SassNumber;
use Bugo\SCSS\Values\SassSlashOperator;
use Bugo\SCSS\Values\SassString;

use const INF as FLOAT_INFINITY;

describe('Color constructor evaluation', function () {
    beforeEach(function () {
        $this->module = new SassColorModule();
        $this->serializer = new ValueSerializer();
        $this->hwbContext = new BuiltinCallContext(builtinDisplayName: 'color.hwb');
    });

    it(
        'retains native fields for legacy colors with missing channels',
        function (string $space, array $channels, array $expected) {
            $input = new SassList([
                ...$channels,
                new SassSlashOperator(),
                new SassString('none'),
            ]);
            $snapshot = serialize($input);

            $value = $this->module->call(
                $space,
                [$input],
                [],
            );

            expect($value)->toBeInstanceOf(SassColor::class)
                ->and($value->space)->toBe($space)
                ->and($value->channels)->toBe($expected)
                ->and($value->alpha)->toBeNull()
                ->and(serialize($input))->toBe($snapshot);
        },
    )->with([
        [
            'rgb',
            [new SassString('none'), new SassNumber(300), new SassNumber(-20)],
            [null, 255.0, 0.0],
        ],
        [
            'hsl',
            [new SassString('none'), new SassNumber(-50, '%'), new SassNumber(150, '%')],
            [null, 0.0, 150.0],
        ],
        [
            'hwb',
            [new SassString('none'), new SassNumber(80, '%'), new SassNumber(80, '%')],
            [null, 50.0, 50.0],
        ],
        [
            'hwb',
            [new SassNumber(380), new SassString('none'), new SassNumber(120, '%')],
            [20.0, null, 120.0],
        ],
    ]);

    it('retains non-finite HWB data after construction', function () {
        $color = $this->module->call(
            'hwb',
            [
                new SassNumber(210), new SassNumber(-FLOAT_INFINITY, '%'), new SassNumber(
                    40,
                    '%',
                ), new SassNumber(0.7),
            ],
            [],
            $this->hwbContext,
        );

        expect($color)->toBeInstanceOf(SassColor::class)
            ->and($color->space)->toBe('hwb')
            ->and($color->channels)->toBe([210.0, -FLOAT_INFINITY, 40.0])
            ->and($color->alpha)->toBe(0.7);
    });

    it('keeps HWB channel queries available for non-finite constructor inputs', function () {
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

    it('preserves a deferred calculation alpha by identity', function () {
        $color = new SassColor(
            'rgb',
            [12.0, 34.0, 56.0],
            0.7,
        );
        $alpha = new SassCalculation('round', [new SassString('var(--a)')]);
        $snapshot = serialize([$color, $alpha]);

        $call = $this->module->call(
            'rgb',
            [$color, $alpha],
            [],
        );

        expect($call)->toBeInstanceOf(SassCssFunction::class)
            ->and($call->arguments[3])->toBe($alpha)
            ->and(serialize([$color, $alpha]))->toBe($snapshot);
    });

    it('retains separate arguments and symbolic alpha for module HWB', function () {
        $alpha = new SassCalculation('round', [new SassString('var(--a)')]);
        $arguments = [
            new SassNumber(10),
            new SassNumber(20, '%'),
            new SassNumber(30, '%'),
            $alpha,
        ];

        $result = $this->module->call(
            'hwb',
            $arguments,
            [],
            $this->hwbContext,
        );

        expect($result)->toBeInstanceOf(SassCssFunction::class)
            ->and($result->arguments)->toBe($arguments);
    });

    it('preserves nested substitution text in deferred modern output', function () {
        $input = new SassList([
            new SassNumber(50, '%'),
            new SassNumber(10),
            new SassString('20/var(--a)/var(--b)'),
        ]);

        $result = $this->module->call(
            'lab',
            [$input],
            [],
        );

        expect($result)->toBeInstanceOf(SassCssFunction::class)
            ->and($this->serializer->serialize($result))->toContain('20/var(--a)/var(--b)');
    });

    it('rejects bracketed channels and a missing operand in numeric division', function () {
        $channels = new SassList([
            new SassNumber(50, '%'),
            new SassNumber(10),
            new SassNumber(20),
        ], bracketed: true);
        $input = new SassList([$channels, new SassNumber(0.5)], 'slash');

        expect(fn() => $this->module->call('lab', [$input], []))
            ->toThrow(InvalidColorChannelsException::class)
            ->and(fn() => $this->module->call('lab', [new SassList([
                new SassNumber(50, '%'), new SassNumber(10), new SassString('none'),
                new SassSlashOperator(), new SassNumber(
                    0.5,
                ), new SassSlashOperator(), new SassNumber(
                    0.2,
                ),
            ])], []))->toThrow(
                MissingFunctionArgumentsException::class,
                'lab() (color module) expects number arguments.',
            );
    });

    it('checks native input color space independently of its CSS representation', function () {
        $color = new SassColor(
            'oklch',
            [
                0.5,
                0.1,
                20.0,
            ],
            0.7,
            representation: new SassCssFunction('rgb'),
        );
        $alpha = new SassCssFunction('var', [new SassString('--a')]);

        expect(fn() => $this->module->call('rgba', [$color, $alpha], []))
            ->toThrow(UnsupportedColorSpaceException::class);
    });

    it(
        'keeps an unresolved CSS color and its alpha operand by identity',
        function (bool $rgb, bool $symbolicAlpha) {
            $color = $rgb
                ? new SassCssFunction('rgb', [
                    new SassNumber(1),
                    new SassNumber(2),
                    new SassNumber(3),
                ])
                : new SassCssFunction('var', [new SassString('--x')]);
            $alpha = $symbolicAlpha ? new SassCssFunction('var', [
                new SassString('--a'),
            ]) : new SassNumber(0.5);
            $result = $this->module->call(
                'rgba',
                [$color, $alpha],
                [],
            );

            expect($result)->toBeInstanceOf(SassCssFunction::class)
                ->and($result->name)->toBe('rgba')
                ->and($result->arguments)->toBe([$color, $alpha]);
        },
    )->with([[true, true], [false, true], [false, false]]);

    it('retains named RGB and RGBA channels in native units', function (bool $withAlpha) {
        $arguments = ['red' => new SassNumber(255), 'green' => new SassNumber(
            0,
        ), 'blue' => new SassNumber(
            0,
        )];

        if ($withAlpha) {
            $arguments['alpha'] = new SassNumber(0.5);
        }

        $result = $this->module->call(
            'rgba',
            [],
            $arguments,
        );

        expect($result)->toBeInstanceOf(SassColor::class)
            ->and($result->space)->toBe('rgb')
            ->and($result->channels)->toBe([255.0, 0.0, 0.0])
            ->and($result->alpha)->toBe($withAlpha ? 0.5 : 1.0);
    })->with([false, true]);

    it('keeps symbolic alpha when expanding a native RGB color', function () {
        $color = new SassColor('rgb', [255.0, 0.0, 0.0]);
        $alpha = new SassCssFunction('var', [new SassString('--a')]);

        $result = $this->module->call(
            'rgba',
            [$color, $alpha],
            [],
        );

        expect($result)->toBeInstanceOf(SassCssFunction::class)
            ->and($result->arguments[3])->toBe($alpha)
            ->and($this->serializer->serialize($result))->toBe('rgba(255, 0, 0, var(--a))');
    });

    it('rejects an input that cannot be resolved as a color', function () {
        expect(fn() => $this->module->call(
            'rgba',
            [
                new SassNumber(1, 'px'),
                new SassNumber(0.5),
            ],
            [],
        ), )
            ->toThrow(
                MissingFunctionArgumentsException::class,
                'rgba() (color module) expects color arguments.',
            );
    });

    it('keeps CSS channel substitutions and relative color input', function () {
        $symbolic = new SassString('var(--lightness)');
        $lab = $this->module->call(
            'lab',
            [new SassList([$symbolic, new SassNumber(2), new SassNumber(3)])],
            [],
        );
        $relative = $this->module->call(
            'rgba',
            [new SassList([
                new SassString('from'), new SassColor(
                    'rgb',
                    [
                        255.0,
                        0.0,
                        0.0,
                    ],
                    representation: 'red',
                ),
                new SassString('r'), new SassString('g'), new SassString('b'),
            ])],
            [],
        );

        expect($lab)->toBeInstanceOf(SassCssFunction::class)
            ->and($this->serializer->serialize($lab))->toBe('lab(var(--lightness) 2 3)')
            ->and($relative)->toBeInstanceOf(SassCssFunction::class)
            ->and($this->serializer->serialize($relative))->toBe('rgba(from red r g b)');
    });

    it(
        'serializes missing HWB alpha and channels while preserving hue',
        function (array $items, array $expected, ?float $alpha, string $css) {
            $result = $this->module->call(
                'hwb',
                [new SassList($items)],
                [],
            );

            expect($result)->toBeInstanceOf(SassColor::class)
                ->and($result->channels)->toBe($expected)
                ->and($result->alpha)->toBe($alpha)
                ->and($this->serializer->serialize($result))->toBe($css);
        },
    )->with([
        [[
            new SassNumber(0), new SassNumber(30, '%'), new SassNumber(
                50,
                '%',
            ), new SassSlashOperator(), new SassString('none')],
            [0.0, 30.0, 50.0],
            null,
            'hwb(0deg 30% 50% / none)',
        ],
        [[
            new SassNumber(120), new SassNumber(30, '%'), new SassNumber(
                50,
                '%',
            ), new SassSlashOperator(), new SassString('none')],
            [120.0, 30.0, 50.0],
            null,
            'hwb(120deg 30% 50% / none)',
        ],
        [[
            new SassNumber(30, '%'), new SassString('none'), new SassNumber(
                40,
                '%',
            ), new SassSlashOperator(), new SassNumber(0.5)],
            [30.0, null, 40.0],
            0.5,
            'hwb(30deg none 40% / 0.5)',
        ],
        [[
            new SassNumber(0), new SassString('none'), new SassNumber(
                40,
                '%',
            ), new SassSlashOperator(), new SassNumber(0.5)],
            [0.0, null, 40.0],
            0.5,
            'hwb(0deg none 40% / 0.5)',
        ],
    ]);

    it('rejects a comma list used as the hue of module HWB', function () {
        expect(fn() => $this->module->call('hwb', [
            new SassList([
                new SassString('none'),
                new SassSlashOperator(),
                new SassNumber(0, 'deg'),
            ], 'comma'),
            new SassNumber(30, '%'), new SassNumber(50, '%'),
        ], [], $this->hwbContext))->toThrow(InvalidColorChannelsException::class);
    });

    it(
        'keeps numeric slash chains opaque for positional and named modern colors',
        function (string $name, string $parameter) {
            $input = new SassList([
                new SassNumber(1),
                new SassSlashOperator(),
                new SassNumber(0.5),
                new SassSlashOperator(),
                SassNull::instance(),
            ]);
            $snapshot = serialize($input);

            $positional = $this->module->call(
                $name,
                [$input],
                [],
            );
            $named = $this->module->call(
                $name,
                [],
                [$parameter => $input],
            );

            expect($positional)->toBeInstanceOf(SassCssFunction::class)
                ->and($named)->toEqual($positional)
                ->and(serialize($input))->toBe($snapshot);
        },
    )->with([
        ['lab', 'channels'], ['lch', 'channels'], ['oklab', 'channels'], [
            'oklch',
            'channels',
        ], ['color', 'description'],
    ]);
});
