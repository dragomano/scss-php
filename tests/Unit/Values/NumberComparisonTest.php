<?php

declare(strict_types=1);

use Bugo\SCSS\Exceptions\IncompatibleUnitsException;
use Bugo\SCSS\Values\NumberComparison;
use Bugo\SCSS\Values\SassNumber;

describe(NumberComparison::class, function () {
    it(
        'orders numeric data using the existing normalization and unit rules',
        function (SassNumber $left, string $operator, SassNumber $right, bool $expected) {
            expect(NumberComparison::compare($left, $operator, $right))->toBe($expected);
        },
    )->with([
        'greater or equal'              => [
            new SassNumber(1, 'in'),
            '>=',
            new SassNumber(96, 'px'),
            true,
        ],
        'less or equal'                 => [new SassNumber(1), '<=', new SassNumber(1), true],
        'greater'                       => [new SassNumber(2), '>', new SassNumber(1), true],
        'less'                          => [new SassNumber(1), '<', new SassNumber(2), true],
        'near integer'                  => [
            new SassNumber(1.0000000000001),
            '>',
            new SassNumber(1),
            false,
        ],
        'unitless ordering'             => [
            new SassNumber(1),
            '<',
            new SassNumber(2, 'px'),
            true,
        ],
        'nan'                           => [
            new SassNumber(NAN),
            '<=',
            new SassNumber(1),
            false,
        ],
        'positive infinity'             => [
            new SassNumber(INF, 'px'),
            '>',
            new SassNumber(1, 'px'),
            true,
        ],
        'negative infinity'             => [new SassNumber(-INF), '<', new SassNumber(1), true],
        'same infinity'                 => [
            new SassNumber(INF),
            '>=',
            new SassNumber(INF),
            true,
        ],
        'signed zero'                   => [
            new SassNumber(fdiv(0.0, -1.0)),
            '<',
            new SassNumber(0),
            false,
        ],
        'compound conversion'           => [
            new SassNumber(1, 'in/s'),
            '<=',
            new SassNumber(96, 'px/s'),
            true,
        ],
        'unsupported ordering operator' => [
            new SassNumber(1),
            'unknown',
            new SassNumber(1),
            false,
        ],
    ]);

    it('preserves incompatible-unit errors and formats only the error operands', function () {
        expect(fn() => NumberComparison::compare(
            new SassNumber(0.5, 'px'),
            '>',
            new SassNumber(
                1,
                's',
            ),
        ), )
            ->toThrow(
                IncompatibleUnitsException::class,
                '0.5px and 1s have incompatible units.',
            );
    });
});
