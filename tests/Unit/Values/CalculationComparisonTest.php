<?php

declare(strict_types=1);

use Bugo\SCSS\Values\CalculationComparison;
use Bugo\SCSS\Values\CalculationOperator;
use Bugo\SCSS\Values\EqualityProfile;
use Bugo\SCSS\Values\NumberArithmetic;
use Bugo\SCSS\Values\SassBoolean;
use Bugo\SCSS\Values\SassCalculation;
use Bugo\SCSS\Values\SassCalculationGroup;
use Bugo\SCSS\Values\SassCalculationOperation;
use Bugo\SCSS\Values\SassCalculationSequence;
use Bugo\SCSS\Values\SassCssFunction;
use Bugo\SCSS\Values\SassList;
use Bugo\SCSS\Values\SassMap;
use Bugo\SCSS\Values\SassNull;
use Bugo\SCSS\Values\SassNumber;
use Bugo\SCSS\Values\SassString;
use Bugo\SCSS\Values\SassValue;
use Bugo\SCSS\Values\ValueEquality;

describe('Calculation comparison', function () {
    it(
        'compares typed arguments with one calculation policy in every outer profile',
        function (SassCalculation $left, SassCalculation $right, bool $expected) {
            $snapshot = serialize([$left, $right]);

            foreach (EqualityProfile::cases() as $profile) {
                expect(ValueEquality::equals($left, $right, $profile))->toBe($expected)
                    ->and(ValueEquality::equals($right, $left, $profile))->toBe($expected);
            }

            expect(serialize([$left, $right]))->toBe($snapshot);
        },
    )->with([
        [
            new SassCalculation('calc', [new SassNumber(1, 'in')]),
            new SassCalculation('calc', [new SassNumber(96, 'px')]),
            true,
        ],
        [
            new SassCalculation('calc', [new SassNumber(1)]),
            new SassCalculation('calc', [new SassNumber(1.000000000001)]),
            true,
        ],
        [
            new SassCalculation('calc', [new SassNumber(INF)]),
            new SassCalculation('calc', [new SassNumber(INF)]),
            true,
        ],
        [
            new SassCalculation('calc', [new SassNumber(INF)]),
            new SassCalculation('calc', [new SassNumber(-INF)]),
            false,
        ],
        [
            new SassCalculation('calc', [new SassNumber(1, 'px')]),
            new SassCalculation('calc', [new SassNumber(1, 's')]),
            false,
        ],
        [
            new SassCalculation('calc', [new SassString('var(--x)')]),
            new SassCalculation('CALC', [new SassString('var(--x)')]),
            true,
        ],
        [
            new SassCalculation('calc', [new SassString('var(--x)')]),
            new SassCalculation('calc', [new SassString('var(--X)')]),
            false,
        ],
        [
            new SassCalculation('calc', [new SassString(' A ')]),
            new SassCalculation('calc', [new SassString('a')]),
            false,
        ],
        [
            new SassCalculation('calc', [new SassString('pi')]),
            new SassCalculation('calc', [new SassNumber(M_PI)]),
            false,
        ],
        [
            new SassCalculation('calc', [new SassString('x')]),
            new SassCalculation('min', [new SassString('x')]),
            false,
        ],
        [
            new SassCalculation('min', [new SassString('x')]),
            new SassCalculation('min', [new SassString('x'), new SassString('y')]),
            false,
        ],
        [
            new SassCalculation('min', [new SassString('x'), new SassString('y')]),
            new SassCalculation('min', [new SassString('y'), new SassString('x')]),
            false,
        ],
    ]);

    it('ignores grouping metadata while preserving operation order and operators', function () {
        $operation      = new SassCalculationOperation(
            CalculationOperator::Add,
            new SassString('var(--x)'),
            new SassNumber(1, 'px'),
        );
        $grouped        = new SassCalculation('calc', [
            new SassCalculationGroup(new SassCalculationGroup($operation, 3), 7),
        ]);
        $plain          = new SassCalculation('calc', [$operation]);
        $reversed       = new SassCalculation('calc', [
            new SassCalculationOperation(
                CalculationOperator::Add,
                $operation->right,
                $operation->left,
            ),
        ]);
        $subtracted     = new SassCalculation('calc', [
            new SassCalculationOperation(
                CalculationOperator::Subtract,
                $operation->left,
                $operation->right,
            ),
        ]);
        $differentRight = new SassCalculation('calc', [
            new SassCalculationOperation(
                CalculationOperator::Add,
                $operation->left,
                new SassNumber(2, 'px'),
            ),
        ]);

        expect(CalculationComparison::equals($grouped, $plain))->toBeTrue()
            ->and(CalculationComparison::equals($plain, $grouped))->toBeTrue()
            ->and(CalculationComparison::equals($plain, $reversed))->toBeFalse()
            ->and(CalculationComparison::equals($plain, $subtracted))->toBeFalse()
            ->and(CalculationComparison::equals($plain, $differentRight))->toBeFalse()
            ->and($grouped->arguments[0])->toBeInstanceOf(SassCalculationGroup::class);
    });

    it('keeps calculation identity distinct from numeric NaN equality', function () {
        $left  = new SassCalculation('calc', [
            new SassCalculationOperation(
                CalculationOperator::Add,
                new SassNumber(NAN),
                new SassString('var(--x)'),
            ),
        ]);
        $right = new SassCalculation('calc', [
            new SassCalculationOperation(
                CalculationOperator::Add,
                new SassNumber(NAN),
                new SassString('var(--x)'),
            ),
        ]);

        foreach (EqualityProfile::cases() as $profile) {
            expect(ValueEquality::equals($left, $left, $profile))->toBeTrue()
                ->and(ValueEquality::equals($left, $right, $profile))->toBeFalse()
                ->and(ValueEquality::equals(
                    new SassNumber(NAN),
                    new SassNumber(NAN),
                    $profile,
                ), )->toBeFalse();
        }

        $a = new SassCalculation('min', [$left, new SassNumber(1, 'px')]);
        $b = new SassCalculation('min', [$left, new SassNumber(1, 'px')]);
        expect(CalculationComparison::equals($a, $b))->toBeTrue();
    });

    it('uses calculation numeric equality for IEEE zero and nested map keys', function () {
        $a       = new SassCalculation('calc', [
            new SassNumber(NumberArithmetic::signedZero(true), 'px'),
        ]);
        $b       = new SassCalculation('calc', [new SassNumber(0, 'px')]);
        $left    = new SassCalculation('calc', [new SassNumber(1, 'in')]);
        $right   = new SassCalculation('calc', [new SassNumber(96, 'px')]);
        $stored  = new SassString('value');
        $map     = new SassMap([['key' => $left, 'value' => $stored]]);
        $updated = $map->withValue($right, new SassNumber(2));

        expect(CalculationComparison::equals($a, $b))->toBeTrue()
            ->and($map->hasKey($right))->toBeTrue()->and($map->get($right))->toBe($stored)
            ->and((new SassList([$left]))->indexOf($right))->toBe(1)
            ->and(
                (new SassList([new SassList([$left])]))->indexOf(new SassList([$right])),
            )->toBe(
                1,
            )
            ->and($updated->pairs)->toHaveCount(1)->and($updated->pairs[0]['key'])->toBe($left)
            ->and($map->pairs[0]['value'])->toBe($stored);
    });

    it('does not evaluate or simplify values during comparison', function () {
        $number   = new SassNumber(3);
        $computed = new SassCalculation('calc', [
            new SassCalculationOperation(
                CalculationOperator::Add,
                new SassNumber(1),
                new SassNumber(2),
            ),
        ]);
        $literal  = new SassCalculation('calc', [$number]);

        expect(CalculationComparison::equals($computed, $literal))->toBeFalse()
            ->and(ValueEquality::equals(
                $literal,
                $number,
                EqualityProfile::Comparison,
            ), )->toBeFalse()
            ->and(ValueEquality::equals(
                $number,
                $literal,
                EqualityProfile::Comparison,
            ), )->toBeFalse();
    });

    it('compares CSS calls and calculation sequences structurally', function () {
        $css = new SassCssFunction('var', [new SassString('--x')]);
        $otherCss = new SassCssFunction('var', [new SassString('--y')]);
        $sequence = new SassCalculationSequence([
            $css,
            CalculationOperator::Add,
            new SassNumber(2),
        ]);
        $left = new SassCalculation('calc', [$sequence]);

        expect(CalculationComparison::equals($left, new SassCalculation('calc', [
            new SassCalculationSequence([
                new SassCssFunction('var', [new SassString('--x')]),
                CalculationOperator::Add,
                new SassNumber(2),
            ]),
        ])))->toBeTrue()
            ->and(CalculationComparison::equals($left, new SassCalculation('calc', [
                new SassCalculationSequence([
                    $otherCss,
                    CalculationOperator::Add,
                    new SassNumber(2),
                ]),
            ])))->toBeFalse()
            ->and(CalculationComparison::equals($left, new SassCalculation('calc', [
                new SassCalculationSequence([
                    $css,
                    CalculationOperator::Subtract,
                    new SassNumber(2),
                ]),
            ])))->toBeFalse()
            ->and(CalculationComparison::equals($left, new SassCalculation('calc', [
                new SassCalculationSequence([$css], 'comma'),
            ])))->toBeFalse();
    });

    it(
        'rejects standalone operators and invalid calculation operands',
        function (SassValue $operand) {
            $left  = new SassCalculation('calc', [$operand]);
            $right = new SassCalculation('min', [new SassString('x')]);

            expect(fn() => CalculationComparison::equals($left, $left))->toThrow(
                LogicException::class,
                'Unsupported prepared calculation operand:',
            )
                ->and(fn() => CalculationComparison::equals($left, $right))->toThrow(
                    LogicException::class,
                )
                ->and(fn() => CalculationComparison::equals($right, $left))->toThrow(
                    LogicException::class,
                );
        },
    )->with([
        [CalculationOperator::Add],
        [new SassString('quoted', true)],
        [new SassList([new SassNumber(1)])],
    ]);

    it('rejects unsupported semantic operands before identity shortcuts', function () {
        foreach ([
            SassNull::instance(),
            SassBoolean::fromBool(true),
            new class implements SassValue {},
        ] as $operand) {
            $input = new SassCalculation('calc', [new SassCalculationGroup($operand)]);
            expect(fn() => ValueEquality::equals(
                $input,
                $input,
                EqualityProfile::Comparison,
            ), )->toThrow(LogicException::class);
        }
    });
});
