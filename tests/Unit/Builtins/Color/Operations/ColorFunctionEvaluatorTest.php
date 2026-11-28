<?php

declare(strict_types=1);

use Bugo\SCSS\Builtins\SassColorModule;
use Bugo\SCSS\Exceptions\InvalidColorChannelsException;
use Bugo\SCSS\Exceptions\UnknownColorChannelException;
use Bugo\SCSS\Runtime\BuiltinCallContext;
use Bugo\SCSS\Values\SassColor;
use Bugo\SCSS\Values\SassCssFunction;
use Bugo\SCSS\Values\SassNumber;
use Bugo\SCSS\Values\SassString;

describe('Native color operations in builtins', function () {
    beforeEach(function () {
        $this->module = new SassColorModule();
    });

    it('normalizes NaN modifiers and retains raw ready color channels', function () {
        $source = new SassColor('lab', [50.0, 10.0, 0.0]);
        $result = $this->module->call(
            'change-color',
            [$source],
            ['a' => new SassNumber(NAN)],
        );
        $raw = new SassColor('lab', [50.0, NAN, 0.0]);

        expect($result)->toBeInstanceOf(SassColor::class)
            ->and($result->channels)->toBe([50.0, 0.0, 0.0])
            ->and($raw->channels[1])->toBeNan();
    });

    it('adjusts hue and alpha in the source modern color space', function () {
        $color = new SassColor(
            'oklch',
            [0.5, 0.12, 70.0],
            0.5,
        );
        $hue = $this->module->call(
            'adjust-hue',
            [$color, new SassNumber(45, 'deg')],
            [],
        );
        $alpha = $this->module->call(
            'fade-in',
            [$color, new SassNumber(0.2)],
            [],
        );

        expect($hue)->toBeInstanceOf(SassColor::class)
            ->and($alpha)->toBeInstanceOf(SassColor::class)
            ->and($hue->space)->toBe('oklch')
            ->and($hue->channels[2])->toBe(115.0)
            ->and($alpha->space)->toBe('oklch')
            ->and($alpha->alpha)->toBe(0.7);
    });

    it(
        'changes native channels independently of the CSS presentation',
        function (
            string $space,
            array $channels,
            string $channel,
            SassNumber $amount,
            array $expected,
        ) {
            $color = new SassColor(
                $space,
                $channels,
                0.7,
                representation: new SassCssFunction('color-mix'),
            );
            $result = $this->module->call(
                'change-color',
                [$color],
                [$channel => $amount],
            );

            expect($result)->toBeInstanceOf(SassColor::class)
                ->and($result->alpha)->toBe(0.7)
                ->and($color->channels)->toBe($channels);

            foreach ($expected as $index => $channel) {
                expect($result->channels[$index])->toBeCloseTo($channel);
            }
        },
    )->with([
        ['hwb', [210.0, 20.0, 40.0], 'hue', new SassNumber(220, 'deg'), [220.0, 20.0, 40.0]],
        ['rgb', [10.5, 20.25, 30.75], 'red', new SassNumber(40.5), [40.5, 20.25, 30.75]],
        ['xyz', [0.2, 0.3, 0.4], 'x', new SassNumber(0.5), [0.5, 0.3, 0.4]],
    ]);

    it('grayscales high gamut colors without changing the source space', function () {
        $color = new SassColor('display-p3', [0.4, 0.2, 0.6]);
        $result = $this->module->call(
            'grayscale',
            [$color],
            [],
        );

        expect($result)->toBeInstanceOf(SassColor::class)
            ->and($result->space)->toBe('display-p3');
        foreach ($result->channels as $channel) {
            expect($channel)->toBeCloseTo(0.3331712936, 0.0000001);
        }
    });

    it(
        'inverts RGB through HWB at full and partial weights',
        function (float $weight, array $expected) {
            $color = new SassColor('rgb', [51.0, 102.0, 153.0]);
            $result = $this->module->call(
                'invert',
                [$color, new SassNumber($weight, '%')],
                ['space' => new SassString('hwb')],
            );

            expect($result)->toBeInstanceOf(SassColor::class);
            foreach ($expected as $index => $channel) {
                expect($result->channels[$index])->toBeCloseTo($channel);
            }
        },
    )->with([[100.0, [204.0, 153.0, 102.0]], [50.0, [76.5, 178.5, 76.5]]]);

    it(
        'preserves missing channels or borrows their value from the other color',
        function (SassColor $left, SassColor $right, array $expected) {
            $result = $this->module->call(
                'mix',
                [$left, $right],
                ['method' => new SassString($left->space)],
            );

            expect($result)->toBeInstanceOf(SassColor::class)
                ->and($result->space)->toBe($left->space);
            foreach ($expected as $index => $channel) {
                if ($channel === null) {
                    expect($result->channels[$index])->toBeNull();
                } else {
                    expect($result->channels[$index])->toBeCloseTo($channel);
                }
            }
        },
    )->with([
        [
            new SassColor('oklch', [null, null, null]),
            new SassColor('oklch', [null, null, null]),
            [null, null, null],
        ],
        [
            new SassColor('oklch', [0.5, 0.2, 80.0]),
            new SassColor('oklch', [0.2, null, 10.0]),
            [0.35, 0.2, 45.0],
        ],
        [
            new SassColor('oklch', [0.5, 0.2, 80.0]),
            new SassColor('oklch', [0.2, 0.1, null]),
            [0.35, 0.15, 80.0],
        ],
        [
            new SassColor('rec2020', [null, null, null]),
            new SassColor('rec2020', [0.8, 0.2, null]),
            [0.8, 0.2, null],
        ],
        [
            new SassColor('hsl', [120.0, 40.0, 50.0]),
            new SassColor('hsl', [null, 60.0, 40.0]),
            [120.0, 50.0, 45.0],
        ],
    ]);

    it('keeps endpoint identity even when the other color has missing channels', function () {
        $opaque = new SassColor('oklch', [0.5, 0.2, 80.0]);
        $missing = new SassColor(
            'oklch',
            [0.2, null, null],
            null,
        );
        $method = new SassString('oklch');

        expect($this->module->call(
            'mix',
            [$opaque, $missing, new SassNumber(0, '%'), $method],
            [],
        ), )->toBe($missing)
            ->and($this->module->call(
                'mix',
                [
                    $opaque,
                    $missing,
                    new SassNumber(100, '%'),
                    $method,
                ],
                [],
            ), )->toBe($opaque);
    });

    it(
        'emits a zero scale suggestion when an opaque color has no alpha range left',
        function () {
            $warnings = [];
            $context = new BuiltinCallContext(
                logWarning: static function (string $message) use (
                    &$warnings
                ): void {
                    $warnings[] = $message;
                },
            );

            $this->module->call(
                'fade-in',
                [new SassColor('rgb', [17.0, 34.0, 51.0]), new SassNumber(0.2)],
                [],
                $context,
            );

            expect($warnings)->toHaveCount(1)
                ->and($warnings[0])->toContain('color.scale(')
                ->and($warnings[0])->toContain('$alpha: 0%');
        },
    );

    it('rejects a quoted working space and unknown named channels', function () {
        $color = new SassColor('lab', [50.0, 10.0, 20.0]);

        expect(fn() => $this->module->call(
            'change-color',
            [$color],
            ['space' => new SassString(
                'lab',
                true,
            )],
        ), )
            ->toThrow(InvalidColorChannelsException::class)
            ->and(fn() => $this->module->call(
                'change-color',
                [
                    $color,
                ],
                ['space' => new SassString('lab'), 'red' => new SassNumber(1)],
            ), )
            ->toThrow(UnknownColorChannelException::class);
    });

    it('rejects blank mix methods', function () {
        $black = new SassColor('rgb', [0.0, 0.0, 0.0]);
        $white = new SassColor('rgb', [255.0, 255.0, 255.0]);

        expect(fn() => $this->module->call(
            'mix',
            [
                $black,
                $white,
                new SassNumber(50, '%'),
                new SassString('   '),
            ],
            [],
        ), )
            ->toThrow(InvalidColorChannelsException::class);
    });
});
