<?php

declare(strict_types=1);

use Bugo\SCSS\Exceptions\InvalidCssValueException;
use Bugo\SCSS\Output\CssFunctionResultBuilder;
use Bugo\SCSS\Output\ValueSerializer;
use Bugo\SCSS\Style;
use Bugo\SCSS\Values\CalculationOperator;
use Bugo\SCSS\Values\SassCalculation;
use Bugo\SCSS\Values\SassCalculationGroup;
use Bugo\SCSS\Values\SassCalculationOperation;
use Bugo\SCSS\Values\SassCalculationSequence;
use Bugo\SCSS\Values\SassNumber;
use Bugo\SCSS\Values\SassString;
use Bugo\SCSS\Values\SassValue;

describe('Canonical calculation operation arguments', function () {
    it(
        'preserves operations groups and numeric fields in canonical text',
        function (SassCalculation $value, bool $nested, string $expected) {
            $snapshot = serialize($value);
            $args     = $nested ? [
                new Bugo\SCSS\Values\SassList(
                    [
                        new Bugo\SCSS\Values\SassCssFunction('middle', [$value]),
                        Bugo\SCSS\Values\SassNull::instance(),
                        new SassString('null'),
                    ],
                    'comma',
                    true,
                ),
            ] : [$value];
            $result   = (new CssFunctionResultBuilder())->build('outer', $args);

            expect($result->value)->toBe($expected)
                ->and($result->quoted)->toBeFalse()
                ->and(serialize($value))->toBe($snapshot);
        },
    )->with([
        '0: +/+/False/0' => [fn() => new SassCalculation('calc', [
            new SassCalculationOperation(
                CalculationOperator::from('+'),
                new SassCalculationOperation(
                    CalculationOperator::from('+'),
                    new SassString('var(--a)'),
                    new SassString('var(--b)'),
                ),
                new SassString('var(--x)'),
            ),
        ]), false, 'outer(calc(var(--a) + var(--b) + var(--x)))'],
        '3: +/+/True/0' => [fn() => new SassCalculation('calc', [
            new SassCalculationOperation(
                CalculationOperator::from('+'),
                new SassString('var(--x)'),
                new SassCalculationOperation(
                    CalculationOperator::from('+'),
                    new SassString('var(--a)'),
                    new SassString('var(--b)'),
                ),
            ),
        ]), false, 'outer(calc(var(--x) + var(--a) + var(--b)))'],
        '6: +/-/False/0' => [fn() => new SassCalculation('calc', [
            new SassCalculationOperation(
                CalculationOperator::from('+'),
                new SassCalculationOperation(
                    CalculationOperator::from('-'),
                    new SassString('var(--a)'),
                    new SassString('var(--b)'),
                ),
                new SassString('var(--x)'),
            ),
        ]), false, 'outer(calc(var(--a) - var(--b) + var(--x)))'],
        '9: +/-/True/0' => [fn() => new SassCalculation('calc', [
            new SassCalculationOperation(
                CalculationOperator::from('+'),
                new SassString('var(--x)'),
                new SassCalculationOperation(
                    CalculationOperator::from('-'),
                    new SassString('var(--a)'),
                    new SassString('var(--b)'),
                ),
            ),
        ]), false, 'outer(calc(var(--x) + var(--a) - var(--b)))'],
        '12: +/*/False/0' => [fn() => new SassCalculation('calc', [
            new SassCalculationOperation(
                CalculationOperator::from('+'),
                new SassCalculationOperation(
                    CalculationOperator::from('*'),
                    new SassString('var(--a)'),
                    new SassString('var(--b)'),
                ),
                new SassString('var(--x)'),
            ),
        ]), false, 'outer(calc(var(--a) * var(--b) + var(--x)))'],
        '15: +/*/True/0' => [fn() => new SassCalculation('calc', [
            new SassCalculationOperation(
                CalculationOperator::from('+'),
                new SassString('var(--x)'),
                new SassCalculationOperation(
                    CalculationOperator::from('*'),
                    new SassString('var(--a)'),
                    new SassString('var(--b)'),
                ),
            ),
        ]), false, 'outer(calc(var(--x) + var(--a) * var(--b)))'],
        '18: +///False/0' => [fn() => new SassCalculation('calc', [
            new SassCalculationOperation(
                CalculationOperator::from('+'),
                new SassCalculationOperation(
                    CalculationOperator::from('/'),
                    new SassString('var(--a)'),
                    new SassString('var(--b)'),
                ),
                new SassString('var(--x)'),
            ),
        ]), false, 'outer(calc(var(--a) / var(--b) + var(--x)))'],
        '21: +///True/0' => [fn() => new SassCalculation('calc', [
            new SassCalculationOperation(
                CalculationOperator::from('+'),
                new SassString('var(--x)'),
                new SassCalculationOperation(
                    CalculationOperator::from('/'),
                    new SassString('var(--a)'),
                    new SassString('var(--b)'),
                ),
            ),
        ]), false, 'outer(calc(var(--x) + var(--a) / var(--b)))'],
        '24: -/+/False/0' => [fn() => new SassCalculation('calc', [
            new SassCalculationOperation(
                CalculationOperator::from('-'),
                new SassCalculationOperation(
                    CalculationOperator::from('+'),
                    new SassString('var(--a)'),
                    new SassString('var(--b)'),
                ),
                new SassString('var(--x)'),
            ),
        ]), false, 'outer(calc(var(--a) + var(--b) - var(--x)))'],
        '27: -/+/True/0' => [fn() => new SassCalculation('calc', [
            new SassCalculationOperation(
                CalculationOperator::from('-'),
                new SassString('var(--x)'),
                new SassCalculationOperation(
                    CalculationOperator::from('+'),
                    new SassString('var(--a)'),
                    new SassString('var(--b)'),
                ),
            ),
        ]), false, 'outer(calc(var(--x) - (var(--a) + var(--b))))'],
        '30: -/-/False/0' => [fn() => new SassCalculation('calc', [
            new SassCalculationOperation(
                CalculationOperator::from('-'),
                new SassCalculationOperation(
                    CalculationOperator::from('-'),
                    new SassString('var(--a)'),
                    new SassString('var(--b)'),
                ),
                new SassString('var(--x)'),
            ),
        ]), false, 'outer(calc(var(--a) - var(--b) - var(--x)))'],
        '33: -/-/True/0' => [fn() => new SassCalculation('calc', [
            new SassCalculationOperation(
                CalculationOperator::from('-'),
                new SassString('var(--x)'),
                new SassCalculationOperation(
                    CalculationOperator::from('-'),
                    new SassString('var(--a)'),
                    new SassString('var(--b)'),
                ),
            ),
        ]), false, 'outer(calc(var(--x) - (var(--a) - var(--b))))'],
        '36: -/*/False/0' => [fn() => new SassCalculation('calc', [
            new SassCalculationOperation(
                CalculationOperator::from('-'),
                new SassCalculationOperation(
                    CalculationOperator::from('*'),
                    new SassString('var(--a)'),
                    new SassString('var(--b)'),
                ),
                new SassString('var(--x)'),
            ),
        ]), false, 'outer(calc(var(--a) * var(--b) - var(--x)))'],
        '39: -/*/True/0' => [fn() => new SassCalculation('calc', [
            new SassCalculationOperation(
                CalculationOperator::from('-'),
                new SassString('var(--x)'),
                new SassCalculationOperation(
                    CalculationOperator::from('*'),
                    new SassString('var(--a)'),
                    new SassString('var(--b)'),
                ),
            ),
        ]), false, 'outer(calc(var(--x) - var(--a) * var(--b)))'],
        '42: -///False/0' => [fn() => new SassCalculation('calc', [
            new SassCalculationOperation(
                CalculationOperator::from('-'),
                new SassCalculationOperation(
                    CalculationOperator::from('/'),
                    new SassString('var(--a)'),
                    new SassString('var(--b)'),
                ),
                new SassString('var(--x)'),
            ),
        ]), false, 'outer(calc(var(--a) / var(--b) - var(--x)))'],
        '45: -///True/0' => [fn() => new SassCalculation('calc', [
            new SassCalculationOperation(
                CalculationOperator::from('-'),
                new SassString('var(--x)'),
                new SassCalculationOperation(
                    CalculationOperator::from('/'),
                    new SassString('var(--a)'),
                    new SassString('var(--b)'),
                ),
            ),
        ]), false, 'outer(calc(var(--x) - var(--a) / var(--b)))'],
        '48: */+/False/0' => [fn() => new SassCalculation('calc', [
            new SassCalculationOperation(
                CalculationOperator::from('*'),
                new SassCalculationOperation(
                    CalculationOperator::from('+'),
                    new SassString('var(--a)'),
                    new SassString('var(--b)'),
                ),
                new SassString('var(--x)'),
            ),
        ]), false, 'outer(calc((var(--a) + var(--b)) * var(--x)))'],
        '51: */+/True/0' => [fn() => new SassCalculation('calc', [
            new SassCalculationOperation(
                CalculationOperator::from('*'),
                new SassString('var(--x)'),
                new SassCalculationOperation(
                    CalculationOperator::from('+'),
                    new SassString('var(--a)'),
                    new SassString('var(--b)'),
                ),
            ),
        ]), false, 'outer(calc(var(--x) * (var(--a) + var(--b))))'],
        '54: */-/False/0' => [fn() => new SassCalculation('calc', [
            new SassCalculationOperation(
                CalculationOperator::from('*'),
                new SassCalculationOperation(
                    CalculationOperator::from('-'),
                    new SassString('var(--a)'),
                    new SassString('var(--b)'),
                ),
                new SassString('var(--x)'),
            ),
        ]), false, 'outer(calc((var(--a) - var(--b)) * var(--x)))'],
        '57: */-/True/0' => [fn() => new SassCalculation('calc', [
            new SassCalculationOperation(
                CalculationOperator::from('*'),
                new SassString('var(--x)'),
                new SassCalculationOperation(
                    CalculationOperator::from('-'),
                    new SassString('var(--a)'),
                    new SassString('var(--b)'),
                ),
            ),
        ]), false, 'outer(calc(var(--x) * (var(--a) - var(--b))))'],
        '60: */*/False/0' => [fn() => new SassCalculation('calc', [
            new SassCalculationOperation(
                CalculationOperator::from('*'),
                new SassCalculationOperation(
                    CalculationOperator::from('*'),
                    new SassString('var(--a)'),
                    new SassString('var(--b)'),
                ),
                new SassString('var(--x)'),
            ),
        ]), false, 'outer(calc(var(--a) * var(--b) * var(--x)))'],
        '63: */*/True/0' => [fn() => new SassCalculation('calc', [
            new SassCalculationOperation(
                CalculationOperator::from('*'),
                new SassString('var(--x)'),
                new SassCalculationOperation(
                    CalculationOperator::from('*'),
                    new SassString('var(--a)'),
                    new SassString('var(--b)'),
                ),
            ),
        ]), false, 'outer(calc(var(--x) * var(--a) * var(--b)))'],
        '66: *///False/0' => [fn() => new SassCalculation('calc', [
            new SassCalculationOperation(
                CalculationOperator::from('*'),
                new SassCalculationOperation(
                    CalculationOperator::from('/'),
                    new SassString('var(--a)'),
                    new SassString('var(--b)'),
                ),
                new SassString('var(--x)'),
            ),
        ]), false, 'outer(calc(var(--a) / var(--b) * var(--x)))'],
        '69: *///True/0' => [fn() => new SassCalculation('calc', [
            new SassCalculationOperation(
                CalculationOperator::from('*'),
                new SassString('var(--x)'),
                new SassCalculationOperation(
                    CalculationOperator::from('/'),
                    new SassString('var(--a)'),
                    new SassString('var(--b)'),
                ),
            ),
        ]), false, 'outer(calc(var(--x) * var(--a) / var(--b)))'],
        '72: //+/False/0' => [fn() => new SassCalculation('calc', [
            new SassCalculationOperation(
                CalculationOperator::from('/'),
                new SassCalculationOperation(
                    CalculationOperator::from('+'),
                    new SassString('var(--a)'),
                    new SassString('var(--b)'),
                ),
                new SassString('var(--x)'),
            ),
        ]), false, 'outer(calc((var(--a) + var(--b)) / var(--x)))'],
        '75: //+/True/0' => [fn() => new SassCalculation('calc', [
            new SassCalculationOperation(
                CalculationOperator::from('/'),
                new SassString('var(--x)'),
                new SassCalculationOperation(
                    CalculationOperator::from('+'),
                    new SassString('var(--a)'),
                    new SassString('var(--b)'),
                ),
            ),
        ]), false, 'outer(calc(var(--x) / (var(--a) + var(--b))))'],
        '78: //-/False/0' => [fn() => new SassCalculation('calc', [
            new SassCalculationOperation(
                CalculationOperator::from('/'),
                new SassCalculationOperation(
                    CalculationOperator::from('-'),
                    new SassString('var(--a)'),
                    new SassString('var(--b)'),
                ),
                new SassString('var(--x)'),
            ),
        ]), false, 'outer(calc((var(--a) - var(--b)) / var(--x)))'],
        '81: //-/True/0' => [fn() => new SassCalculation('calc', [
            new SassCalculationOperation(
                CalculationOperator::from('/'),
                new SassString('var(--x)'),
                new SassCalculationOperation(
                    CalculationOperator::from('-'),
                    new SassString('var(--a)'),
                    new SassString('var(--b)'),
                ),
            ),
        ]), false, 'outer(calc(var(--x) / (var(--a) - var(--b))))'],
        '84: //*/False/0' => [fn() => new SassCalculation('calc', [
            new SassCalculationOperation(
                CalculationOperator::from('/'),
                new SassCalculationOperation(
                    CalculationOperator::from('*'),
                    new SassString('var(--a)'),
                    new SassString('var(--b)'),
                ),
                new SassString('var(--x)'),
            ),
        ]), false, 'outer(calc(var(--a) * var(--b) / var(--x)))'],
        '87: //*/True/0' => [fn() => new SassCalculation('calc', [
            new SassCalculationOperation(
                CalculationOperator::from('/'),
                new SassString('var(--x)'),
                new SassCalculationOperation(
                    CalculationOperator::from('*'),
                    new SassString('var(--a)'),
                    new SassString('var(--b)'),
                ),
            ),
        ]), false, 'outer(calc(var(--x) / (var(--a) * var(--b))))'],
        '90: ////False/0' => [fn() => new SassCalculation('calc', [
            new SassCalculationOperation(
                CalculationOperator::from('/'),
                new SassCalculationOperation(
                    CalculationOperator::from('/'),
                    new SassString('var(--a)'),
                    new SassString('var(--b)'),
                ),
                new SassString('var(--x)'),
            ),
        ]), false, 'outer(calc(var(--a) / var(--b) / var(--x)))'],
        '93: ////True/0' => [fn() => new SassCalculation('calc', [
            new SassCalculationOperation(
                CalculationOperator::from('/'),
                new SassString('var(--x)'),
                new SassCalculationOperation(
                    CalculationOperator::from('/'),
                    new SassString('var(--a)'),
                    new SassString('var(--b)'),
                ),
            ),
        ]), false, 'outer(calc(var(--x) / (var(--a) / var(--b))))'],
        '99: number/+/-2/px/True' => [fn() => new SassCalculation('calc', [
            new SassCalculationOperation(
                CalculationOperator::from('+'),
                new SassString('var(--x)'),
                new SassNumber(-2, 'px'),
            ),
        ]), false, 'outer(calc(var(--x) - 2px))'],
        '169: number/-/-2/px/True' => [fn() => new SassCalculation('calc', [
            new SassCalculationOperation(
                CalculationOperator::from('-'),
                new SassString('var(--x)'),
                new SassNumber(-2, 'px'),
            ),
        ]), false, 'outer(calc(var(--x) + 2px))'],
        '111: number/+/-0.0/%/True' => [fn() => new SassCalculation('calc', [
            new SassCalculationOperation(
                CalculationOperator::from('+'),
                new SassString('var(--x)'),
                new SassNumber(-1.0 * 0.0, '%'),
            ),
        ]), false, 'outer(calc(var(--x) + -0%))'],
        '149: number/+/-INF/px/True' => [fn() => new SassCalculation('calc', [
            new SassCalculationOperation(
                CalculationOperator::from('+'),
                new SassString('var(--x)'),
                new SassNumber(-INF, 'px'),
            ),
        ]), false, 'outer(calc(var(--x) - infinity * 1px))'],
        '159: number/+/NAN/px/True' => [fn() => new SassCalculation('calc', [
            new SassCalculationOperation(
                CalculationOperator::from('+'),
                new SassString('var(--x)'),
                new SassNumber(NAN, 'px'),
            ),
        ]), false, 'outer(calc(var(--x) + NaN * 1px))'],
        '245: number/*/-2/px*s/True' => [fn() => new SassCalculation('calc', [
            new SassCalculationOperation(
                CalculationOperator::from('*'),
                new SassString('var(--x)'),
                new SassNumber(-2, 'px*s'),
            ),
        ]), false, 'outer(calc(var(--x) * -2px * 1s))'],
        '315: number///-2/px*s/True' => [fn() => new SassCalculation('calc', [
            new SassCalculationOperation(
                CalculationOperator::from('/'),
                new SassString('var(--x)'),
                new SassNumber(-2, 'px*s'),
            ),
        ]), false, 'outer(calc(var(--x) / (-2px * 1s)))'],
        '376: opaque/var(--x)/1/+/False' => [fn() => new SassCalculation('calc', [
            new SassCalculationOperation(
                CalculationOperator::from('+'),
                new SassCalculationGroup(
                    new SassString('var(--x)'),
                    1,
                ),
                new SassString('var(--y)'),
            ),
        ]), false, 'outer(calc((var(--x)) + var(--y)))'],
        '396: opaque/var(--x)/3/*/False' => [fn() => new SassCalculation('calc', [
            new SassCalculationOperation(
                CalculationOperator::from('*'),
                new SassCalculationGroup(
                    new SassString('var(--x)'),
                    3,
                ),
                new SassString('var(--y)'),
            ),
        ]), false, 'outer(calc((((var(--x)))) * var(--y)))'],
        '425: opaque/var(--x) + -2px/1/+/True' => [fn() => new SassCalculation('calc', [
            new SassCalculationOperation(
                CalculationOperator::from('+'),
                new SassString('var(--y)'),
                new SassCalculationGroup(new SassString('var(--x) + -2px'), 1),
            ),
        ]), false, 'outer(calc(var(--y) + (var(--x) + -2px)))'],
        '465: opaque/A + - B/3/+/True' => [fn() => new SassCalculation('calc', [
            new SassCalculationOperation(
                CalculationOperator::from('+'),
                new SassString('var(--y)'),
                new SassCalculationGroup(new SassString('A + - B'), 3),
            ),
        ]), false, 'outer(calc(var(--y) + (((A + - B)))))'],
        '485: opaque/var(--x, " + -")/2/*/True' => [fn() => new SassCalculation('calc', [
            new SassCalculationOperation(
                CalculationOperator::from('*'),
                new SassString('var(--y)'),
                new SassCalculationGroup(new SassString('var(--x, " + -")'), 2),
            ),
        ]), false, 'outer(calc(var(--y) * ((var(--x, " + -")))))'],
        '496: root group' => [fn() => new SassCalculation('calc', [
            new SassCalculationGroup(new SassString('var(--x)'), 1),
        ]), false, 'outer(calc((var(--x))))'],
        '497: root group' => [fn() => new SassCalculation('calc', [
            new SassCalculationGroup(new SassCalculationOperation(CalculationOperator::from(
                '+',
            ), new SassString(
                'var(--x)',
            ), new SassNumber(
                1,
                'px',
            )), 1),
        ]), false, 'outer(calc(var(--x) + 1px))'],
        '498: root group' => [fn() => new SassCalculation('calc', [
            new SassCalculationGroup(new SassCalculation('min', [
                new SassNumber(1, 'px'),
                new SassNumber(2, '%'),
            ]), 1),
        ]), false, 'outer(min(1px, 2%))'],
        '499: root group' => [fn() => new SassCalculation('calc', [
            new SassCalculationGroup(new SassString('var(--x)'), 2),
        ]), false, 'outer(calc(((var(--x)))))'],
        '500: root group' => [fn() => new SassCalculation('calc', [
            new SassCalculationGroup(new SassCalculationOperation(CalculationOperator::from(
                '+',
            ), new SassString(
                'var(--x)',
            ), new SassNumber(
                1,
                'px',
            )), 2),
        ]), false, 'outer(calc(var(--x) + 1px))'],
        '501: root group' => [fn() => new SassCalculation('calc', [
            new SassCalculationGroup(new SassCalculation('min', [
                new SassNumber(1, 'px'),
                new SassNumber(2, '%'),
            ]), 2),
        ]), false, 'outer(min(1px, 2%))'],
        '502: root group' => [fn() => new SassCalculation('calc', [
            new SassCalculationGroup(new SassString('var(--x)'), 3),
        ]), false, 'outer(calc((((var(--x))))))'],
        '503: root group' => [fn() => new SassCalculation('calc', [
            new SassCalculationGroup(new SassCalculationOperation(CalculationOperator::from(
                '+',
            ), new SassString(
                'var(--x)',
            ), new SassNumber(
                1,
                'px',
            )), 3),
        ]), false, 'outer(calc(var(--x) + 1px))'],
        '504: root group' => [fn() => new SassCalculation('calc', [
            new SassCalculationGroup(new SassCalculation('min', [
                new SassNumber(1, 'px'),
                new SassNumber(2, '%'),
            ]), 3),
        ]), false, 'outer(min(1px, 2%))'],
        '505: non-calc function' => [fn() => new SassCalculation('min', [
            new SassCalculationOperation(
                CalculationOperator::from('+'),
                new SassNumber(
                    1,
                    'px',
                ),
                new SassNumber(2, '%'),
            ),
            new SassNumber(3, 'vw'),
        ]), true, 'outer([middle(min(1px + 2%, 3vw)), null])'],
        '506: non-calc function' => [fn() => new SassCalculation('min', [
            new SassCalculationGroup(new SassCalculationOperation(CalculationOperator::from(
                '-',
            ), new SassString(
                'var(--x)',
            ), new SassNumber(
                -2,
                'px',
            )), 2),
            new SassNumber(3, 'vw'),
        ]), true, 'outer([middle(min(var(--x) + 2px, 3vw)), null])'],
        '507: non-calc function' => [fn() => new SassCalculation('max', [
            new SassCalculationOperation(
                CalculationOperator::from('+'),
                new SassNumber(
                    1,
                    'px',
                ),
                new SassNumber(2, '%'),
            ),
            new SassNumber(3, 'vw'),
        ]), true, 'outer([middle(max(1px + 2%, 3vw)), null])'],
        '508: non-calc function' => [fn() => new SassCalculation('max', [
            new SassCalculationGroup(new SassCalculationOperation(CalculationOperator::from(
                '-',
            ), new SassString(
                'var(--x)',
            ), new SassNumber(
                -2,
                'px',
            )), 2),
            new SassNumber(3, 'vw'),
        ]), true, 'outer([middle(max(var(--x) + 2px, 3vw)), null])'],
        '509: non-calc function' => [fn() => new SassCalculation('hypot', [
            new SassCalculationOperation(
                CalculationOperator::from('+'),
                new SassNumber(
                    1,
                    'px',
                ),
                new SassNumber(2, '%'),
            ),
            new SassNumber(3, 'vw'),
        ]), true, 'outer([middle(hypot(1px + 2%, 3vw)), null])'],
        '510: non-calc function' => [fn() => new SassCalculation('hypot', [
            new SassCalculationGroup(new SassCalculationOperation(CalculationOperator::from(
                '-',
            ), new SassString(
                'var(--x)',
            ), new SassNumber(
                -2,
                'px',
            )), 2),
            new SassNumber(3, 'vw'),
        ]), true, 'outer([middle(hypot(var(--x) + 2px, 3vw)), null])'],
        '511: nested calc wrapper' => [fn() => new SassCalculation('min', [
            new SassCalculation('calc', [
                new SassCalculationOperation(
                    CalculationOperator::from('+'),
                    new SassNumber(
                        1,
                        'px',
                    ),
                    new SassNumber(2, '%'),
                ),
            ]),
            new SassNumber(3, 'vw'),
        ]), true, 'outer([middle(min(1px + 2%, 3vw)), null])'],
        '512: nested calc wrapper' => [fn() => new SassCalculation('calc', [
            new SassCalculationOperation(
                CalculationOperator::from('*'),
                new SassString('var(--y)'),
                new SassCalculation(
                    'calc',
                    [
                        new SassCalculationOperation(
                            CalculationOperator::from('+'),
                            new SassNumber(
                                1,
                                'px',
                            ),
                            new SassNumber(2, '%'),
                        ),

                    ],
                ),
            ),
        ]), true, 'outer([middle(calc(var(--y) * (1px + 2%))), null])'],
        '513: nested calc wrapper' => [fn() => new SassCalculation('calc', [
            new SassCalculationOperation(
                CalculationOperator::from('/'),
                new SassString('var(--y)'),
                new SassCalculation(
                    'calc',
                    [
                        new SassCalculationOperation(
                            CalculationOperator::from('+'),
                            new SassNumber(
                                1,
                                'px',
                            ),
                            new SassNumber(2, '%'),
                        ),

                    ],
                ),
            ),
        ]), true, 'outer([middle(calc(var(--y) / (1px + 2%))), null])'],
        '514: nested calc wrapper' => [fn() => new SassCalculation('min', [
            new SassCalculation('calc', [
                new SassCalculationOperation(
                    CalculationOperator::from('-'),
                    new SassString('var(--x)'),
                    new SassNumber(-2, 'px'),
                ),
            ]),
            new SassNumber(3, 'vw'),
        ]), true, 'outer([middle(min(var(--x) + 2px, 3vw)), null])'],
        '515: nested calc wrapper' => [fn() => new SassCalculation('calc', [
            new SassCalculationOperation(
                CalculationOperator::from('*'),
                new SassString('var(--y)'),
                new SassCalculation(
                    'calc',
                    [
                        new SassCalculationOperation(
                            CalculationOperator::from('-'),
                            new SassString('var(--x)'),
                            new SassNumber(
                                -2,
                                'px',
                            ),
                        ),

                    ],
                ),
            ),
        ]), true, 'outer([middle(calc(var(--y) * (var(--x) + 2px))), null])'],
        '516: nested calc wrapper' => [fn() => new SassCalculation('calc', [
            new SassCalculationOperation(
                CalculationOperator::from('/'),
                new SassString('var(--y)'),
                new SassCalculation(
                    'calc',
                    [
                        new SassCalculationOperation(
                            CalculationOperator::from('-'),
                            new SassString('var(--x)'),
                            new SassNumber(
                                -2,
                                'px',
                            ),
                        ),

                    ],
                ),
            ),
        ]), true, 'outer([middle(calc(var(--y) / (var(--x) + 2px))), null])'],
        '517: nested calc wrapper' => [fn() => new SassCalculation('min', [
            new SassCalculation('calc', [new SassString('var(--x)')]),
            new SassNumber(3, 'vw'),
        ]), true, 'outer([middle(min((var(--x)), 3vw)), null])'],
        '518: nested calc wrapper' => [fn() => new SassCalculation('calc', [
            new SassCalculationOperation(
                CalculationOperator::from('*'),
                new SassString('var(--y)'),
                new SassCalculation('calc', [new SassString('var(--x)')]),
            ),
        ]), true, 'outer([middle(calc(var(--y) * (var(--x)))), null])'],
        '519: nested calc wrapper' => [fn() => new SassCalculation('calc', [
            new SassCalculationOperation(
                CalculationOperator::from('/'),
                new SassString('var(--y)'),
                new SassCalculation('calc', [new SassString('var(--x)')]),
            ),
        ]), true, 'outer([middle(calc(var(--y) / (var(--x)))), null])'],
        '520: nested calc wrapper' => [fn() => new SassCalculation('min', [
            new SassCalculation('calc', [new SassString('var(--x) + 1px')]),
            new SassNumber(3, 'vw'),
        ]), true, 'outer([middle(min((var(--x) + 1px), 3vw)), null])'],
        '521: nested calc wrapper' => [fn() => new SassCalculation('calc', [
            new SassCalculationOperation(
                CalculationOperator::from('*'),
                new SassString('var(--y)'),
                new SassCalculation('calc', [new SassString('var(--x) + 1px')]),
            ),
        ]), true, 'outer([middle(calc(var(--y) * (var(--x) + 1px))), null])'],
        '522: nested calc wrapper' => [fn() => new SassCalculation('calc', [
            new SassCalculationOperation(
                CalculationOperator::from('/'),
                new SassString('var(--y)'),
                new SassCalculation('calc', [new SassString('var(--x) + 1px')]),
            ),
        ]), true, 'outer([middle(calc(var(--y) / (var(--x) + 1px))), null])'],
    ]);

    it('rejects compound additive operands before output', function (SassCalculation $value) {
        expect(fn() => (new CssFunctionResultBuilder())->build('outer', [$value]))
            ->toThrow(InvalidCssValueException::class, 'Compound units are not supported');
    })->with([
        [fn() => new SassCalculation('calc', [
            new SassCalculationOperation(
                CalculationOperator::from('+'),
                new SassNumber(
                    -2,
                    '/px',
                ),
                new SassString('var(--x)'),
            ),
        ])],
        [fn() => new SassCalculation('calc', [
            new SassCalculationOperation(
                CalculationOperator::from('+'),
                new SassString('var(--x)'),
                new SassNumber(-2, '/px'),
            ),
        ])],
        [fn() => new SassCalculation('calc', [
            new SassCalculationOperation(
                CalculationOperator::from('+'),
                new SassNumber(
                    -2,
                    'px*s',
                ),
                new SassString('var(--x)'),
            ),
        ])],
        [fn() => new SassCalculation('calc', [
            new SassCalculationOperation(
                CalculationOperator::from('+'),
                new SassString('var(--x)'),
                new SassNumber(-2, 'px*s'),
            ),
        ])],
        [fn() => new SassCalculation('calc', [
            new SassCalculationOperation(
                CalculationOperator::from('-'),
                new SassNumber(
                    -2,
                    '/px',
                ),
                new SassString('var(--x)'),
            ),
        ])],
        [fn() => new SassCalculation('calc', [
            new SassCalculationOperation(
                CalculationOperator::from('-'),
                new SassString('var(--x)'),
                new SassNumber(-2, '/px'),
            ),
        ])],
        [fn() => new SassCalculation('calc', [
            new SassCalculationOperation(
                CalculationOperator::from('-'),
                new SassNumber(
                    -2,
                    'px*s',
                ),
                new SassString('var(--x)'),
            ),
        ])],
        [fn() => new SassCalculation('calc', [
            new SassCalculationOperation(
                CalculationOperator::from('-'),
                new SassString('var(--x)'),
                new SassNumber(-2, 'px*s'),
            ),
        ])],
    ]);

    it('keeps raw calculation tokens guarded within operation groups', function () {
        $value = new SassCalculation('calc', [
            new SassCalculationOperation(
                CalculationOperator::Multiply,
                new SassString('var(--x)'),
                new SassCalculationGroup(new SassCalculationSequence([
                    CalculationOperator::Add,
                ]), ),
            ),
        ]);

        expect(fn() => (new CssFunctionResultBuilder())->build('outer', [$value]))->toThrow(
            LogicException::class,
        );
    });

    it('rejects invalid quoted operands within a group', function () {
        $value = new SassCalculation('calc', [
            new SassCalculationOperation(
                CalculationOperator::Add,
                new SassString('var(--x)'),
                new SassCalculationGroup(new SassString('bad', true)),
            ),
        ]);

        expect(fn() => (new CssFunctionResultBuilder())->build('outer', [$value]))->toThrow(
            InvalidCssValueException::class,
        );
    });

    it(
        'keeps structural values guarded outside calculation context',
        function (SassValue $value) {
            expect(fn() => (new CssFunctionResultBuilder())->build('outer', [$value]))->toThrow(
                LogicException::class,
            );
        },
    )->with([
        [fn() => new SassCalculationOperation(
            CalculationOperator::Add,
            new SassString('var(--x)'),
            new SassNumber(1, 'px'),
        )],
        [fn() => new SassCalculationGroup(new SassString('var(--x)'))],
    ]);

    it('shares compound number formatting without changing the default display', function () {
        $value      = new SassNumber(2, 'px*s');
        $serializer = new ValueSerializer();

        expect($serializer->serializeCalculationOperand($value))->toBe('calc(2px * 1s)')
            ->and($serializer->serializeCalculationOperand(
                $value,
                Style::EXPANDED,
                true,
            ), )->toBe('2px * 1s');
    });

    it('keeps explicit display grouping separate from canonical math grouping', function () {
        $value = new SassCalculation('calc', [
            new SassCalculationGroup(new SassCalculationOperation(
                CalculationOperator::Add,
                new SassString('var(--x)'),
                new SassNumber(-2, 'px'),
            ), 3),
        ]);

        expect((new ValueSerializer())->serialize($value, Style::COMPRESSED))->toBe(
            'calc((((var(--x) - 2px))))',
        )
            ->and((new CssFunctionResultBuilder())->build('outer', [$value])->value)->toBe(
                'outer(calc(var(--x) - 2px))',
            );
    });
});
