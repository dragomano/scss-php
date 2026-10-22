<?php

declare(strict_types=1);

use Bugo\SCSS\Builtins\Color\ColorModuleFactory;
use Bugo\SCSS\Builtins\Color\Support\ColorModuleContext;
use Bugo\SCSS\Exceptions\InvalidColorChannelsException;
use Bugo\SCSS\Exceptions\MissingFunctionArgumentsException;
use Bugo\SCSS\Exceptions\UnknownColorChannelException;
use Bugo\SCSS\Exceptions\UnsupportedColorSpaceException;
use Bugo\SCSS\Nodes\AstNode;
use Bugo\SCSS\Nodes\ColorNode;
use Bugo\SCSS\Nodes\FunctionNode;
use Bugo\SCSS\Nodes\ListNode;
use Bugo\SCSS\Nodes\NumberNode;
use Bugo\SCSS\Nodes\StringNode;
use Bugo\SCSS\Runtime\BuiltinCallContext;
use Bugo\SCSS\Runtime\ColorFunctionValue;
use Bugo\SCSS\Values\SassColor;
use Bugo\SCSS\Values\ValueFactory;

use const NAN as FLOAT_NAN;

describe('ColorFunctionEvaluator', function () {
    beforeEach(function () {
        $context = new ColorModuleContext(
            errorCtx: static fn(string $function): string => $function,
            isGlobalBuiltinCall: static fn(): bool => false,
            warn: static function (?BuiltinCallContext $callContext, string $message): void {
                $callContext?->warn($message);
            },
        );

        $this->evaluator = (new ColorModuleFactory())->create($context)->functions;
    });

    it('normalizes NaN modifier channels without changing raw ready color construction', function () {
        $result = $this->evaluator->changeColor(
            [new FunctionNode('lab', [new NumberNode(50, '%'), new NumberNode(10), new NumberNode(0)])],
            ['a' => new NumberNode(FLOAT_NAN)],
        );

        $raw = new SassColor('lab', [50.0, FLOAT_NAN, 0.0], 1.0);

        expect($result)->toBeInstanceOf(ColorFunctionValue::class)
            ->and($result->originChannels)->toBe([50.0, 0.0, 0.0])
            ->and($raw->channels[1])->toBeNan();
    });

    it('falls back to adjust-color for non-legacy hue and alpha adjustments', function () {
        $oklch = new FunctionNode('oklch', [new NumberNode(50, '%'), new NumberNode(0.12), new NumberNode(70, 'deg')]);

        $withAlpha = new FunctionNode('oklch', [new ListNode([
            new NumberNode(50, '%'),
            new NumberNode(0.12),
            new NumberNode(70, 'deg'),
            new StringNode('/'),
            new NumberNode(0.5),
        ], 'space')]);

        $adjustedHue   = $this->evaluator->adjustHue([$oklch, new NumberNode(45, 'deg')], null);
        $adjustedAlpha = $this->evaluator->adjustAlphaChannel([$withAlpha, new NumberNode(0.2)], 1, 'fade-in', null);

        expect($adjustedHue)->toBeInstanceOf(FunctionNode::class)
            ->and($adjustedHue->name)->toBe('oklch')
            ->and($adjustedAlpha)->toBeInstanceOf(FunctionNode::class)
            ->and($adjustedAlpha->name)->toBe('oklch');
    });

    it('applies whiteness adjustments to legacy colors through an hwb round trip', function () {
        $result = $this->evaluator->adjustColorChannelByPercent(
            [new ColorNode('#112233'), new NumberNode(10, '%')],
            'whiteness',
            1,
            'whiteness',
        );

        expect($result)->toBeInstanceOf(FunctionNode::class)
            ->and($result->name)->toBe('rgb');
    });

    it('reuses origin srgb channels when adjusting whiteness of hsl colors converted from hwb', function () {
        $hslFromHwb = new ColorFunctionValue(
            new FunctionNode('hsl', [new ListNode([
                new NumberNode(200),
                new NumberNode(50, '%'),
                new NumberNode(40, '%'),
            ], 'space')]),
            'hwb',
            [210.0, 20.0, 40.0],
            1.0,
            [0.2, 0.4, 0.6],
        );

        $result = $this->evaluator->adjustColorChannelByPercent(
            [$hslFromHwb, new NumberNode(10, '%')],
            'whiteness',
            1,
            'whiteness',
        );

        expect($result)->toBeInstanceOf(FunctionNode::class)
            ->and($result->name)->toBe('hsl')
            ->and($result->arguments)->toHaveCount(3);
    });

    it('changes computed native channels even when the output has another color space', function (string $space, array $channels, string $channel, float $amount, string $readSpace, array $expected) {
        $input  = new ColorFunctionValue(new FunctionNode('calc', []), $space, $channels, 0.7);
        $result = (new ValueFactory())->fromAst($this->evaluator->changeColor([$input], [$channel => new NumberNode($amount)]));

        expect($result)->toBeInstanceOf(SassColor::class);
        /** @var SassColor $result */
        $result = $result->toSpace($readSpace);
        expect($result->channels[0])->toBeCloseTo($expected[0])
            ->and($result->channels[1])->toBeCloseTo($expected[1])
            ->and($result->channels[2])->toBeCloseTo($expected[2])
            ->and($result->alpha)->toBe(0.7)
            ->and($input->originChannels)->toBe($channels);
    })->with([
        ['hwb', [210.0, 20.0, 40.0], 'hue', 220.0, 'hwb', [220.0, 20.0, 40.0]],
        ['rgb', [10.5, 20.25, 30.75], 'red', 40.5, 'rgb', [40.5, 20.25, 30.75]],
        ['XYZ-D65', [0.2, 0.3, 0.4], 'x', 0.5, 'xyz', [0.5, 0.3, 0.4]],
    ]);

    it('reads alpha from ordinary comma rgba arguments', function () {
        $input  = new FunctionNode('rgba', [new NumberNode(10), new NumberNode(20), new NumberNode(30), new NumberNode(0.25)]);
        $result = (new ValueFactory())->fromAst($this->evaluator->changeColor([$input], ['red' => new NumberNode(40)]));

        expect($result)->toBeInstanceOf(SassColor::class);
        /** @var SassColor $result */
        expect($result->channels)->toBe([40.0, 20.0, 30.0])
            ->and($result->alpha)->toBe(0.25);
    });

    it('inverts rgb colors through hwb at full and partial weights', function (float $weight, array $expected) {
        $result = (new ValueFactory())->fromAst($this->evaluator->invert([new ColorNode('#336699'), new NumberNode($weight, '%')], ['space' => new StringNode('hwb')]));

        expect($result)->toBeInstanceOf(SassColor::class);
        /** @var SassColor $result */
        expect($result->channels[0])->toBeCloseTo($expected[0])
            ->and($result->channels[1])->toBeCloseTo($expected[1])
            ->and($result->channels[2])->toBeCloseTo($expected[2]);
    })->with([
        [100.0, [204.0, 153.0, 102.0]],
        [50.0, [76.5, 178.5, 76.5]],
    ]);

    it('grayscales non-srgb colors while preserving their color space', function () {
        $displayP3 = new FunctionNode('color', [new ListNode([
            new StringNode('display-p3'),
            new NumberNode(0.4),
            new NumberNode(0.2),
            new NumberNode(0.6),
        ], 'space')]);

        $result = $this->evaluator->grayscale([$displayP3]);

        expect($result)->toBeInstanceOf(FunctionNode::class)
            ->and($result->name)->toBe('color');

        /** @var FunctionNode $result */
        $channels = $result->arguments[0];

        expect($channels)->toBeInstanceOf(ListNode::class)
            ->and($channels->items[0]->value)->toBe('display-p3')
            ->and($channels->items[1]->value)->toBeCloseTo(0.3331712936, 0.0000001)
            ->and($channels->items[2]->value)->toBeCloseTo(0.3331712936, 0.0000001)
            ->and($channels->items[3]->value)->toBeCloseTo(0.3331712936, 0.0000001);
    });

    it('mixes hsl colors when the right hue is missing', function () {
        $result = $this->evaluator->mix([
            new FunctionNode('hsl', [
                new NumberNode(120, 'deg'),
                new NumberNode(40, '%'),
                new NumberNode(50, '%'),
            ]),
            new FunctionNode('hsl', [new ListNode([
                new StringNode('none'),
                new NumberNode(60, '%'),
                new NumberNode(40, '%'),
            ], 'space')]),
        ], [
            'method' => new StringNode('hsl'),
        ]);

        expect($result)->toBeInstanceOf(FunctionNode::class)
            ->and($result->name)->toBe('hsl');
    });

    it('falls back from hsl-space mixing when colors cannot expose hsl channels with missing values', function () {
        $result = $this->evaluator->mix([
            new FunctionNode('color', [new ListNode([
                new StringNode('display-p3'),
                new NumberNode(0.4),
                new NumberNode(0.2),
                new NumberNode(0.6),
            ], 'space')]),
            new ColorNode('#000'),
        ], [
            'method' => new StringNode('hsl'),
        ]);

        expect($result)->toBeInstanceOf(FunctionNode::class)
            ->and($result->name)->toBe('color');
    });

    it('changes native lab colors through the public changeColor api', function () {
        $lab = new FunctionNode('lab', [new NumberNode(40, '%'), new NumberNode(30), new NumberNode(40)]);

        $changed = $this->evaluator->changeColor([$lab], ['lightness' => new NumberNode(10, '%')]);

        expect($changed)->toBeInstanceOf(FunctionNode::class)
            ->and($changed->name)->toBe('lab');
    });

    it('applies lab modifications to legacy and non-legacy colors through public changeColor calls', function () {
        $legacyRgb = $this->evaluator->changeColor([new ColorNode('#336699')], [
            'space'     => new StringNode('lab'),
            'lightness' => new NumberNode(10, '%'),
        ]);

        $floatRgb = $this->evaluator->changeColor([
            new FunctionNode('color', [new ListNode([
                new StringNode('display-p3'),
                new NumberNode(0.4),
                new NumberNode(0.2),
                new NumberNode(0.6),
            ], 'space')]),
        ], [
            'space' => new StringNode('lab'),
            'lightness' => new NumberNode(10, '%'),
        ]);

        expect($floatRgb)->toBeInstanceOf(FunctionNode::class)
            ->and($floatRgb->name)->toBe('color')
            ->and($legacyRgb)->toBeInstanceOf(FunctionNode::class);
    });

    it('adjusts lab modifications for legacy colors through public adjustColor calls', function () {
        $result = $this->evaluator->adjustColor([
            new ColorNode('#336699'),
        ], [
            'space' => new StringNode('lab'),
            'lightness' => new NumberNode(10, '%'),
        ]);

        expect($result)->toBeInstanceOf(FunctionNode::class)
            ->and($result->name)->toBe('rgb');
    });

    it('emits zero scale suggestions when no alpha range remains', function () {
        $warnings = [];
        $context  = new BuiltinCallContext(
            logWarning: static function (string $message) use (&$warnings): void {
                $warnings[] = $message;
            },
        );

        $this->evaluator->adjustAlphaChannel(
            [new ColorNode('#112233'), new NumberNode(0.2)],
            1,
            'fade-in',
            $context,
        );

        expect($warnings)->toHaveCount(1)
            ->and($warnings[0])->toContain('color.scale(')
            ->and($warnings[0])->toContain('$alpha: 0%');
    });

    it('rejects blank mix methods', function () {
        expect(fn() => $this->evaluator->mix([
            new ColorNode('#000'),
            new ColorNode('#fff'),
            new NumberNode(50, '%'),
            new StringNode('   '),
        ], []))->toThrow(InvalidColorChannelsException::class);
    });

    it('handles missing oklch channels and hues through public mix calls', function () {
        $result = $this->evaluator->mix([
            new FunctionNode('oklch', [new ListNode([
                new StringNode('none'),
                new StringNode('none'),
                new StringNode('none'),
            ], 'space')]),
            new FunctionNode('oklch', [new ListNode([
                new NumberNode(50, '%'),
                new NumberNode(0.2),
                new StringNode('none'),
            ], 'space')]),
        ], [
            'method' => new StringNode('oklch'),
        ]);

        expect($result)->toBeInstanceOf(FunctionNode::class)
            ->and($result->name)->toBe('oklch');
    });

    it('preserves missing oklch channels and reuses present channels during mixing', function () {
        $bothMissing = $this->evaluator->mix([
            new FunctionNode('oklch', [new ListNode([
                new StringNode('none'),
                new StringNode('none'),
                new StringNode('none'),
            ], 'space')]),
            new FunctionNode('oklch', [new ListNode([
                new StringNode('none'),
                new StringNode('none'),
                new StringNode('none'),
            ], 'space')]),
        ], [
            'method' => new StringNode('oklch'),
        ]);

        $rightMissingChannel = $this->evaluator->mix([
            new FunctionNode('oklch', [new ListNode([
                new NumberNode(50, '%'),
                new NumberNode(0.2),
                new NumberNode(80, 'deg'),
            ], 'space')]),
            new FunctionNode('oklch', [new ListNode([
                new NumberNode(20, '%'),
                new StringNode('none'),
                new NumberNode(10, 'deg'),
            ], 'space')]),
        ], [
            'method' => new StringNode('oklch'),
        ]);

        $rightMissingHue = $this->evaluator->mix([
            new FunctionNode('oklch', [new ListNode([
                new NumberNode(50, '%'),
                new NumberNode(0.2),
                new NumberNode(80, 'deg'),
            ], 'space')]),
            new FunctionNode('oklch', [new ListNode([
                new NumberNode(20, '%'),
                new NumberNode(0.1),
                new StringNode('none'),
            ], 'space')]),
        ], [
            'method' => new StringNode('oklch'),
        ]);

        expect($bothMissing)->toBeInstanceOf(FunctionNode::class)
            ->and($bothMissing->arguments[0])->toBeInstanceOf(ListNode::class)
            ->and($bothMissing->arguments[0]->items[0])->toBeInstanceOf(StringNode::class)
            ->and($bothMissing->arguments[0]->items[0]->value)->toBe('none')
            ->and($bothMissing->arguments[0]->items[1])->toBeInstanceOf(StringNode::class)
            ->and($bothMissing->arguments[0]->items[1]->value)->toBe('none')
            ->and($bothMissing->arguments[0]->items[2])->toBeInstanceOf(StringNode::class)
            ->and($bothMissing->arguments[0]->items[2]->value)->toBe('none')
            ->and($rightMissingChannel)->toBeInstanceOf(FunctionNode::class)
            ->and($rightMissingChannel->arguments[0])->toBeInstanceOf(ListNode::class)
            ->and($rightMissingChannel->arguments[0]->items[1])->toBeInstanceOf(NumberNode::class)
            ->and($rightMissingChannel->arguments[0]->items[1]->value)->toBe(0.2)
            ->and($rightMissingHue)->toBeInstanceOf(FunctionNode::class)
            ->and($rightMissingHue->arguments[0])->toBeInstanceOf(ListNode::class)
            ->and($rightMissingHue->arguments[0]->items[2])->toBeInstanceOf(NumberNode::class)
            ->and($rightMissingHue->arguments[0]->items[2]->value)->toBe(80.0);
    });

    it('mixes rec2020 channels with missing values through the public mix api', function () {
        $mixed = $this->evaluator->mix([
            new FunctionNode('color', [new ListNode([
                new StringNode('rec2020'),
                new StringNode('none'),
                new StringNode('none'),
                new StringNode('none'),
            ], 'space')]),
            new FunctionNode('color', [new ListNode([
                new StringNode('rec2020'),
                new NumberNode(0.8),
                new NumberNode(0.2),
                new StringNode('none'),
            ], 'space')]),
        ], [
            'method' => new StringNode('rec2020'),
        ]);

        expect($mixed)->toBeInstanceOf(FunctionNode::class)
            ->and($mixed->name)->toBe('color')
            ->and($mixed->arguments)->toHaveCount(1);
    });

    it('mixes rec2020 channels from rgb fallbacks and percent channel inputs', function () {
        $fallback = $this->evaluator->mix([
            new ColorNode('#036'),
            new ColorNode('#369'),
        ], [
            'method' => new StringNode('rec2020'),
        ]);

        $percentChannel = $this->evaluator->mix([
            new FunctionNode('color', [new ListNode([
                new StringNode('rec2020'),
                new NumberNode(25, '%'),
                new StringNode('none'),
                new StringNode('none'),
            ], 'space')]),
            new FunctionNode('color', [new ListNode([
                new StringNode('rec2020'),
                new StringNode('none'),
                new StringNode('none'),
                new StringNode('none'),
            ], 'space')]),
        ], [
            'method' => new StringNode('rec2020'),
        ]);

        expect($fallback)->toBeInstanceOf(FunctionNode::class)
            ->and($fallback->name)->toBe('rgb')
            ->and($percentChannel)->toBeInstanceOf(FunctionNode::class)
            ->and($percentChannel->arguments[0])->toBeInstanceOf(ListNode::class)
            ->and($percentChannel->arguments[0]->items[1])->toBeInstanceOf(NumberNode::class)
            ->and($percentChannel->arguments[0]->items[1]->value)->toBe(0.25);
    });

    describe('invert through named spaces', function () {
        it('retains explicit powerless hue and full native metadata', function () {
            $color = new FunctionNode('lch', [new NumberNode(50, '%'), new NumberNode(0), new NumberNode(30, 'deg')]);
            $snapshot = serialize($color);
            $result = $this->evaluator->invert([$color], ['space' => new StringNode('lch')]);

            expect($result)->toBeInstanceOf(ColorFunctionValue::class);

            /** @var ColorFunctionValue $result */
            expect($result->originChannels)->toBe([50.0, 0.0, 210.0])
                ->and($result->originColorSpace)->toBe('lch')
                ->and($result->originAlpha)->toBe(1.0)
                ->and(serialize($color))->toBe($snapshot);
        });

        it('returns native rgb components after conversion through another space', function (string $space, array $expected) {
            $result = $this->evaluator->invert([new ColorNode('#ff0000')], ['space' => new StringNode($space)]);

            expect($result)->toBeInstanceOf(ColorFunctionValue::class);

            /** @var ColorFunctionValue $result */
            expect($result->originColorSpace)->toBe('rgb');

            foreach ($expected as $index => $channel) {
                expect($result->originChannels[$index])->toBeCloseTo($channel, 1e-7);
            }
        })->with([
            ['lch', [-163.19010591891, 139.30934446635, 226.34459450094]],
            ['oklab', [-93.29373704747, 85.6935352028, 135.7078082107]],
            ['hsl', [0.0, 255.0, 255.0]],
            ['srgb-linear', [0.0, 255.0, 255.0]],
        ]);

        it('rejects modifying missing channels in the working space', function (string $space, array $channels, string $target) {
            $color = new ColorFunctionValue(new FunctionNode('display', []), $space, $channels, null);

            expect(fn() => $this->evaluator->invert([$color], ['space' => new StringNode($target)]))
                ->toThrow(InvalidColorChannelsException::class, 'missing color channel');
        })->with([
            ['oklch', [null, 0.2, 80.0], 'lch'],
            ['oklch', [null, 0.2, 80.0], 'oklab'],
            ['oklab', [null, 0.1, 0.1], 'oklab'],
            ['hsl', [null, 50.0, 50.0], 'hsl'],
        ]);

        it('keeps input identity for explicit zero weight without reading missing channels', function () {
            $color = new ColorFunctionValue(new FunctionNode('display', []), 'oklab', [null, null, null], null);

            expect($this->evaluator->invert([$color, new NumberNode(0)], ['space' => new StringNode('oklab')]))
                ->toBe($color);
        });

        it('requires a working space for modern colors and rejects unknown or quoted spaces', function () {
            $color = new ColorFunctionValue(new FunctionNode('display', []), 'oklab', [0.5, 0.1, 0.2], null);

            expect(fn() => $this->evaluator->invert([$color], []))
                ->toThrow(InvalidColorChannelsException::class, '$space:')
                ->and(fn() => $this->evaluator->invert([$color], ['space' => new StringNode('unknown')]))
                ->toThrow(UnsupportedColorSpaceException::class)
                ->and(fn() => $this->evaluator->invert([$color], ['space' => new StringNode('rgb', true)]))
                ->toThrow(InvalidColorChannelsException::class, 'unquoted');
        });
    });

    describe('hwb serialization', function () {
        it('converts overflowing hwb results into hsl colors', function () {
            $sumOverflow = $this->evaluator->adjustColor(
                [new FunctionNode('hwb', [new ListNode([
                    new NumberNode(120),
                    new NumberNode(40, '%'),
                    new NumberNode(40, '%'),
                ], 'space')])],
                ['whiteness' => new NumberNode(50, '%')],
            );

            $rangeOverflow = $this->evaluator->changeColor(
                [new FunctionNode('hwb', [new ListNode([
                    new NumberNode(120),
                    new NumberNode(50, '%'),
                    new NumberNode(50, '%'),
                ], 'space')])],
                ['whiteness' => new NumberNode(150, '%')],
            );

            expect($sumOverflow)->toBeInstanceOf(FunctionNode::class)
                ->and($sumOverflow->name)->toBe('hsl')
                ->and($sumOverflow->arguments[2]->value)->toBeCloseTo(69.2307692308, 0.0000001)
                ->and($rangeOverflow)->toBeInstanceOf(FunctionNode::class)
                ->and($rangeOverflow->name)->toBe('hsl')
                ->and($rangeOverflow->arguments[2]->value)->toBeCloseTo(75.0, 0.0000001);
        });

        it('collapses opaque integral hwb results into hex colors', function () {
            $result = $this->evaluator->changeColor(
                [new FunctionNode('hwb', [new ListNode([
                    new NumberNode(0),
                    new NumberNode(20, '%'),
                    new NumberNode(20, '%'),
                ], 'space')])],
                ['blackness' => new NumberNode(20, '%')],
            );

            expect($result)->toBeInstanceOf(ColorFunctionValue::class)
                ->and($result->originColorSpace)->toBe('hwb')
                ->and($result->originChannels)->toBe([0.0, 20.0, 20.0])
                ->and($result->literalRepresentation)->toBe('#cc3333');
        });
    });

    describe('mix interpolation edges', function () {
        it('accepts calc weights and rejects non-string methods', function () {
            $calcWeight = $this->evaluator->mix(
                [new ColorNode('#000'), new ColorNode('#fff'), new FunctionNode('calc', [new NumberNode(50, '%')])],
                [],
            );

            expect($calcWeight)->toBeInstanceOf(FunctionNode::class)
                ->and($calcWeight->name)->toBe('rgb')
                ->and(fn() => $this->evaluator->mix(
                    [new ColorNode('#000'), new ColorNode('#fff'), new NumberNode(50, '%'), new NumberNode(1)],
                    [],
                ))->toThrow(InvalidColorChannelsException::class);
        });

        it('rejects unsupported interpolation spaces', function () {
            expect(fn(): AstNode => $this->evaluator->mix(
                [new ColorNode('#000'), new ColorNode('#fff'), new NumberNode(50, '%'), new StringNode('bogus')],
                [],
            ))->toThrow(UnsupportedColorSpaceException::class, "Unsupported color space 'bogus' in mix().");
        });

        it('returns untouched operands for extreme weights', function () {
            $oklch = new FunctionNode('oklch', [new ListNode([
                new NumberNode(50, '%'),
                new NumberNode(0.2),
                new NumberNode(80, 'deg'),
            ], 'space')]);

            $zeroWeight = $this->evaluator->mix(
                [new ColorNode('#000'), $oklch, new NumberNode(0, '%'), new StringNode('oklch')],
                [],
            );

            $fullWeight = $this->evaluator->mix(
                [$oklch, new ColorNode('#fff'), new NumberNode(100, '%'), new StringNode('oklch')],
                [],
            );

            expect($zeroWeight)->toBeInstanceOf(FunctionNode::class)
                ->and($zeroWeight->name)->toBe('oklch')
                ->and($zeroWeight->arguments[0]->items[2]->value)->toBeCloseTo(80.0, 0.0000001)
                ->and($fullWeight)->toBeInstanceOf(FunctionNode::class)
                ->and($fullWeight->name)->toBe('oklch')
                ->and($fullWeight->arguments[0]->items[1]->value)->toBeCloseTo(0.2, 0.0000001);
        });

        it('interpolates hues along the longer path', function () {
            $result = $this->evaluator->mix([
                new FunctionNode('hsl', [new ListNode([
                    new NumberNode(120),
                    new NumberNode(50, '%'),
                    new NumberNode(50, '%'),
                ], 'space')]),
                new FunctionNode('hsl', [new ListNode([
                    new NumberNode(90),
                    new NumberNode(50, '%'),
                    new NumberNode(50, '%'),
                ], 'space')]),
                new NumberNode(50, '%'),
                new StringNode('hsl longer hue'),
            ], []);

            expect($result)->toBeInstanceOf(FunctionNode::class)
                ->and($result->name)->toBe('hsl')
                ->and($result->arguments[0]->value)->toBeCloseTo(285.0, 0.0000001);
        });
    });

    describe('adjust and change validation', function () {
        it('rejects an unknown native space in a computed color', function () {
            $input = new ColorFunctionValue(new FunctionNode('calc', []), 'bogus', [0.1, 0.2, 0.3], 1.0);

            expect(fn() => $this->evaluator->adjustColor([$input], ['alpha' => new NumberNode(0.5)]))
                ->toThrow(UnsupportedColorSpaceException::class, "Unsupported color space 'bogus' in adjust-color().");
        });

        it('rejects unknown target spaces', function () {
            expect(fn(): AstNode => $this->evaluator->adjustColor([new ColorNode('#ff0000')], [
                'space' => new StringNode('bogus'),
                'red'   => new NumberNode(10),
            ]))->toThrow(UnsupportedColorSpaceException::class, "Unsupported color space 'bogus' in adjust-color().");
        });

        it('rejects none and non-numeric values outside change mode', function () {
            expect(fn(): AstNode => $this->evaluator->adjustColor([new ColorNode('#ff0000')], ['alpha' => new StringNode('none')]))
                ->toThrow(MissingFunctionArgumentsException::class, 'color() expects number arguments.')
                ->and(fn(): AstNode => $this->evaluator->adjustColor([new ColorNode('#ff0000')], ['red' => new StringNode('none')]))
                ->toThrow(MissingFunctionArgumentsException::class, 'color() expects number arguments.')
                ->and(fn(): AstNode => $this->evaluator->adjustColor([new ColorNode('#ff0000')], ['red' => new StringNode('abc')]))
                ->toThrow(MissingFunctionArgumentsException::class, 'color() expects number arguments.');
        });

        it('rejects channels that do not exist in the target space', function () {
            expect(fn(): AstNode => $this->evaluator->adjustColor([new ColorNode('#ff0000')], ['bogus' => new NumberNode(10)]))
                ->toThrow(UnknownColorChannelException::class, "Unknown rgb channel 'bogus'.");
        });
    });

    describe('missing channels and out of range adjustments', function () {
        it('resolves omitted change alpha and preserves untouched adjust alpha', function () {
            $rgbMissing = $this->evaluator->changeColor(
                [new FunctionNode('rgb', [new ListNode([
                    new StringNode('none'),
                    new NumberNode(10),
                    new NumberNode(20),
                    new StringNode('/'),
                    new StringNode('none'),
                ], 'space')])],
                ['red' => new NumberNode(5)],
            );

            $srgbMissing = $this->evaluator->adjustColor(
                [new FunctionNode('color', [new ListNode([
                    new StringNode('srgb'),
                    new NumberNode(0.1),
                    new NumberNode(0.2),
                    new NumberNode(0.3),
                    new StringNode('/'),
                    new StringNode('none'),
                ], 'space')])],
                ['red' => new NumberNode(0.5)],
            );

            expect($rgbMissing)->toBeInstanceOf(ColorFunctionValue::class)
                ->and($rgbMissing->originChannels)->toBe([5.0, 10.0, 20.0])
                ->and($rgbMissing->originAlpha)->toBe(0.0)
                ->and($srgbMissing)->toBeInstanceOf(FunctionNode::class)
                ->and($srgbMissing->name)->toBe('color')
                ->and($srgbMissing->arguments[0]->items[1]->value)->toBeCloseTo(0.6, 0.0000001)
                ->and($srgbMissing->arguments[0]->items[4]->value)->toBe('/')
                ->and($srgbMissing->arguments[0]->items[5]->value)->toBe('none');
        });

        it('keeps already out of range channels when adjusting further', function () {
            $aboveMax = $this->evaluator->adjustColor(
                [new FunctionNode('rgb', [new NumberNode(300), new NumberNode(0), new NumberNode(0)])],
                ['red' => new NumberNode(10)],
            );

            $belowMin = $this->evaluator->adjustColor(
                [new FunctionNode('rgb', [new NumberNode(-10), new NumberNode(0), new NumberNode(0)])],
                ['red' => new NumberNode(-5)],
            );

            expect($aboveMax)->toBeInstanceOf(FunctionNode::class)
                ->and($aboveMax->name)->toBe('hsl')
                ->and($aboveMax->originColorSpace)->toBe('rgb')
                ->and($aboveMax->arguments[2]->value)->toBeCloseTo(58.8235294118, 0.0000001)
                ->and($belowMin)->toBeInstanceOf(FunctionNode::class)
                ->and($belowMin->name)->toBe('hsl')
                ->and($belowMin->arguments[2]->value)->toBeCloseTo(-1.9607843137, 0.0000001);
        });
    });

    describe('scale channel ranges', function () {
        it('rejects scaling a missing numeric channel', function () {
            $input = new FunctionNode('rgb', [new StringNode('none'), new NumberNode(10), new NumberNode(20)]);

            expect(fn() => $this->evaluator->scaleColor([$input], ['red' => new NumberNode(50, '%')]))
                ->toThrow(InvalidColorChannelsException::class, '$red: Modifying a missing color channel is not supported.');
        });

        it('rejects non-numeric channels in ordinary ast color syntax', function () {
            $input = new FunctionNode('rgb', [new StringNode('invalid'), new NumberNode(10), new NumberNode(20)]);

            expect(fn() => $this->evaluator->scaleColor([$input], ['red' => new NumberNode(50, '%')]))
                ->toThrow(MissingFunctionArgumentsException::class);
        });

        it('rejects scaling a missing hue', function () {
            expect(fn() => $this->evaluator->scaleColor(
                [new FunctionNode('hsl', [new ListNode([
                    new StringNode('none'),
                    new NumberNode(50, '%'),
                    new NumberNode(50, '%'),
                ], 'space')])],
                ['hue' => new NumberNode(10, '%')],
            ))->toThrow(InvalidColorChannelsException::class, "\$hue: Channel isn't scalable.");
        });

        it('rejects scaling a present hue', function () {
            expect(fn() => $this->evaluator->scaleColor(
                [new FunctionNode('hsl', [new ListNode([
                    new NumberNode(120),
                    new NumberNode(50, '%'),
                    new NumberNode(50, '%'),
                ], 'space')])],
                ['hue' => new NumberNode(10, '%')],
            ))->toThrow(InvalidColorChannelsException::class, "\$hue: Channel isn't scalable.");
        });

        it('scales alpha within its unit range', function () {
            $result = $this->evaluator->scaleColor([new ColorNode('#ff0000')], ['alpha' => new NumberNode(10, '%')]);

            expect($result)->toBeInstanceOf(ColorFunctionValue::class)
                ->and($result->originChannels)->toBe([255.0, 0.0, 0.0])
                ->and($result->originAlpha)->toBe(1.0)
                ->and($result->literalRepresentation)->toBe('red');
        });
    });

    it('distinguishes implicit and explicit rgb inversion of powerless hue', function (bool $explicit) {
        $input  = new ColorFunctionValue(new FunctionNode('calc', []), 'hsl', [120.0, 0.0, 40.0], 0.7);
        $result = $this->evaluator->invert([$input], $explicit ? ['space' => new StringNode('rgb')] : []);

        expect($result)->toBeInstanceOf(ColorFunctionValue::class);
        /** @var ColorFunctionValue $result */
        expect($result->originColorSpace)->toBe('hsl')
            ->and($result->originChannels[0])->toBe($explicit ? 0.0 : null)
            ->and($result->originChannels[1])->toBe(0.0)
            ->and($result->originChannels[2])->toBeCloseTo(60.0)
            ->and($result->originAlpha)->toBe(0.7);
    })->with([false, true]);

    it('modifies computed legacy data independently of presentation', function (string $space, array $channels) {
        $input  = new ColorFunctionValue(new FunctionNode('calc', []), $space, $channels, 0.9999995, literalRepresentation: 'stale');
        $result = $this->evaluator->adjustHue([$input, new NumberNode(10)], null);

        expect($result)->toBeInstanceOf(ColorFunctionValue::class);
        /** @var ColorFunctionValue $result */
        expect($result->originColorSpace)->toBe($space)
            ->and($result->originAlpha)->toBe(0.9999995)
            ->and($result->literalRepresentation)->not->toBe('stale')
            ->and($result->originSrgbChannels)->toBeNull()
            ->and($input->originChannels)->toBe($channels);
        $value = (new ValueFactory())->fromAst($result);
        expect($value)->toBeInstanceOf(SassColor::class);
        /** @var SassColor $value */
        expect($value->channel('hue', 'hsl')->value)->toBeCloseTo(220.0);
    })->with([
        ['rgb', [51.0, 102.0, 153.0]],
        ['hsl', [210.0, 50.0, 40.0]],
        ['hwb', [210.0, 20.0, 40.0]],
    ]);

    it('changes only native alpha and fills missing components for legacy alpha adjustment', function () {
        $input  = new ColorFunctionValue(new FunctionNode('calc', []), 'hwb', [210.0, null, null], null, [1.0, 0.0, 0.0]);
        $result = $this->evaluator->adjustAlphaChannel([$input, new NumberNode(0.2)], 1, 'opacify', null);

        expect($result)->toBeInstanceOf(ColorFunctionValue::class);
        /** @var ColorFunctionValue $result */
        expect($result->originColorSpace)->toBe('hwb')
            ->and($result->originChannels)->toBe([210.0, 0.0, 0.0])
            ->and($result->originAlpha)->toBe(0.2)
            ->and($input->originAlpha)->toBeNull();
    });

    it('preserves hwb data through repeated lightness and alpha changes', function () {
        $input   = new ColorFunctionValue(new FunctionNode('calc', []), 'hwb', [210.0, 20.0, 40.0], 0.7);
        $lighter = $this->evaluator->adjustColorChannelByPercent([$input, new NumberNode(10, '%')], 'lightness', 1, 'lighten');
        $result  = $this->evaluator->adjustAlphaChannel([$lighter, new NumberNode(0.2)], -1, 'transparentize', null);

        expect($result)->toBeInstanceOf(ColorFunctionValue::class);
        /** @var ColorFunctionValue $result */
        expect($result->originColorSpace)->toBe('hwb')
            ->and($result->originChannels[0])->toBeCloseTo(210.0)
            ->and($result->originChannels[1])->toBeCloseTo(25.0)
            ->and($result->originChannels[2])->toBeCloseTo(25.0)
            ->and($result->originAlpha)->toBeCloseTo(0.5);
    });

    describe('legacy adjust-hue paths', function () {
        it('fills missing legacy hsl channels without changing the native space', function () {
            $result = $this->evaluator->adjustHue(
                [new FunctionNode('hsl', [new ListNode([
                    new StringNode('none'),
                    new NumberNode(50, '%'),
                    new NumberNode(50, '%'),
                ], 'space')]), new NumberNode(10)],
                null,
            );

            expect($result)->toBeInstanceOf(ColorFunctionValue::class)
                ->and($result->originColorSpace)->toBe('hsl')
                ->and($result->originChannels)->toBe([10.0, 50.0, 50.0]);
        });

        it('emits hsl for legacy hsl and hwb colors', function () {
            $fromHsl = $this->evaluator->adjustHue(
                [new FunctionNode('hsl', [new ListNode([
                    new NumberNode(120),
                    new NumberNode(50, '%'),
                    new NumberNode(50, '%'),
                ], 'space')]), new NumberNode(10)],
                null,
            );

            $fromHwb = $this->evaluator->adjustHue(
                [new FunctionNode('hwb', [new ListNode([
                    new NumberNode(120),
                    new NumberNode(20, '%'),
                    new NumberNode(30, '%'),
                ], 'space')]), new NumberNode(10)],
                null,
            );

            expect($fromHsl)->toBeInstanceOf(FunctionNode::class)
                ->and($fromHsl->name)->toBe('hsl')
                ->and($fromHsl->arguments[0]->value)->toBeCloseTo(130.0, 0.0000001)
                ->and($fromHwb)->toBeInstanceOf(FunctionNode::class)
                ->and($fromHwb->name)->toBe('hsl')
                ->and($fromHwb->arguments[0]->value)->toBeCloseTo(130.0, 0.0000001)
                ->and($fromHwb->arguments[1]->value)->toBeCloseTo(55.5555555556, 0.0000001)
                ->and($fromHwb->arguments[2]->value)->toBeCloseTo(45.0, 0.0000001);
        });

        it('treats missing whiteness and blackness channels as zero', function () {
            $missingWhiteness = $this->evaluator->adjustHue(
                [new FunctionNode('hwb', [new ListNode([
                    new NumberNode(120),
                    new StringNode('none'),
                    new NumberNode(30, '%'),
                ], 'space')]), new NumberNode(10)],
                null,
            );

            $missingBlackness = $this->evaluator->adjustHue(
                [new FunctionNode('hwb', [new ListNode([
                    new NumberNode(120),
                    new NumberNode(20, '%'),
                    new StringNode('none'),
                ], 'space')]), new NumberNode(10)],
                null,
            );

            expect($missingWhiteness)->toBeInstanceOf(ColorFunctionValue::class)
                ->and($missingWhiteness->originColorSpace)->toBe('hwb')
                ->and($missingWhiteness->originChannels[0])->toBeCloseTo(130.0)
                ->and($missingWhiteness->originChannels[1])->toBeCloseTo(0.0)
                ->and($missingWhiteness->originChannels[2])->toBeCloseTo(30.0)
                ->and($missingBlackness)->toBeInstanceOf(ColorFunctionValue::class)
                ->and($missingBlackness->originColorSpace)->toBe('hwb')
                ->and($missingBlackness->originChannels[0])->toBeCloseTo(130.0)
                ->and($missingBlackness->originChannels[1])->toBeCloseTo(20.0)
                ->and($missingBlackness->originChannels[2])->toBeCloseTo(0.0);
        });

        it('fills missing hwb hue before changing it in hsl', function () {
            $result = $this->evaluator->adjustHue(
                [new FunctionNode('hwb', [new ListNode([
                    new StringNode('none'),
                    new NumberNode(20, '%'),
                    new NumberNode(30, '%'),
                ], 'space')]), new NumberNode(10)],
                null,
            );

            expect($result)->toBeInstanceOf(ColorFunctionValue::class)
                ->and($result->originColorSpace)->toBe('hwb')
                ->and($result->originChannels[0])->toBeCloseTo(10.0)
                ->and($result->originChannels[1])->toBeCloseTo(20.0)
                ->and($result->originChannels[2])->toBeCloseTo(30.0);
        });

        it('preserves missing powerless hue after converting an achromatic result to hwb', function () {
            $result = $this->evaluator->adjustHue(
                [new FunctionNode('hwb', [new ListNode([
                    new NumberNode(120),
                    new NumberNode(100, '%'),
                    new NumberNode(0, '%'),
                ], 'space')]), new NumberNode(10)],
                null,
            );

            expect($result)->toBeInstanceOf(ColorFunctionValue::class)
                ->and($result->originColorSpace)->toBe('hwb')
                ->and($result->originChannels)->toBe([null, 100.0, 0.0]);
        });
    });
});
