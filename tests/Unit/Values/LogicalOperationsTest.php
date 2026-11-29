<?php

declare(strict_types=1);

use Bugo\SCSS\Values\LogicalOperations;
use Bugo\SCSS\Values\SassBoolean;
use Bugo\SCSS\Values\SassList;
use Bugo\SCSS\Values\SassNull;
use Bugo\SCSS\Values\SassNumber;
use Bugo\SCSS\Values\SassString;
use Bugo\SCSS\Values\SassValue;

describe(LogicalOperations::class, function () {
    it(
        'negates ready values without parsing their contents',
        function (SassValue $value, bool $expected) {
            expect(LogicalOperations::logicalNot($value))->toBe(
                SassBoolean::fromBool($expected),
            );
        },
    )->with([
        'false'      => [fn() => SassBoolean::fromBool(false), true],
        'null'       => [fn() => SassNull::instance(), true],
        'true'       => [fn() => SassBoolean::fromBool(true), false],
        'zero'       => [new SassNumber(0), false],
        'false text' => [new SassString('false'), false],
        'empty list' => [new SassList(), false],
    ]);

    it(
        'selects the original operands for and and or',
        function (SassValue $left, bool $isTruthy) {
            $right = new SassList([new SassString('right', true)]);

            expect(LogicalOperations::logicalAnd($left, $right))->toBe(
                $isTruthy ? $right : $left,
            )
                ->and(LogicalOperations::logicalOr($left, $right))->toBe(
                    $isTruthy ? $left : $right,
                );
        },
    )->with([
        'false'      => [fn() => SassBoolean::fromBool(false), false],
        'null'       => [fn() => SassNull::instance(), false],
        'true'       => [fn() => SassBoolean::fromBool(true), true],
        'zero'       => [new SassNumber(0), true],
        'empty text' => [new SassString('', true), true],
        'null text'  => [new SassString('null'), true],
        'empty list' => [new SassList(), true],
    ]);

    it('preserves false and null on the selected right side', function () {
        $truthy = new SassNumber(0);
        $false  = SassBoolean::fromBool(false);
        $null   = SassNull::instance();

        expect(LogicalOperations::logicalAnd($truthy, $false))->toBe($false)
            ->and(LogicalOperations::logicalAnd($truthy, $null))->toBe($null)
            ->and(LogicalOperations::logicalOr($false, $null))->toBe($null)
            ->and(LogicalOperations::logicalOr($null, $false))->toBe($false);
    });
});
