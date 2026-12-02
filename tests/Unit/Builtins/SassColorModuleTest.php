<?php

declare(strict_types=1);

use Bugo\SCSS\Builtins\Color\Conversion\ColorValueConverter;
use Bugo\SCSS\Builtins\SassColorModule;
use Bugo\SCSS\Exceptions\MissingArgumentException;
use Bugo\SCSS\Exceptions\MissingFunctionArgumentsException;
use Bugo\SCSS\Exceptions\UnknownSassFunctionException;
use Bugo\SCSS\Output\ValueSerializer;
use Bugo\SCSS\Values\SassBoolean;
use Bugo\SCSS\Values\SassColor;
use Bugo\SCSS\Values\SassCssFunction;
use Bugo\SCSS\Values\SassList;
use Bugo\SCSS\Values\SassNumber;
use Bugo\SCSS\Values\SassString;

describe('SassColorModule', function () {
    beforeEach(function () {
        $this->module = new SassColorModule();
    });

    it('exposes metadata', function () {
        expect($this->module->getName())->toBe('color')
            ->and($this->module->getFunctions())->toBe([
                'adjust',
                'alpha',
                'blackness',
                'blue',
                'change',
                'channel',
                'complement',
                'grayscale',
                'green',
                'hue',
                'hwb',
                'ie-hex-str',
                'invert',
                'is-in-gamut',
                'is-legacy',
                'is-missing',
                'is-powerless',
                'lightness',
                'mix',
                'opacity',
                'red',
                'same',
                'saturation',
                'scale',
                'space',
                'to-gamut',
                'to-space',
                'whiteness',
            ])
            ->and($this->module->getGlobalAliases())->toBe([
                'adjust-color'   => 'adjust-color',
                'adjust-hue'     => 'adjust-hue',
                'alpha'          => 'alpha',
                'blackness'      => 'blackness',
                'blue'           => 'blue',
                'change-color'   => 'change-color',
                'color'          => 'color',
                'complement'     => 'complement',
                'darken'         => 'darken',
                'desaturate'     => 'desaturate',
                'fade-in'        => 'fade-in',
                'fade-out'       => 'fade-out',
                'grayscale'      => 'grayscale',
                'green'          => 'green',
                'hsl'            => 'hsl',
                'hsla'           => 'hsla',
                'hue'            => 'hue',
                'hwb'            => 'hwb',
                'ie-hex-str'     => 'ie-hex-str',
                'invert'         => 'invert',
                'lab'            => 'lab',
                'lch'            => 'lch',
                'lighten'        => 'lighten',
                'lightness'      => 'lightness',
                'mix'            => 'mix',
                'oklab'          => 'oklab',
                'oklch'          => 'oklch',
                'opacify'        => 'opacify',
                'opacity'        => 'opacity',
                'red'            => 'red',
                'rgb'            => 'rgb',
                'rgba'           => 'rgba',
                'saturate'       => 'saturate',
                'saturation'     => 'saturation',
                'scale-color'    => 'scale-color',
                'transparentize' => 'transparentize',
                'whiteness'      => 'whiteness',
            ]);
    });

    it('validates the color argument before rejecting an unknown function', function () {
        $color = (new ColorValueConverter())->fromLiteral('#ff0000');

        expect(fn() => $this->module->call('unknown', [], []))
            ->toThrow(MissingArgumentException::class, 'Missing argument $color.')
            ->and(fn() => $this->module->call('unknown', [], ['color' => $color]))
            ->toThrow(
                UnknownSassFunctionException::class,
                "Unknown sass:color function 'unknown'.",
            );
    });

    it('evaluates adjust-hue', function () {
        $result = $this->module->call(
            'adjust-hue',
            [(new ColorValueConverter())->fromLiteral('#ff0000'), new SassNumber(120, 'deg')],
            [],
        );

        expect($result)->toBeInstanceOf(SassColor::class)
            ->and($result->space)->toBe('rgb')
            ->and($result->channels[0])->toBeCloseTo(0.0)
            ->and($result->channels[1])->toBeCloseTo(255.0)
            ->and($result->channels[2])->toBeCloseTo(0.0)
            ->and($result->alpha)->toBe(1.0)
            ->and((new ValueSerializer())->serialize($result))->toBe('lime');
    });

    it('keeps channel results stable across repeated colors', function () {
        $result = null;

        for ($i = 0; $i <= 4100; $i++) {
            $result = $this->module->call(
                'red',
                [(new ColorValueConverter())->fromLiteral(sprintf('#%06x', $i))],
                [],
            );
        }

        expect($result)->toBeInstanceOf(SassNumber::class)
            ->and($result->value)->toBe(0.0)
            ->and($this->module->call(
                'red',
                [(new ColorValueConverter())->fromLiteral('#112233')],
                [],
            )->value, )->toBe(17.0);
    });

    it('evaluates adjust-color', function () {
        $result = $this->module->call(
            'adjust-color',
            [(new ColorValueConverter())->fromLiteral('#112233')],
            ['blue' => new SassNumber(10)],
        );

        expect($result)->toBeInstanceOf(SassColor::class)
            ->and($result->space)->toBe('rgb')
            ->and($result->channels[0])->toBeCloseTo(17.0)
            ->and($result->channels[1])->toBeCloseTo(34.0)
            ->and($result->channels[2])->toBeCloseTo(61.0)
            ->and($result->alpha)->toBe(1.0)
            ->and((new ValueSerializer())->serialize($result))->toBe('#11223d');
    });

    it('evaluates adjust', function () {
        $result = $this->module->call(
            'adjust',
            [(new ColorValueConverter())->fromLiteral('#112233')],
            ['blue' => new SassNumber(10)],
        );

        expect($result)->toBeInstanceOf(SassColor::class)
            ->and($result->space)->toBe('rgb')
            ->and($result->channels[0])->toBeCloseTo(17.0)
            ->and($result->channels[1])->toBeCloseTo(34.0)
            ->and($result->channels[2])->toBeCloseTo(61.0)
            ->and($result->alpha)->toBe(1.0)
            ->and((new ValueSerializer())->serialize($result))->toBe('#11223d');
    });

    it('evaluates alpha', function () {
        $result = $this->module->call(
            'alpha',
            [(new ColorValueConverter())->fromLiteral('#33669980')],
            [],
        );

        expect($result->value)->toBeCloseTo(0.501961, 0.00001);
    });

    it('evaluates opacity', function () {
        $result = $this->module->call(
            'opacity',
            [(new ColorValueConverter())->fromLiteral('#33669980')],
            [],
        );

        expect($result->value)->toBeCloseTo(0.501961, 0.00001);
    });

    it('evaluates blackness', function () {
        $result = $this->module->call(
            'blackness',
            [(new ColorValueConverter())->fromLiteral('#336699')],
            [],
        );

        expect($result->value)->toBeCloseTo(40.0, 0.001)->and($result->unit)->toBe('%');
    });

    it('evaluates blue', function () {
        $result = $this->module->call(
            'blue',
            [(new ColorValueConverter())->fromLiteral('#336699')],
            [],
        );

        expect($result->value)->toBe(153.0);
    });

    it('evaluates change-color', function () {
        $result = $this->module->call(
            'change-color',
            [(new ColorValueConverter())->fromLiteral('#112233')],
            ['red' => new SassNumber(255)],
        );

        expect($result)->toBeInstanceOf(SassColor::class)
            ->and($result->space)->toBe('rgb')
            ->and($result->channels[0])->toBeCloseTo(255.0)
            ->and($result->channels[1])->toBeCloseTo(34.0)
            ->and($result->channels[2])->toBeCloseTo(51.0)
            ->and($result->alpha)->toBe(1.0)
            ->and((new ValueSerializer())->serialize($result))->toBe('#ff2233');
    });

    it('evaluates change', function () {
        $result = $this->module->call(
            'change',
            [(new ColorValueConverter())->fromLiteral('#112233')],
            ['red' => new SassNumber(255)],
        );

        expect($result)->toBeInstanceOf(SassColor::class)
            ->and($result->space)->toBe('rgb')
            ->and($result->channels[0])->toBeCloseTo(255.0)
            ->and($result->channels[1])->toBeCloseTo(34.0)
            ->and($result->channels[2])->toBeCloseTo(51.0)
            ->and($result->alpha)->toBe(1.0)
            ->and((new ValueSerializer())->serialize($result))->toBe('#ff2233');
    });

    it('evaluates channel', function () {
        $result = $this->module->call(
            'channel',
            [(new ColorValueConverter())->fromLiteral('#336699'), new SassString('red')],
            [],
        );

        expect($result)->toBeInstanceOf(SassNumber::class)->and($result->value)->toBe(51.0);
    });

    it('evaluates channel with srgb space', function () {
        $result = $this->module->call(
            'channel',
            [(new ColorValueConverter())->fromLiteral('#ff0000'), new SassString('red')],
            ['space' => new SassString('srgb')],
        );

        expect($result)->toBeInstanceOf(SassNumber::class)->and($result->value)->toBe(1.0);

        $result = $this->module->call(
            'channel',
            [(new ColorValueConverter())->fromLiteral('#ff0000'), new SassString('red')],
            ['space' => new SassString('rgb')],
        );

        expect($result)->toBeInstanceOf(SassNumber::class)->and($result->value)->toBe(255.0);
    });

    it('evaluates complement', function () {
        $result = $this->module->call(
            'complement',
            [(new ColorValueConverter())->fromLiteral('#ff0000')],
            [],
        );

        expect($result)->toBeInstanceOf(SassColor::class)
            ->and($result->space)->toBe('rgb')
            ->and($result->channels[0])->toBeCloseTo(0.0)
            ->and($result->channels[1])->toBeCloseTo(255.0)
            ->and($result->channels[2])->toBeCloseTo(255.0)
            ->and($result->alpha)->toBe(1.0)
            ->and((new ValueSerializer())->serialize($result))->toBe('aqua');
    });

    it('evaluates darken', function () {
        $result = $this->module->call(
            'darken',
            [(new ColorValueConverter())->fromLiteral('#ffffff'), new SassNumber(20, '%')],
            [],
        );

        expect($result)->toBeInstanceOf(SassColor::class)
            ->and($result->space)->toBe('rgb')
            ->and($result->channels[0])->toBeCloseTo(204.0)
            ->and($result->channels[1])->toBeCloseTo(204.0)
            ->and($result->channels[2])->toBeCloseTo(204.0)
            ->and($result->alpha)->toBe(1.0)
            ->and((new ValueSerializer())->serialize($result))->toBe('#cccccc');
    });

    it('evaluates desaturate', function () {
        $result = $this->module->call(
            'desaturate',
            [(new ColorValueConverter())->fromLiteral('#ff0000'), new SassNumber(100, '%')],
            [],
        );

        expect($result)->toBeInstanceOf(SassColor::class)
            ->and($result->space)->toBe('rgb')
            ->and($result->channels[0])->toBeCloseTo(50.0 * 2.55, 0.001)
            ->and($result->channels[1])->toBeCloseTo(50.0 * 2.55, 0.001)
            ->and($result->channels[2])->toBeCloseTo(50.0 * 2.55, 0.001);
    });

    it('evaluates grayscale', function () {
        $result = $this->module->call(
            'grayscale',
            [(new ColorValueConverter())->fromLiteral('#ff0000')],
            [],
        );

        expect($result)->toBeInstanceOf(SassColor::class)
            ->and($result->space)->toBe('rgb')
            ->and($result->channels[0])->toBeCloseTo(50.0 * 2.55, 0.001)
            ->and($result->channels[1])->toBeCloseTo(50.0 * 2.55, 0.001)
            ->and($result->channels[2])->toBeCloseTo(50.0 * 2.55, 0.001);
    });

    it('evaluates green', function () {
        $result = $this->module->call(
            'green',
            [(new ColorValueConverter())->fromLiteral('#336699')],
            [],
        );

        expect($result->value)->toBe(102.0);
    });

    it('evaluates hsl', function () {
        $result = $this->module->call(
            'hsl',
            [new SassNumber(120), new SassNumber(100, '%'), new SassNumber(50, '%')],
            [],
        );

        expect($result)->toBeInstanceOf(SassColor::class)->and($result->space)->toBe('hsl');
    });

    it('evaluates hsl with missing lightness and normalized hue', function () {
        $result = $this->module->call(
            'hsl',
            [
                new SassList([
                    new SassNumber(480),
                    new SassNumber(50, '%'),
                    new SassString('none'),
                ], 'space'),
            ],
            [],
        );

        expect($result)->toBeInstanceOf(SassColor::class)
            ->and($result->space)->toBe('hsl')
            ->and($result->channels[0])->toBe(120.0)
            ->and($result->channels[1])->toBe(50.0)
            ->and($result->channels[2])->toBe(null);
    });

    it('preserves hsl saturation values above one hundred percent', function () {
        $result = $this->module->call(
            'hsl',
            [new SassNumber(120), new SassNumber(120, '%'), new SassNumber(50, '%')],
            [],
        );

        expect($result)->toBeInstanceOf(SassColor::class)
            ->and($result->space)->toBe('hsl')
            ->and($result->channels[0])->toBe(120.0)
            ->and($result->channels[1])->toBe(120.0)
            ->and($result->channels[2])->toBe(50.0);
    });

    it('evaluates hsla', function () {
        $result = $this->module->call(
            'hsla',
            [
                new SassNumber(240),
                new SassNumber(100, '%'),
                new SassNumber(50, '%'),
                new SassNumber(0.5),
            ],
            [],
        );

        expect($result)->toBeInstanceOf(SassColor::class)->and($result->space)->toBe('hsl');
    });

    it('evaluates hue', function () {
        $result = $this->module->call(
            'hue',
            [(new ColorValueConverter())->fromLiteral('#ff0000')],
            [],
        );

        expect($result->value)->toBe(0.0)->and($result->unit)->toBe('deg');
    });

    it('evaluates ie-hex-str', function () {
        $result = $this->module->call(
            'ie-hex-str',
            [(new ColorValueConverter())->fromLiteral('#33669980')],
            [],
        );

        expect($result)->toBeInstanceOf(SassString::class)->and($result->value)->toBe(
            '#80336699',
        );
    });

    it('evaluates ie-hex-str with fully opaque color', function () {
        $result = $this->module->call(
            'ie-hex-str',
            [(new ColorValueConverter())->fromLiteral('#ff0000')],
            [],
        );

        expect($result)->toBeInstanceOf(SassString::class)->and($result->value)->toBe(
            '#FFFF0000',
        );
    });

    it('evaluates ie-hex-str with fully transparent color', function () {
        $result = $this->module->call(
            'ie-hex-str',
            [(new ColorValueConverter())->fromLiteral('#ff000000')],
            [],
        );

        expect($result)->toBeInstanceOf(SassString::class)->and($result->value)->toBe(
            '#00FF0000',
        );
    });

    it('evaluates invert', function () {
        $result = $this->module->call(
            'invert',
            [(new ColorValueConverter())->fromLiteral('#123456')],
            [],
        );
        expect($result)->toBeInstanceOf(SassColor::class);

        /** @var SassColor $result */
        expect($result->channels[0])->toBeCloseTo(237.0, 1e-10)
            ->and($result->channels[1])->toBeCloseTo(203.0, 1e-10)
            ->and($result->channels[2])->toBeCloseTo(169.0, 1e-10)
            ->and((new ValueSerializer())->serialize($result))->toBe('#edcba9');
    });

    it('evaluates invert in display-p3 space', function () {
        $result = $this->module->call(
            'invert',
            [(new ColorValueConverter())->fromLiteral('#550e0c'), new SassNumber(20, '%')],
            ['space' => new SassString('display-p3')],
        );

        expect($result)->toBeInstanceOf(SassColor::class)
            ->and($result->space)->toBe('rgb')
            ->and($result->channels[0])->toBeCloseTo(40.5857918438 * 2.55, 0.001)
            ->and($result->channels[1])->toBeCloseTo(24.0674867532 * 2.55, 0.001)
            ->and($result->channels[2])->toBeCloseTo(23.306133858 * 2.55, 0.001);
    });

    it('evaluates is-in-gamut', function () {
        $result = $this->module->call(
            'is-in-gamut',
            [(new ColorValueConverter())->fromLiteral('#b37399')],
            [],
        );

        expect($result)->toBeInstanceOf(SassBoolean::class)->and($result->value)->toBeTrue();

        $outOfGamut = $this->module->call(
            'color',
            [new SassList([
                new SassString('srgb'),
                new SassNumber(1.2),
                new SassNumber(0),
                new SassNumber(0),
            ])],
            [],
        );

        $result2 = $this->module->call(
            'is-in-gamut',
            [$outOfGamut],
            [],
        );

        expect($result2)->toBeInstanceOf(SassBoolean::class)->and($result2->value)->toBeFalse();
    });

    it('evaluates is-legacy', function () {
        $result = $this->module->call(
            'is-legacy',
            [(new ColorValueConverter())->fromLiteral('#336699')],
            [],
        );

        expect($result)->toBeInstanceOf(SassBoolean::class)->and($result->value)->toBeTrue();
    });

    it('evaluates is-missing', function () {
        $result = $this->module->call(
            'is-missing',
            [(new ColorValueConverter())->fromLiteral('#336699'), new SassString('red')],
            [],
        );

        expect($result)->toBeInstanceOf(SassBoolean::class)->and($result->value)->toBeFalse();
    });

    it('evaluates is-missing for hue after to-space lch string conversion', function () {
        $lch    = $this->module->call(
            'to-space',
            [(new ColorValueConverter())->fromLiteral('grey'), new SassString('lch')],
            [],
        );
        $result = $this->module->call(
            'is-missing',
            [$lch, new SassString('hue')],
            [],
        );

        expect($result)->toBeInstanceOf(SassBoolean::class)->and($result->value)->toBeTrue();
    });

    it('evaluates is-powerless', function () {
        $result = $this->module->call(
            'is-powerless',
            [(new ColorValueConverter())->fromLiteral('#808080'), new SassString('hue')],
            ['space' => new SassString('hsl')],
        );

        expect($result)->toBeInstanceOf(SassBoolean::class)->and($result->value)->toBeTrue();
    });

    it('evaluates lighten', function () {
        $result = $this->module->call(
            'lighten',
            [(new ColorValueConverter())->fromLiteral('#000000'), new SassNumber(20, '%')],
            [],
        );

        expect($result)->toBeInstanceOf(SassColor::class)
            ->and($result->space)->toBe('rgb')
            ->and($result->channels[0])->toBeCloseTo(51.0)
            ->and($result->channels[1])->toBeCloseTo(51.0)
            ->and($result->channels[2])->toBeCloseTo(51.0)
            ->and($result->alpha)->toBe(1.0)
            ->and((new ValueSerializer())->serialize($result))->toBe('#333333');
    });

    it('evaluates lightness', function () {
        $result = $this->module->call(
            'lightness',
            [(new ColorValueConverter())->fromLiteral('#000000')],
            [],
        );

        expect($result->value)->toBe(0.0)->and($result->unit)->toBe('%');
    });

    it('evaluates mix', function () {
        $result = $this->module->call(
            'mix',
            [
                (new ColorValueConverter())->fromLiteral('#000000'),
                (new ColorValueConverter())->fromLiteral('#ffffff'),
                new SassNumber(50, '%'),
            ],
            [],
        );

        expect($result)->toBeInstanceOf(SassColor::class)
            ->and($result->space)->toBe('rgb')
            ->and($result->channels[0])->toBeCloseTo(127.5, 1e-10)
            ->and($result->channels[1])->toBeCloseTo(127.5, 1e-10)
            ->and($result->channels[2])->toBeCloseTo(127.5, 1e-10);
    });

    it('evaluates mix in rgb with float channel result', function () {
        $result = $this->module->call(
            'mix',
            [
                (new ColorValueConverter())->fromLiteral('#036'),
                (new ColorValueConverter())->fromLiteral('#d2e1dd'),
            ],
            ['method' => new SassString('rgb')],
        );

        expect($result)->toBeInstanceOf(SassColor::class)
            ->and($result->space)->toBe('rgb')
            ->and($result->channels[0])->toBeCloseTo(41.1764705882 * 2.55, 0.001)
            ->and($result->channels[1])->toBeCloseTo(54.1176470588 * 2.55, 0.001)
            ->and($result->channels[2])->toBeCloseTo(63.3333333333 * 2.55, 0.001);
    });

    it('evaluates mix in rec2020 with missing channels preserved', function () {
        $result = $this->module->call(
            'mix',
            [
                $this->module->call(
                    'color',
                    [new SassList([
                        new SassString('rec2020'),
                        new SassNumber(1),
                        new SassNumber(0.7),
                        new SassNumber(0.1),
                    ], 'space')],
                    [],
                ),
                $this->module->call(
                    'color',
                    [new SassList([
                        new SassString('rec2020'),
                        new SassNumber(0.8),
                        new SassString('none'),
                        new SassNumber(0.3),
                    ], 'space')],
                    [],
                ),
            ],
            [
                'weight' => new SassNumber(75, '%'),
                'method' => new SassString('rec2020'),
            ],
        );

        expect($result)->toBeInstanceOf(SassColor::class)
            ->and($result->space)->toBe('rec2020');
    });

    it('evaluates mix in oklch with longer hue interpolation', function () {
        $result = $this->module->call(
            'mix',
            [
                $this->module->call(
                    'oklch',
                    [new SassList([
                        new SassNumber(80, '%'),
                        new SassNumber(20, '%'),
                        new SassNumber(0, 'deg'),
                    ])],
                    [],
                ),
                $this->module->call(
                    'oklch',
                    [new SassList([
                        new SassNumber(50, '%'),
                        new SassNumber(10, '%'),
                        new SassNumber(120, 'deg'),
                    ])],
                    [],
                ),
            ],
            [
                'method' => new SassString('oklch longer hue'),
            ],
        );

        expect($result)->toBeInstanceOf(SassColor::class)
            ->and($result->space)->toBe('oklch');
    });

    it('evaluates mix in oklch with increasing and decreasing hue interpolation', function () {
        $increasing = $this->module->call(
            'mix',
            [
                $this->module->call(
                    'oklch',
                    [new SassList([
                        new SassNumber(80, '%'),
                        new SassNumber(20, '%'),
                        new SassNumber(300, 'deg'),
                    ])],
                    [],
                ),
                $this->module->call(
                    'oklch',
                    [new SassList([
                        new SassNumber(50, '%'),
                        new SassNumber(10, '%'),
                        new SassNumber(120, 'deg'),
                    ])],
                    [],
                ),
            ],
            [
                'method' => new SassString('oklch increasing hue'),
            ],
        );

        $decreasing = $this->module->call(
            'mix',
            [
                $this->module->call(
                    'oklch',
                    [new SassList([
                        new SassNumber(80, '%'),
                        new SassNumber(20, '%'),
                        new SassNumber(300, 'deg'),
                    ])],
                    [],
                ),
                $this->module->call(
                    'oklch',
                    [new SassList([
                        new SassNumber(50, '%'),
                        new SassNumber(10, '%'),
                        new SassNumber(120, 'deg'),
                    ])],
                    [],
                ),
            ],
            [
                'method' => new SassString('oklch decreasing hue'),
            ],
        );

        expect($increasing)->toBeInstanceOf(SassColor::class)
            ->and($increasing->space)->toBe('oklch')
            ->and($increasing->channels[2])->toBe(30.0)
            ->and($decreasing)->toBeInstanceOf(SassColor::class)
            ->and($decreasing->space)->toBe('oklch')
            ->and($decreasing->channels[2])->toBe(210.0);
    });

    it('evaluates mix in oklch with missing channels preserved', function () {
        $missingHue = $this->module->call(
            'mix',
            [
                $this->module->call(
                    'oklch',
                    [new SassList([
                        new SassNumber(80, '%'),
                        new SassNumber(20, '%'),
                        new SassString('none'),
                    ], 'space')],
                    [],
                ),
                $this->module->call(
                    'oklch',
                    [new SassList([
                        new SassNumber(50, '%'),
                        new SassNumber(10, '%'),
                        new SassNumber(120, 'deg'),
                    ])],
                    [],
                ),
            ],
            ['method' => new SassString('oklch')],
        );

        $missingChroma = $this->module->call(
            'mix',
            [
                $this->module->call(
                    'oklch',
                    [new SassList([
                        new SassNumber(80, '%'),
                        new SassString('none'),
                        new SassNumber(0, 'deg'),
                    ], 'space')],
                    [],
                ),
                $this->module->call(
                    'oklch',
                    [new SassList([
                        new SassNumber(50, '%'),
                        new SassNumber(10, '%'),
                        new SassNumber(120, 'deg'),
                    ])],
                    [],
                ),
            ],
            ['method' => new SassString('oklch')],
        );

        expect($missingHue)->toBeInstanceOf(SassColor::class)->and($missingHue->space)->toBe(
            'oklch',
        )
            ->and($missingChroma)->toBeInstanceOf(SassColor::class)->and(
                $missingChroma->space,
            )->toBe(
                'oklch',
            );
    });

    it('evaluates opacify', function () {
        $result = $this->module->call(
            'opacify',
            [(new ColorValueConverter())->fromLiteral('#11223380'), new SassNumber(0.2)],
            [],
        );

        expect($result)->toBeInstanceOf(SassColor::class)
            ->and($result->space)->toBe('rgb')
            ->and($result->channels[0])->toBe(17.0)
            ->and($result->channels[1])->toBe(34.0)
            ->and($result->channels[2])->toBe(51.0)
            ->and($result->alpha)->toBeCloseTo(0.7019607843, 0.0000000001);
    });

    it('evaluates fade-in alias', function () {
        $result = $this->module->call(
            'fade-in',
            [(new ColorValueConverter())->fromLiteral('#11223380'), new SassNumber(0.2)],
            [],
        );

        expect($result)->toBeInstanceOf(SassColor::class)
            ->and($result->space)->toBe('rgb')
            ->and($result->channels[0])->toBe(17.0)
            ->and($result->channels[1])->toBe(34.0)
            ->and($result->channels[2])->toBe(51.0)
            ->and($result->alpha)->toBeCloseTo(0.7019607843, 0.0000000001);
    });

    it('evaluates red', function () {
        $result = $this->module->call(
            'red',
            [(new ColorValueConverter())->fromLiteral('#336699')],
            [],
        );

        expect($result)->toBeInstanceOf(SassNumber::class)->and($result->value)->toBe(51.0);
    });

    it('evaluates rgb', function () {
        $result = $this->module->call(
            'rgb',
            [new SassNumber(255), new SassNumber(0), new SassNumber(0)],
            [],
        );

        expect($result)->toBeInstanceOf(SassColor::class)->and($result->space)->toBe('rgb');
    });

    it(
        'evaluates rgb with a color and full alpha while preserving data and its literal output',
        function () {
            $result = $this->module->call(
                'rgb',
                [(new ColorValueConverter())->fromLiteral('#112233'), new SassNumber(1)],
                [],
            );
            expect($result)->toBeInstanceOf(SassColor::class);

            /** @var SassColor $result */
            expect($result->space)->toBe('rgb')
                ->and($result->channels)->toBe([17.0, 34.0, 51.0])
                ->and($result->alpha)->toBe(1.0)
                ->and((new ValueSerializer())->serialize($result))->toBe('#112233');
        },
    );

    it('rejects a non-color before attempting rgb conversion', function () {
        expect(fn() => $this->module->call(
            'rgb',
            [
                new SassString('definitely-not-a-color'),
                new SassNumber(0.5),
            ],
            [],
        ), )
            ->toThrow(MissingFunctionArgumentsException::class);
    });

    it('evaluates rgba', function () {
        $result = $this->module->call(
            'rgba',
            [(new ColorValueConverter())->fromLiteral('#ff0000'), new SassNumber(0.5)],
            [],
        );

        expect($result)->toBeInstanceOf(SassColor::class)
            ->and($result->space)->toBe('rgb')
            ->and($result->channels[0])->toBe(255.0)
            ->and($result->channels[1])->toBe(0.0)
            ->and($result->channels[2])->toBe(0.0)
            ->and($result->alpha)->toBe(0.5);
    });

    it('defers rgba relative color syntax to css emission', function () {
        $result = $this->module->call(
            'rgba',
            [new SassString('from')],
            [],
        );

        expect($result)->toBeInstanceOf(SassCssFunction::class)
            ->and((new ValueSerializer())->serialize($result))->toBe('rgba(from)');
    });

    it('evaluates rgba with four channel arguments', function () {
        $result = $this->module->call(
            'rgba',
            [
                new SassNumber(255),
                new SassNumber(0),
                new SassNumber(0),
                new SassNumber(0.5),
            ],
            [],
        );

        expect($result)->toBeInstanceOf(SassColor::class)
            ->and($result->space)->toBe('rgb')
            ->and($result->alpha)->toBe(0.5);
    });

    it(
        'evaluates rgba with four channel arguments and full alpha as an rgb color',
        function () {
            $result = $this->module->call(
                'rgba',
                [
                    new SassNumber(17),
                    new SassNumber(34),
                    new SassNumber(51),
                    new SassNumber(1),
                ],
                [],
            );

            expect($result)->toBeInstanceOf(SassColor::class)
                ->and($result->space)->toBe('rgb')
                ->and($result->channels[0])->toBe(17.0)
                ->and($result->channels[1])->toBe(34.0)
                ->and($result->channels[2])->toBe(51.0);
        },
    );

    it('rejects a non-color in the color and alpha overload', function () {
        expect(fn() => $this->module->call(
            'rgba',
            [
                new SassString('definitely-not-a-color'),
                new SassNumber(0.5),
            ],
            [],
        ), )
            ->toThrow(MissingFunctionArgumentsException::class);
    });

    it('evaluates rgba with three channel arguments as an rgb color', function () {
        $result = $this->module->call(
            'rgba',
            [new SassNumber(255), new SassNumber(0), new SassNumber(0)],
            [],
        );

        expect($result)->toBeInstanceOf(SassColor::class)
            ->and($result->space)->toBe('rgb')
            ->and($result->channels)->toBe([255.0, 0.0, 0.0]);
    });

    it('evaluates same', function () {
        $result = $this->module->call(
            'same',
            [
                (new ColorValueConverter())->fromLiteral('#ff0000'),
                (new ColorValueConverter())->fromLiteral('#ff0000'),
            ],
            [],
        );

        expect($result)->toBeInstanceOf(SassBoolean::class)->and($result->value)->toBeTrue();
    });

    it('evaluates same with color.to-space() oklch result', function () {
        $oklch  = $this->module->call(
            'to-space',
            [(new ColorValueConverter())->fromLiteral('#036'), new SassString('oklch')],
            [],
        );
        $result = $this->module->call(
            'same',
            [(new ColorValueConverter())->fromLiteral('#036'), $oklch],
            [],
        );

        expect($result)->toBeInstanceOf(SassBoolean::class)->and($result->value)->toBeTrue();
    });

    it('evaluates saturation', function () {
        $result = $this->module->call(
            'saturation',
            [(new ColorValueConverter())->fromLiteral('#ff0000')],
            [],
        );

        expect($result->value)->toBe(100.0)->and($result->unit)->toBe('%');
    });

    it('evaluates scale-color', function () {
        $result = $this->module->call(
            'scale-color',
            [(new ColorValueConverter())->fromLiteral('#000000')],
            ['red' => new SassNumber(50, '%')],
        );

        expect($result)->toBeInstanceOf(SassColor::class)
            ->and($result->space)->toBe('rgb')
            ->and($result->channels[0])->toBeCloseTo(50.0 * 2.55, 0.001)
            ->and($result->channels[1])->toBe(0.0 * 2.55)
            ->and($result->channels[2])->toBe(0.0 * 2.55);
    });

    it('evaluates scale', function () {
        $result = $this->module->call(
            'scale',
            [(new ColorValueConverter())->fromLiteral('#000000')],
            ['red' => new SassNumber(50, '%')],
        );

        expect($result)->toBeInstanceOf(SassColor::class)
            ->and($result->space)->toBe('rgb')
            ->and($result->channels[0])->toBeCloseTo(50.0 * 2.55, 0.001)
            ->and($result->channels[1])->toBe(0.0 * 2.55)
            ->and($result->channels[2])->toBe(0.0 * 2.55);
    });

    it('evaluates scale with float rgb channels', function () {
        $result = $this->module->call(
            'scale',
            [(new ColorValueConverter())->fromLiteral('#6b717f')],
            ['red' => new SassNumber(15, '%')],
        );

        expect($result)->toBeInstanceOf(SassColor::class)
            ->and($result->space)->toBe('rgb')
            ->and($result->channels[0])->toBeCloseTo(50.6666666667 * 2.55, 0.001)
            ->and($result->channels[1])->toBeCloseTo(44.3137254902 * 2.55, 0.001)
            ->and($result->channels[2])->toBeCloseTo(49.8039215686 * 2.55, 0.001);
    });

    it('evaluates scale in oklch space and returns oklch for native color', function () {
        $result = $this->module->call(
            'scale',
            [
                $this->module->call(
                    'oklch',
                    [new SassList([
                        new SassNumber(80, '%'),
                        new SassNumber(20, '%'),
                        new SassNumber(120, 'deg'),
                    ])],
                    [],
                ),
            ],
            [
                'chroma' => new SassNumber(50, '%'),
                'alpha' => new SassNumber(-40, '%'),
            ],
        );

        expect($result)->toBeInstanceOf(SassColor::class)
            ->and($result->space)->toBe('oklch')
            ->and($result->channels[0])->toBe(80.0 / 100.0)
            ->and($result->channels[1])->toBeCloseTo(0.24, 0.000000001)
            ->and($result->channels[2])->toBe(120.0)
            ->and($result->alpha)->toBe(0.6);
    });

    it('evaluates space for rgb hsl and xyz generic colors', function () {
        expect($this->module->call(
            'space',
            [(new ColorValueConverter())->fromLiteral('#036')],
            [],
        )->value, )->toBe('rgb')
            ->and($this->module->call('space', [
                $this->module->call(
                    'hsl',
                    [
                        new SassNumber(120, 'deg'),
                        new SassNumber(40, '%'),
                        new SassNumber(50, '%'),
                    ],
                    [],
                ),
            ], [])->value)->toBe('hsl')
            ->and($this->module->call('space', [
                $this->module->call(
                    'color',
                    [new SassList([
                        new SassString('xyz-d65'),
                        new SassNumber(0.1),
                        new SassNumber(0.2),
                        new SassNumber(0.3),
                    ], 'space')],
                    [],
                ),
            ], [])->value)->toBe('xyz');
    });

    it('returns local-minde gamut mapping in original oklch space', function () {
        $result = $this->module->call(
            'to-gamut',
            [
                $this->module->call(
                    'oklch',
                    [new SassList([
                        new SassNumber(60, '%'),
                        new SassNumber(70, '%'),
                        new SassNumber(20, 'deg'),
                    ])],
                    [],
                ),
                new SassString('rgb'),
                new SassString('local-minde'),
            ],
            [],
        );

        expect($result)->toBeInstanceOf(SassColor::class)
            ->and($result->space)->toBe('oklch');
    });

    it('returns unchanged color when already in rgb gamut', function () {
        $result = $this->module->call(
            'to-gamut',
            [(new ColorValueConverter())->fromLiteral('#036')],
            ['method' => new SassString('local-minde')],
        );

        expect($result)->toBeInstanceOf(SassColor::class)
            ->and((new ValueSerializer())->serialize($result))->toBe('#036');
    });

    it('returns clip gamut mapping in original oklch space', function () {
        $result = $this->module->call(
            'to-gamut',
            [
                $this->module->call(
                    'oklch',
                    [new SassList([
                        new SassNumber(60, '%'),
                        new SassNumber(70, '%'),
                        new SassNumber(20, 'deg'),
                    ])],
                    [],
                ),
                new SassString('rgb'),
                new SassString('clip'),
            ],
            [],
        );

        expect($result)->toBeInstanceOf(SassColor::class)
            ->and($result->space)->toBe('oklch');
    });

    it('evaluates to-space', function () {
        $result = $this->module->call(
            'to-space',
            [(new ColorValueConverter())->fromLiteral('#336699'), new SassString('hsl')],
            [],
        );

        expect($result)->toBeInstanceOf(SassColor::class)
            ->and($result->space)->toBe('hsl')
            ->and($result->channels[0])->toBe(210.0)
            ->and($result->channels[1])->toBeCloseTo(50.0, 1e-10)
            ->and($result->channels[2])->toBeCloseTo(40.0, 1e-10);
    });

    it('evaluates to-space for display-p3', function () {
        $result = $this->module->call(
            'to-space',
            [(new ColorValueConverter())->fromLiteral('#036'), new SassString('display-p3')],
            [],
        );

        expect($result)->toBeInstanceOf(SassColor::class)
            ->and($result->space)->toBe('display-p3');
    });

    it('evaluates to-space for srgb-linear', function () {
        $result = $this->module->call(
            'to-space',
            [
                (new ColorValueConverter())->fromLiteral('#336699'),
                new SassString('srgb-linear'),
            ],
            [],
        );

        expect($result)->toBeInstanceOf(SassColor::class)
            ->and($result->space)->toBe('srgb-linear');
    });

    it('evaluates to-space for srgb', function () {
        $result = $this->module->call(
            'to-space',
            [(new ColorValueConverter())->fromLiteral('#336699'), new SassString('srgb')],
            [],
        );

        expect($result)->toBeInstanceOf(SassColor::class)
            ->and($result->space)->toBe('srgb');
    });

    it('evaluates to-space from oklab to rgb with float channels', function () {
        $result = $this->module->call(
            'to-space',
            [
                $this->module->call(
                    'oklab',
                    [new SassList([
                        new SassNumber(44, '%'),
                        new SassNumber(0.09),
                        new SassNumber(-0.13),
                    ])],
                    [],
                ),
                new SassString('rgb'),
            ],
            [],
        );

        expect($result)->toBeInstanceOf(SassColor::class)
            ->and($result->space)->toBe('rgb')
            ->and($result->channels[0])->toBeCloseTo(40.4442708005 * 2.55, 0.001)
            ->and($result->channels[1])->toBeCloseTo(19.9893384239 * 2.55, 0.001)
            ->and($result->channels[2])->toBeCloseTo(59.1522440124 * 2.55, 0.001);
    });

    it('evaluates to-space to oklab with percentage lightness', function () {
        $result = $this->module->call(
            'to-space',
            [(new ColorValueConverter())->fromLiteral('#336699'), new SassString('oklab')],
            [],
        );

        expect($result)->toBeInstanceOf(SassColor::class)
            ->and($result->space)->toBe('oklab')
            ->and($result->channels[0])->toBeCloseTo(49.9314455845 / 100.0, 0.000000001);
    });

    it('preserves missing lightness when converting lch to oklch', function () {
        $result = $this->module->call(
            'to-space',
            [
                $this->module->call(
                    'lch',
                    [new SassList([
                        new SassString('none'),
                        new SassNumber(10, '%'),
                        new SassNumber(30, 'deg'),
                    ], 'space')],
                    [],
                ),
                new SassString('oklch'),
            ],
            [],
        );

        expect($result)->toBeInstanceOf(SassColor::class)
            ->and($result->space)->toBe('oklch')
            ->and($result->channels[0])->toBeNull();
    });

    it('preserves missing lightness when converting oklch to lch', function () {
        $result = $this->module->call(
            'to-space',
            [
                $this->module->call(
                    'oklch',
                    [new SassList([
                        new SassString('none'),
                        new SassNumber(0.2),
                        new SassNumber(120, 'deg'),
                    ], 'space')],
                    [],
                ),
                new SassString('lch'),
            ],
            [],
        );

        expect($result)->toBeInstanceOf(SassColor::class)->and($result->space)->toBe('lch');
    });

    it(
        'keeps complete modern constructor fields independently of output arguments',
        function (
            string $name,
            array $arguments,
            string $space,
            array $channels,
            ?float $alpha,
        ) {
            $result = $this->module->call(
                $name,
                [new SassList($arguments, 'space')],
                [],
            );

            expect($result)->toBeInstanceOf(SassColor::class);

            /** @var SassColor $result */
            expect($result->space)->toBe($space)
                ->and($result->channels)->toBe($channels)
                ->and($result->alpha)->toBe($alpha)
                ->and((new ValueSerializer())->serialize($result))->toStartWith($name . '(');
        },
    )->with([
        [
            'lab',
            [
                new SassNumber(120, '%'),
                new SassString('none'),
                new SassNumber(20),
                new SassString('/'),
                new SassNumber(0.9999995),
            ],
            'lab',
            [100.0, null, 20.0],
            0.9999995,
        ],
        [
            'lch',
            [
                new SassString('none'),
                new SassNumber(-10),
                new SassNumber(-0.5, 'turn'),
                new SassString('/'),
                new SassString('none'),
            ],
            'lch',
            [null, 0.0, 180.0],
            null,
        ],
        [
            'oklab',
            [new SassNumber(0.5), new SassNumber(10, '%'), new SassNumber(-20, '%')],
            'oklab',
            [0.5, 0.04, -0.08],
            1.0,
        ],
        [
            'oklch',
            [
                new SassNumber(120, '%'),
                new SassNumber(10, '%'),
                new SassNumber(500, 'grad'),
                new SassString('/'),
                new SassNumber(70, '%'),
            ],
            'oklch',
            [1.0, 0.04, 90.0],
            0.7,
        ],
        [
            'oklch',
            [
                new SassString('none'),
                new SassString('none'),
                new SassString('none'),
                new SassString('/'),
                new SassString('none'),
            ],
            'oklch',
            [null, null, null],
            null,
        ],
        [
            'color',
            [
                new SassString('display-p3'),
                new SassNumber(120, '%'),
                new SassNumber(-10, '%'),
                new SassString('none'),
                new SassString('/'),
                new SassNumber(0.9999995),
            ],
            'display-p3',
            [1.2, -0.1, null],
            0.9999995,
        ],
        [
            'color',
            [
                new SassString('XYZ-D65'),
                new SassNumber(0.1),
                new SassString('none'),
                new SassNumber(0.3),
                new SassString('/'),
                new SassString('none'),
            ],
            'xyz',
            [0.1, null, 0.3],
            null,
        ],
    ]);

    it(
        'keeps unresolved modern constructor arguments at the css boundary',
        function (string $name) {
            $channel = new SassCssFunction('var', [new SassString('--channels')]);
            $value = $this->module->call(
                $name,
                [$channel],
                [],
            );

            expect($value)->toBeInstanceOf(SassCssFunction::class)
                ->and((new ValueSerializer())->serialize($value))->toBe(
                    $name . '(var(--channels))',
                );
        },
    )->with(['lab', 'lch', 'oklab', 'oklch', 'color']);

    it('clamps negative chroma in lch and oklch constructors', function () {
        $lch = $this->module->call(
            'lch',
            [new SassList([
                new SassNumber(50, '%'),
                new SassNumber(-10),
                new SassNumber(30, 'deg'),
            ], 'space')],
            [],
        );

        $oklch = $this->module->call(
            'oklch',
            [new SassList([
                new SassNumber(50, '%'),
                new SassNumber(-0.2),
                new SassNumber(30, 'deg'),
            ], 'space')],
            [],
        );

        expect($lch)->toBeInstanceOf(SassColor::class)
            ->and($lch->space)->toBe('lch')
            ->and($lch->channels[1])->toBe(0.0)
            ->and($oklch)->toBeInstanceOf(SassColor::class)
            ->and($oklch->space)->toBe('oklch')
            ->and($oklch->channels[1])->toBe(0.0);
    });

    it('returns same generic color space unchanged to preserve missing channels', function () {
        $result = $this->module->call(
            'to-space',
            [
                $this->module->call(
                    'color',
                    [new SassList([
                        new SassString('rec2020'),
                        new SassNumber(1),
                        new SassString('none'),
                        new SassNumber(0.3),
                    ], 'space')],
                    [],
                ),
                new SassString('rec2020'),
            ],
            [],
        );

        expect($result)->toBeInstanceOf(SassColor::class)->and($result->space)->toBe('rec2020');
    });

    it('evaluates transparentize', function () {
        $result = $this->module->call(
            'transparentize',
            [(new ColorValueConverter())->fromLiteral('#112233cc'), new SassNumber(0.2)],
            [],
        );

        expect($result)->toBeInstanceOf(SassColor::class)
            ->and($result->space)->toBe('rgb')
            ->and($result->channels[0])->toBe(17.0)
            ->and($result->channels[1])->toBe(34.0)
            ->and($result->channels[2])->toBe(51.0)
            ->and($result->alpha)->toBeCloseTo(0.6, 0.0000000001);
    });

    it('evaluates fade-out alias', function () {
        $result = $this->module->call(
            'fade-out',
            [(new ColorValueConverter())->fromLiteral('#112233cc'), new SassNumber(0.2)],
            [],
        );

        expect($result)->toBeInstanceOf(SassColor::class)
            ->and($result->space)->toBe('rgb')
            ->and($result->channels[0])->toBe(17.0)
            ->and($result->channels[1])->toBe(34.0)
            ->and($result->channels[2])->toBe(51.0)
            ->and($result->alpha)->toBeCloseTo(0.6, 0.0000000001);
    });

    it('evaluates whiteness', function () {
        $result = $this->module->call(
            'whiteness',
            [(new ColorValueConverter())->fromLiteral('#336699')],
            [],
        );

        expect($result->value)->toBeCloseTo(20.0, 0.001)->and($result->unit)->toBe('%');
    });

    describe('non-legacy color space support', function () {
        it('adjusts lab() channels natively', function () {
            $lab    = $this->module->call(
                'lab',
                [
                    new SassList([
                        new SassNumber(40, '%'),
                        new SassNumber(30),
                        new SassNumber(40),
                    ]),
                ],
                [],
            );
            $result = $this->module->call(
                'adjust',
                [$lab],
                [
                    'lightness' => new SassNumber(10, '%'),
                    'a'		 => new SassNumber(-20),
                ],
            );

            expect($result)->toBeInstanceOf(SassColor::class)
                ->and($result->space)->toBe('lab')
                ->and($result->channels[0])->toBe(50.0)
                ->and($result->channels[1])->toBe(10.0)
                ->and($result->channels[2])->toBe(40.0);
        });

        it('changes color(srgb) channels in 0-1 range', function () {
            $srgb = $this->module->call(
                'color',
                [new SassList([
                    new SassString('srgb'),
                    new SassNumber(0),
                    new SassNumber(0.2),
                    new SassNumber(0.4),
                ])],
                [],
            );

            $result = $this->module->call(
                'change',
                [$srgb],
                [
                    'red'  => new SassNumber(0.8),
                    'blue' => new SassNumber(0.1),
                ],
            );

            expect($result)->toBeInstanceOf(SassColor::class)
                ->and($result->space)->toBe('srgb')
                ->and($result->channels[0])->toBe(0.8)
                ->and($result->channels[1])->toBe(0.2)
                ->and($result->channels[2])->toBe(0.1);
        });

        it('computes complement of oklch() natively', function () {
            $oklch = $this->module->call(
                'oklch',
                [new SassList([
                    new SassNumber(50, '%'),
                    new SassNumber(0.12),
                    new SassNumber(70, 'deg'),
                ])],
                [],
            );

            $result = $this->module->call(
                'complement',
                [$oklch, new SassString('oklch')],
                [],
            );

            expect($result)->toBeInstanceOf(SassColor::class)
                ->and($result->space)->toBe('oklch')
                ->and($result->channels[0])->toBe(50.0 / 100.0)
                ->and($result->channels[1])->toBe(0.12)
                ->and($result->channels[2])->toBe(250.0);
        });

        it('grayscales oklch() by zeroing chroma', function () {
            $oklch = $this->module->call(
                'oklch',
                [new SassList([
                    new SassNumber(50, '%'),
                    new SassNumber(80, '%'),
                    new SassNumber(270, 'deg'),
                ])],
                [],
            );

            $result = $this->module->call(
                'grayscale',
                [$oklch],
                [],
            );

            expect($result)->toBeInstanceOf(SassColor::class)
                ->and($result->space)->toBe('oklch')
                ->and($result->channels[0])->toBe(50.0 / 100.0)
                ->and($result->channels[1])->toBe(0.0)
                ->and($result->channels[2])->toBe(270.0);
        });
    });

    it('rejects duplicate color inputs and non-string channel names', function () {
        $color = new SassColor('rgb', [1.0, 2.0, 3.0]);

        expect(fn() => $this->module->call('change', [$color], ['color' => $color]))
            ->toThrow(\Bugo\SCSS\Exceptions\DuplicateArgumentException::class)
            ->and(fn() => $this->module->call('channel', [$color, new SassNumber(1)], []))
            ->toThrow(\Bugo\SCSS\Exceptions\InvalidArgumentTypeException::class);
    });
});
