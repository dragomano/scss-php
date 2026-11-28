<?php

declare(strict_types=1);

use Bugo\SCSS\Builtins\SassColorModule;
use Bugo\SCSS\Exceptions\InvalidColorChannelsException;
use Bugo\SCSS\Exceptions\MissingFunctionArgumentsException;
use Bugo\SCSS\Values\SassColor;
use Bugo\SCSS\Values\SassNumber;
use Bugo\SCSS\Values\SassString;

describe('Legacy color constructor argument binding', function () {
    beforeEach(function () {
        $this->module = new SassColorModule();
    });

    it('binds named RGB channels and alpha in declaration order', function (string $function) {
        $color = $this->module->call(
            $function,
            [],
            [
                'alpha' => new SassNumber(25, '%'),
                'blue' => new SassNumber(30),
                'red' => new SassNumber(10),
                'green' => new SassNumber(20),
            ],
        );

        expect($color)->toBeInstanceOf(SassColor::class)
            ->and($color->channels)->toBe([10.0, 20.0, 30.0])
            ->and($color->alpha)->toBe(0.25);
    })->with(['rgb', 'rgba']);

    it(
        'binds the named color and alpha overload independently of order',
        function (string $function) {
            $input = new SassColor('rgb', [12.0, 34.0, 56.0]);
            $color = $this->module->call(
                $function,
                [],
                ['alpha' => new SassNumber(0.35), 'color' => $input],
            );

            expect($color)->toBeInstanceOf(SassColor::class)
                ->and($color->channels)->toBe($input->channels)
                ->and($color->alpha)->toBe(0.35)
                ->and($input->alpha)->toBe(1.0);
        },
    )->with(['rgb', 'rgba']);

    it('rejects holes, excess positional and duplicate arguments', function () {
        $value = new SassNumber(10);

        expect(fn() => $this->module->call('rgb', [0 => $value, 2 => $value, 3 => $value], []))
            ->toThrow(MissingFunctionArgumentsException::class, 'green')
            ->and(fn() => $this->module->call(
                'rgb',
                [$value, $value, $value, $value, $value],
                [],
            ), )
            ->toThrow(InvalidColorChannelsException::class)
            ->and(fn() => $this->module->call('rgb', [$value, $value], ['red' => $value]))
            ->toThrow(InvalidColorChannelsException::class)
            ->and(fn() => $this->module->call(
                'rgb',
                [
                    $value,
                    $value,
                    $value,
                ],
                ['unknown' => $value],
            ), )
            ->toThrow(InvalidColorChannelsException::class, 'unknown');
    });

    it(
        'reads RGB channels with constructor units and bounds',
        function (int|float $value, ?string $unit, float $expected) {
            $color = $this->module->call(
                'rgb',
                [new SassNumber($value, $unit), new SassNumber(10), new SassNumber(20)],
                [],
            );

            expect($color)->toBeInstanceOf(SassColor::class)
                ->and($color->channels[0])->toBeCloseTo($expected)
                ->and($color->alpha)->toBe(1.0);
        },
    )->with([
        [12.5, null, 12.5], [50, '%', 127.5], [20, '', 20.0],
        [-10, null, 0.0], [300, null, 255.0], [200, '%', 255.0],
        [INF, null, 255.0], [-INF, '%', 0.0],
    ]);

    it('rejects nonnumeric and incompatible RGB channels and alpha', function () {
        $number = new SassNumber(20);
        $length = new SassNumber(20, 'px');

        expect(fn() => $this->module->call('rgb', [$length, $number, $number], []))
            ->toThrow(InvalidColorChannelsException::class, '$red')
            ->and(fn() => $this->module->call('rgb', [$number, $number, $number, $length], []))
            ->toThrow(InvalidColorChannelsException::class, '$alpha')
            ->and(fn() => $this->module->call(
                'rgb',
                [
                    $number,
                    new SassString('invalid'),
                    $number,
                ],
                [],
            ), )
            ->toThrow(MissingFunctionArgumentsException::class);
    });
});
