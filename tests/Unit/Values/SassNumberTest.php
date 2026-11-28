<?php

declare(strict_types=1);

use Bugo\SCSS\Output\NumberSerializer;
use Bugo\SCSS\Output\ValueSerializer;
use Bugo\SCSS\Style;
use Bugo\SCSS\Values\SassNumber;

describe(SassNumber::class, function () {
    it('keeps leading zero for decimals', function () {
        $number = new SassNumber(0.75);

        expect((new ValueSerializer())->serialize($number))->toBe('0.75');
    });

    it('keeps leading zero for negative decimals', function () {
        $number = new SassNumber(-0.5);

        expect((new ValueSerializer())->serialize($number))->toBe('-0.5');
    });

    it('removes leading zero for decimals when compressed', function () {
        $number = new SassNumber(0.75);

        expect((new ValueSerializer())->serialize($number, Style::COMPRESSED))->toBe('.75');
    });

    it('removes leading zero for negative decimals when compressed', function () {
        $number = new SassNumber(-0.5);

        expect((new ValueSerializer())->serialize($number, Style::COMPRESSED))->toBe('-.5');
    });

    it('preserves unit for zero values', function () {
        $number = new SassNumber(0.0, 'px');

        expect((new ValueSerializer())->serialize($number))->toBe('0px');
    });

    it('keeps percent unit for zero values', function () {
        $number = new SassNumber(0.0, '%');

        expect((new ValueSerializer())->serialize($number))->toBe('0%');
    });

    it('keeps unit for non zero values', function () {
        $number = new SassNumber(2.5, 'rem');

        expect((new ValueSerializer())->serialize($number))->toBe('2.5rem');
    });

    it('keeps only first ten digits after decimal point', function () {
        $number = new SassNumber(0.012345678912345);

        expect((new ValueSerializer())->serialize($number))->toBe('0.0123456789');
    });

    it('keeps only first ten digits after decimal point when compressed', function () {
        $number = new SassNumber(0.012345678912345);

        expect((new ValueSerializer())->serialize($number, Style::COMPRESSED))->toBe(
            '.0123456789',
        );
    });

    it('does not coerce near-integer values to integer in css output', function () {
        $nearUpperInteger = new SassNumber(1.00000000009);
        $nearLowerInteger = new SassNumber(0.99999999991);

        expect((new ValueSerializer())->serialize($nearUpperInteger))->toBe('1.0000000001')
            ->and((new ValueSerializer())->serialize($nearLowerInteger))->toBe('0.9999999999');
    });

    it('preserves compound units for zero values', function () {
        $number = new SassNumber(0.0, 'px/s');

        expect((new ValueSerializer())->serialize($number))->toBe('calc(0px / 1s)');
    });

    it('returns zero when a float rounds down to all zero fractional digits', function () {
        $number = new SassNumber(0.00000000001);

        expect((new ValueSerializer())->serialize($number))->toBe('0');
    });

    it('normalizes negative zero after trimming fractional digits', function () {
        $number = new SassNumber(-0.00000000001);

        expect((new ValueSerializer())->serialize($number))->toBe('0');
    });

    it('preserves the sign of negative zero', function () {
        expect((new ValueSerializer())->serialize((new SassNumber(-0.0))))->toBe('-0')
            ->and((new ValueSerializer())->serialize((new SassNumber(-0.0, 'px'))))->toBe(
                '-0px',
            )
            ->and((new ValueSerializer())->serialize((new SassNumber(-0.0, '%'))))->toBe('-0%')
            ->and((new ValueSerializer())->serialize((new SassNumber(-0.0, 'px/s'))))->toBe(
                'calc(-0px / 1s)',
            );
    });

    it('does not add a sign to positive zero', function () {
        expect((new ValueSerializer())->serialize((new SassNumber(0.0))))->toBe('0')
            ->and((new ValueSerializer())->serialize((new SassNumber(0))))->toBe('0');
    });

    it('formats negative infinity with compound units as calc expression', function () {
        $number = new SassNumber(-INF, 'px/s');

        expect((new ValueSerializer())->serialize($number))->toBe('calc(-infinity * 1px / 1s)');
    });

    it('handles malformed compound units without adding an empty suffix', function () {
        $number = new SassNumber(2, '*');

        expect((new ValueSerializer())->serialize($number))->toBe('calc(2)');
    });
})->covers(SassNumber::class, NumberSerializer::class);
