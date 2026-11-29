<?php

declare(strict_types=1);

use Bugo\SCSS\Output\CssFunctionResultBuilder;
use Bugo\SCSS\Values\CalculationOperator;
use Bugo\SCSS\Values\CalculationSimplifier;
use Bugo\SCSS\Values\EqualityProfile;
use Bugo\SCSS\Values\SassCalculation;
use Bugo\SCSS\Values\SassCalculationGroup;
use Bugo\SCSS\Values\SassCalculationOperation;
use Bugo\SCSS\Values\SassCssFunction;
use Bugo\SCSS\Values\SassNumber;
use Bugo\SCSS\Values\SassString;
use Bugo\SCSS\Values\ValueEquality;

describe('Canonical calculation normalization', function () {
    it(
        'preserves calculation identity and canonical arguments after normalization',
        function (
            SassCalculation $inputLeft,
            SassCalculation $inputRight,
            bool $expected,
            string $leftText,
            string $rightText,
        ) {
            $snapshot   = serialize([$inputLeft, $inputRight]);
            $simplifier = new CalculationSimplifier();
            $builder    = new CssFunctionResultBuilder();
            $left       = $simplifier->simplify($inputLeft);
            $right      = $simplifier->simplify($inputRight);

            expect($left)->toBeInstanceOf(SassCalculation::class)->and($right)->toBeInstanceOf(
                SassCalculation::class,
            );

            /** @var SassCalculation $left */
            /** @var SassCalculation $right */
            $left  = $builder->prepareCalculation($left);
            $right = $builder->prepareCalculation($right);

            foreach (EqualityProfile::cases() as $profile) {
                expect(ValueEquality::equals($left, $right, $profile))->toBe($expected)
                    ->and(ValueEquality::equals($right, $left, $profile))->toBe($expected);
            }

            expect($builder->build('outer', [$left])->value)->toBe($leftText)
                ->and($builder->build('outer', [$right])->value)->toBe($rightText)
                ->and($builder->prepareCalculation($left))->toBe($left)
                ->and(serialize([$inputLeft, $inputRight]))->toBe($snapshot);
        },
    )->with([
        '0: nested calc argument calc/0' => [fn() => new SassCalculation('calc', [
            new SassCalculation('calc', [new SassCssFunction('var', [new SassString('--x')])]),
        ]), fn() => new SassCalculation(
            'calc',
            [new SassString('(var(--x))')],
        ), true, 'outer(calc((var(--x))))', 'outer(calc((var(--x))))'],
        '1: nested calc argument calc/1' => [fn() => new SassCalculation('calc', [
            new SassCalculationGroup(new SassCalculation('calc', [
                new SassCssFunction('var', [new SassString('--x')]),
            ]), 1),
        ]), fn() => new SassCalculation(
            'calc',
            [new SassString('(var(--x))')],
        ), true, 'outer(calc((var(--x))))', 'outer(calc((var(--x))))'],
        '2: nested calc argument calc/3' => [fn() => new SassCalculation('calc', [
            new SassCalculationGroup(new SassCalculation('calc', [
                new SassCssFunction('var', [new SassString('--x')]),
            ]), 3),
        ]), fn() => new SassCalculation(
            'calc',
            [new SassString('(var(--x))')],
        ), true, 'outer(calc((var(--x))))', 'outer(calc((var(--x))))'],
        '3: negative argument calc' => [fn() => new SassCalculation('calc', [
            new SassCalculationOperation(
                CalculationOperator::from('+'),
                new SassCssFunction(
                    'var',
                    [new SassString('--x')],
                ),
                new SassNumber(-1, 'px'),
            ),
        ]), fn() => new SassCalculation(
            'calc',
            [
                new SassCalculationOperation(
                    CalculationOperator::from('-'),
                    new SassString('var(--x)'),
                    new SassNumber(1, 'px'),
                ),

            ],
        ), true, 'outer(calc(var(--x) - 1px))', 'outer(calc(var(--x) - 1px))'],
        '4: nested calc argument min/0' => [fn() => new SassCalculation('min', [
            new SassCalculation('calc', [new SassCssFunction('var', [new SassString('--x')])]),
        ]), fn() => new SassCalculation(
            'min',
            [new SassString('(var(--x))')],
        ), true, 'outer(min((var(--x))))', 'outer(min((var(--x))))'],
        '5: nested calc argument min/1' => [fn() => new SassCalculation('min', [
            new SassCalculationGroup(new SassCalculation('calc', [
                new SassCssFunction('var', [new SassString('--x')]),
            ]), 1),
        ]), fn() => new SassCalculation(
            'min',
            [new SassString('(var(--x))')],
        ), true, 'outer(min((var(--x))))', 'outer(min((var(--x))))'],
        '6: nested calc argument min/3' => [fn() => new SassCalculation('min', [
            new SassCalculationGroup(new SassCalculation('calc', [
                new SassCssFunction('var', [new SassString('--x')]),
            ]), 3),
        ]), fn() => new SassCalculation(
            'min',
            [new SassString('(var(--x))')],
        ), true, 'outer(min((var(--x))))', 'outer(min((var(--x))))'],
        '7: negative argument min' => [fn() => new SassCalculation('min', [
            new SassCalculationOperation(
                CalculationOperator::from('+'),
                new SassCssFunction(
                    'var',
                    [new SassString('--x')],
                ),
                new SassNumber(-1, 'px'),
            ),
        ]), fn() => new SassCalculation(
            'min',
            [
                new SassCalculationOperation(
                    CalculationOperator::from('-'),
                    new SassString('var(--x)'),
                    new SassNumber(1, 'px'),
                ),

            ],
        ), true, 'outer(min(var(--x) - 1px))', 'outer(min(var(--x) - 1px))'],
        '8: nested calc argument max/0' => [fn() => new SassCalculation('max', [
            new SassCalculation('calc', [new SassCssFunction('var', [new SassString('--x')])]),
        ]), fn() => new SassCalculation(
            'max',
            [new SassString('(var(--x))')],
        ), true, 'outer(max((var(--x))))', 'outer(max((var(--x))))'],
        '9: nested calc argument max/1' => [fn() => new SassCalculation('max', [
            new SassCalculationGroup(new SassCalculation('calc', [
                new SassCssFunction('var', [new SassString('--x')]),
            ]), 1),
        ]), fn() => new SassCalculation(
            'max',
            [new SassString('(var(--x))')],
        ), true, 'outer(max((var(--x))))', 'outer(max((var(--x))))'],
        '10: nested calc argument max/3' => [fn() => new SassCalculation('max', [
            new SassCalculationGroup(new SassCalculation('calc', [
                new SassCssFunction('var', [new SassString('--x')]),
            ]), 3),
        ]), fn() => new SassCalculation(
            'max',
            [new SassString('(var(--x))')],
        ), true, 'outer(max((var(--x))))', 'outer(max((var(--x))))'],
        '11: negative argument max' => [fn() => new SassCalculation('max', [
            new SassCalculationOperation(
                CalculationOperator::from('+'),
                new SassCssFunction(
                    'var',
                    [new SassString('--x')],
                ),
                new SassNumber(-1, 'px'),
            ),
        ]), fn() => new SassCalculation(
            'max',
            [
                new SassCalculationOperation(
                    CalculationOperator::from('-'),
                    new SassString('var(--x)'),
                    new SassNumber(1, 'px'),
                ),

            ],
        ), true, 'outer(max(var(--x) - 1px))', 'outer(max(var(--x) - 1px))'],
        '12: nested calc argument hypot/0' => [fn() => new SassCalculation('hypot', [
            new SassCalculation('calc', [new SassCssFunction('var', [new SassString('--x')])]),
        ]), fn() => new SassCalculation(
            'hypot',
            [new SassString('(var(--x))')],
        ), true, 'outer(hypot((var(--x))))', 'outer(hypot((var(--x))))'],
        '13: nested calc argument hypot/1' => [fn() => new SassCalculation('hypot', [
            new SassCalculationGroup(new SassCalculation('calc', [
                new SassCssFunction('var', [new SassString('--x')]),
            ]), 1),
        ]), fn() => new SassCalculation(
            'hypot',
            [new SassString('(var(--x))')],
        ), true, 'outer(hypot((var(--x))))', 'outer(hypot((var(--x))))'],
        '14: nested calc argument hypot/3' => [fn() => new SassCalculation('hypot', [
            new SassCalculationGroup(new SassCalculation('calc', [
                new SassCssFunction('var', [new SassString('--x')]),
            ]), 3),
        ]), fn() => new SassCalculation(
            'hypot',
            [new SassString('(var(--x))')],
        ), true, 'outer(hypot((var(--x))))', 'outer(hypot((var(--x))))'],
        '15: negative argument hypot' => [fn() => new SassCalculation('hypot', [
            new SassCalculationOperation(
                CalculationOperator::from('+'),
                new SassCssFunction(
                    'var',
                    [new SassString('--x')],
                ),
                new SassNumber(-1, 'px'),
            ),
        ]), fn() => new SassCalculation(
            'hypot',
            [
                new SassCalculationOperation(
                    CalculationOperator::from('-'),
                    new SassString('var(--x)'),
                    new SassNumber(1, 'px'),
                ),

            ],
        ), true, 'outer(hypot(var(--x) - 1px))', 'outer(hypot(var(--x) - 1px))'],
        '16: nested calc argument abs/0' => [fn() => new SassCalculation('abs', [
            new SassCalculation('calc', [new SassCssFunction('var', [new SassString('--x')])]),
        ]), fn() => new SassCalculation(
            'abs',
            [new SassString('(var(--x))')],
        ), true, 'outer(abs((var(--x))))', 'outer(abs((var(--x))))'],
        '17: nested calc argument abs/1' => [fn() => new SassCalculation('abs', [
            new SassCalculationGroup(new SassCalculation('calc', [
                new SassCssFunction('var', [new SassString('--x')]),
            ]), 1),
        ]), fn() => new SassCalculation(
            'abs',
            [new SassString('(var(--x))')],
        ), true, 'outer(abs((var(--x))))', 'outer(abs((var(--x))))'],
        '18: nested calc argument abs/3' => [fn() => new SassCalculation('abs', [
            new SassCalculationGroup(new SassCalculation('calc', [
                new SassCssFunction('var', [new SassString('--x')]),
            ]), 3),
        ]), fn() => new SassCalculation(
            'abs',
            [new SassString('(var(--x))')],
        ), true, 'outer(abs((var(--x))))', 'outer(abs((var(--x))))'],
        '19: negative argument abs' => [fn() => new SassCalculation('abs', [
            new SassCalculationOperation(
                CalculationOperator::from('+'),
                new SassCssFunction(
                    'var',
                    [new SassString('--x')],
                ),
                new SassNumber(-1, 'px'),
            ),
        ]), fn() => new SassCalculation(
            'abs',
            [
                new SassCalculationOperation(
                    CalculationOperator::from('-'),
                    new SassString('var(--x)'),
                    new SassNumber(1, 'px'),
                ),

            ],
        ), true, 'outer(abs(var(--x) - 1px))', 'outer(abs(var(--x) - 1px))'],
        '20: nested calc argument sign/0' => [fn() => new SassCalculation('sign', [
            new SassCalculation('calc', [new SassCssFunction('var', [new SassString('--x')])]),
        ]), fn() => new SassCalculation(
            'sign',
            [new SassString('(var(--x))')],
        ), true, 'outer(sign((var(--x))))', 'outer(sign((var(--x))))'],
        '21: nested calc argument sign/1' => [fn() => new SassCalculation('sign', [
            new SassCalculationGroup(new SassCalculation('calc', [
                new SassCssFunction('var', [new SassString('--x')]),
            ]), 1),
        ]), fn() => new SassCalculation(
            'sign',
            [new SassString('(var(--x))')],
        ), true, 'outer(sign((var(--x))))', 'outer(sign((var(--x))))'],
        '22: nested calc argument sign/3' => [fn() => new SassCalculation('sign', [
            new SassCalculationGroup(new SassCalculation('calc', [
                new SassCssFunction('var', [new SassString('--x')]),
            ]), 3),
        ]), fn() => new SassCalculation(
            'sign',
            [new SassString('(var(--x))')],
        ), true, 'outer(sign((var(--x))))', 'outer(sign((var(--x))))'],
        '23: negative argument sign' => [fn() => new SassCalculation('sign', [
            new SassCalculationOperation(
                CalculationOperator::from('+'),
                new SassCssFunction(
                    'var',
                    [new SassString('--x')],
                ),
                new SassNumber(-1, 'px'),
            ),
        ]), fn() => new SassCalculation(
            'sign',
            [
                new SassCalculationOperation(
                    CalculationOperator::from('-'),
                    new SassString('var(--x)'),
                    new SassNumber(1, 'px'),
                ),

            ],
        ), true, 'outer(sign(var(--x) - 1px))', 'outer(sign(var(--x) - 1px))'],
        '24: nested calc argument exp/0' => [fn() => new SassCalculation('exp', [
            new SassCalculation('calc', [new SassCssFunction('var', [new SassString('--x')])]),
        ]), fn() => new SassCalculation(
            'exp',
            [new SassString('(var(--x))')],
        ), true, 'outer(exp((var(--x))))', 'outer(exp((var(--x))))'],
        '25: nested calc argument exp/1' => [fn() => new SassCalculation('exp', [
            new SassCalculationGroup(new SassCalculation('calc', [
                new SassCssFunction('var', [new SassString('--x')]),
            ]), 1),
        ]), fn() => new SassCalculation(
            'exp',
            [new SassString('(var(--x))')],
        ), true, 'outer(exp((var(--x))))', 'outer(exp((var(--x))))'],
        '26: nested calc argument exp/3' => [fn() => new SassCalculation('exp', [
            new SassCalculationGroup(new SassCalculation('calc', [
                new SassCssFunction('var', [new SassString('--x')]),
            ]), 3),
        ]), fn() => new SassCalculation(
            'exp',
            [new SassString('(var(--x))')],
        ), true, 'outer(exp((var(--x))))', 'outer(exp((var(--x))))'],
        '27: negative argument exp' => [fn() => new SassCalculation('exp', [
            new SassCalculationOperation(
                CalculationOperator::from('+'),
                new SassCssFunction(
                    'var',
                    [new SassString('--x')],
                ),
                new SassNumber(-1, 'px'),
            ),
        ]), fn() => new SassCalculation(
            'exp',
            [
                new SassCalculationOperation(
                    CalculationOperator::from('-'),
                    new SassString('var(--x)'),
                    new SassNumber(1, 'px'),
                ),

            ],
        ), true, 'outer(exp(var(--x) - 1px))', 'outer(exp(var(--x) - 1px))'],
        '28: nested calc argument mod/0' => [fn() => new SassCalculation('mod', [
            new SassCalculation('calc', [new SassCssFunction('var', [new SassString('--x')])]),
            new SassNumber(2, null),
        ]), fn() => new SassCalculation(
            'mod',
            [new SassString('(var(--x))'), new SassNumber(2, null)],
        ), true, 'outer(mod((var(--x)), 2))', 'outer(mod((var(--x)), 2))'],
        '29: nested calc argument mod/1' => [fn() => new SassCalculation('mod', [
            new SassCalculationGroup(new SassCalculation('calc', [
                new SassCssFunction('var', [new SassString('--x')]),
            ]), 1),
            new SassNumber(2, null),
        ]), fn() => new SassCalculation(
            'mod',
            [new SassString('(var(--x))'), new SassNumber(2, null)],
        ), true, 'outer(mod((var(--x)), 2))', 'outer(mod((var(--x)), 2))'],
        '30: nested calc argument mod/3' => [fn() => new SassCalculation('mod', [
            new SassCalculationGroup(new SassCalculation('calc', [
                new SassCssFunction('var', [new SassString('--x')]),
            ]), 3),
            new SassNumber(2, null),
        ]), fn() => new SassCalculation(
            'mod',
            [new SassString('(var(--x))'), new SassNumber(2, null)],
        ), true, 'outer(mod((var(--x)), 2))', 'outer(mod((var(--x)), 2))'],
        '31: negative argument mod' => [fn() => new SassCalculation('mod', [
            new SassCalculationOperation(
                CalculationOperator::from('+'),
                new SassCssFunction(
                    'var',
                    [new SassString('--x')],
                ),
                new SassNumber(-1, 'px'),
            ),
            new SassNumber(2, null),
        ]), fn() => new SassCalculation(
            'mod',
            [
                new SassCalculationOperation(
                    CalculationOperator::from('-'),
                    new SassString('var(--x)'),
                    new SassNumber(1, 'px'),
                ),
                new SassNumber(2, null),

            ],
        ), true, 'outer(mod(var(--x) - 1px, 2))', 'outer(mod(var(--x) - 1px, 2))'],
        '32: nested calc argument rem/0' => [fn() => new SassCalculation('rem', [
            new SassCalculation('calc', [new SassCssFunction('var', [new SassString('--x')])]),
            new SassNumber(2, null),
        ]), fn() => new SassCalculation(
            'rem',
            [new SassString('(var(--x))'), new SassNumber(2, null)],
        ), true, 'outer(rem((var(--x)), 2))', 'outer(rem((var(--x)), 2))'],
        '33: nested calc argument rem/1' => [fn() => new SassCalculation('rem', [
            new SassCalculationGroup(new SassCalculation('calc', [
                new SassCssFunction('var', [new SassString('--x')]),
            ]), 1),
            new SassNumber(2, null),
        ]), fn() => new SassCalculation(
            'rem',
            [new SassString('(var(--x))'), new SassNumber(2, null)],
        ), true, 'outer(rem((var(--x)), 2))', 'outer(rem((var(--x)), 2))'],
        '34: nested calc argument rem/3' => [fn() => new SassCalculation('rem', [
            new SassCalculationGroup(new SassCalculation('calc', [
                new SassCssFunction('var', [new SassString('--x')]),
            ]), 3),
            new SassNumber(2, null),
        ]), fn() => new SassCalculation(
            'rem',
            [new SassString('(var(--x))'), new SassNumber(2, null)],
        ), true, 'outer(rem((var(--x)), 2))', 'outer(rem((var(--x)), 2))'],
        '35: negative argument rem' => [fn() => new SassCalculation('rem', [
            new SassCalculationOperation(
                CalculationOperator::from('+'),
                new SassCssFunction(
                    'var',
                    [new SassString('--x')],
                ),
                new SassNumber(-1, 'px'),
            ),
            new SassNumber(2, null),
        ]), fn() => new SassCalculation(
            'rem',
            [
                new SassCalculationOperation(
                    CalculationOperator::from('-'),
                    new SassString('var(--x)'),
                    new SassNumber(1, 'px'),
                ),
                new SassNumber(2, null),

            ],
        ), true, 'outer(rem(var(--x) - 1px, 2))', 'outer(rem(var(--x) - 1px, 2))'],
        '36: nested calc argument round/0' => [fn() => new SassCalculation('round', [
            new SassCalculation('calc', [new SassCssFunction('var', [new SassString('--x')])]),
            new SassNumber(2, null),
        ]), fn() => new SassCalculation(
            'round',
            [new SassString('(var(--x))'), new SassNumber(2, null)],
        ), true, 'outer(round((var(--x)), 2))', 'outer(round((var(--x)), 2))'],
        '37: nested calc argument round/1' => [fn() => new SassCalculation('round', [
            new SassCalculationGroup(new SassCalculation('calc', [
                new SassCssFunction('var', [new SassString('--x')]),
            ]), 1),
            new SassNumber(2, null),
        ]), fn() => new SassCalculation(
            'round',
            [new SassString('(var(--x))'), new SassNumber(2, null)],
        ), true, 'outer(round((var(--x)), 2))', 'outer(round((var(--x)), 2))'],
        '38: nested calc argument round/3' => [fn() => new SassCalculation('round', [
            new SassCalculationGroup(new SassCalculation('calc', [
                new SassCssFunction('var', [new SassString('--x')]),
            ]), 3),
            new SassNumber(2, null),
        ]), fn() => new SassCalculation(
            'round',
            [new SassString('(var(--x))'), new SassNumber(2, null)],
        ), true, 'outer(round((var(--x)), 2))', 'outer(round((var(--x)), 2))'],
        '39: negative argument round' => [fn() => new SassCalculation('round', [
            new SassCalculationOperation(
                CalculationOperator::from('+'),
                new SassCssFunction(
                    'var',
                    [new SassString('--x')],
                ),
                new SassNumber(-1, 'px'),
            ),
            new SassNumber(2, null),
        ]), fn() => new SassCalculation(
            'round',
            [
                new SassCalculationOperation(
                    CalculationOperator::from('-'),
                    new SassString('var(--x)'),
                    new SassNumber(1, 'px'),
                ),
                new SassNumber(2, null),

            ],
        ), true, 'outer(round(var(--x) - 1px, 2))', 'outer(round(var(--x) - 1px, 2))'],
        '40: nested calc argument clamp/0' => [fn() => new SassCalculation('clamp', [
            new SassCalculation('calc', [new SassCssFunction('var', [new SassString('--x')])]),
            new SassNumber(1, 'px'),
            new SassNumber(2, 'px'),
        ]), fn() => new SassCalculation(
            'clamp',
            [
                new SassString('(var(--x))'),
                new SassNumber(1, 'px'),
                new SassNumber(2, 'px'),

            ],
        ), true, 'outer(clamp((var(--x)), 1px, 2px))', 'outer(clamp((var(--x)), 1px, 2px))'],
        '41: nested calc argument clamp/1' => [fn() => new SassCalculation('clamp', [
            new SassCalculationGroup(new SassCalculation('calc', [
                new SassCssFunction('var', [new SassString('--x')]),
            ]), 1),
            new SassNumber(1, 'px'),
            new SassNumber(2, 'px'),
        ]), fn() => new SassCalculation(
            'clamp',
            [
                new SassString('(var(--x))'),
                new SassNumber(1, 'px'),
                new SassNumber(2, 'px'),

            ],
        ), true, 'outer(clamp((var(--x)), 1px, 2px))', 'outer(clamp((var(--x)), 1px, 2px))'],
        '42: nested calc argument clamp/3' => [fn() => new SassCalculation('clamp', [
            new SassCalculationGroup(new SassCalculation('calc', [
                new SassCssFunction('var', [new SassString('--x')]),
            ]), 3),
            new SassNumber(1, 'px'),
            new SassNumber(2, 'px'),
        ]), fn() => new SassCalculation(
            'clamp',
            [
                new SassString('(var(--x))'),
                new SassNumber(1, 'px'),
                new SassNumber(2, 'px'),

            ],
        ), true, 'outer(clamp((var(--x)), 1px, 2px))', 'outer(clamp((var(--x)), 1px, 2px))'],
        '43: negative argument clamp' => [fn() => new SassCalculation('clamp', [
            new SassCalculationOperation(
                CalculationOperator::from('+'),
                new SassCssFunction(
                    'var',
                    [new SassString('--x')],
                ),
                new SassNumber(-1, 'px'),
            ),
            new SassNumber(1, 'px'),
            new SassNumber(2, 'px'),
        ]), fn() => new SassCalculation(
            'clamp',
            [
                new SassCalculationOperation(
                    CalculationOperator::from('-'),
                    new SassString('var(--x)'),
                    new SassNumber(1, 'px'),
                ),
                new SassNumber(1, 'px'),
                new SassNumber(2, 'px'),

            ],
        ), true, 'outer(clamp(var(--x) - 1px, 1px, 2px))', 'outer(clamp(var(--x) - 1px, 1px, 2px))'],
        '44: nested calc argument sin/0' => [fn() => new SassCalculation('sin', [
            new SassCalculation('calc', [new SassCssFunction('var', [new SassString('--x')])]),
        ]), fn() => new SassCalculation(
            'sin',
            [new SassString('(var(--x))')],
        ), true, 'outer(sin((var(--x))))', 'outer(sin((var(--x))))'],
        '45: nested calc argument sin/1' => [fn() => new SassCalculation('sin', [
            new SassCalculationGroup(new SassCalculation('calc', [
                new SassCssFunction('var', [new SassString('--x')]),
            ]), 1),
        ]), fn() => new SassCalculation(
            'sin',
            [new SassString('(var(--x))')],
        ), true, 'outer(sin((var(--x))))', 'outer(sin((var(--x))))'],
        '46: nested calc argument sin/3' => [fn() => new SassCalculation('sin', [
            new SassCalculationGroup(new SassCalculation('calc', [
                new SassCssFunction('var', [new SassString('--x')]),
            ]), 3),
        ]), fn() => new SassCalculation(
            'sin',
            [new SassString('(var(--x))')],
        ), true, 'outer(sin((var(--x))))', 'outer(sin((var(--x))))'],
        '47: negative argument sin' => [fn() => new SassCalculation('sin', [
            new SassCalculationOperation(
                CalculationOperator::from('+'),
                new SassCssFunction(
                    'var',
                    [new SassString('--x')],
                ),
                new SassNumber(-1, 'px'),
            ),
        ]), fn() => new SassCalculation(
            'sin',
            [
                new SassCalculationOperation(
                    CalculationOperator::from('-'),
                    new SassString('var(--x)'),
                    new SassNumber(1, 'px'),
                ),

            ],
        ), true, 'outer(sin(var(--x) - 1px))', 'outer(sin(var(--x) - 1px))'],
        '48: nested calc argument cos/0' => [fn() => new SassCalculation('cos', [
            new SassCalculation('calc', [new SassCssFunction('var', [new SassString('--x')])]),
        ]), fn() => new SassCalculation(
            'cos',
            [new SassString('(var(--x))')],
        ), true, 'outer(cos((var(--x))))', 'outer(cos((var(--x))))'],
        '49: nested calc argument cos/1' => [fn() => new SassCalculation('cos', [
            new SassCalculationGroup(new SassCalculation('calc', [
                new SassCssFunction('var', [new SassString('--x')]),
            ]), 1),
        ]), fn() => new SassCalculation(
            'cos',
            [new SassString('(var(--x))')],
        ), true, 'outer(cos((var(--x))))', 'outer(cos((var(--x))))'],
        '50: nested calc argument cos/3' => [fn() => new SassCalculation('cos', [
            new SassCalculationGroup(new SassCalculation('calc', [
                new SassCssFunction('var', [new SassString('--x')]),
            ]), 3),
        ]), fn() => new SassCalculation(
            'cos',
            [new SassString('(var(--x))')],
        ), true, 'outer(cos((var(--x))))', 'outer(cos((var(--x))))'],
        '51: negative argument cos' => [fn() => new SassCalculation('cos', [
            new SassCalculationOperation(
                CalculationOperator::from('+'),
                new SassCssFunction(
                    'var',
                    [new SassString('--x')],
                ),
                new SassNumber(-1, 'px'),
            ),
        ]), fn() => new SassCalculation(
            'cos',
            [
                new SassCalculationOperation(
                    CalculationOperator::from('-'),
                    new SassString('var(--x)'),
                    new SassNumber(1, 'px'),
                ),

            ],
        ), true, 'outer(cos(var(--x) - 1px))', 'outer(cos(var(--x) - 1px))'],
        '52: nested calc argument tan/0' => [fn() => new SassCalculation('tan', [
            new SassCalculation('calc', [new SassCssFunction('var', [new SassString('--x')])]),
        ]), fn() => new SassCalculation(
            'tan',
            [new SassString('(var(--x))')],
        ), true, 'outer(tan((var(--x))))', 'outer(tan((var(--x))))'],
        '53: nested calc argument tan/1' => [fn() => new SassCalculation('tan', [
            new SassCalculationGroup(new SassCalculation('calc', [
                new SassCssFunction('var', [new SassString('--x')]),
            ]), 1),
        ]), fn() => new SassCalculation(
            'tan',
            [new SassString('(var(--x))')],
        ), true, 'outer(tan((var(--x))))', 'outer(tan((var(--x))))'],
        '54: nested calc argument tan/3' => [fn() => new SassCalculation('tan', [
            new SassCalculationGroup(new SassCalculation('calc', [
                new SassCssFunction('var', [new SassString('--x')]),
            ]), 3),
        ]), fn() => new SassCalculation(
            'tan',
            [new SassString('(var(--x))')],
        ), true, 'outer(tan((var(--x))))', 'outer(tan((var(--x))))'],
        '55: negative argument tan' => [fn() => new SassCalculation('tan', [
            new SassCalculationOperation(
                CalculationOperator::from('+'),
                new SassCssFunction(
                    'var',
                    [new SassString('--x')],
                ),
                new SassNumber(-1, 'px'),
            ),
        ]), fn() => new SassCalculation(
            'tan',
            [
                new SassCalculationOperation(
                    CalculationOperator::from('-'),
                    new SassString('var(--x)'),
                    new SassNumber(1, 'px'),
                ),

            ],
        ), true, 'outer(tan(var(--x) - 1px))', 'outer(tan(var(--x) - 1px))'],
        '56: nested calc argument asin/0' => [fn() => new SassCalculation('asin', [
            new SassCalculation('calc', [new SassCssFunction('var', [new SassString('--x')])]),
        ]), fn() => new SassCalculation(
            'asin',
            [new SassString('(var(--x))')],
        ), true, 'outer(asin((var(--x))))', 'outer(asin((var(--x))))'],
        '57: nested calc argument asin/1' => [fn() => new SassCalculation('asin', [
            new SassCalculationGroup(new SassCalculation('calc', [
                new SassCssFunction('var', [new SassString('--x')]),
            ]), 1),
        ]), fn() => new SassCalculation(
            'asin',
            [new SassString('(var(--x))')],
        ), true, 'outer(asin((var(--x))))', 'outer(asin((var(--x))))'],
        '58: nested calc argument asin/3' => [fn() => new SassCalculation('asin', [
            new SassCalculationGroup(new SassCalculation('calc', [
                new SassCssFunction('var', [new SassString('--x')]),
            ]), 3),
        ]), fn() => new SassCalculation(
            'asin',
            [new SassString('(var(--x))')],
        ), true, 'outer(asin((var(--x))))', 'outer(asin((var(--x))))'],
        '59: negative argument asin' => [fn() => new SassCalculation('asin', [
            new SassCalculationOperation(
                CalculationOperator::from('+'),
                new SassCssFunction(
                    'var',
                    [new SassString('--x')],
                ),
                new SassNumber(-1, 'px'),
            ),
        ]), fn() => new SassCalculation(
            'asin',
            [
                new SassCalculationOperation(
                    CalculationOperator::from('-'),
                    new SassString('var(--x)'),
                    new SassNumber(1, 'px'),
                ),

            ],
        ), true, 'outer(asin(var(--x) - 1px))', 'outer(asin(var(--x) - 1px))'],
        '60: nested calc argument acos/0' => [fn() => new SassCalculation('acos', [
            new SassCalculation('calc', [new SassCssFunction('var', [new SassString('--x')])]),
        ]), fn() => new SassCalculation(
            'acos',
            [new SassString('(var(--x))')],
        ), true, 'outer(acos((var(--x))))', 'outer(acos((var(--x))))'],
        '61: nested calc argument acos/1' => [fn() => new SassCalculation('acos', [
            new SassCalculationGroup(new SassCalculation('calc', [
                new SassCssFunction('var', [new SassString('--x')]),
            ]), 1),
        ]), fn() => new SassCalculation(
            'acos',
            [new SassString('(var(--x))')],
        ), true, 'outer(acos((var(--x))))', 'outer(acos((var(--x))))'],
        '62: nested calc argument acos/3' => [fn() => new SassCalculation('acos', [
            new SassCalculationGroup(new SassCalculation('calc', [
                new SassCssFunction('var', [new SassString('--x')]),
            ]), 3),
        ]), fn() => new SassCalculation(
            'acos',
            [new SassString('(var(--x))')],
        ), true, 'outer(acos((var(--x))))', 'outer(acos((var(--x))))'],
        '63: negative argument acos' => [fn() => new SassCalculation('acos', [
            new SassCalculationOperation(
                CalculationOperator::from('+'),
                new SassCssFunction(
                    'var',
                    [new SassString('--x')],
                ),
                new SassNumber(-1, 'px'),
            ),
        ]), fn() => new SassCalculation(
            'acos',
            [
                new SassCalculationOperation(
                    CalculationOperator::from('-'),
                    new SassString('var(--x)'),
                    new SassNumber(1, 'px'),
                ),

            ],
        ), true, 'outer(acos(var(--x) - 1px))', 'outer(acos(var(--x) - 1px))'],
        '64: nested calc argument atan/0' => [fn() => new SassCalculation('atan', [
            new SassCalculation('calc', [new SassCssFunction('var', [new SassString('--x')])]),
        ]), fn() => new SassCalculation(
            'atan',
            [new SassString('(var(--x))')],
        ), true, 'outer(atan((var(--x))))', 'outer(atan((var(--x))))'],
        '65: nested calc argument atan/1' => [fn() => new SassCalculation('atan', [
            new SassCalculationGroup(new SassCalculation('calc', [
                new SassCssFunction('var', [new SassString('--x')]),
            ]), 1),
        ]), fn() => new SassCalculation(
            'atan',
            [new SassString('(var(--x))')],
        ), true, 'outer(atan((var(--x))))', 'outer(atan((var(--x))))'],
        '66: nested calc argument atan/3' => [fn() => new SassCalculation('atan', [
            new SassCalculationGroup(new SassCalculation('calc', [
                new SassCssFunction('var', [new SassString('--x')]),
            ]), 3),
        ]), fn() => new SassCalculation(
            'atan',
            [new SassString('(var(--x))')],
        ), true, 'outer(atan((var(--x))))', 'outer(atan((var(--x))))'],
        '67: negative argument atan' => [fn() => new SassCalculation('atan', [
            new SassCalculationOperation(
                CalculationOperator::from('+'),
                new SassCssFunction(
                    'var',
                    [new SassString('--x')],
                ),
                new SassNumber(-1, 'px'),
            ),
        ]), fn() => new SassCalculation(
            'atan',
            [
                new SassCalculationOperation(
                    CalculationOperator::from('-'),
                    new SassString('var(--x)'),
                    new SassNumber(1, 'px'),
                ),

            ],
        ), true, 'outer(atan(var(--x) - 1px))', 'outer(atan(var(--x) - 1px))'],
        '68: nested calc argument atan2/0' => [fn() => new SassCalculation('atan2', [
            new SassCalculation('calc', [new SassCssFunction('var', [new SassString('--x')])]),
            new SassNumber(2, null),
        ]), fn() => new SassCalculation(
            'atan2',
            [new SassString('(var(--x))'), new SassNumber(2, null)],
        ), true, 'outer(atan2((var(--x)), 2))', 'outer(atan2((var(--x)), 2))'],
        '69: nested calc argument atan2/1' => [fn() => new SassCalculation('atan2', [
            new SassCalculationGroup(new SassCalculation('calc', [
                new SassCssFunction('var', [new SassString('--x')]),
            ]), 1),
            new SassNumber(2, null),
        ]), fn() => new SassCalculation(
            'atan2',
            [new SassString('(var(--x))'), new SassNumber(2, null)],
        ), true, 'outer(atan2((var(--x)), 2))', 'outer(atan2((var(--x)), 2))'],
        '70: nested calc argument atan2/3' => [fn() => new SassCalculation('atan2', [
            new SassCalculationGroup(new SassCalculation('calc', [
                new SassCssFunction('var', [new SassString('--x')]),
            ]), 3),
            new SassNumber(2, null),
        ]), fn() => new SassCalculation(
            'atan2',
            [new SassString('(var(--x))'), new SassNumber(2, null)],
        ), true, 'outer(atan2((var(--x)), 2))', 'outer(atan2((var(--x)), 2))'],
        '71: negative argument atan2' => [fn() => new SassCalculation('atan2', [
            new SassCalculationOperation(
                CalculationOperator::from('+'),
                new SassCssFunction(
                    'var',
                    [new SassString('--x')],
                ),
                new SassNumber(-1, 'px'),
            ),
            new SassNumber(2, null),
        ]), fn() => new SassCalculation(
            'atan2',
            [
                new SassCalculationOperation(
                    CalculationOperator::from('-'),
                    new SassString('var(--x)'),
                    new SassNumber(1, 'px'),
                ),
                new SassNumber(2, null),

            ],
        ), true, 'outer(atan2(var(--x) - 1px, 2))', 'outer(atan2(var(--x) - 1px, 2))'],
        '72: nested calc argument pow/0' => [fn() => new SassCalculation('pow', [
            new SassCalculation('calc', [new SassCssFunction('var', [new SassString('--x')])]),
            new SassNumber(2, null),
        ]), fn() => new SassCalculation(
            'pow',
            [new SassString('(var(--x))'), new SassNumber(2, null)],
        ), false, 'outer(pow(calc(var(--x)), 2))', 'outer(pow((var(--x)), 2))'],
        '73: nested calc argument pow/1' => [fn() => new SassCalculation('pow', [
            new SassCalculationGroup(new SassCalculation('calc', [
                new SassCssFunction('var', [new SassString('--x')]),
            ]), 1),
            new SassNumber(2, null),
        ]), fn() => new SassCalculation(
            'pow',
            [new SassString('(var(--x))'), new SassNumber(2, null)],
        ), false, 'outer(pow(calc(var(--x)), 2))', 'outer(pow((var(--x)), 2))'],
        '74: nested calc argument pow/3' => [fn() => new SassCalculation('pow', [
            new SassCalculationGroup(new SassCalculation('calc', [
                new SassCssFunction('var', [new SassString('--x')]),
            ]), 3),
            new SassNumber(2, null),
        ]), fn() => new SassCalculation(
            'pow',
            [new SassString('(var(--x))'), new SassNumber(2, null)],
        ), false, 'outer(pow(calc(var(--x)), 2))', 'outer(pow((var(--x)), 2))'],
        '75: negative argument pow' => [fn() => new SassCalculation('pow', [
            new SassCalculationOperation(
                CalculationOperator::from('+'),
                new SassCssFunction(
                    'var',
                    [new SassString('--x')],
                ),
                new SassNumber(-1, 'px'),
            ),
            new SassNumber(2, null),
        ]), fn() => new SassCalculation(
            'pow',
            [
                new SassCalculationOperation(
                    CalculationOperator::from('-'),
                    new SassString('var(--x)'),
                    new SassNumber(1, 'px'),
                ),
                new SassNumber(2, null),

            ],
        ), true, 'outer(pow(var(--x) - 1px, 2))', 'outer(pow(var(--x) - 1px, 2))'],
        '76: nested calc argument sqrt/0' => [fn() => new SassCalculation('sqrt', [
            new SassCalculation('calc', [new SassCssFunction('var', [new SassString('--x')])]),
        ]), fn() => new SassCalculation(
            'sqrt',
            [new SassString('(var(--x))')],
        ), true, 'outer(sqrt((var(--x))))', 'outer(sqrt((var(--x))))'],
        '77: nested calc argument sqrt/1' => [fn() => new SassCalculation('sqrt', [
            new SassCalculationGroup(new SassCalculation('calc', [
                new SassCssFunction('var', [new SassString('--x')]),
            ]), 1),
        ]), fn() => new SassCalculation(
            'sqrt',
            [new SassString('(var(--x))')],
        ), true, 'outer(sqrt((var(--x))))', 'outer(sqrt((var(--x))))'],
        '78: nested calc argument sqrt/3' => [fn() => new SassCalculation('sqrt', [
            new SassCalculationGroup(new SassCalculation('calc', [
                new SassCssFunction('var', [new SassString('--x')]),
            ]), 3),
        ]), fn() => new SassCalculation(
            'sqrt',
            [new SassString('(var(--x))')],
        ), true, 'outer(sqrt((var(--x))))', 'outer(sqrt((var(--x))))'],
        '79: negative argument sqrt' => [fn() => new SassCalculation('sqrt', [
            new SassCalculationOperation(
                CalculationOperator::from('+'),
                new SassCssFunction(
                    'var',
                    [new SassString('--x')],
                ),
                new SassNumber(-1, 'px'),
            ),
        ]), fn() => new SassCalculation(
            'sqrt',
            [
                new SassCalculationOperation(
                    CalculationOperator::from('-'),
                    new SassString('var(--x)'),
                    new SassNumber(1, 'px'),
                ),

            ],
        ), true, 'outer(sqrt(var(--x) - 1px))', 'outer(sqrt(var(--x) - 1px))'],
        '80: nested calc argument log/0' => [fn() => new SassCalculation('log', [
            new SassCalculation('calc', [new SassCssFunction('var', [new SassString('--x')])]),
        ]), fn() => new SassCalculation(
            'log',
            [new SassString('(var(--x))')],
        ), true, 'outer(log((var(--x))))', 'outer(log((var(--x))))'],
        '81: nested calc argument log/1' => [fn() => new SassCalculation('log', [
            new SassCalculationGroup(new SassCalculation('calc', [
                new SassCssFunction('var', [new SassString('--x')]),
            ]), 1),
        ]), fn() => new SassCalculation(
            'log',
            [new SassString('(var(--x))')],
        ), true, 'outer(log((var(--x))))', 'outer(log((var(--x))))'],
        '82: nested calc argument log/3' => [fn() => new SassCalculation('log', [
            new SassCalculationGroup(new SassCalculation('calc', [
                new SassCssFunction('var', [new SassString('--x')]),
            ]), 3),
        ]), fn() => new SassCalculation(
            'log',
            [new SassString('(var(--x))')],
        ), true, 'outer(log((var(--x))))', 'outer(log((var(--x))))'],
        '83: negative argument log' => [fn() => new SassCalculation('log', [
            new SassCalculationOperation(
                CalculationOperator::from('+'),
                new SassCssFunction(
                    'var',
                    [new SassString('--x')],
                ),
                new SassNumber(-1, 'px'),
            ),
        ]), fn() => new SassCalculation(
            'log',
            [
                new SassCalculationOperation(
                    CalculationOperator::from('-'),
                    new SassString('var(--x)'),
                    new SassNumber(1, 'px'),
                ),

            ],
        ), true, 'outer(log(var(--x) - 1px))', 'outer(log(var(--x) - 1px))'],
        '84: nested calc argument calc-size/0' => [fn() => new SassCalculation('calc-size', [
            new SassString('any'),
            new SassCalculation('calc', [new SassCssFunction('var', [new SassString('--x')])]),
        ]), fn() => new SassCalculation(
            'calc-size',
            [new SassString('any'), new SassString('(var(--x))')],
        ), true, 'outer(calc-size(any, (var(--x))))', 'outer(calc-size(any, (var(--x))))'],
        '85: nested calc argument calc-size/1' => [fn() => new SassCalculation('calc-size', [
            new SassString('any'),
            new SassCalculationGroup(new SassCalculation('calc', [
                new SassCssFunction('var', [new SassString('--x')]),
            ]), 1),
        ]), fn() => new SassCalculation(
            'calc-size',
            [new SassString('any'), new SassString('(var(--x))')],
        ), true, 'outer(calc-size(any, (var(--x))))', 'outer(calc-size(any, (var(--x))))'],
        '86: nested calc argument calc-size/3' => [fn() => new SassCalculation('calc-size', [
            new SassString('any'),
            new SassCalculationGroup(new SassCalculation('calc', [
                new SassCssFunction('var', [new SassString('--x')]),
            ]), 3),
        ]), fn() => new SassCalculation(
            'calc-size',
            [new SassString('any'), new SassString('(var(--x))')],
        ), true, 'outer(calc-size(any, (var(--x))))', 'outer(calc-size(any, (var(--x))))'],
        '87: negative argument calc-size' => [fn() => new SassCalculation('calc-size', [
            new SassString('any'),
            new SassCalculationOperation(
                CalculationOperator::from('+'),
                new SassCssFunction(
                    'var',
                    [new SassString('--x')],
                ),
                new SassNumber(-1, 'px'),
            ),
        ]), fn() => new SassCalculation(
            'calc-size',
            [
                new SassString('any'),
                new SassCalculationOperation(
                    CalculationOperator::from('-'),
                    new SassString('var(--x)'),
                    new SassNumber(1, 'px'),
                ),

            ],
        ), true, 'outer(calc-size(any, var(--x) - 1px))', 'outer(calc-size(any, var(--x) - 1px))'],
        '88: math grouping ++/False/1' => [fn() => new SassCalculation('calc', [
            new SassCalculationOperation(
                CalculationOperator::from('+'),
                new SassString('var(--z)'),
                new SassCalculationGroup(
                    new SassCalculationOperation(
                        CalculationOperator::from('+'),
                        new SassCssFunction('var', [new SassString('--x')]),
                        new SassCssFunction('var', [new SassString('--y')]),
                    ),
                    1,
                ),
            ),
        ]), fn() => new SassCalculation(
            'calc',
            [
                new SassCalculationOperation(
                    CalculationOperator::from('+'),
                    new SassString('var(--z)'),
                    new SassCalculationOperation(
                        CalculationOperator::from('+'),
                        new SassCssFunction('var', [new SassString('--x')]),
                        new SassCssFunction('var', [new SassString('--y')]),
                    ),
                ),

            ],
        ), true, 'outer(calc(var(--z) + var(--x) + var(--y)))', 'outer(calc(var(--z) + var(--x) + var(--y)))'],
        '89: math grouping ++/False/3' => [fn() => new SassCalculation('calc', [
            new SassCalculationOperation(
                CalculationOperator::from('+'),
                new SassString('var(--z)'),
                new SassCalculationGroup(
                    new SassCalculationOperation(
                        CalculationOperator::from('+'),
                        new SassCssFunction('var', [new SassString('--x')]),
                        new SassCssFunction('var', [new SassString('--y')]),
                    ),
                    3,
                ),
            ),
        ]), fn() => new SassCalculation(
            'calc',
            [
                new SassCalculationOperation(
                    CalculationOperator::from('+'),
                    new SassString('var(--z)'),
                    new SassCalculationOperation(
                        CalculationOperator::from('+'),
                        new SassCssFunction('var', [new SassString('--x')]),
                        new SassCssFunction('var', [new SassString('--y')]),
                    ),
                ),

            ],
        ), true, 'outer(calc(var(--z) + var(--x) + var(--y)))', 'outer(calc(var(--z) + var(--x) + var(--y)))'],
        '90: math grouping ++/True/1' => [fn() => new SassCalculation('calc', [
            new SassCalculationOperation(
                CalculationOperator::from('+'),
                new SassCalculationGroup(
                    new SassCalculationOperation(
                        CalculationOperator::from('+'),
                        new SassCssFunction('var', [new SassString('--x')]),
                        new SassCssFunction('var', [new SassString('--y')]),
                    ),
                    1,
                ),
                new SassString('var(--z)'),
            ),
        ]), fn() => new SassCalculation(
            'calc',
            [
                new SassCalculationOperation(
                    CalculationOperator::from('+'),
                    new SassCalculationOperation(
                        CalculationOperator::from('+'),
                        new SassCssFunction('var', [new SassString('--x')]),
                        new SassCssFunction('var', [new SassString('--y')]),
                    ),
                    new SassString('var(--z)'),
                ),

            ],
        ), true, 'outer(calc(var(--x) + var(--y) + var(--z)))', 'outer(calc(var(--x) + var(--y) + var(--z)))'],
        '91: math grouping ++/True/3' => [fn() => new SassCalculation('calc', [
            new SassCalculationOperation(
                CalculationOperator::from('+'),
                new SassCalculationGroup(
                    new SassCalculationOperation(
                        CalculationOperator::from('+'),
                        new SassCssFunction('var', [new SassString('--x')]),
                        new SassCssFunction('var', [new SassString('--y')]),
                    ),
                    3,
                ),
                new SassString('var(--z)'),
            ),
        ]), fn() => new SassCalculation(
            'calc',
            [
                new SassCalculationOperation(
                    CalculationOperator::from('+'),
                    new SassCalculationOperation(
                        CalculationOperator::from('+'),
                        new SassCssFunction('var', [new SassString('--x')]),
                        new SassCssFunction('var', [new SassString('--y')]),
                    ),
                    new SassString('var(--z)'),
                ),

            ],
        ), true, 'outer(calc(var(--x) + var(--y) + var(--z)))', 'outer(calc(var(--x) + var(--y) + var(--z)))'],
        '92: math grouping +-/False/1' => [fn() => new SassCalculation('calc', [
            new SassCalculationOperation(
                CalculationOperator::from('+'),
                new SassString('var(--z)'),
                new SassCalculationGroup(
                    new SassCalculationOperation(
                        CalculationOperator::from('-'),
                        new SassCssFunction('var', [new SassString('--x')]),
                        new SassCssFunction('var', [new SassString('--y')]),
                    ),
                    1,
                ),
            ),
        ]), fn() => new SassCalculation(
            'calc',
            [
                new SassCalculationOperation(
                    CalculationOperator::from('+'),
                    new SassString('var(--z)'),
                    new SassCalculationOperation(
                        CalculationOperator::from('-'),
                        new SassCssFunction('var', [new SassString('--x')]),
                        new SassCssFunction('var', [new SassString('--y')]),
                    ),
                ),

            ],
        ), true, 'outer(calc(var(--z) + var(--x) - var(--y)))', 'outer(calc(var(--z) + var(--x) - var(--y)))'],
        '93: math grouping +-/False/3' => [fn() => new SassCalculation('calc', [
            new SassCalculationOperation(
                CalculationOperator::from('+'),
                new SassString('var(--z)'),
                new SassCalculationGroup(
                    new SassCalculationOperation(
                        CalculationOperator::from('-'),
                        new SassCssFunction('var', [new SassString('--x')]),
                        new SassCssFunction('var', [new SassString('--y')]),
                    ),
                    3,
                ),
            ),
        ]), fn() => new SassCalculation(
            'calc',
            [
                new SassCalculationOperation(
                    CalculationOperator::from('+'),
                    new SassString('var(--z)'),
                    new SassCalculationOperation(
                        CalculationOperator::from('-'),
                        new SassCssFunction('var', [new SassString('--x')]),
                        new SassCssFunction('var', [new SassString('--y')]),
                    ),
                ),

            ],
        ), true, 'outer(calc(var(--z) + var(--x) - var(--y)))', 'outer(calc(var(--z) + var(--x) - var(--y)))'],
        '94: math grouping +-/True/1' => [fn() => new SassCalculation('calc', [
            new SassCalculationOperation(
                CalculationOperator::from('+'),
                new SassCalculationGroup(
                    new SassCalculationOperation(
                        CalculationOperator::from('-'),
                        new SassCssFunction('var', [new SassString('--x')]),
                        new SassCssFunction('var', [new SassString('--y')]),
                    ),
                    1,
                ),
                new SassString('var(--z)'),
            ),
        ]), fn() => new SassCalculation(
            'calc',
            [
                new SassCalculationOperation(
                    CalculationOperator::from('+'),
                    new SassCalculationOperation(
                        CalculationOperator::from('-'),
                        new SassCssFunction('var', [new SassString('--x')]),
                        new SassCssFunction('var', [new SassString('--y')]),
                    ),
                    new SassString('var(--z)'),
                ),

            ],
        ), true, 'outer(calc(var(--x) - var(--y) + var(--z)))', 'outer(calc(var(--x) - var(--y) + var(--z)))'],
        '95: math grouping +-/True/3' => [fn() => new SassCalculation('calc', [
            new SassCalculationOperation(
                CalculationOperator::from('+'),
                new SassCalculationGroup(
                    new SassCalculationOperation(
                        CalculationOperator::from('-'),
                        new SassCssFunction('var', [new SassString('--x')]),
                        new SassCssFunction('var', [new SassString('--y')]),
                    ),
                    3,
                ),
                new SassString('var(--z)'),
            ),
        ]), fn() => new SassCalculation(
            'calc',
            [
                new SassCalculationOperation(
                    CalculationOperator::from('+'),
                    new SassCalculationOperation(
                        CalculationOperator::from('-'),
                        new SassCssFunction('var', [new SassString('--x')]),
                        new SassCssFunction('var', [new SassString('--y')]),
                    ),
                    new SassString('var(--z)'),
                ),

            ],
        ), true, 'outer(calc(var(--x) - var(--y) + var(--z)))', 'outer(calc(var(--x) - var(--y) + var(--z)))'],
        '96: math grouping +*/False/1' => [fn() => new SassCalculation('calc', [
            new SassCalculationOperation(
                CalculationOperator::from('+'),
                new SassString('var(--z)'),
                new SassCalculationGroup(
                    new SassCalculationOperation(
                        CalculationOperator::from('*'),
                        new SassCssFunction('var', [new SassString('--x')]),
                        new SassCssFunction('var', [new SassString('--y')]),
                    ),
                    1,
                ),
            ),
        ]), fn() => new SassCalculation(
            'calc',
            [
                new SassCalculationOperation(
                    CalculationOperator::from('+'),
                    new SassString('var(--z)'),
                    new SassCalculationOperation(
                        CalculationOperator::from('*'),
                        new SassCssFunction('var', [new SassString('--x')]),
                        new SassCssFunction('var', [new SassString('--y')]),
                    ),
                ),

            ],
        ), true, 'outer(calc(var(--z) + var(--x) * var(--y)))', 'outer(calc(var(--z) + var(--x) * var(--y)))'],
        '97: math grouping +*/False/3' => [fn() => new SassCalculation('calc', [
            new SassCalculationOperation(
                CalculationOperator::from('+'),
                new SassString('var(--z)'),
                new SassCalculationGroup(
                    new SassCalculationOperation(
                        CalculationOperator::from('*'),
                        new SassCssFunction('var', [new SassString('--x')]),
                        new SassCssFunction('var', [new SassString('--y')]),
                    ),
                    3,
                ),
            ),
        ]), fn() => new SassCalculation(
            'calc',
            [
                new SassCalculationOperation(
                    CalculationOperator::from('+'),
                    new SassString('var(--z)'),
                    new SassCalculationOperation(
                        CalculationOperator::from('*'),
                        new SassCssFunction('var', [new SassString('--x')]),
                        new SassCssFunction('var', [new SassString('--y')]),
                    ),
                ),

            ],
        ), true, 'outer(calc(var(--z) + var(--x) * var(--y)))', 'outer(calc(var(--z) + var(--x) * var(--y)))'],
        '98: math grouping +*/True/1' => [fn() => new SassCalculation('calc', [
            new SassCalculationOperation(
                CalculationOperator::from('+'),
                new SassCalculationGroup(
                    new SassCalculationOperation(
                        CalculationOperator::from('*'),
                        new SassCssFunction('var', [new SassString('--x')]),
                        new SassCssFunction('var', [new SassString('--y')]),
                    ),
                    1,
                ),
                new SassString('var(--z)'),
            ),
        ]), fn() => new SassCalculation(
            'calc',
            [
                new SassCalculationOperation(
                    CalculationOperator::from('+'),
                    new SassCalculationOperation(
                        CalculationOperator::from('*'),
                        new SassCssFunction('var', [new SassString('--x')]),
                        new SassCssFunction('var', [new SassString('--y')]),
                    ),
                    new SassString('var(--z)'),
                ),

            ],
        ), true, 'outer(calc(var(--x) * var(--y) + var(--z)))', 'outer(calc(var(--x) * var(--y) + var(--z)))'],
        '99: math grouping +*/True/3' => [fn() => new SassCalculation('calc', [
            new SassCalculationOperation(
                CalculationOperator::from('+'),
                new SassCalculationGroup(
                    new SassCalculationOperation(
                        CalculationOperator::from('*'),
                        new SassCssFunction('var', [new SassString('--x')]),
                        new SassCssFunction('var', [new SassString('--y')]),
                    ),
                    3,
                ),
                new SassString('var(--z)'),
            ),
        ]), fn() => new SassCalculation(
            'calc',
            [
                new SassCalculationOperation(
                    CalculationOperator::from('+'),
                    new SassCalculationOperation(
                        CalculationOperator::from('*'),
                        new SassCssFunction('var', [new SassString('--x')]),
                        new SassCssFunction('var', [new SassString('--y')]),
                    ),
                    new SassString('var(--z)'),
                ),

            ],
        ), true, 'outer(calc(var(--x) * var(--y) + var(--z)))', 'outer(calc(var(--x) * var(--y) + var(--z)))'],
        '100: math grouping +//False/1' => [fn() => new SassCalculation('calc', [
            new SassCalculationOperation(
                CalculationOperator::from('+'),
                new SassString('var(--z)'),
                new SassCalculationGroup(
                    new SassCalculationOperation(
                        CalculationOperator::from('/'),
                        new SassCssFunction('var', [new SassString('--x')]),
                        new SassCssFunction('var', [new SassString('--y')]),
                    ),
                    1,
                ),
            ),
        ]), fn() => new SassCalculation(
            'calc',
            [
                new SassCalculationOperation(
                    CalculationOperator::from('+'),
                    new SassString('var(--z)'),
                    new SassCalculationOperation(
                        CalculationOperator::from('/'),
                        new SassCssFunction('var', [new SassString('--x')]),
                        new SassCssFunction('var', [new SassString('--y')]),
                    ),
                ),

            ],
        ), true, 'outer(calc(var(--z) + var(--x) / var(--y)))', 'outer(calc(var(--z) + var(--x) / var(--y)))'],
        '101: math grouping +//False/3' => [fn() => new SassCalculation('calc', [
            new SassCalculationOperation(
                CalculationOperator::from('+'),
                new SassString('var(--z)'),
                new SassCalculationGroup(
                    new SassCalculationOperation(
                        CalculationOperator::from('/'),
                        new SassCssFunction('var', [new SassString('--x')]),
                        new SassCssFunction('var', [new SassString('--y')]),
                    ),
                    3,
                ),
            ),
        ]), fn() => new SassCalculation(
            'calc',
            [
                new SassCalculationOperation(
                    CalculationOperator::from('+'),
                    new SassString('var(--z)'),
                    new SassCalculationOperation(
                        CalculationOperator::from('/'),
                        new SassCssFunction('var', [new SassString('--x')]),
                        new SassCssFunction('var', [new SassString('--y')]),
                    ),
                ),

            ],
        ), true, 'outer(calc(var(--z) + var(--x) / var(--y)))', 'outer(calc(var(--z) + var(--x) / var(--y)))'],
        '102: math grouping +//True/1' => [fn() => new SassCalculation('calc', [
            new SassCalculationOperation(
                CalculationOperator::from('+'),
                new SassCalculationGroup(
                    new SassCalculationOperation(
                        CalculationOperator::from('/'),
                        new SassCssFunction('var', [new SassString('--x')]),
                        new SassCssFunction('var', [new SassString('--y')]),
                    ),
                    1,
                ),
                new SassString('var(--z)'),
            ),
        ]), fn() => new SassCalculation(
            'calc',
            [
                new SassCalculationOperation(
                    CalculationOperator::from('+'),
                    new SassCalculationOperation(
                        CalculationOperator::from('/'),
                        new SassCssFunction('var', [new SassString('--x')]),
                        new SassCssFunction('var', [new SassString('--y')]),
                    ),
                    new SassString('var(--z)'),
                ),

            ],
        ), true, 'outer(calc(var(--x) / var(--y) + var(--z)))', 'outer(calc(var(--x) / var(--y) + var(--z)))'],
        '103: math grouping +//True/3' => [fn() => new SassCalculation('calc', [
            new SassCalculationOperation(
                CalculationOperator::from('+'),
                new SassCalculationGroup(
                    new SassCalculationOperation(
                        CalculationOperator::from('/'),
                        new SassCssFunction('var', [new SassString('--x')]),
                        new SassCssFunction('var', [new SassString('--y')]),
                    ),
                    3,
                ),
                new SassString('var(--z)'),
            ),
        ]), fn() => new SassCalculation(
            'calc',
            [
                new SassCalculationOperation(
                    CalculationOperator::from('+'),
                    new SassCalculationOperation(
                        CalculationOperator::from('/'),
                        new SassCssFunction('var', [new SassString('--x')]),
                        new SassCssFunction('var', [new SassString('--y')]),
                    ),
                    new SassString('var(--z)'),
                ),

            ],
        ), true, 'outer(calc(var(--x) / var(--y) + var(--z)))', 'outer(calc(var(--x) / var(--y) + var(--z)))'],
        '104: math grouping -+/False/1' => [fn() => new SassCalculation('calc', [
            new SassCalculationOperation(
                CalculationOperator::from('-'),
                new SassString('var(--z)'),
                new SassCalculationGroup(
                    new SassCalculationOperation(
                        CalculationOperator::from('+'),
                        new SassCssFunction('var', [new SassString('--x')]),
                        new SassCssFunction('var', [new SassString('--y')]),
                    ),
                    1,
                ),
            ),
        ]), fn() => new SassCalculation(
            'calc',
            [
                new SassCalculationOperation(
                    CalculationOperator::from('-'),
                    new SassString('var(--z)'),
                    new SassCalculationOperation(
                        CalculationOperator::from('+'),
                        new SassCssFunction('var', [new SassString('--x')]),
                        new SassCssFunction('var', [new SassString('--y')]),
                    ),
                ),

            ],
        ), true, 'outer(calc(var(--z) - (var(--x) + var(--y))))', 'outer(calc(var(--z) - (var(--x) + var(--y))))'],
        '105: math grouping -+/False/3' => [fn() => new SassCalculation('calc', [
            new SassCalculationOperation(
                CalculationOperator::from('-'),
                new SassString('var(--z)'),
                new SassCalculationGroup(
                    new SassCalculationOperation(
                        CalculationOperator::from('+'),
                        new SassCssFunction('var', [new SassString('--x')]),
                        new SassCssFunction('var', [new SassString('--y')]),
                    ),
                    3,
                ),
            ),
        ]), fn() => new SassCalculation(
            'calc',
            [
                new SassCalculationOperation(
                    CalculationOperator::from('-'),
                    new SassString('var(--z)'),
                    new SassCalculationOperation(
                        CalculationOperator::from('+'),
                        new SassCssFunction('var', [new SassString('--x')]),
                        new SassCssFunction('var', [new SassString('--y')]),
                    ),
                ),

            ],
        ), true, 'outer(calc(var(--z) - (var(--x) + var(--y))))', 'outer(calc(var(--z) - (var(--x) + var(--y))))'],
        '106: math grouping -+/True/1' => [fn() => new SassCalculation('calc', [
            new SassCalculationOperation(
                CalculationOperator::from('-'),
                new SassCalculationGroup(
                    new SassCalculationOperation(
                        CalculationOperator::from('+'),
                        new SassCssFunction('var', [new SassString('--x')]),
                        new SassCssFunction('var', [new SassString('--y')]),
                    ),
                    1,
                ),
                new SassString('var(--z)'),
            ),
        ]), fn() => new SassCalculation(
            'calc',
            [
                new SassCalculationOperation(
                    CalculationOperator::from('-'),
                    new SassCalculationOperation(
                        CalculationOperator::from('+'),
                        new SassCssFunction('var', [new SassString('--x')]),
                        new SassCssFunction('var', [new SassString('--y')]),
                    ),
                    new SassString('var(--z)'),
                ),

            ],
        ), true, 'outer(calc(var(--x) + var(--y) - var(--z)))', 'outer(calc(var(--x) + var(--y) - var(--z)))'],
        '107: math grouping -+/True/3' => [fn() => new SassCalculation('calc', [
            new SassCalculationOperation(
                CalculationOperator::from('-'),
                new SassCalculationGroup(
                    new SassCalculationOperation(
                        CalculationOperator::from('+'),
                        new SassCssFunction('var', [new SassString('--x')]),
                        new SassCssFunction('var', [new SassString('--y')]),
                    ),
                    3,
                ),
                new SassString('var(--z)'),
            ),
        ]), fn() => new SassCalculation(
            'calc',
            [
                new SassCalculationOperation(
                    CalculationOperator::from('-'),
                    new SassCalculationOperation(
                        CalculationOperator::from('+'),
                        new SassCssFunction('var', [new SassString('--x')]),
                        new SassCssFunction('var', [new SassString('--y')]),
                    ),
                    new SassString('var(--z)'),
                ),

            ],
        ), true, 'outer(calc(var(--x) + var(--y) - var(--z)))', 'outer(calc(var(--x) + var(--y) - var(--z)))'],
        '108: math grouping --/False/1' => [fn() => new SassCalculation('calc', [
            new SassCalculationOperation(
                CalculationOperator::from('-'),
                new SassString('var(--z)'),
                new SassCalculationGroup(
                    new SassCalculationOperation(
                        CalculationOperator::from('-'),
                        new SassCssFunction('var', [new SassString('--x')]),
                        new SassCssFunction('var', [new SassString('--y')]),
                    ),
                    1,
                ),
            ),
        ]), fn() => new SassCalculation(
            'calc',
            [
                new SassCalculationOperation(
                    CalculationOperator::from('-'),
                    new SassString('var(--z)'),
                    new SassCalculationOperation(
                        CalculationOperator::from('-'),
                        new SassCssFunction('var', [new SassString('--x')]),
                        new SassCssFunction('var', [new SassString('--y')]),
                    ),
                ),

            ],
        ), true, 'outer(calc(var(--z) - (var(--x) - var(--y))))', 'outer(calc(var(--z) - (var(--x) - var(--y))))'],
        '109: math grouping --/False/3' => [fn() => new SassCalculation('calc', [
            new SassCalculationOperation(
                CalculationOperator::from('-'),
                new SassString('var(--z)'),
                new SassCalculationGroup(
                    new SassCalculationOperation(
                        CalculationOperator::from('-'),
                        new SassCssFunction('var', [new SassString('--x')]),
                        new SassCssFunction('var', [new SassString('--y')]),
                    ),
                    3,
                ),
            ),
        ]), fn() => new SassCalculation(
            'calc',
            [
                new SassCalculationOperation(
                    CalculationOperator::from('-'),
                    new SassString('var(--z)'),
                    new SassCalculationOperation(
                        CalculationOperator::from('-'),
                        new SassCssFunction('var', [new SassString('--x')]),
                        new SassCssFunction('var', [new SassString('--y')]),
                    ),
                ),

            ],
        ), true, 'outer(calc(var(--z) - (var(--x) - var(--y))))', 'outer(calc(var(--z) - (var(--x) - var(--y))))'],
        '110: math grouping --/True/1' => [fn() => new SassCalculation('calc', [
            new SassCalculationOperation(
                CalculationOperator::from('-'),
                new SassCalculationGroup(
                    new SassCalculationOperation(
                        CalculationOperator::from('-'),
                        new SassCssFunction('var', [new SassString('--x')]),
                        new SassCssFunction('var', [new SassString('--y')]),
                    ),
                    1,
                ),
                new SassString('var(--z)'),
            ),
        ]), fn() => new SassCalculation(
            'calc',
            [
                new SassCalculationOperation(
                    CalculationOperator::from('-'),
                    new SassCalculationOperation(
                        CalculationOperator::from('-'),
                        new SassCssFunction('var', [new SassString('--x')]),
                        new SassCssFunction('var', [new SassString('--y')]),
                    ),
                    new SassString('var(--z)'),
                ),

            ],
        ), true, 'outer(calc(var(--x) - var(--y) - var(--z)))', 'outer(calc(var(--x) - var(--y) - var(--z)))'],
        '111: math grouping --/True/3' => [fn() => new SassCalculation('calc', [
            new SassCalculationOperation(
                CalculationOperator::from('-'),
                new SassCalculationGroup(
                    new SassCalculationOperation(
                        CalculationOperator::from('-'),
                        new SassCssFunction('var', [new SassString('--x')]),
                        new SassCssFunction('var', [new SassString('--y')]),
                    ),
                    3,
                ),
                new SassString('var(--z)'),
            ),
        ]), fn() => new SassCalculation(
            'calc',
            [
                new SassCalculationOperation(
                    CalculationOperator::from('-'),
                    new SassCalculationOperation(
                        CalculationOperator::from('-'),
                        new SassCssFunction('var', [new SassString('--x')]),
                        new SassCssFunction('var', [new SassString('--y')]),
                    ),
                    new SassString('var(--z)'),
                ),

            ],
        ), true, 'outer(calc(var(--x) - var(--y) - var(--z)))', 'outer(calc(var(--x) - var(--y) - var(--z)))'],
        '112: math grouping -*/False/1' => [fn() => new SassCalculation('calc', [
            new SassCalculationOperation(
                CalculationOperator::from('-'),
                new SassString('var(--z)'),
                new SassCalculationGroup(
                    new SassCalculationOperation(
                        CalculationOperator::from('*'),
                        new SassCssFunction('var', [new SassString('--x')]),
                        new SassCssFunction('var', [new SassString('--y')]),
                    ),
                    1,
                ),
            ),
        ]), fn() => new SassCalculation(
            'calc',
            [
                new SassCalculationOperation(
                    CalculationOperator::from('-'),
                    new SassString('var(--z)'),
                    new SassCalculationOperation(
                        CalculationOperator::from('*'),
                        new SassCssFunction('var', [new SassString('--x')]),
                        new SassCssFunction('var', [new SassString('--y')]),
                    ),
                ),

            ],
        ), true, 'outer(calc(var(--z) - var(--x) * var(--y)))', 'outer(calc(var(--z) - var(--x) * var(--y)))'],
        '113: math grouping -*/False/3' => [fn() => new SassCalculation('calc', [
            new SassCalculationOperation(
                CalculationOperator::from('-'),
                new SassString('var(--z)'),
                new SassCalculationGroup(
                    new SassCalculationOperation(
                        CalculationOperator::from('*'),
                        new SassCssFunction('var', [new SassString('--x')]),
                        new SassCssFunction('var', [new SassString('--y')]),
                    ),
                    3,
                ),
            ),
        ]), fn() => new SassCalculation(
            'calc',
            [
                new SassCalculationOperation(
                    CalculationOperator::from('-'),
                    new SassString('var(--z)'),
                    new SassCalculationOperation(
                        CalculationOperator::from('*'),
                        new SassCssFunction('var', [new SassString('--x')]),
                        new SassCssFunction('var', [new SassString('--y')]),
                    ),
                ),

            ],
        ), true, 'outer(calc(var(--z) - var(--x) * var(--y)))', 'outer(calc(var(--z) - var(--x) * var(--y)))'],
        '114: math grouping -*/True/1' => [fn() => new SassCalculation('calc', [
            new SassCalculationOperation(
                CalculationOperator::from('-'),
                new SassCalculationGroup(
                    new SassCalculationOperation(
                        CalculationOperator::from('*'),
                        new SassCssFunction('var', [new SassString('--x')]),
                        new SassCssFunction('var', [new SassString('--y')]),
                    ),
                    1,
                ),
                new SassString('var(--z)'),
            ),
        ]), fn() => new SassCalculation(
            'calc',
            [
                new SassCalculationOperation(
                    CalculationOperator::from('-'),
                    new SassCalculationOperation(
                        CalculationOperator::from('*'),
                        new SassCssFunction('var', [new SassString('--x')]),
                        new SassCssFunction('var', [new SassString('--y')]),
                    ),
                    new SassString('var(--z)'),
                ),

            ],
        ), true, 'outer(calc(var(--x) * var(--y) - var(--z)))', 'outer(calc(var(--x) * var(--y) - var(--z)))'],
        '115: math grouping -*/True/3' => [fn() => new SassCalculation('calc', [
            new SassCalculationOperation(
                CalculationOperator::from('-'),
                new SassCalculationGroup(
                    new SassCalculationOperation(
                        CalculationOperator::from('*'),
                        new SassCssFunction('var', [new SassString('--x')]),
                        new SassCssFunction('var', [new SassString('--y')]),
                    ),
                    3,
                ),
                new SassString('var(--z)'),
            ),
        ]), fn() => new SassCalculation(
            'calc',
            [
                new SassCalculationOperation(
                    CalculationOperator::from('-'),
                    new SassCalculationOperation(
                        CalculationOperator::from('*'),
                        new SassCssFunction('var', [new SassString('--x')]),
                        new SassCssFunction('var', [new SassString('--y')]),
                    ),
                    new SassString('var(--z)'),
                ),

            ],
        ), true, 'outer(calc(var(--x) * var(--y) - var(--z)))', 'outer(calc(var(--x) * var(--y) - var(--z)))'],
        '116: math grouping -//False/1' => [fn() => new SassCalculation('calc', [
            new SassCalculationOperation(
                CalculationOperator::from('-'),
                new SassString('var(--z)'),
                new SassCalculationGroup(
                    new SassCalculationOperation(
                        CalculationOperator::from('/'),
                        new SassCssFunction('var', [new SassString('--x')]),
                        new SassCssFunction('var', [new SassString('--y')]),
                    ),
                    1,
                ),
            ),
        ]), fn() => new SassCalculation(
            'calc',
            [
                new SassCalculationOperation(
                    CalculationOperator::from('-'),
                    new SassString('var(--z)'),
                    new SassCalculationOperation(
                        CalculationOperator::from('/'),
                        new SassCssFunction('var', [new SassString('--x')]),
                        new SassCssFunction('var', [new SassString('--y')]),
                    ),
                ),

            ],
        ), true, 'outer(calc(var(--z) - var(--x) / var(--y)))', 'outer(calc(var(--z) - var(--x) / var(--y)))'],
        '117: math grouping -//False/3' => [fn() => new SassCalculation('calc', [
            new SassCalculationOperation(
                CalculationOperator::from('-'),
                new SassString('var(--z)'),
                new SassCalculationGroup(
                    new SassCalculationOperation(
                        CalculationOperator::from('/'),
                        new SassCssFunction('var', [new SassString('--x')]),
                        new SassCssFunction('var', [new SassString('--y')]),
                    ),
                    3,
                ),
            ),
        ]), fn() => new SassCalculation(
            'calc',
            [
                new SassCalculationOperation(
                    CalculationOperator::from('-'),
                    new SassString('var(--z)'),
                    new SassCalculationOperation(
                        CalculationOperator::from('/'),
                        new SassCssFunction('var', [new SassString('--x')]),
                        new SassCssFunction('var', [new SassString('--y')]),
                    ),
                ),

            ],
        ), true, 'outer(calc(var(--z) - var(--x) / var(--y)))', 'outer(calc(var(--z) - var(--x) / var(--y)))'],
        '118: math grouping -//True/1' => [fn() => new SassCalculation('calc', [
            new SassCalculationOperation(
                CalculationOperator::from('-'),
                new SassCalculationGroup(
                    new SassCalculationOperation(
                        CalculationOperator::from('/'),
                        new SassCssFunction('var', [new SassString('--x')]),
                        new SassCssFunction('var', [new SassString('--y')]),
                    ),
                    1,
                ),
                new SassString('var(--z)'),
            ),
        ]), fn() => new SassCalculation(
            'calc',
            [
                new SassCalculationOperation(
                    CalculationOperator::from('-'),
                    new SassCalculationOperation(
                        CalculationOperator::from('/'),
                        new SassCssFunction('var', [new SassString('--x')]),
                        new SassCssFunction('var', [new SassString('--y')]),
                    ),
                    new SassString('var(--z)'),
                ),

            ],
        ), true, 'outer(calc(var(--x) / var(--y) - var(--z)))', 'outer(calc(var(--x) / var(--y) - var(--z)))'],
        '119: math grouping -//True/3' => [fn() => new SassCalculation('calc', [
            new SassCalculationOperation(
                CalculationOperator::from('-'),
                new SassCalculationGroup(
                    new SassCalculationOperation(
                        CalculationOperator::from('/'),
                        new SassCssFunction('var', [new SassString('--x')]),
                        new SassCssFunction('var', [new SassString('--y')]),
                    ),
                    3,
                ),
                new SassString('var(--z)'),
            ),
        ]), fn() => new SassCalculation(
            'calc',
            [
                new SassCalculationOperation(
                    CalculationOperator::from('-'),
                    new SassCalculationOperation(
                        CalculationOperator::from('/'),
                        new SassCssFunction('var', [new SassString('--x')]),
                        new SassCssFunction('var', [new SassString('--y')]),
                    ),
                    new SassString('var(--z)'),
                ),

            ],
        ), true, 'outer(calc(var(--x) / var(--y) - var(--z)))', 'outer(calc(var(--x) / var(--y) - var(--z)))'],
        '120: math grouping *+/False/1' => [fn() => new SassCalculation('calc', [
            new SassCalculationOperation(
                CalculationOperator::from('*'),
                new SassString('var(--z)'),
                new SassCalculationGroup(
                    new SassCalculationOperation(
                        CalculationOperator::from('+'),
                        new SassCssFunction('var', [new SassString('--x')]),
                        new SassCssFunction('var', [new SassString('--y')]),
                    ),
                    1,
                ),
            ),
        ]), fn() => new SassCalculation(
            'calc',
            [
                new SassCalculationOperation(
                    CalculationOperator::from('*'),
                    new SassString('var(--z)'),
                    new SassCalculationOperation(
                        CalculationOperator::from('+'),
                        new SassCssFunction('var', [new SassString('--x')]),
                        new SassCssFunction('var', [new SassString('--y')]),
                    ),
                ),

            ],
        ), true, 'outer(calc(var(--z) * (var(--x) + var(--y))))', 'outer(calc(var(--z) * (var(--x) + var(--y))))'],
        '121: math grouping *+/False/3' => [fn() => new SassCalculation('calc', [
            new SassCalculationOperation(
                CalculationOperator::from('*'),
                new SassString('var(--z)'),
                new SassCalculationGroup(
                    new SassCalculationOperation(
                        CalculationOperator::from('+'),
                        new SassCssFunction('var', [new SassString('--x')]),
                        new SassCssFunction('var', [new SassString('--y')]),
                    ),
                    3,
                ),
            ),
        ]), fn() => new SassCalculation(
            'calc',
            [
                new SassCalculationOperation(
                    CalculationOperator::from('*'),
                    new SassString('var(--z)'),
                    new SassCalculationOperation(
                        CalculationOperator::from('+'),
                        new SassCssFunction('var', [new SassString('--x')]),
                        new SassCssFunction('var', [new SassString('--y')]),
                    ),
                ),

            ],
        ), true, 'outer(calc(var(--z) * (var(--x) + var(--y))))', 'outer(calc(var(--z) * (var(--x) + var(--y))))'],
        '122: math grouping *+/True/1' => [fn() => new SassCalculation('calc', [
            new SassCalculationOperation(
                CalculationOperator::from('*'),
                new SassCalculationGroup(
                    new SassCalculationOperation(
                        CalculationOperator::from('+'),
                        new SassCssFunction('var', [new SassString('--x')]),
                        new SassCssFunction('var', [new SassString('--y')]),
                    ),
                    1,
                ),
                new SassString('var(--z)'),
            ),
        ]), fn() => new SassCalculation(
            'calc',
            [
                new SassCalculationOperation(
                    CalculationOperator::from('*'),
                    new SassCalculationOperation(
                        CalculationOperator::from('+'),
                        new SassCssFunction('var', [new SassString('--x')]),
                        new SassCssFunction('var', [new SassString('--y')]),
                    ),
                    new SassString('var(--z)'),
                ),

            ],
        ), true, 'outer(calc((var(--x) + var(--y)) * var(--z)))', 'outer(calc((var(--x) + var(--y)) * var(--z)))'],
        '123: math grouping *+/True/3' => [fn() => new SassCalculation('calc', [
            new SassCalculationOperation(
                CalculationOperator::from('*'),
                new SassCalculationGroup(
                    new SassCalculationOperation(
                        CalculationOperator::from('+'),
                        new SassCssFunction('var', [new SassString('--x')]),
                        new SassCssFunction('var', [new SassString('--y')]),
                    ),
                    3,
                ),
                new SassString('var(--z)'),
            ),
        ]), fn() => new SassCalculation(
            'calc',
            [
                new SassCalculationOperation(
                    CalculationOperator::from('*'),
                    new SassCalculationOperation(
                        CalculationOperator::from('+'),
                        new SassCssFunction('var', [new SassString('--x')]),
                        new SassCssFunction('var', [new SassString('--y')]),
                    ),
                    new SassString('var(--z)'),
                ),

            ],
        ), true, 'outer(calc((var(--x) + var(--y)) * var(--z)))', 'outer(calc((var(--x) + var(--y)) * var(--z)))'],
        '124: math grouping *-/False/1' => [fn() => new SassCalculation('calc', [
            new SassCalculationOperation(
                CalculationOperator::from('*'),
                new SassString('var(--z)'),
                new SassCalculationGroup(
                    new SassCalculationOperation(
                        CalculationOperator::from('-'),
                        new SassCssFunction('var', [new SassString('--x')]),
                        new SassCssFunction('var', [new SassString('--y')]),
                    ),
                    1,
                ),
            ),
        ]), fn() => new SassCalculation(
            'calc',
            [
                new SassCalculationOperation(
                    CalculationOperator::from('*'),
                    new SassString('var(--z)'),
                    new SassCalculationOperation(
                        CalculationOperator::from('-'),
                        new SassCssFunction('var', [new SassString('--x')]),
                        new SassCssFunction('var', [new SassString('--y')]),
                    ),
                ),

            ],
        ), true, 'outer(calc(var(--z) * (var(--x) - var(--y))))', 'outer(calc(var(--z) * (var(--x) - var(--y))))'],
        '125: math grouping *-/False/3' => [fn() => new SassCalculation('calc', [
            new SassCalculationOperation(
                CalculationOperator::from('*'),
                new SassString('var(--z)'),
                new SassCalculationGroup(
                    new SassCalculationOperation(
                        CalculationOperator::from('-'),
                        new SassCssFunction('var', [new SassString('--x')]),
                        new SassCssFunction('var', [new SassString('--y')]),
                    ),
                    3,
                ),
            ),
        ]), fn() => new SassCalculation(
            'calc',
            [
                new SassCalculationOperation(
                    CalculationOperator::from('*'),
                    new SassString('var(--z)'),
                    new SassCalculationOperation(
                        CalculationOperator::from('-'),
                        new SassCssFunction('var', [new SassString('--x')]),
                        new SassCssFunction('var', [new SassString('--y')]),
                    ),
                ),

            ],
        ), true, 'outer(calc(var(--z) * (var(--x) - var(--y))))', 'outer(calc(var(--z) * (var(--x) - var(--y))))'],
        '126: math grouping *-/True/1' => [fn() => new SassCalculation('calc', [
            new SassCalculationOperation(
                CalculationOperator::from('*'),
                new SassCalculationGroup(
                    new SassCalculationOperation(
                        CalculationOperator::from('-'),
                        new SassCssFunction('var', [new SassString('--x')]),
                        new SassCssFunction('var', [new SassString('--y')]),
                    ),
                    1,
                ),
                new SassString('var(--z)'),
            ),
        ]), fn() => new SassCalculation(
            'calc',
            [
                new SassCalculationOperation(
                    CalculationOperator::from('*'),
                    new SassCalculationOperation(
                        CalculationOperator::from('-'),
                        new SassCssFunction('var', [new SassString('--x')]),
                        new SassCssFunction('var', [new SassString('--y')]),
                    ),
                    new SassString('var(--z)'),
                ),

            ],
        ), true, 'outer(calc((var(--x) - var(--y)) * var(--z)))', 'outer(calc((var(--x) - var(--y)) * var(--z)))'],
        '127: math grouping *-/True/3' => [fn() => new SassCalculation('calc', [
            new SassCalculationOperation(
                CalculationOperator::from('*'),
                new SassCalculationGroup(
                    new SassCalculationOperation(
                        CalculationOperator::from('-'),
                        new SassCssFunction('var', [new SassString('--x')]),
                        new SassCssFunction('var', [new SassString('--y')]),
                    ),
                    3,
                ),
                new SassString('var(--z)'),
            ),
        ]), fn() => new SassCalculation(
            'calc',
            [
                new SassCalculationOperation(
                    CalculationOperator::from('*'),
                    new SassCalculationOperation(
                        CalculationOperator::from('-'),
                        new SassCssFunction('var', [new SassString('--x')]),
                        new SassCssFunction('var', [new SassString('--y')]),
                    ),
                    new SassString('var(--z)'),
                ),

            ],
        ), true, 'outer(calc((var(--x) - var(--y)) * var(--z)))', 'outer(calc((var(--x) - var(--y)) * var(--z)))'],
        '128: math grouping **/False/1' => [fn() => new SassCalculation('calc', [
            new SassCalculationOperation(
                CalculationOperator::from('*'),
                new SassString('var(--z)'),
                new SassCalculationGroup(
                    new SassCalculationOperation(
                        CalculationOperator::from('*'),
                        new SassCssFunction('var', [new SassString('--x')]),
                        new SassCssFunction('var', [new SassString('--y')]),
                    ),
                    1,
                ),
            ),
        ]), fn() => new SassCalculation(
            'calc',
            [
                new SassCalculationOperation(
                    CalculationOperator::from('*'),
                    new SassString('var(--z)'),
                    new SassCalculationOperation(
                        CalculationOperator::from('*'),
                        new SassCssFunction('var', [new SassString('--x')]),
                        new SassCssFunction('var', [new SassString('--y')]),
                    ),
                ),

            ],
        ), true, 'outer(calc(var(--z) * var(--x) * var(--y)))', 'outer(calc(var(--z) * var(--x) * var(--y)))'],
        '129: math grouping **/False/3' => [fn() => new SassCalculation('calc', [
            new SassCalculationOperation(
                CalculationOperator::from('*'),
                new SassString('var(--z)'),
                new SassCalculationGroup(
                    new SassCalculationOperation(
                        CalculationOperator::from('*'),
                        new SassCssFunction('var', [new SassString('--x')]),
                        new SassCssFunction('var', [new SassString('--y')]),
                    ),
                    3,
                ),
            ),
        ]), fn() => new SassCalculation(
            'calc',
            [
                new SassCalculationOperation(
                    CalculationOperator::from('*'),
                    new SassString('var(--z)'),
                    new SassCalculationOperation(
                        CalculationOperator::from('*'),
                        new SassCssFunction('var', [new SassString('--x')]),
                        new SassCssFunction('var', [new SassString('--y')]),
                    ),
                ),

            ],
        ), true, 'outer(calc(var(--z) * var(--x) * var(--y)))', 'outer(calc(var(--z) * var(--x) * var(--y)))'],
        '130: math grouping **/True/1' => [fn() => new SassCalculation('calc', [
            new SassCalculationOperation(
                CalculationOperator::from('*'),
                new SassCalculationGroup(
                    new SassCalculationOperation(
                        CalculationOperator::from('*'),
                        new SassCssFunction('var', [new SassString('--x')]),
                        new SassCssFunction('var', [new SassString('--y')]),
                    ),
                    1,
                ),
                new SassString('var(--z)'),
            ),
        ]), fn() => new SassCalculation(
            'calc',
            [
                new SassCalculationOperation(
                    CalculationOperator::from('*'),
                    new SassCalculationOperation(
                        CalculationOperator::from('*'),
                        new SassCssFunction('var', [new SassString('--x')]),
                        new SassCssFunction('var', [new SassString('--y')]),
                    ),
                    new SassString('var(--z)'),
                ),

            ],
        ), true, 'outer(calc(var(--x) * var(--y) * var(--z)))', 'outer(calc(var(--x) * var(--y) * var(--z)))'],
        '131: math grouping **/True/3' => [fn() => new SassCalculation('calc', [
            new SassCalculationOperation(
                CalculationOperator::from('*'),
                new SassCalculationGroup(
                    new SassCalculationOperation(
                        CalculationOperator::from('*'),
                        new SassCssFunction('var', [new SassString('--x')]),
                        new SassCssFunction('var', [new SassString('--y')]),
                    ),
                    3,
                ),
                new SassString('var(--z)'),
            ),
        ]), fn() => new SassCalculation(
            'calc',
            [
                new SassCalculationOperation(
                    CalculationOperator::from('*'),
                    new SassCalculationOperation(
                        CalculationOperator::from('*'),
                        new SassCssFunction('var', [new SassString('--x')]),
                        new SassCssFunction('var', [new SassString('--y')]),
                    ),
                    new SassString('var(--z)'),
                ),

            ],
        ), true, 'outer(calc(var(--x) * var(--y) * var(--z)))', 'outer(calc(var(--x) * var(--y) * var(--z)))'],
        '132: math grouping *//False/1' => [fn() => new SassCalculation('calc', [
            new SassCalculationOperation(
                CalculationOperator::from('*'),
                new SassString('var(--z)'),
                new SassCalculationGroup(
                    new SassCalculationOperation(
                        CalculationOperator::from('/'),
                        new SassCssFunction('var', [new SassString('--x')]),
                        new SassCssFunction('var', [new SassString('--y')]),
                    ),
                    1,
                ),
            ),
        ]), fn() => new SassCalculation(
            'calc',
            [
                new SassCalculationOperation(
                    CalculationOperator::from('*'),
                    new SassString('var(--z)'),
                    new SassCalculationOperation(
                        CalculationOperator::from('/'),
                        new SassCssFunction('var', [new SassString('--x')]),
                        new SassCssFunction('var', [new SassString('--y')]),
                    ),
                ),

            ],
        ), true, 'outer(calc(var(--z) * var(--x) / var(--y)))', 'outer(calc(var(--z) * var(--x) / var(--y)))'],
        '133: math grouping *//False/3' => [fn() => new SassCalculation('calc', [
            new SassCalculationOperation(
                CalculationOperator::from('*'),
                new SassString('var(--z)'),
                new SassCalculationGroup(
                    new SassCalculationOperation(
                        CalculationOperator::from('/'),
                        new SassCssFunction('var', [new SassString('--x')]),
                        new SassCssFunction('var', [new SassString('--y')]),
                    ),
                    3,
                ),
            ),
        ]), fn() => new SassCalculation(
            'calc',
            [
                new SassCalculationOperation(
                    CalculationOperator::from('*'),
                    new SassString('var(--z)'),
                    new SassCalculationOperation(
                        CalculationOperator::from('/'),
                        new SassCssFunction('var', [new SassString('--x')]),
                        new SassCssFunction('var', [new SassString('--y')]),
                    ),
                ),

            ],
        ), true, 'outer(calc(var(--z) * var(--x) / var(--y)))', 'outer(calc(var(--z) * var(--x) / var(--y)))'],
        '134: math grouping *//True/1' => [fn() => new SassCalculation('calc', [
            new SassCalculationOperation(
                CalculationOperator::from('*'),
                new SassCalculationGroup(
                    new SassCalculationOperation(
                        CalculationOperator::from('/'),
                        new SassCssFunction('var', [new SassString('--x')]),
                        new SassCssFunction('var', [new SassString('--y')]),
                    ),
                    1,
                ),
                new SassString('var(--z)'),
            ),
        ]), fn() => new SassCalculation(
            'calc',
            [
                new SassCalculationOperation(
                    CalculationOperator::from('*'),
                    new SassCalculationOperation(
                        CalculationOperator::from('/'),
                        new SassCssFunction('var', [new SassString('--x')]),
                        new SassCssFunction('var', [new SassString('--y')]),
                    ),
                    new SassString('var(--z)'),
                ),

            ],
        ), true, 'outer(calc(var(--x) / var(--y) * var(--z)))', 'outer(calc(var(--x) / var(--y) * var(--z)))'],
        '135: math grouping *//True/3' => [fn() => new SassCalculation('calc', [
            new SassCalculationOperation(
                CalculationOperator::from('*'),
                new SassCalculationGroup(
                    new SassCalculationOperation(
                        CalculationOperator::from('/'),
                        new SassCssFunction('var', [new SassString('--x')]),
                        new SassCssFunction('var', [new SassString('--y')]),
                    ),
                    3,
                ),
                new SassString('var(--z)'),
            ),
        ]), fn() => new SassCalculation(
            'calc',
            [
                new SassCalculationOperation(
                    CalculationOperator::from('*'),
                    new SassCalculationOperation(
                        CalculationOperator::from('/'),
                        new SassCssFunction('var', [new SassString('--x')]),
                        new SassCssFunction('var', [new SassString('--y')]),
                    ),
                    new SassString('var(--z)'),
                ),

            ],
        ), true, 'outer(calc(var(--x) / var(--y) * var(--z)))', 'outer(calc(var(--x) / var(--y) * var(--z)))'],
        '136: math grouping /+/False/1' => [fn() => new SassCalculation('calc', [
            new SassCalculationOperation(
                CalculationOperator::from('/'),
                new SassString('var(--z)'),
                new SassCalculationGroup(
                    new SassCalculationOperation(
                        CalculationOperator::from('+'),
                        new SassCssFunction('var', [new SassString('--x')]),
                        new SassCssFunction('var', [new SassString('--y')]),
                    ),
                    1,
                ),
            ),
        ]), fn() => new SassCalculation(
            'calc',
            [
                new SassCalculationOperation(
                    CalculationOperator::from('/'),
                    new SassString('var(--z)'),
                    new SassCalculationOperation(
                        CalculationOperator::from('+'),
                        new SassCssFunction('var', [new SassString('--x')]),
                        new SassCssFunction('var', [new SassString('--y')]),
                    ),
                ),

            ],
        ), true, 'outer(calc(var(--z) / (var(--x) + var(--y))))', 'outer(calc(var(--z) / (var(--x) + var(--y))))'],
        '137: math grouping /+/False/3' => [fn() => new SassCalculation('calc', [
            new SassCalculationOperation(
                CalculationOperator::from('/'),
                new SassString('var(--z)'),
                new SassCalculationGroup(
                    new SassCalculationOperation(
                        CalculationOperator::from('+'),
                        new SassCssFunction('var', [new SassString('--x')]),
                        new SassCssFunction('var', [new SassString('--y')]),
                    ),
                    3,
                ),
            ),
        ]), fn() => new SassCalculation(
            'calc',
            [
                new SassCalculationOperation(
                    CalculationOperator::from('/'),
                    new SassString('var(--z)'),
                    new SassCalculationOperation(
                        CalculationOperator::from('+'),
                        new SassCssFunction('var', [new SassString('--x')]),
                        new SassCssFunction('var', [new SassString('--y')]),
                    ),
                ),

            ],
        ), true, 'outer(calc(var(--z) / (var(--x) + var(--y))))', 'outer(calc(var(--z) / (var(--x) + var(--y))))'],
        '138: math grouping /+/True/1' => [fn() => new SassCalculation('calc', [
            new SassCalculationOperation(
                CalculationOperator::from('/'),
                new SassCalculationGroup(
                    new SassCalculationOperation(
                        CalculationOperator::from('+'),
                        new SassCssFunction('var', [new SassString('--x')]),
                        new SassCssFunction('var', [new SassString('--y')]),
                    ),
                    1,
                ),
                new SassString('var(--z)'),
            ),
        ]), fn() => new SassCalculation(
            'calc',
            [
                new SassCalculationOperation(
                    CalculationOperator::from('/'),
                    new SassCalculationOperation(
                        CalculationOperator::from('+'),
                        new SassCssFunction('var', [new SassString('--x')]),
                        new SassCssFunction('var', [new SassString('--y')]),
                    ),
                    new SassString('var(--z)'),
                ),

            ],
        ), true, 'outer(calc((var(--x) + var(--y)) / var(--z)))', 'outer(calc((var(--x) + var(--y)) / var(--z)))'],
        '139: math grouping /+/True/3' => [fn() => new SassCalculation('calc', [
            new SassCalculationOperation(
                CalculationOperator::from('/'),
                new SassCalculationGroup(
                    new SassCalculationOperation(
                        CalculationOperator::from('+'),
                        new SassCssFunction('var', [new SassString('--x')]),
                        new SassCssFunction('var', [new SassString('--y')]),
                    ),
                    3,
                ),
                new SassString('var(--z)'),
            ),
        ]), fn() => new SassCalculation(
            'calc',
            [
                new SassCalculationOperation(
                    CalculationOperator::from('/'),
                    new SassCalculationOperation(
                        CalculationOperator::from('+'),
                        new SassCssFunction('var', [new SassString('--x')]),
                        new SassCssFunction('var', [new SassString('--y')]),
                    ),
                    new SassString('var(--z)'),
                ),

            ],
        ), true, 'outer(calc((var(--x) + var(--y)) / var(--z)))', 'outer(calc((var(--x) + var(--y)) / var(--z)))'],
        '140: math grouping /-/False/1' => [fn() => new SassCalculation('calc', [
            new SassCalculationOperation(
                CalculationOperator::from('/'),
                new SassString('var(--z)'),
                new SassCalculationGroup(
                    new SassCalculationOperation(
                        CalculationOperator::from('-'),
                        new SassCssFunction('var', [new SassString('--x')]),
                        new SassCssFunction('var', [new SassString('--y')]),
                    ),
                    1,
                ),
            ),
        ]), fn() => new SassCalculation(
            'calc',
            [
                new SassCalculationOperation(
                    CalculationOperator::from('/'),
                    new SassString('var(--z)'),
                    new SassCalculationOperation(
                        CalculationOperator::from('-'),
                        new SassCssFunction('var', [new SassString('--x')]),
                        new SassCssFunction('var', [new SassString('--y')]),
                    ),
                ),

            ],
        ), true, 'outer(calc(var(--z) / (var(--x) - var(--y))))', 'outer(calc(var(--z) / (var(--x) - var(--y))))'],
        '141: math grouping /-/False/3' => [fn() => new SassCalculation('calc', [
            new SassCalculationOperation(
                CalculationOperator::from('/'),
                new SassString('var(--z)'),
                new SassCalculationGroup(
                    new SassCalculationOperation(
                        CalculationOperator::from('-'),
                        new SassCssFunction('var', [new SassString('--x')]),
                        new SassCssFunction('var', [new SassString('--y')]),
                    ),
                    3,
                ),
            ),
        ]), fn() => new SassCalculation(
            'calc',
            [
                new SassCalculationOperation(
                    CalculationOperator::from('/'),
                    new SassString('var(--z)'),
                    new SassCalculationOperation(
                        CalculationOperator::from('-'),
                        new SassCssFunction('var', [new SassString('--x')]),
                        new SassCssFunction('var', [new SassString('--y')]),
                    ),
                ),

            ],
        ), true, 'outer(calc(var(--z) / (var(--x) - var(--y))))', 'outer(calc(var(--z) / (var(--x) - var(--y))))'],
        '142: math grouping /-/True/1' => [fn() => new SassCalculation('calc', [
            new SassCalculationOperation(
                CalculationOperator::from('/'),
                new SassCalculationGroup(
                    new SassCalculationOperation(
                        CalculationOperator::from('-'),
                        new SassCssFunction('var', [new SassString('--x')]),
                        new SassCssFunction('var', [new SassString('--y')]),
                    ),
                    1,
                ),
                new SassString('var(--z)'),
            ),
        ]), fn() => new SassCalculation(
            'calc',
            [
                new SassCalculationOperation(
                    CalculationOperator::from('/'),
                    new SassCalculationOperation(
                        CalculationOperator::from('-'),
                        new SassCssFunction('var', [new SassString('--x')]),
                        new SassCssFunction('var', [new SassString('--y')]),
                    ),
                    new SassString('var(--z)'),
                ),

            ],
        ), true, 'outer(calc((var(--x) - var(--y)) / var(--z)))', 'outer(calc((var(--x) - var(--y)) / var(--z)))'],
        '143: math grouping /-/True/3' => [fn() => new SassCalculation('calc', [
            new SassCalculationOperation(
                CalculationOperator::from('/'),
                new SassCalculationGroup(
                    new SassCalculationOperation(
                        CalculationOperator::from('-'),
                        new SassCssFunction('var', [new SassString('--x')]),
                        new SassCssFunction('var', [new SassString('--y')]),
                    ),
                    3,
                ),
                new SassString('var(--z)'),
            ),
        ]), fn() => new SassCalculation(
            'calc',
            [
                new SassCalculationOperation(
                    CalculationOperator::from('/'),
                    new SassCalculationOperation(
                        CalculationOperator::from('-'),
                        new SassCssFunction('var', [new SassString('--x')]),
                        new SassCssFunction('var', [new SassString('--y')]),
                    ),
                    new SassString('var(--z)'),
                ),

            ],
        ), true, 'outer(calc((var(--x) - var(--y)) / var(--z)))', 'outer(calc((var(--x) - var(--y)) / var(--z)))'],
        '144: math grouping /*/False/1' => [fn() => new SassCalculation('calc', [
            new SassCalculationOperation(
                CalculationOperator::from('/'),
                new SassString('var(--z)'),
                new SassCalculationGroup(
                    new SassCalculationOperation(
                        CalculationOperator::from('*'),
                        new SassCssFunction('var', [new SassString('--x')]),
                        new SassCssFunction('var', [new SassString('--y')]),
                    ),
                    1,
                ),
            ),
        ]), fn() => new SassCalculation(
            'calc',
            [
                new SassCalculationOperation(
                    CalculationOperator::from('/'),
                    new SassString('var(--z)'),
                    new SassCalculationOperation(
                        CalculationOperator::from('*'),
                        new SassCssFunction('var', [new SassString('--x')]),
                        new SassCssFunction('var', [new SassString('--y')]),
                    ),
                ),

            ],
        ), true, 'outer(calc(var(--z) / (var(--x) * var(--y))))', 'outer(calc(var(--z) / (var(--x) * var(--y))))'],
        '145: math grouping /*/False/3' => [fn() => new SassCalculation('calc', [
            new SassCalculationOperation(
                CalculationOperator::from('/'),
                new SassString('var(--z)'),
                new SassCalculationGroup(
                    new SassCalculationOperation(
                        CalculationOperator::from('*'),
                        new SassCssFunction('var', [new SassString('--x')]),
                        new SassCssFunction('var', [new SassString('--y')]),
                    ),
                    3,
                ),
            ),
        ]), fn() => new SassCalculation(
            'calc',
            [
                new SassCalculationOperation(
                    CalculationOperator::from('/'),
                    new SassString('var(--z)'),
                    new SassCalculationOperation(
                        CalculationOperator::from('*'),
                        new SassCssFunction('var', [new SassString('--x')]),
                        new SassCssFunction('var', [new SassString('--y')]),
                    ),
                ),

            ],
        ), true, 'outer(calc(var(--z) / (var(--x) * var(--y))))', 'outer(calc(var(--z) / (var(--x) * var(--y))))'],
        '146: math grouping /*/True/1' => [fn() => new SassCalculation('calc', [
            new SassCalculationOperation(
                CalculationOperator::from('/'),
                new SassCalculationGroup(
                    new SassCalculationOperation(
                        CalculationOperator::from('*'),
                        new SassCssFunction('var', [new SassString('--x')]),
                        new SassCssFunction('var', [new SassString('--y')]),
                    ),
                    1,
                ),
                new SassString('var(--z)'),
            ),
        ]), fn() => new SassCalculation(
            'calc',
            [
                new SassCalculationOperation(
                    CalculationOperator::from('/'),
                    new SassCalculationOperation(
                        CalculationOperator::from('*'),
                        new SassCssFunction('var', [new SassString('--x')]),
                        new SassCssFunction('var', [new SassString('--y')]),
                    ),
                    new SassString('var(--z)'),
                ),

            ],
        ), true, 'outer(calc(var(--x) * var(--y) / var(--z)))', 'outer(calc(var(--x) * var(--y) / var(--z)))'],
        '147: math grouping /*/True/3' => [fn() => new SassCalculation('calc', [
            new SassCalculationOperation(
                CalculationOperator::from('/'),
                new SassCalculationGroup(
                    new SassCalculationOperation(
                        CalculationOperator::from('*'),
                        new SassCssFunction('var', [new SassString('--x')]),
                        new SassCssFunction('var', [new SassString('--y')]),
                    ),
                    3,
                ),
                new SassString('var(--z)'),
            ),
        ]), fn() => new SassCalculation(
            'calc',
            [
                new SassCalculationOperation(
                    CalculationOperator::from('/'),
                    new SassCalculationOperation(
                        CalculationOperator::from('*'),
                        new SassCssFunction('var', [new SassString('--x')]),
                        new SassCssFunction('var', [new SassString('--y')]),
                    ),
                    new SassString('var(--z)'),
                ),

            ],
        ), true, 'outer(calc(var(--x) * var(--y) / var(--z)))', 'outer(calc(var(--x) * var(--y) / var(--z)))'],
        '148: math grouping ///False/1' => [fn() => new SassCalculation('calc', [
            new SassCalculationOperation(
                CalculationOperator::from('/'),
                new SassString('var(--z)'),
                new SassCalculationGroup(
                    new SassCalculationOperation(
                        CalculationOperator::from('/'),
                        new SassCssFunction('var', [new SassString('--x')]),
                        new SassCssFunction('var', [new SassString('--y')]),
                    ),
                    1,
                ),
            ),
        ]), fn() => new SassCalculation(
            'calc',
            [
                new SassCalculationOperation(
                    CalculationOperator::from('/'),
                    new SassString('var(--z)'),
                    new SassCalculationOperation(
                        CalculationOperator::from('/'),
                        new SassCssFunction('var', [new SassString('--x')]),
                        new SassCssFunction('var', [new SassString('--y')]),
                    ),
                ),

            ],
        ), true, 'outer(calc(var(--z) / (var(--x) / var(--y))))', 'outer(calc(var(--z) / (var(--x) / var(--y))))'],
        '149: math grouping ///False/3' => [fn() => new SassCalculation('calc', [
            new SassCalculationOperation(
                CalculationOperator::from('/'),
                new SassString('var(--z)'),
                new SassCalculationGroup(
                    new SassCalculationOperation(
                        CalculationOperator::from('/'),
                        new SassCssFunction('var', [new SassString('--x')]),
                        new SassCssFunction('var', [new SassString('--y')]),
                    ),
                    3,
                ),
            ),
        ]), fn() => new SassCalculation(
            'calc',
            [
                new SassCalculationOperation(
                    CalculationOperator::from('/'),
                    new SassString('var(--z)'),
                    new SassCalculationOperation(
                        CalculationOperator::from('/'),
                        new SassCssFunction('var', [new SassString('--x')]),
                        new SassCssFunction('var', [new SassString('--y')]),
                    ),
                ),

            ],
        ), true, 'outer(calc(var(--z) / (var(--x) / var(--y))))', 'outer(calc(var(--z) / (var(--x) / var(--y))))'],
        '150: math grouping ///True/1' => [fn() => new SassCalculation('calc', [
            new SassCalculationOperation(
                CalculationOperator::from('/'),
                new SassCalculationGroup(
                    new SassCalculationOperation(
                        CalculationOperator::from('/'),
                        new SassCssFunction('var', [new SassString('--x')]),
                        new SassCssFunction('var', [new SassString('--y')]),
                    ),
                    1,
                ),
                new SassString('var(--z)'),
            ),
        ]), fn() => new SassCalculation(
            'calc',
            [
                new SassCalculationOperation(
                    CalculationOperator::from('/'),
                    new SassCalculationOperation(
                        CalculationOperator::from('/'),
                        new SassCssFunction('var', [new SassString('--x')]),
                        new SassCssFunction('var', [new SassString('--y')]),
                    ),
                    new SassString('var(--z)'),
                ),

            ],
        ), true, 'outer(calc(var(--x) / var(--y) / var(--z)))', 'outer(calc(var(--x) / var(--y) / var(--z)))'],
        '151: math grouping ///True/3' => [fn() => new SassCalculation('calc', [
            new SassCalculationOperation(
                CalculationOperator::from('/'),
                new SassCalculationGroup(
                    new SassCalculationOperation(
                        CalculationOperator::from('/'),
                        new SassCssFunction('var', [new SassString('--x')]),
                        new SassCssFunction('var', [new SassString('--y')]),
                    ),
                    3,
                ),
                new SassString('var(--z)'),
            ),
        ]), fn() => new SassCalculation(
            'calc',
            [
                new SassCalculationOperation(
                    CalculationOperator::from('/'),
                    new SassCalculationOperation(
                        CalculationOperator::from('/'),
                        new SassCssFunction('var', [new SassString('--x')]),
                        new SassCssFunction('var', [new SassString('--y')]),
                    ),
                    new SassString('var(--z)'),
                ),

            ],
        ), true, 'outer(calc(var(--x) / var(--y) / var(--z)))', 'outer(calc(var(--x) / var(--y) / var(--z)))'],
        '152: call operand calc/+/0' => [fn() => new SassCalculation('calc', [
            new SassCalculationOperation(
                CalculationOperator::from('+'),
                new SassCssFunction(
                    'var',
                    [new SassString('--x')],
                ),
                new SassCalculation(
                    'calc',
                    [new SassCssFunction('var', [new SassString('--y')])],
                ),
            ),
        ]), fn() => new SassCalculation(
            'calc',
            [
                new SassCalculationOperation(
                    CalculationOperator::from('+'),
                    new SassString('var(--x)'),
                    new SassString('(var(--y))'),
                ),

            ],
        ), true, 'outer(calc(var(--x) + (var(--y))))', 'outer(calc(var(--x) + (var(--y))))'],
        '153: call operand calc/+/1' => [fn() => new SassCalculation('calc', [
            new SassCalculationOperation(
                CalculationOperator::from('+'),
                new SassCssFunction(
                    'var',
                    [new SassString('--x')],
                ),
                new SassCalculationGroup(
                    new SassCalculation(
                        'calc',
                        [new SassCssFunction('var', [new SassString('--y')])],
                    ),
                    1,
                ),
            ),
        ]), fn() => new SassCalculation(
            'calc',
            [
                new SassCalculationOperation(
                    CalculationOperator::from('+'),
                    new SassString('var(--x)'),
                    new SassString('(var(--y))'),
                ),

            ],
        ), true, 'outer(calc(var(--x) + (var(--y))))', 'outer(calc(var(--x) + (var(--y))))'],
        '154: call operand calc/+/3' => [fn() => new SassCalculation('calc', [
            new SassCalculationOperation(
                CalculationOperator::from('+'),
                new SassCssFunction(
                    'var',
                    [new SassString('--x')],
                ),
                new SassCalculationGroup(
                    new SassCalculation(
                        'calc',
                        [new SassCssFunction('var', [new SassString('--y')])],
                    ),
                    3,
                ),
            ),
        ]), fn() => new SassCalculation(
            'calc',
            [
                new SassCalculationOperation(
                    CalculationOperator::from('+'),
                    new SassString('var(--x)'),
                    new SassString('(var(--y))'),
                ),

            ],
        ), true, 'outer(calc(var(--x) + (var(--y))))', 'outer(calc(var(--x) + (var(--y))))'],
        '155: call operand calc/-/0' => [fn() => new SassCalculation('calc', [
            new SassCalculationOperation(
                CalculationOperator::from('-'),
                new SassCssFunction(
                    'var',
                    [new SassString('--x')],
                ),
                new SassCalculation(
                    'calc',
                    [new SassCssFunction('var', [new SassString('--y')])],
                ),
            ),
        ]), fn() => new SassCalculation(
            'calc',
            [
                new SassCalculationOperation(
                    CalculationOperator::from('-'),
                    new SassString('var(--x)'),
                    new SassString('(var(--y))'),
                ),

            ],
        ), true, 'outer(calc(var(--x) - (var(--y))))', 'outer(calc(var(--x) - (var(--y))))'],
        '156: call operand calc/-/1' => [fn() => new SassCalculation('calc', [
            new SassCalculationOperation(
                CalculationOperator::from('-'),
                new SassCssFunction(
                    'var',
                    [new SassString('--x')],
                ),
                new SassCalculationGroup(
                    new SassCalculation(
                        'calc',
                        [new SassCssFunction('var', [new SassString('--y')])],
                    ),
                    1,
                ),
            ),
        ]), fn() => new SassCalculation(
            'calc',
            [
                new SassCalculationOperation(
                    CalculationOperator::from('-'),
                    new SassString('var(--x)'),
                    new SassString('(var(--y))'),
                ),

            ],
        ), true, 'outer(calc(var(--x) - (var(--y))))', 'outer(calc(var(--x) - (var(--y))))'],
        '157: call operand calc/-/3' => [fn() => new SassCalculation('calc', [
            new SassCalculationOperation(
                CalculationOperator::from('-'),
                new SassCssFunction(
                    'var',
                    [new SassString('--x')],
                ),
                new SassCalculationGroup(
                    new SassCalculation(
                        'calc',
                        [new SassCssFunction('var', [new SassString('--y')])],
                    ),
                    3,
                ),
            ),
        ]), fn() => new SassCalculation(
            'calc',
            [
                new SassCalculationOperation(
                    CalculationOperator::from('-'),
                    new SassString('var(--x)'),
                    new SassString('(var(--y))'),
                ),

            ],
        ), true, 'outer(calc(var(--x) - (var(--y))))', 'outer(calc(var(--x) - (var(--y))))'],
        '158: call operand calc/*/0' => [fn() => new SassCalculation('calc', [
            new SassCalculationOperation(
                CalculationOperator::from('*'),
                new SassCssFunction(
                    'var',
                    [new SassString('--x')],
                ),
                new SassCalculation(
                    'calc',
                    [new SassCssFunction('var', [new SassString('--y')])],
                ),
            ),
        ]), fn() => new SassCalculation(
            'calc',
            [
                new SassCalculationOperation(
                    CalculationOperator::from('*'),
                    new SassString('var(--x)'),
                    new SassString('(var(--y))'),
                ),

            ],
        ), true, 'outer(calc(var(--x) * (var(--y))))', 'outer(calc(var(--x) * (var(--y))))'],
        '159: call operand calc/*/1' => [fn() => new SassCalculation('calc', [
            new SassCalculationOperation(
                CalculationOperator::from('*'),
                new SassCssFunction(
                    'var',
                    [new SassString('--x')],
                ),
                new SassCalculationGroup(
                    new SassCalculation(
                        'calc',
                        [new SassCssFunction('var', [new SassString('--y')])],
                    ),
                    1,
                ),
            ),
        ]), fn() => new SassCalculation(
            'calc',
            [
                new SassCalculationOperation(
                    CalculationOperator::from('*'),
                    new SassString('var(--x)'),
                    new SassString('(var(--y))'),
                ),

            ],
        ), true, 'outer(calc(var(--x) * (var(--y))))', 'outer(calc(var(--x) * (var(--y))))'],
        '160: call operand calc/*/3' => [fn() => new SassCalculation('calc', [
            new SassCalculationOperation(
                CalculationOperator::from('*'),
                new SassCssFunction(
                    'var',
                    [new SassString('--x')],
                ),
                new SassCalculationGroup(
                    new SassCalculation(
                        'calc',
                        [new SassCssFunction('var', [new SassString('--y')])],
                    ),
                    3,
                ),
            ),
        ]), fn() => new SassCalculation(
            'calc',
            [
                new SassCalculationOperation(
                    CalculationOperator::from('*'),
                    new SassString('var(--x)'),
                    new SassString('(var(--y))'),
                ),

            ],
        ), true, 'outer(calc(var(--x) * (var(--y))))', 'outer(calc(var(--x) * (var(--y))))'],
        '161: call operand calc///0' => [fn() => new SassCalculation('calc', [
            new SassCalculationOperation(
                CalculationOperator::from('/'),
                new SassCssFunction(
                    'var',
                    [new SassString('--x')],
                ),
                new SassCalculation(
                    'calc',
                    [new SassCssFunction('var', [new SassString('--y')])],
                ),
            ),
        ]), fn() => new SassCalculation(
            'calc',
            [
                new SassCalculationOperation(
                    CalculationOperator::from('/'),
                    new SassString('var(--x)'),
                    new SassString('(var(--y))'),
                ),

            ],
        ), true, 'outer(calc(var(--x) / (var(--y))))', 'outer(calc(var(--x) / (var(--y))))'],
        '162: call operand calc///1' => [fn() => new SassCalculation('calc', [
            new SassCalculationOperation(
                CalculationOperator::from('/'),
                new SassCssFunction(
                    'var',
                    [new SassString('--x')],
                ),
                new SassCalculationGroup(
                    new SassCalculation(
                        'calc',
                        [new SassCssFunction('var', [new SassString('--y')])],
                    ),
                    1,
                ),
            ),
        ]), fn() => new SassCalculation(
            'calc',
            [
                new SassCalculationOperation(
                    CalculationOperator::from('/'),
                    new SassString('var(--x)'),
                    new SassString('(var(--y))'),
                ),

            ],
        ), true, 'outer(calc(var(--x) / (var(--y))))', 'outer(calc(var(--x) / (var(--y))))'],
        '163: call operand calc///3' => [fn() => new SassCalculation('calc', [
            new SassCalculationOperation(
                CalculationOperator::from('/'),
                new SassCssFunction(
                    'var',
                    [new SassString('--x')],
                ),
                new SassCalculationGroup(
                    new SassCalculation(
                        'calc',
                        [new SassCssFunction('var', [new SassString('--y')])],
                    ),
                    3,
                ),
            ),
        ]), fn() => new SassCalculation(
            'calc',
            [
                new SassCalculationOperation(
                    CalculationOperator::from('/'),
                    new SassString('var(--x)'),
                    new SassString('(var(--y))'),
                ),

            ],
        ), true, 'outer(calc(var(--x) / (var(--y))))', 'outer(calc(var(--x) / (var(--y))))'],
        '164: call operand min/+/0' => [fn() => new SassCalculation('calc', [
            new SassCalculationOperation(
                CalculationOperator::from('+'),
                new SassCssFunction(
                    'var',
                    [new SassString('--x')],
                ),
                new SassCalculation(
                    'min',
                    [new SassCssFunction('var', [new SassString('--y')])],
                ),
            ),
        ]), fn() => new SassCalculation(
            'calc',
            [
                new SassCalculationOperation(
                    CalculationOperator::from('+'),
                    new SassString('var(--x)'),
                    new SassCalculation(
                        'min',
                        [new SassCssFunction('var', [new SassString('--y')])],
                    ),
                ),

            ],
        ), true, 'outer(calc(var(--x) + min(var(--y))))', 'outer(calc(var(--x) + min(var(--y))))'],
        '165: call operand min/+/1' => [fn() => new SassCalculation('calc', [
            new SassCalculationOperation(
                CalculationOperator::from('+'),
                new SassCssFunction(
                    'var',
                    [new SassString('--x')],
                ),
                new SassCalculationGroup(
                    new SassCalculation(
                        'min',
                        [new SassCssFunction('var', [new SassString('--y')])],
                    ),
                    1,
                ),
            ),
        ]), fn() => new SassCalculation(
            'calc',
            [
                new SassCalculationOperation(
                    CalculationOperator::from('+'),
                    new SassString('var(--x)'),
                    new SassCalculation(
                        'min',
                        [new SassCssFunction('var', [new SassString('--y')])],
                    ),
                ),

            ],
        ), true, 'outer(calc(var(--x) + min(var(--y))))', 'outer(calc(var(--x) + min(var(--y))))'],
        '166: call operand min/+/3' => [fn() => new SassCalculation('calc', [
            new SassCalculationOperation(
                CalculationOperator::from('+'),
                new SassCssFunction(
                    'var',
                    [new SassString('--x')],
                ),
                new SassCalculationGroup(
                    new SassCalculation(
                        'min',
                        [new SassCssFunction('var', [new SassString('--y')])],
                    ),
                    3,
                ),
            ),
        ]), fn() => new SassCalculation(
            'calc',
            [
                new SassCalculationOperation(
                    CalculationOperator::from('+'),
                    new SassString('var(--x)'),
                    new SassCalculation(
                        'min',
                        [new SassCssFunction('var', [new SassString('--y')])],
                    ),
                ),

            ],
        ), true, 'outer(calc(var(--x) + min(var(--y))))', 'outer(calc(var(--x) + min(var(--y))))'],
        '167: call operand min/-/0' => [fn() => new SassCalculation('calc', [
            new SassCalculationOperation(
                CalculationOperator::from('-'),
                new SassCssFunction(
                    'var',
                    [new SassString('--x')],
                ),
                new SassCalculation(
                    'min',
                    [new SassCssFunction('var', [new SassString('--y')])],
                ),
            ),
        ]), fn() => new SassCalculation(
            'calc',
            [
                new SassCalculationOperation(
                    CalculationOperator::from('-'),
                    new SassString('var(--x)'),
                    new SassCalculation(
                        'min',
                        [new SassCssFunction('var', [new SassString('--y')])],
                    ),
                ),

            ],
        ), true, 'outer(calc(var(--x) - min(var(--y))))', 'outer(calc(var(--x) - min(var(--y))))'],
        '168: call operand min/-/1' => [fn() => new SassCalculation('calc', [
            new SassCalculationOperation(
                CalculationOperator::from('-'),
                new SassCssFunction(
                    'var',
                    [new SassString('--x')],
                ),
                new SassCalculationGroup(
                    new SassCalculation(
                        'min',
                        [new SassCssFunction('var', [new SassString('--y')])],
                    ),
                    1,
                ),
            ),
        ]), fn() => new SassCalculation(
            'calc',
            [
                new SassCalculationOperation(
                    CalculationOperator::from('-'),
                    new SassString('var(--x)'),
                    new SassCalculation(
                        'min',
                        [new SassCssFunction('var', [new SassString('--y')])],
                    ),
                ),

            ],
        ), true, 'outer(calc(var(--x) - min(var(--y))))', 'outer(calc(var(--x) - min(var(--y))))'],
        '169: call operand min/-/3' => [fn() => new SassCalculation('calc', [
            new SassCalculationOperation(
                CalculationOperator::from('-'),
                new SassCssFunction(
                    'var',
                    [new SassString('--x')],
                ),
                new SassCalculationGroup(
                    new SassCalculation(
                        'min',
                        [new SassCssFunction('var', [new SassString('--y')])],
                    ),
                    3,
                ),
            ),
        ]), fn() => new SassCalculation(
            'calc',
            [
                new SassCalculationOperation(
                    CalculationOperator::from('-'),
                    new SassString('var(--x)'),
                    new SassCalculation(
                        'min',
                        [new SassCssFunction('var', [new SassString('--y')])],
                    ),
                ),

            ],
        ), true, 'outer(calc(var(--x) - min(var(--y))))', 'outer(calc(var(--x) - min(var(--y))))'],
        '170: call operand min/*/0' => [fn() => new SassCalculation('calc', [
            new SassCalculationOperation(
                CalculationOperator::from('*'),
                new SassCssFunction(
                    'var',
                    [new SassString('--x')],
                ),
                new SassCalculation(
                    'min',
                    [new SassCssFunction('var', [new SassString('--y')])],
                ),
            ),
        ]), fn() => new SassCalculation(
            'calc',
            [
                new SassCalculationOperation(
                    CalculationOperator::from('*'),
                    new SassString('var(--x)'),
                    new SassCalculation(
                        'min',
                        [new SassCssFunction('var', [new SassString('--y')])],
                    ),
                ),

            ],
        ), true, 'outer(calc(var(--x) * min(var(--y))))', 'outer(calc(var(--x) * min(var(--y))))'],
        '171: call operand min/*/1' => [fn() => new SassCalculation('calc', [
            new SassCalculationOperation(
                CalculationOperator::from('*'),
                new SassCssFunction(
                    'var',
                    [new SassString('--x')],
                ),
                new SassCalculationGroup(
                    new SassCalculation(
                        'min',
                        [new SassCssFunction('var', [new SassString('--y')])],
                    ),
                    1,
                ),
            ),
        ]), fn() => new SassCalculation(
            'calc',
            [
                new SassCalculationOperation(
                    CalculationOperator::from('*'),
                    new SassString('var(--x)'),
                    new SassCalculation(
                        'min',
                        [new SassCssFunction('var', [new SassString('--y')])],
                    ),
                ),

            ],
        ), true, 'outer(calc(var(--x) * min(var(--y))))', 'outer(calc(var(--x) * min(var(--y))))'],
        '172: call operand min/*/3' => [fn() => new SassCalculation('calc', [
            new SassCalculationOperation(
                CalculationOperator::from('*'),
                new SassCssFunction(
                    'var',
                    [new SassString('--x')],
                ),
                new SassCalculationGroup(
                    new SassCalculation(
                        'min',
                        [new SassCssFunction('var', [new SassString('--y')])],
                    ),
                    3,
                ),
            ),
        ]), fn() => new SassCalculation(
            'calc',
            [
                new SassCalculationOperation(
                    CalculationOperator::from('*'),
                    new SassString('var(--x)'),
                    new SassCalculation(
                        'min',
                        [new SassCssFunction('var', [new SassString('--y')])],
                    ),
                ),

            ],
        ), true, 'outer(calc(var(--x) * min(var(--y))))', 'outer(calc(var(--x) * min(var(--y))))'],
        '173: call operand min///0' => [fn() => new SassCalculation('calc', [
            new SassCalculationOperation(
                CalculationOperator::from('/'),
                new SassCssFunction(
                    'var',
                    [new SassString('--x')],
                ),
                new SassCalculation(
                    'min',
                    [new SassCssFunction('var', [new SassString('--y')])],
                ),
            ),
        ]), fn() => new SassCalculation(
            'calc',
            [
                new SassCalculationOperation(
                    CalculationOperator::from('/'),
                    new SassString('var(--x)'),
                    new SassCalculation(
                        'min',
                        [new SassCssFunction('var', [new SassString('--y')])],
                    ),
                ),

            ],
        ), true, 'outer(calc(var(--x) / min(var(--y))))', 'outer(calc(var(--x) / min(var(--y))))'],
        '174: call operand min///1' => [fn() => new SassCalculation('calc', [
            new SassCalculationOperation(
                CalculationOperator::from('/'),
                new SassCssFunction(
                    'var',
                    [new SassString('--x')],
                ),
                new SassCalculationGroup(
                    new SassCalculation(
                        'min',
                        [new SassCssFunction('var', [new SassString('--y')])],
                    ),
                    1,
                ),
            ),
        ]), fn() => new SassCalculation(
            'calc',
            [
                new SassCalculationOperation(
                    CalculationOperator::from('/'),
                    new SassString('var(--x)'),
                    new SassCalculation(
                        'min',
                        [new SassCssFunction('var', [new SassString('--y')])],
                    ),
                ),

            ],
        ), true, 'outer(calc(var(--x) / min(var(--y))))', 'outer(calc(var(--x) / min(var(--y))))'],
        '175: call operand min///3' => [fn() => new SassCalculation('calc', [
            new SassCalculationOperation(
                CalculationOperator::from('/'),
                new SassCssFunction(
                    'var',
                    [new SassString('--x')],
                ),
                new SassCalculationGroup(
                    new SassCalculation(
                        'min',
                        [new SassCssFunction('var', [new SassString('--y')])],
                    ),
                    3,
                ),
            ),
        ]), fn() => new SassCalculation(
            'calc',
            [
                new SassCalculationOperation(
                    CalculationOperator::from('/'),
                    new SassString('var(--x)'),
                    new SassCalculation(
                        'min',
                        [new SassCssFunction('var', [new SassString('--y')])],
                    ),
                ),

            ],
        ), true, 'outer(calc(var(--x) / min(var(--y))))', 'outer(calc(var(--x) / min(var(--y))))'],
        '176: call operand max/+/0' => [fn() => new SassCalculation('calc', [
            new SassCalculationOperation(
                CalculationOperator::from('+'),
                new SassCssFunction(
                    'var',
                    [new SassString('--x')],
                ),
                new SassCalculation(
                    'max',
                    [new SassCssFunction('var', [new SassString('--y')])],
                ),
            ),
        ]), fn() => new SassCalculation(
            'calc',
            [
                new SassCalculationOperation(
                    CalculationOperator::from('+'),
                    new SassString('var(--x)'),
                    new SassCalculation(
                        'max',
                        [new SassCssFunction('var', [new SassString('--y')])],
                    ),
                ),

            ],
        ), true, 'outer(calc(var(--x) + max(var(--y))))', 'outer(calc(var(--x) + max(var(--y))))'],
        '177: call operand max/+/1' => [fn() => new SassCalculation('calc', [
            new SassCalculationOperation(
                CalculationOperator::from('+'),
                new SassCssFunction(
                    'var',
                    [new SassString('--x')],
                ),
                new SassCalculationGroup(
                    new SassCalculation(
                        'max',
                        [new SassCssFunction('var', [new SassString('--y')])],
                    ),
                    1,
                ),
            ),
        ]), fn() => new SassCalculation(
            'calc',
            [
                new SassCalculationOperation(
                    CalculationOperator::from('+'),
                    new SassString('var(--x)'),
                    new SassCalculation(
                        'max',
                        [new SassCssFunction('var', [new SassString('--y')])],
                    ),
                ),

            ],
        ), true, 'outer(calc(var(--x) + max(var(--y))))', 'outer(calc(var(--x) + max(var(--y))))'],
        '178: call operand max/+/3' => [fn() => new SassCalculation('calc', [
            new SassCalculationOperation(
                CalculationOperator::from('+'),
                new SassCssFunction(
                    'var',
                    [new SassString('--x')],
                ),
                new SassCalculationGroup(
                    new SassCalculation(
                        'max',
                        [new SassCssFunction('var', [new SassString('--y')])],
                    ),
                    3,
                ),
            ),
        ]), fn() => new SassCalculation(
            'calc',
            [
                new SassCalculationOperation(
                    CalculationOperator::from('+'),
                    new SassString('var(--x)'),
                    new SassCalculation(
                        'max',
                        [new SassCssFunction('var', [new SassString('--y')])],
                    ),
                ),

            ],
        ), true, 'outer(calc(var(--x) + max(var(--y))))', 'outer(calc(var(--x) + max(var(--y))))'],
        '179: call operand max/-/0' => [fn() => new SassCalculation('calc', [
            new SassCalculationOperation(
                CalculationOperator::from('-'),
                new SassCssFunction(
                    'var',
                    [new SassString('--x')],
                ),
                new SassCalculation(
                    'max',
                    [new SassCssFunction('var', [new SassString('--y')])],
                ),
            ),
        ]), fn() => new SassCalculation(
            'calc',
            [
                new SassCalculationOperation(
                    CalculationOperator::from('-'),
                    new SassString('var(--x)'),
                    new SassCalculation(
                        'max',
                        [new SassCssFunction('var', [new SassString('--y')])],
                    ),
                ),

            ],
        ), true, 'outer(calc(var(--x) - max(var(--y))))', 'outer(calc(var(--x) - max(var(--y))))'],
        '180: call operand max/-/1' => [fn() => new SassCalculation('calc', [
            new SassCalculationOperation(
                CalculationOperator::from('-'),
                new SassCssFunction(
                    'var',
                    [new SassString('--x')],
                ),
                new SassCalculationGroup(
                    new SassCalculation(
                        'max',
                        [new SassCssFunction('var', [new SassString('--y')])],
                    ),
                    1,
                ),
            ),
        ]), fn() => new SassCalculation(
            'calc',
            [
                new SassCalculationOperation(
                    CalculationOperator::from('-'),
                    new SassString('var(--x)'),
                    new SassCalculation(
                        'max',
                        [new SassCssFunction('var', [new SassString('--y')])],
                    ),
                ),

            ],
        ), true, 'outer(calc(var(--x) - max(var(--y))))', 'outer(calc(var(--x) - max(var(--y))))'],
        '181: call operand max/-/3' => [fn() => new SassCalculation('calc', [
            new SassCalculationOperation(
                CalculationOperator::from('-'),
                new SassCssFunction(
                    'var',
                    [new SassString('--x')],
                ),
                new SassCalculationGroup(
                    new SassCalculation(
                        'max',
                        [new SassCssFunction('var', [new SassString('--y')])],
                    ),
                    3,
                ),
            ),
        ]), fn() => new SassCalculation(
            'calc',
            [
                new SassCalculationOperation(
                    CalculationOperator::from('-'),
                    new SassString('var(--x)'),
                    new SassCalculation(
                        'max',
                        [new SassCssFunction('var', [new SassString('--y')])],
                    ),
                ),

            ],
        ), true, 'outer(calc(var(--x) - max(var(--y))))', 'outer(calc(var(--x) - max(var(--y))))'],
        '182: call operand max/*/0' => [fn() => new SassCalculation('calc', [
            new SassCalculationOperation(
                CalculationOperator::from('*'),
                new SassCssFunction(
                    'var',
                    [new SassString('--x')],
                ),
                new SassCalculation(
                    'max',
                    [new SassCssFunction('var', [new SassString('--y')])],
                ),
            ),
        ]), fn() => new SassCalculation(
            'calc',
            [
                new SassCalculationOperation(
                    CalculationOperator::from('*'),
                    new SassString('var(--x)'),
                    new SassCalculation(
                        'max',
                        [new SassCssFunction('var', [new SassString('--y')])],
                    ),
                ),

            ],
        ), true, 'outer(calc(var(--x) * max(var(--y))))', 'outer(calc(var(--x) * max(var(--y))))'],
        '183: call operand max/*/1' => [fn() => new SassCalculation('calc', [
            new SassCalculationOperation(
                CalculationOperator::from('*'),
                new SassCssFunction(
                    'var',
                    [new SassString('--x')],
                ),
                new SassCalculationGroup(
                    new SassCalculation(
                        'max',
                        [new SassCssFunction('var', [new SassString('--y')])],
                    ),
                    1,
                ),
            ),
        ]), fn() => new SassCalculation(
            'calc',
            [
                new SassCalculationOperation(
                    CalculationOperator::from('*'),
                    new SassString('var(--x)'),
                    new SassCalculation(
                        'max',
                        [new SassCssFunction('var', [new SassString('--y')])],
                    ),
                ),

            ],
        ), true, 'outer(calc(var(--x) * max(var(--y))))', 'outer(calc(var(--x) * max(var(--y))))'],
        '184: call operand max/*/3' => [fn() => new SassCalculation('calc', [
            new SassCalculationOperation(
                CalculationOperator::from('*'),
                new SassCssFunction(
                    'var',
                    [new SassString('--x')],
                ),
                new SassCalculationGroup(
                    new SassCalculation(
                        'max',
                        [new SassCssFunction('var', [new SassString('--y')])],
                    ),
                    3,
                ),
            ),
        ]), fn() => new SassCalculation(
            'calc',
            [
                new SassCalculationOperation(
                    CalculationOperator::from('*'),
                    new SassString('var(--x)'),
                    new SassCalculation(
                        'max',
                        [new SassCssFunction('var', [new SassString('--y')])],
                    ),
                ),

            ],
        ), true, 'outer(calc(var(--x) * max(var(--y))))', 'outer(calc(var(--x) * max(var(--y))))'],
        '185: call operand max///0' => [fn() => new SassCalculation('calc', [
            new SassCalculationOperation(
                CalculationOperator::from('/'),
                new SassCssFunction(
                    'var',
                    [new SassString('--x')],
                ),
                new SassCalculation(
                    'max',
                    [new SassCssFunction('var', [new SassString('--y')])],
                ),
            ),
        ]), fn() => new SassCalculation(
            'calc',
            [
                new SassCalculationOperation(
                    CalculationOperator::from('/'),
                    new SassString('var(--x)'),
                    new SassCalculation(
                        'max',
                        [new SassCssFunction('var', [new SassString('--y')])],
                    ),
                ),

            ],
        ), true, 'outer(calc(var(--x) / max(var(--y))))', 'outer(calc(var(--x) / max(var(--y))))'],
        '186: call operand max///1' => [fn() => new SassCalculation('calc', [
            new SassCalculationOperation(
                CalculationOperator::from('/'),
                new SassCssFunction(
                    'var',
                    [new SassString('--x')],
                ),
                new SassCalculationGroup(
                    new SassCalculation(
                        'max',
                        [new SassCssFunction('var', [new SassString('--y')])],
                    ),
                    1,
                ),
            ),
        ]), fn() => new SassCalculation(
            'calc',
            [
                new SassCalculationOperation(
                    CalculationOperator::from('/'),
                    new SassString('var(--x)'),
                    new SassCalculation(
                        'max',
                        [new SassCssFunction('var', [new SassString('--y')])],
                    ),
                ),

            ],
        ), true, 'outer(calc(var(--x) / max(var(--y))))', 'outer(calc(var(--x) / max(var(--y))))'],
        '187: call operand max///3' => [fn() => new SassCalculation('calc', [
            new SassCalculationOperation(
                CalculationOperator::from('/'),
                new SassCssFunction(
                    'var',
                    [new SassString('--x')],
                ),
                new SassCalculationGroup(
                    new SassCalculation(
                        'max',
                        [new SassCssFunction('var', [new SassString('--y')])],
                    ),
                    3,
                ),
            ),
        ]), fn() => new SassCalculation(
            'calc',
            [
                new SassCalculationOperation(
                    CalculationOperator::from('/'),
                    new SassString('var(--x)'),
                    new SassCalculation(
                        'max',
                        [new SassCssFunction('var', [new SassString('--y')])],
                    ),
                ),

            ],
        ), true, 'outer(calc(var(--x) / max(var(--y))))', 'outer(calc(var(--x) / max(var(--y))))'],
        '188: call operand hypot/+/0' => [fn() => new SassCalculation('calc', [
            new SassCalculationOperation(
                CalculationOperator::from('+'),
                new SassCssFunction(
                    'var',
                    [new SassString('--x')],
                ),
                new SassCalculation(
                    'hypot',
                    [new SassCssFunction('var', [new SassString('--y')])],
                ),
            ),
        ]), fn() => new SassCalculation(
            'calc',
            [
                new SassCalculationOperation(
                    CalculationOperator::from('+'),
                    new SassString('var(--x)'),
                    new SassCalculation(
                        'hypot',
                        [new SassCssFunction('var', [new SassString('--y')])],
                    ),
                ),

            ],
        ), true, 'outer(calc(var(--x) + hypot(var(--y))))', 'outer(calc(var(--x) + hypot(var(--y))))'],
        '189: call operand hypot/+/1' => [fn() => new SassCalculation('calc', [
            new SassCalculationOperation(
                CalculationOperator::from('+'),
                new SassCssFunction(
                    'var',
                    [new SassString('--x')],
                ),
                new SassCalculationGroup(
                    new SassCalculation(
                        'hypot',
                        [new SassCssFunction('var', [new SassString('--y')])],
                    ),
                    1,
                ),
            ),
        ]), fn() => new SassCalculation(
            'calc',
            [
                new SassCalculationOperation(
                    CalculationOperator::from('+'),
                    new SassString('var(--x)'),
                    new SassCalculation(
                        'hypot',
                        [new SassCssFunction('var', [new SassString('--y')])],
                    ),
                ),

            ],
        ), true, 'outer(calc(var(--x) + hypot(var(--y))))', 'outer(calc(var(--x) + hypot(var(--y))))'],
        '190: call operand hypot/+/3' => [fn() => new SassCalculation('calc', [
            new SassCalculationOperation(
                CalculationOperator::from('+'),
                new SassCssFunction(
                    'var',
                    [new SassString('--x')],
                ),
                new SassCalculationGroup(
                    new SassCalculation(
                        'hypot',
                        [new SassCssFunction('var', [new SassString('--y')])],
                    ),
                    3,
                ),
            ),
        ]), fn() => new SassCalculation(
            'calc',
            [
                new SassCalculationOperation(
                    CalculationOperator::from('+'),
                    new SassString('var(--x)'),
                    new SassCalculation(
                        'hypot',
                        [new SassCssFunction('var', [new SassString('--y')])],
                    ),
                ),

            ],
        ), true, 'outer(calc(var(--x) + hypot(var(--y))))', 'outer(calc(var(--x) + hypot(var(--y))))'],
        '191: call operand hypot/-/0' => [fn() => new SassCalculation('calc', [
            new SassCalculationOperation(
                CalculationOperator::from('-'),
                new SassCssFunction(
                    'var',
                    [new SassString('--x')],
                ),
                new SassCalculation(
                    'hypot',
                    [new SassCssFunction('var', [new SassString('--y')])],
                ),
            ),
        ]), fn() => new SassCalculation(
            'calc',
            [
                new SassCalculationOperation(
                    CalculationOperator::from('-'),
                    new SassString('var(--x)'),
                    new SassCalculation(
                        'hypot',
                        [new SassCssFunction('var', [new SassString('--y')])],
                    ),
                ),

            ],
        ), true, 'outer(calc(var(--x) - hypot(var(--y))))', 'outer(calc(var(--x) - hypot(var(--y))))'],
        '192: call operand hypot/-/1' => [fn() => new SassCalculation('calc', [
            new SassCalculationOperation(
                CalculationOperator::from('-'),
                new SassCssFunction(
                    'var',
                    [new SassString('--x')],
                ),
                new SassCalculationGroup(
                    new SassCalculation(
                        'hypot',
                        [new SassCssFunction('var', [new SassString('--y')])],
                    ),
                    1,
                ),
            ),
        ]), fn() => new SassCalculation(
            'calc',
            [
                new SassCalculationOperation(
                    CalculationOperator::from('-'),
                    new SassString('var(--x)'),
                    new SassCalculation(
                        'hypot',
                        [new SassCssFunction('var', [new SassString('--y')])],
                    ),
                ),

            ],
        ), true, 'outer(calc(var(--x) - hypot(var(--y))))', 'outer(calc(var(--x) - hypot(var(--y))))'],
        '193: call operand hypot/-/3' => [fn() => new SassCalculation('calc', [
            new SassCalculationOperation(
                CalculationOperator::from('-'),
                new SassCssFunction(
                    'var',
                    [new SassString('--x')],
                ),
                new SassCalculationGroup(
                    new SassCalculation(
                        'hypot',
                        [new SassCssFunction('var', [new SassString('--y')])],
                    ),
                    3,
                ),
            ),
        ]), fn() => new SassCalculation(
            'calc',
            [
                new SassCalculationOperation(
                    CalculationOperator::from('-'),
                    new SassString('var(--x)'),
                    new SassCalculation(
                        'hypot',
                        [new SassCssFunction('var', [new SassString('--y')])],
                    ),
                ),

            ],
        ), true, 'outer(calc(var(--x) - hypot(var(--y))))', 'outer(calc(var(--x) - hypot(var(--y))))'],
        '194: call operand hypot/*/0' => [fn() => new SassCalculation('calc', [
            new SassCalculationOperation(
                CalculationOperator::from('*'),
                new SassCssFunction(
                    'var',
                    [new SassString('--x')],
                ),
                new SassCalculation(
                    'hypot',
                    [new SassCssFunction('var', [new SassString('--y')])],
                ),
            ),
        ]), fn() => new SassCalculation(
            'calc',
            [
                new SassCalculationOperation(
                    CalculationOperator::from('*'),
                    new SassString('var(--x)'),
                    new SassCalculation(
                        'hypot',
                        [new SassCssFunction('var', [new SassString('--y')])],
                    ),
                ),

            ],
        ), true, 'outer(calc(var(--x) * hypot(var(--y))))', 'outer(calc(var(--x) * hypot(var(--y))))'],
        '195: call operand hypot/*/1' => [fn() => new SassCalculation('calc', [
            new SassCalculationOperation(
                CalculationOperator::from('*'),
                new SassCssFunction(
                    'var',
                    [new SassString('--x')],
                ),
                new SassCalculationGroup(
                    new SassCalculation(
                        'hypot',
                        [new SassCssFunction('var', [new SassString('--y')])],
                    ),
                    1,
                ),
            ),
        ]), fn() => new SassCalculation(
            'calc',
            [
                new SassCalculationOperation(
                    CalculationOperator::from('*'),
                    new SassString('var(--x)'),
                    new SassCalculation(
                        'hypot',
                        [new SassCssFunction('var', [new SassString('--y')])],
                    ),
                ),

            ],
        ), true, 'outer(calc(var(--x) * hypot(var(--y))))', 'outer(calc(var(--x) * hypot(var(--y))))'],
        '196: call operand hypot/*/3' => [fn() => new SassCalculation('calc', [
            new SassCalculationOperation(
                CalculationOperator::from('*'),
                new SassCssFunction(
                    'var',
                    [new SassString('--x')],
                ),
                new SassCalculationGroup(
                    new SassCalculation(
                        'hypot',
                        [new SassCssFunction('var', [new SassString('--y')])],
                    ),
                    3,
                ),
            ),
        ]), fn() => new SassCalculation(
            'calc',
            [
                new SassCalculationOperation(
                    CalculationOperator::from('*'),
                    new SassString('var(--x)'),
                    new SassCalculation(
                        'hypot',
                        [new SassCssFunction('var', [new SassString('--y')])],
                    ),
                ),

            ],
        ), true, 'outer(calc(var(--x) * hypot(var(--y))))', 'outer(calc(var(--x) * hypot(var(--y))))'],
        '197: call operand hypot///0' => [fn() => new SassCalculation('calc', [
            new SassCalculationOperation(
                CalculationOperator::from('/'),
                new SassCssFunction(
                    'var',
                    [new SassString('--x')],
                ),
                new SassCalculation(
                    'hypot',
                    [new SassCssFunction('var', [new SassString('--y')])],
                ),
            ),
        ]), fn() => new SassCalculation(
            'calc',
            [
                new SassCalculationOperation(
                    CalculationOperator::from('/'),
                    new SassString('var(--x)'),
                    new SassCalculation(
                        'hypot',
                        [new SassCssFunction('var', [new SassString('--y')])],
                    ),
                ),

            ],
        ), true, 'outer(calc(var(--x) / hypot(var(--y))))', 'outer(calc(var(--x) / hypot(var(--y))))'],
        '198: call operand hypot///1' => [fn() => new SassCalculation('calc', [
            new SassCalculationOperation(
                CalculationOperator::from('/'),
                new SassCssFunction(
                    'var',
                    [new SassString('--x')],
                ),
                new SassCalculationGroup(
                    new SassCalculation(
                        'hypot',
                        [new SassCssFunction('var', [new SassString('--y')])],
                    ),
                    1,
                ),
            ),
        ]), fn() => new SassCalculation(
            'calc',
            [
                new SassCalculationOperation(
                    CalculationOperator::from('/'),
                    new SassString('var(--x)'),
                    new SassCalculation(
                        'hypot',
                        [new SassCssFunction('var', [new SassString('--y')])],
                    ),
                ),

            ],
        ), true, 'outer(calc(var(--x) / hypot(var(--y))))', 'outer(calc(var(--x) / hypot(var(--y))))'],
        '199: call operand hypot///3' => [fn() => new SassCalculation('calc', [
            new SassCalculationOperation(
                CalculationOperator::from('/'),
                new SassCssFunction(
                    'var',
                    [new SassString('--x')],
                ),
                new SassCalculationGroup(
                    new SassCalculation(
                        'hypot',
                        [new SassCssFunction('var', [new SassString('--y')])],
                    ),
                    3,
                ),
            ),
        ]), fn() => new SassCalculation(
            'calc',
            [
                new SassCalculationOperation(
                    CalculationOperator::from('/'),
                    new SassString('var(--x)'),
                    new SassCalculation(
                        'hypot',
                        [new SassCssFunction('var', [new SassString('--y')])],
                    ),
                ),

            ],
        ), true, 'outer(calc(var(--x) / hypot(var(--y))))', 'outer(calc(var(--x) / hypot(var(--y))))'],
        '200: numeric sign -2/+' => [fn() => new SassCalculation('calc', [
            new SassCalculationOperation(
                CalculationOperator::from('+'),
                new SassCssFunction(
                    'var',
                    [new SassString('--x')],
                ),
                new SassNumber(-2, 'px'),
            ),
        ]), fn() => new SassCalculation(
            'calc',
            [
                new SassCalculationOperation(
                    CalculationOperator::from('-'),
                    new SassString('var(--x)'),
                    new SassNumber(2, 'px'),
                ),

            ],
        ), true, 'outer(calc(var(--x) - 2px))', 'outer(calc(var(--x) - 2px))'],
        '201: numeric sign -2/-' => [fn() => new SassCalculation('calc', [
            new SassCalculationOperation(
                CalculationOperator::from('-'),
                new SassCssFunction(
                    'var',
                    [new SassString('--x')],
                ),
                new SassNumber(-2, 'px'),
            ),
        ]), fn() => new SassCalculation(
            'calc',
            [
                new SassCalculationOperation(
                    CalculationOperator::from('+'),
                    new SassString('var(--x)'),
                    new SassNumber(2, 'px'),
                ),

            ],
        ), true, 'outer(calc(var(--x) + 2px))', 'outer(calc(var(--x) + 2px))'],
        '202: numeric sign -0/+' => [fn() => new SassCalculation('calc', [
            new SassCalculationOperation(
                CalculationOperator::from('+'),
                new SassCssFunction(
                    'var',
                    [new SassString('--x')],
                ),
                new SassNumber(-1.0 * 0.0, 'px'),
            ),
        ]), fn() => new SassCalculation(
            'calc',
            [
                new SassCalculationOperation(
                    CalculationOperator::from('+'),
                    new SassString('var(--x)'),
                    new SassNumber(-1.0 * 0.0, 'px'),
                ),

            ],
        ), true, 'outer(calc(var(--x) + -0px))', 'outer(calc(var(--x) + -0px))'],
        '203: numeric sign -0/-' => [fn() => new SassCalculation('calc', [
            new SassCalculationOperation(
                CalculationOperator::from('-'),
                new SassCssFunction(
                    'var',
                    [new SassString('--x')],
                ),
                new SassNumber(-1.0 * 0.0, 'px'),
            ),
        ]), fn() => new SassCalculation(
            'calc',
            [
                new SassCalculationOperation(
                    CalculationOperator::from('-'),
                    new SassString('var(--x)'),
                    new SassNumber(-1.0 * 0.0, 'px'),
                ),

            ],
        ), true, 'outer(calc(var(--x) - -0px))', 'outer(calc(var(--x) - -0px))'],
        '204: numeric sign 0/+' => [fn() => new SassCalculation('calc', [
            new SassCalculationOperation(
                CalculationOperator::from('+'),
                new SassCssFunction(
                    'var',
                    [new SassString('--x')],
                ),
                new SassNumber(0, 'px'),
            ),
        ]), fn() => new SassCalculation(
            'calc',
            [
                new SassCalculationOperation(
                    CalculationOperator::from('+'),
                    new SassString('var(--x)'),
                    new SassNumber(0, 'px'),
                ),

            ],
        ), true, 'outer(calc(var(--x) + 0px))', 'outer(calc(var(--x) + 0px))'],
        '205: numeric sign 0/-' => [fn() => new SassCalculation('calc', [
            new SassCalculationOperation(
                CalculationOperator::from('-'),
                new SassCssFunction(
                    'var',
                    [new SassString('--x')],
                ),
                new SassNumber(0, 'px'),
            ),
        ]), fn() => new SassCalculation(
            'calc',
            [
                new SassCalculationOperation(
                    CalculationOperator::from('-'),
                    new SassString('var(--x)'),
                    new SassNumber(0, 'px'),
                ),

            ],
        ), true, 'outer(calc(var(--x) - 0px))', 'outer(calc(var(--x) - 0px))'],
        '206: numeric sign 2/+' => [fn() => new SassCalculation('calc', [
            new SassCalculationOperation(
                CalculationOperator::from('+'),
                new SassCssFunction(
                    'var',
                    [new SassString('--x')],
                ),
                new SassNumber(2, 'px'),
            ),
        ]), fn() => new SassCalculation(
            'calc',
            [
                new SassCalculationOperation(
                    CalculationOperator::from('+'),
                    new SassString('var(--x)'),
                    new SassNumber(2, 'px'),
                ),

            ],
        ), true, 'outer(calc(var(--x) + 2px))', 'outer(calc(var(--x) + 2px))'],
        '207: numeric sign 2/-' => [fn() => new SassCalculation('calc', [
            new SassCalculationOperation(
                CalculationOperator::from('-'),
                new SassCssFunction(
                    'var',
                    [new SassString('--x')],
                ),
                new SassNumber(2, 'px'),
            ),
        ]), fn() => new SassCalculation(
            'calc',
            [
                new SassCalculationOperation(
                    CalculationOperator::from('-'),
                    new SassString('var(--x)'),
                    new SassNumber(2, 'px'),
                ),

            ],
        ), true, 'outer(calc(var(--x) - 2px))', 'outer(calc(var(--x) - 2px))'],
        '208: numeric sign INF/+' => [fn() => new SassCalculation('calc', [
            new SassCalculationOperation(
                CalculationOperator::from('+'),
                new SassCssFunction(
                    'var',
                    [new SassString('--x')],
                ),
                new SassNumber(INF, 'px'),
            ),
        ]), fn() => new SassCalculation(
            'calc',
            [
                new SassCalculationOperation(
                    CalculationOperator::from('+'),
                    new SassString('var(--x)'),
                    new SassNumber(INF, 'px'),
                ),

            ],
        ), true, 'outer(calc(var(--x) + infinity * 1px))', 'outer(calc(var(--x) + infinity * 1px))'],
        '209: numeric sign INF/-' => [fn() => new SassCalculation('calc', [
            new SassCalculationOperation(
                CalculationOperator::from('-'),
                new SassCssFunction(
                    'var',
                    [new SassString('--x')],
                ),
                new SassNumber(INF, 'px'),
            ),
        ]), fn() => new SassCalculation(
            'calc',
            [
                new SassCalculationOperation(
                    CalculationOperator::from('-'),
                    new SassString('var(--x)'),
                    new SassNumber(INF, 'px'),
                ),

            ],
        ), true, 'outer(calc(var(--x) - infinity * 1px))', 'outer(calc(var(--x) - infinity * 1px))'],
        '210: numeric sign -INF/+' => [fn() => new SassCalculation('calc', [
            new SassCalculationOperation(
                CalculationOperator::from('+'),
                new SassCssFunction(
                    'var',
                    [new SassString('--x')],
                ),
                new SassNumber(-INF, 'px'),
            ),
        ]), fn() => new SassCalculation(
            'calc',
            [
                new SassCalculationOperation(
                    CalculationOperator::from('-'),
                    new SassString('var(--x)'),
                    new SassNumber(INF, 'px'),
                ),

            ],
        ), true, 'outer(calc(var(--x) - infinity * 1px))', 'outer(calc(var(--x) - infinity * 1px))'],
        '211: numeric sign -INF/-' => [fn() => new SassCalculation('calc', [
            new SassCalculationOperation(
                CalculationOperator::from('-'),
                new SassCssFunction(
                    'var',
                    [new SassString('--x')],
                ),
                new SassNumber(-INF, 'px'),
            ),
        ]), fn() => new SassCalculation(
            'calc',
            [
                new SassCalculationOperation(
                    CalculationOperator::from('+'),
                    new SassString('var(--x)'),
                    new SassNumber(INF, 'px'),
                ),

            ],
        ), true, 'outer(calc(var(--x) + infinity * 1px))', 'outer(calc(var(--x) + infinity * 1px))'],
        '212: numeric sign NAN/+' => [fn() => new SassCalculation('calc', [
            new SassCalculationOperation(
                CalculationOperator::from('+'),
                new SassCssFunction(
                    'var',
                    [new SassString('--x')],
                ),
                new SassNumber(NAN, 'px'),
            ),
        ]), fn() => new SassCalculation(
            'calc',
            [
                new SassCalculationOperation(
                    CalculationOperator::from('+'),
                    new SassString('var(--x)'),
                    new SassNumber(NAN, 'px'),
                ),

            ],
        ), false, 'outer(calc(var(--x) + NaN * 1px))', 'outer(calc(var(--x) + NaN * 1px))'],
        '213: numeric sign NAN/-' => [fn() => new SassCalculation('calc', [
            new SassCalculationOperation(
                CalculationOperator::from('-'),
                new SassCssFunction(
                    'var',
                    [new SassString('--x')],
                ),
                new SassNumber(NAN, 'px'),
            ),
        ]), fn() => new SassCalculation(
            'calc',
            [
                new SassCalculationOperation(
                    CalculationOperator::from('-'),
                    new SassString('var(--x)'),
                    new SassNumber(NAN, 'px'),
                ),

            ],
        ), false, 'outer(calc(var(--x) - NaN * 1px))', 'outer(calc(var(--x) - NaN * 1px))'],
        '214: root calc grouping 1' => [fn() => new SassCalculation('calc', [
            new SassCalculationGroup(new SassCalculation('calc', [
                new SassString('var(--x)'),
            ]), 1),
        ]), fn() => new SassCalculation(
            'calc',
            [new SassString('(var(--x))')],
        ), true, 'outer(calc((var(--x))))', 'outer(calc((var(--x))))'],
        '215: root calc grouping 2' => [fn() => new SassCalculation('calc', [
            new SassCalculationGroup(new SassCalculation('calc', [
                new SassString('var(--x)'),
            ]), 2),
        ]), fn() => new SassCalculation(
            'calc',
            [new SassString('(var(--x))')],
        ), true, 'outer(calc((var(--x))))', 'outer(calc((var(--x))))'],
        '216: root calc grouping 3' => [fn() => new SassCalculation('calc', [
            new SassCalculationGroup(new SassCalculation('calc', [
                new SassString('var(--x)'),
            ]), 3),
        ]), fn() => new SassCalculation(
            'calc',
            [new SassString('(var(--x))')],
        ), true, 'outer(calc((var(--x))))', 'outer(calc((var(--x))))'],
        '217: root calc grouping 1' => [fn() => new SassCalculation('calc', [
            new SassCalculationGroup(new SassCalculation('calc', [
                new SassString('var(--x) + -2px'),
            ]), 1),
        ]), fn() => new SassCalculation(
            'calc',
            [new SassString('(var(--x) + -2px)')],
        ), true, 'outer(calc((var(--x) + -2px)))', 'outer(calc((var(--x) + -2px)))'],
        '218: root calc grouping 2' => [fn() => new SassCalculation('calc', [
            new SassCalculationGroup(new SassCalculation('calc', [
                new SassString('var(--x) + -2px'),
            ]), 2),
        ]), fn() => new SassCalculation(
            'calc',
            [new SassString('(var(--x) + -2px)')],
        ), true, 'outer(calc((var(--x) + -2px)))', 'outer(calc((var(--x) + -2px)))'],
        '219: root calc grouping 3' => [fn() => new SassCalculation('calc', [
            new SassCalculationGroup(new SassCalculation('calc', [
                new SassString('var(--x) + -2px'),
            ]), 3),
        ]), fn() => new SassCalculation(
            'calc',
            [new SassString('(var(--x) + -2px)')],
        ), true, 'outer(calc((var(--x) + -2px)))', 'outer(calc((var(--x) + -2px)))'],
        '220: root calc grouping 1' => [fn() => new SassCalculation('calc', [
            new SassCalculationGroup(new SassCalculation('calc', [
                new SassString('A + - B'),
            ]), 1),
        ]), fn() => new SassCalculation(
            'calc',
            [new SassString('(A + - B)')],
        ), true, 'outer(calc((A + - B)))', 'outer(calc((A + - B)))'],
        '221: root calc grouping 2' => [fn() => new SassCalculation('calc', [
            new SassCalculationGroup(new SassCalculation('calc', [
                new SassString('A + - B'),
            ]), 2),
        ]), fn() => new SassCalculation(
            'calc',
            [new SassString('(A + - B)')],
        ), true, 'outer(calc((A + - B)))', 'outer(calc((A + - B)))'],
        '222: root calc grouping 3' => [fn() => new SassCalculation('calc', [
            new SassCalculationGroup(new SassCalculation('calc', [
                new SassString('A + - B'),
            ]), 3),
        ]), fn() => new SassCalculation(
            'calc',
            [new SassString('(A + - B)')],
        ), true, 'outer(calc((A + - B)))', 'outer(calc((A + - B)))'],
        '223: root calc grouping 1' => [fn() => new SassCalculation('calc', [
            new SassCalculationGroup(new SassCalculation('calc', [new SassString('
')]), 1),
        ]), fn() => new SassCalculation('calc', [new SassString('(
)')]), true, 'outer(calc(( )))', 'outer(calc(( )))'],
        '224: root calc grouping 2' => [fn() => new SassCalculation('calc', [
            new SassCalculationGroup(new SassCalculation('calc', [new SassString('
')]), 2),
        ]), fn() => new SassCalculation('calc', [new SassString('(
)')]), true, 'outer(calc(( )))', 'outer(calc(( )))'],
        '225: root calc grouping 3' => [fn() => new SassCalculation('calc', [
            new SassCalculationGroup(new SassCalculation('calc', [new SassString('
')]), 3),
        ]), fn() => new SassCalculation('calc', [new SassString('(
)')]), true, 'outer(calc(( )))', 'outer(calc(( )))'],
        '226: root calc grouping 1' => [fn() => new SassCalculation('calc', [
            new SassCalculationGroup(new SassCalculation('calc', [
                new SassString('é😀'),
            ]), 1),
        ]), fn() => new SassCalculation(
            'calc',
            [new SassString('(é😀)')],
        ), false, 'outer(calc(é😀))', 'outer(calc((é😀)))'],
        '227: root calc grouping 2' => [fn() => new SassCalculation('calc', [
            new SassCalculationGroup(new SassCalculation('calc', [
                new SassString('é😀'),
            ]), 2),
        ]), fn() => new SassCalculation(
            'calc',
            [new SassString('(é😀)')],
        ), false, 'outer(calc(é😀))', 'outer(calc((é😀)))'],
        '228: root calc grouping 3' => [fn() => new SassCalculation('calc', [
            new SassCalculationGroup(new SassCalculation('calc', [
                new SassString('é😀'),
            ]), 3),
        ]), fn() => new SassCalculation(
            'calc',
            [new SassString('(é😀)')],
        ), false, 'outer(calc(é😀))', 'outer(calc((é😀)))'],
        '230: opaque text parentheses \'x\'' => [fn() => new SassCalculation('calc', [
            new SassCalculation('calc', [new SassString('x')]),
        ]), fn() => new SassCalculation(
            'calc',
            [new SassString('x')],
        ), true, 'outer(calc(x))', 'outer(calc(x))'],
        '231: opaque text parentheses \'é😀\'' => [fn() => new SassCalculation('calc', [
            new SassCalculation('calc', [new SassString('é😀')]),
        ]), fn() => new SassCalculation(
            'calc',
            [new SassString('é😀')],
        ), true, 'outer(calc(é😀))', 'outer(calc(é😀))'],
        '232: opaque text parentheses \'env(x)\'' => [fn() => new SassCalculation('calc', [
            new SassCalculation('calc', [new SassString('env(x)')]),
        ]), fn() => new SassCalculation(
            'calc',
            [new SassString('env(x)')],
        ), true, 'outer(calc(env(x)))', 'outer(calc(env(x)))'],
        '233: opaque text parentheses \'var(--x)\'' => [fn() => new SassCalculation('calc', [
            new SassCalculation('calc', [new SassString('var(--x)')]),
        ]), fn() => new SassCalculation(
            'calc',
            [new SassString('var(--x)')],
        ), false, 'outer(calc((var(--x))))', 'outer(calc(var(--x)))'],
        '234: opaque text parentheses \'VAR(--x)\'' => [fn() => new SassCalculation('calc', [
            new SassCalculation('calc', [new SassString('VAR(--x)')]),
        ]), fn() => new SassCalculation(
            'calc',
            [new SassString('VAR(--x)')],
        ), false, 'outer(calc((VAR(--x))))', 'outer(calc(VAR(--x)))'],
        '235: opaque text parentheses \'x y\'' => [fn() => new SassCalculation('calc', [
            new SassCalculation('calc', [new SassString('x y')]),
        ]), fn() => new SassCalculation(
            'calc',
            [new SassString('x y')],
        ), false, 'outer(calc((x y)))', 'outer(calc(x y))'],
        '236: opaque text parentheses \'a/b\'' => [fn() => new SassCalculation('calc', [
            new SassCalculation('calc', [new SassString('a/b')]),
        ]), fn() => new SassCalculation(
            'calc',
            [new SassString('a/b')],
        ), false, 'outer(calc((a/b)))', 'outer(calc(a/b))'],
        '237: opaque text parentheses \'a*b\'' => [fn() => new SassCalculation('calc', [
            new SassCalculation('calc', [new SassString('a*b')]),
        ]), fn() => new SassCalculation(
            'calc',
            [new SassString('a*b')],
        ), false, 'outer(calc((a*b)))', 'outer(calc(a*b))'],
        '238: opaque text parentheses \'a+b\'' => [fn() => new SassCalculation('calc', [
            new SassCalculation('calc', [new SassString('a+b')]),
        ]), fn() => new SassCalculation(
            'calc',
            [new SassString('a+b')],
        ), true, 'outer(calc(a+b))', 'outer(calc(a+b))'],
        '239: opaque text parentheses \'a-b\'' => [fn() => new SassCalculation('calc', [
            new SassCalculation('calc', [new SassString('a-b')]),
        ]), fn() => new SassCalculation(
            'calc',
            [new SassString('a-b')],
        ), true, 'outer(calc(a-b))', 'outer(calc(a-b))'],
        '240: opaque text parentheses \'foo(a, b)\'' => [fn() => new SassCalculation('calc', [
            new SassCalculation('calc', [new SassString('foo(a, b)')]),
        ]), fn() => new SassCalculation(
            'calc',
            [new SassString('foo(a, b)')],
        ), false, 'outer(calc((foo(a, b))))', 'outer(calc(foo(a, b)))'],
        '241: opaque text parentheses \'\\t\'' => [fn() => new SassCalculation('calc', [
            new SassCalculation('calc', [new SassString('	')]),
        ]), fn() => new SassCalculation(
            'calc',
            [new SassString('	')],
        ), false, 'outer(calc((	)))', 'outer(calc(	))'],
        '242: opaque text parentheses \'\\r\'' => [fn() => new SassCalculation('calc', [
            new SassCalculation('calc', [new SassString("\r")]),
        ]), fn() => new SassCalculation(
            'calc',
            [new SassString("\r")],
        ), false, "outer(calc((\r)))", "outer(calc(\r))"],
        '243: opaque text parentheses \'\\x0c\'' => [fn() => new SassCalculation('calc', [
            new SassCalculation('calc', [new SassString('')]),
        ]), fn() => new SassCalculation(
            'calc',
            [new SassString('')],
        ), false, 'outer(calc(()))', 'outer(calc())'],
        '244: precision sign -1e-12/+' => [fn() => new SassCalculation('calc', [
            new SassCalculationOperation(
                CalculationOperator::from('+'),
                new SassCssFunction(
                    'var',
                    [new SassString('--x')],
                ),
                new SassNumber(-1e-12, 'px'),
            ),
        ]), fn() => new SassCalculation(
            'calc',
            [
                new SassCalculationOperation(
                    CalculationOperator::from('+'),
                    new SassString('var(--x)'),
                    new SassNumber(-1e-12, 'px'),
                ),

            ],
        ), true, 'outer(calc(var(--x) + 0px))', 'outer(calc(var(--x) + 0px))'],
        '245: precision sign -1e-12/-' => [fn() => new SassCalculation('calc', [
            new SassCalculationOperation(
                CalculationOperator::from('-'),
                new SassCssFunction(
                    'var',
                    [new SassString('--x')],
                ),
                new SassNumber(-1e-12, 'px'),
            ),
        ]), fn() => new SassCalculation(
            'calc',
            [
                new SassCalculationOperation(
                    CalculationOperator::from('-'),
                    new SassString('var(--x)'),
                    new SassNumber(-1e-12, 'px'),
                ),

            ],
        ), true, 'outer(calc(var(--x) - 0px))', 'outer(calc(var(--x) - 0px))'],
        '246: precision sign -1e-11/+' => [fn() => new SassCalculation('calc', [
            new SassCalculationOperation(
                CalculationOperator::from('+'),
                new SassCssFunction(
                    'var',
                    [new SassString('--x')],
                ),
                new SassNumber(-1e-11, 'px'),
            ),
        ]), fn() => new SassCalculation(
            'calc',
            [
                new SassCalculationOperation(
                    CalculationOperator::from('-'),
                    new SassString('var(--x)'),
                    new SassNumber(1e-11, 'px'),
                ),

            ],
        ), true, 'outer(calc(var(--x) - 0px))', 'outer(calc(var(--x) - 0px))'],
        '247: precision sign -1e-11/-' => [fn() => new SassCalculation('calc', [
            new SassCalculationOperation(
                CalculationOperator::from('-'),
                new SassCssFunction(
                    'var',
                    [new SassString('--x')],
                ),
                new SassNumber(-1e-11, 'px'),
            ),
        ]), fn() => new SassCalculation(
            'calc',
            [
                new SassCalculationOperation(
                    CalculationOperator::from('+'),
                    new SassString('var(--x)'),
                    new SassNumber(1e-11, 'px'),
                ),

            ],
        ), true, 'outer(calc(var(--x) + 0px))', 'outer(calc(var(--x) + 0px))'],
        '248: precision sign -1.00001e-11/+' => [fn() => new SassCalculation('calc', [
            new SassCalculationOperation(
                CalculationOperator::from('+'),
                new SassCssFunction(
                    'var',
                    [new SassString('--x')],
                ),
                new SassNumber(-1.00001e-11, 'px'),
            ),
        ]), fn() => new SassCalculation(
            'calc',
            [
                new SassCalculationOperation(
                    CalculationOperator::from('-'),
                    new SassString('var(--x)'),
                    new SassNumber(1.00001e-11, 'px'),
                ),

            ],
        ), true, 'outer(calc(var(--x) - 0px))', 'outer(calc(var(--x) - 0px))'],
        '249: precision sign -1.00001e-11/-' => [fn() => new SassCalculation('calc', [
            new SassCalculationOperation(
                CalculationOperator::from('-'),
                new SassCssFunction(
                    'var',
                    [new SassString('--x')],
                ),
                new SassNumber(-1.00001e-11, 'px'),
            ),
        ]), fn() => new SassCalculation(
            'calc',
            [
                new SassCalculationOperation(
                    CalculationOperator::from('+'),
                    new SassString('var(--x)'),
                    new SassNumber(1.00001e-11, 'px'),
                ),

            ],
        ), true, 'outer(calc(var(--x) + 0px))', 'outer(calc(var(--x) + 0px))'],
        '250: precision sign -1e-10/+' => [fn() => new SassCalculation('calc', [
            new SassCalculationOperation(
                CalculationOperator::from('+'),
                new SassCssFunction(
                    'var',
                    [new SassString('--x')],
                ),
                new SassNumber(-1e-10, 'px'),
            ),
        ]), fn() => new SassCalculation(
            'calc',
            [
                new SassCalculationOperation(
                    CalculationOperator::from('-'),
                    new SassString('var(--x)'),
                    new SassNumber(1e-10, 'px'),
                ),

            ],
        ), true, 'outer(calc(var(--x) - 0.0000000001px))', 'outer(calc(var(--x) - 0.0000000001px))'],
        '251: precision sign -1e-10/-' => [fn() => new SassCalculation('calc', [
            new SassCalculationOperation(
                CalculationOperator::from('-'),
                new SassCssFunction(
                    'var',
                    [new SassString('--x')],
                ),
                new SassNumber(-1e-10, 'px'),
            ),
        ]), fn() => new SassCalculation(
            'calc',
            [
                new SassCalculationOperation(
                    CalculationOperator::from('+'),
                    new SassString('var(--x)'),
                    new SassNumber(1e-10, 'px'),
                ),

            ],
        ), true, 'outer(calc(var(--x) + 0.0000000001px))', 'outer(calc(var(--x) + 0.0000000001px))'],
    ]);

    it('handles an empty opaque operand without indexing its bytes', function () {
        $input = new SassCalculation('calc', [
            new SassCalculation('calc', [new SassString('')]),
        ]);
        $value = (new CalculationSimplifier())->simplify($input);

        expect($value)->toBeInstanceOf(SassCalculation::class);
        /** @var SassCalculation $value */
        expect((new CssFunctionResultBuilder())->build('outer', [$value])->value)->toBe(
            'outer(calc())',
        );
    });
});
