<?php

declare(strict_types=1);

use Bugo\SCSS\Output\NumberSerializer;
use Bugo\SCSS\Output\ValueSerializer;
use Bugo\SCSS\Values\SassNumber;

describe('Number inspection precision', function () {
    it('preserves full precision only in the explicit inspect serializer', function () {
        $number = new SassNumber(1.123456789123, 'px');

        expect((new NumberSerializer())->serialize($number))->toBe('1.1234567891px')
            ->and((new NumberSerializer(inspect: true))->serialize($number))->toBe(
                '1.123456789123px',
            )
            ->and((new ValueSerializer())->serialize($number))->toBe('1.1234567891px')
            ->and($number->value)->toBe(1.123456789123);
    });

    it(
        'handles fuzzy integer boundaries signed zero and non-finite values',
        function (float $value, string $expected) {
            expect(
                (new NumberSerializer(inspect: true))->serialize(new SassNumber($value, 'px')),
            )->toBe(
                $expected,
            );
        },
    )->with([
        'tiny positive'                 => [1e-12, '0px'],
        'tiny negative'                 => [-1e-12, '0px'],
        'epsilon'                       => [1e-11, '0.00000000001px'],
        'negative epsilon'              => [-1e-11, '-0.00000000001px'],
        'scaled half boundary'          => [5e-12, '0px'],
        'negative scaled half boundary' => [-5e-12, '0px'],
        'past scaled half boundary'     => [5.001e-12, '0.000000000005001px'],
        'near integer'                  => [1.000000000001, '1px'],
        'past integer boundary'         => [1.000000000006, '1.000000000006px'],
        'negative zero'                 => [-1.0 * 0.0, '-0px'],
        'large exponent'                => [1e25, '10000000000000000000000000px'],
        'positive infinity'             => [INF, 'calc(infinity * 1px)'],
        'negative infinity'             => [-INF, 'calc(-infinity * 1px)'],
        'nan'                           => [NAN, 'calc(NaN * 1px)'],
    ]);
});
