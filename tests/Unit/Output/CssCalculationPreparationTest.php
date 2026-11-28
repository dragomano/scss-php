<?php

declare(strict_types=1);

use Bugo\SCSS\Output\CssFunctionResultBuilder;
use Bugo\SCSS\Output\ValueSerializerInterface;
use Bugo\SCSS\Style;
use Bugo\SCSS\Values\CalculationComparison;
use Bugo\SCSS\Values\CalculationOperator;
use Bugo\SCSS\Values\CalculationSimplifier;
use Bugo\SCSS\Values\EqualityProfile;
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

describe('Calculation argument preparation', function () {
    it(
        'prepares opaque children before ordinary comparison and collection queries',
        function (SassCalculation $inputLeft, SassCalculation $inputRight, bool $expected) {
            $before     = serialize([$inputLeft, $inputRight]);
            $builder    = new CssFunctionResultBuilder();
            $simplifier = new CalculationSimplifier();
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

            $map = new SassMap([['key' => $left, 'value' => new SassNumber(1)]]);
            expect($map->hasKey($right))->toBe($expected)
                ->and((new SassList([$left]))->indexOf($right) !== null)->toBe($expected)
                ->and($builder->prepareCalculation($left))->toBe($left)
                ->and(serialize([$inputLeft, $inputRight]))->toBe($before);
        },
    )->with([
        '59: opaque CSS group 0' => [fn() => new SassCalculation('calc', [
            new SassCssFunction('var', [new SassString('--x')]),
        ]), fn() => new SassCalculation('calc', [new SassString('var(--x)')]), true],
        '60: opaque CSS group 1' => [fn() => new SassCalculation('calc', [
            new SassCalculationGroup(new SassCssFunction('var', [new SassString('--x')]), 1),
        ]), fn() => new SassCalculation('calc', [new SassString('(var(--x))')]), true],
        '61: significant opaque group 1' => [fn() => new SassCalculation('calc', [
            new SassCalculationGroup(new SassCssFunction('var', [new SassString('--x')]), 1),
        ]), fn() => new SassCalculation('calc', [new SassString('var(--x)')]), false],
        '62: opaque CSS group 2' => [fn() => new SassCalculation('calc', [
            new SassCalculationGroup(new SassCssFunction('var', [new SassString('--x')]), 2),
        ]), fn() => new SassCalculation('calc', [new SassString('((var(--x)))')]), true],
        '63: significant opaque group 2' => [fn() => new SassCalculation('calc', [
            new SassCalculationGroup(new SassCssFunction('var', [new SassString('--x')]), 2),
        ]), fn() => new SassCalculation('calc', [new SassString('var(--x)')]), false],
        '64: opaque CSS group 3' => [fn() => new SassCalculation('calc', [
            new SassCalculationGroup(new SassCssFunction('var', [new SassString('--x')]), 3),
        ]), fn() => new SassCalculation('calc', [new SassString('(((var(--x))))')]), true],
        '65: significant opaque group 3' => [fn() => new SassCalculation('calc', [
            new SassCalculationGroup(new SassCssFunction('var', [new SassString('--x')]), 3),
        ]), fn() => new SassCalculation('calc', [new SassString('var(--x)')]), false],
        '66: opaque CSS group 0' => [fn() => new SassCalculation('calc', [
            new SassCssFunction('foo', [new SassNumber(1, 'px')]),
        ]), fn() => new SassCalculation('calc', [new SassString('foo(1px)')]), true],
        '67: opaque CSS group 1' => [fn() => new SassCalculation('calc', [
            new SassCalculationGroup(new SassCssFunction('foo', [new SassNumber(1, 'px')]), 1),
        ]), fn() => new SassCalculation('calc', [new SassString('(foo(1px))')]), true],
        '68: significant opaque group 1' => [fn() => new SassCalculation('calc', [
            new SassCalculationGroup(new SassCssFunction('foo', [new SassNumber(1, 'px')]), 1),
        ]), fn() => new SassCalculation('calc', [new SassString('foo(1px)')]), false],
        '69: opaque CSS group 2' => [fn() => new SassCalculation('calc', [
            new SassCalculationGroup(new SassCssFunction('foo', [new SassNumber(1, 'px')]), 2),
        ]), fn() => new SassCalculation('calc', [new SassString('((foo(1px)))')]), true],
        '70: significant opaque group 2' => [fn() => new SassCalculation('calc', [
            new SassCalculationGroup(new SassCssFunction('foo', [new SassNumber(1, 'px')]), 2),
        ]), fn() => new SassCalculation('calc', [new SassString('foo(1px)')]), false],
        '71: opaque CSS group 3' => [fn() => new SassCalculation('calc', [
            new SassCalculationGroup(new SassCssFunction('foo', [new SassNumber(1, 'px')]), 3),
        ]), fn() => new SassCalculation('calc', [new SassString('(((foo(1px))))')]), true],
        '72: significant opaque group 3' => [fn() => new SassCalculation('calc', [
            new SassCalculationGroup(new SassCssFunction('foo', [new SassNumber(1, 'px')]), 3),
        ]), fn() => new SassCalculation('calc', [new SassString('foo(1px)')]), false],
        '73: opaque CSS group 0' => [fn() => new SassCalculation('calc', [
            new SassCssFunction('foo', [SassNull::instance()]),
        ]), fn() => new SassCalculation('calc', [new SassString('foo()')]), true],
        '74: opaque CSS group 1' => [fn() => new SassCalculation('calc', [
            new SassCalculationGroup(new SassCssFunction('foo', [SassNull::instance()]), 1),
        ]), fn() => new SassCalculation('calc', [new SassString('(foo())')]), true],
        '75: significant opaque group 1' => [fn() => new SassCalculation('calc', [
            new SassCalculationGroup(new SassCssFunction('foo', [SassNull::instance()]), 1),
        ]), fn() => new SassCalculation('calc', [new SassString('foo()')]), false],
        '76: opaque CSS group 2' => [fn() => new SassCalculation('calc', [
            new SassCalculationGroup(new SassCssFunction('foo', [SassNull::instance()]), 2),
        ]), fn() => new SassCalculation('calc', [new SassString('((foo()))')]), true],
        '77: significant opaque group 2' => [fn() => new SassCalculation('calc', [
            new SassCalculationGroup(new SassCssFunction('foo', [SassNull::instance()]), 2),
        ]), fn() => new SassCalculation('calc', [new SassString('foo()')]), false],
        '78: opaque CSS group 3' => [fn() => new SassCalculation('calc', [
            new SassCalculationGroup(new SassCssFunction('foo', [SassNull::instance()]), 3),
        ]), fn() => new SassCalculation('calc', [new SassString('(((foo())))')]), true],
        '79: significant opaque group 3' => [fn() => new SassCalculation('calc', [
            new SassCalculationGroup(new SassCssFunction('foo', [SassNull::instance()]), 3),
        ]), fn() => new SassCalculation('calc', [new SassString('foo()')]), false],
        '80: opaque CSS group 0' => [fn() => new SassCalculation('calc', [
            new SassCssFunction('CALC', [new SassString('1px + -2px')]),
        ]), fn() => new SassCalculation(
            'calc',
            [new SassString('CALC(1px + -2px)')],
        ), true],
        '81: opaque CSS group 1' => [fn() => new SassCalculation('calc', [
            new SassCalculationGroup(new SassCssFunction('CALC', [
                new SassString('1px + -2px'),
            ]), 1),
        ]), fn() => new SassCalculation(
            'calc',
            [new SassString('(CALC(1px + -2px))')],
        ), true],
        '82: significant opaque group 1' => [fn() => new SassCalculation('calc', [
            new SassCalculationGroup(new SassCssFunction('CALC', [
                new SassString('1px + -2px'),
            ]), 1),
        ]), fn() => new SassCalculation(
            'calc',
            [new SassString('CALC(1px + -2px)')],
        ), false],
        '83: opaque CSS group 2' => [fn() => new SassCalculation('calc', [
            new SassCalculationGroup(new SassCssFunction('CALC', [
                new SassString('1px + -2px'),
            ]), 2),
        ]), fn() => new SassCalculation(
            'calc',
            [new SassString('((CALC(1px + -2px)))')],
        ), true],
        '84: significant opaque group 2' => [fn() => new SassCalculation('calc', [
            new SassCalculationGroup(new SassCssFunction('CALC', [
                new SassString('1px + -2px'),
            ]), 2),
        ]), fn() => new SassCalculation(
            'calc',
            [new SassString('CALC(1px + -2px)')],
        ), false],
        '85: opaque CSS group 3' => [fn() => new SassCalculation('calc', [
            new SassCalculationGroup(new SassCssFunction('CALC', [
                new SassString('1px + -2px'),
            ]), 3),
        ]), fn() => new SassCalculation(
            'calc',
            [new SassString('(((CALC(1px + -2px))))')],
        ), true],
        '86: significant opaque group 3' => [fn() => new SassCalculation('calc', [
            new SassCalculationGroup(new SassCssFunction('CALC', [
                new SassString('1px + -2px'),
            ]), 3),
        ]), fn() => new SassCalculation(
            'calc',
            [new SassString('CALC(1px + -2px)')],
        ), false],
        '87: decoded string group 1' => [fn() => new SassCalculation('calc', [
            new SassCalculationGroup(new SassString('var(--x)'), 1),
        ]), fn() => new SassCalculation('calc', [new SassString('(var(--x))')]), true],
        '88: decoded string group 2' => [fn() => new SassCalculation('calc', [
            new SassCalculationGroup(new SassString('var(--x)'), 2),
        ]), fn() => new SassCalculation('calc', [new SassString('((var(--x)))')]), true],
        '89: decoded string group 3' => [fn() => new SassCalculation('calc', [
            new SassCalculationGroup(new SassString('var(--x)'), 3),
        ]), fn() => new SassCalculation('calc', [new SassString('(((var(--x))))')]), true],
        '90: decoded string group 1' => [fn() => new SassCalculation('calc', [
            new SassCalculationGroup(new SassString(' A '), 1),
        ]), fn() => new SassCalculation('calc', [new SassString('( A )')]), true],
        '91: decoded string group 2' => [fn() => new SassCalculation('calc', [
            new SassCalculationGroup(new SassString(' A '), 2),
        ]), fn() => new SassCalculation('calc', [new SassString('(( A ))')]), true],
        '92: decoded string group 3' => [fn() => new SassCalculation('calc', [
            new SassCalculationGroup(new SassString(' A '), 3),
        ]), fn() => new SassCalculation('calc', [new SassString('((( A )))')]), true],
        '93: decoded string group 1' => [fn() => new SassCalculation('calc', [
            new SassCalculationGroup(new SassString('A + - B'), 1),
        ]), fn() => new SassCalculation('calc', [new SassString('(A + - B)')]), true],
        '94: decoded string group 2' => [fn() => new SassCalculation('calc', [
            new SassCalculationGroup(new SassString('A + - B'), 2),
        ]), fn() => new SassCalculation('calc', [new SassString('((A + - B))')]), true],
        '95: decoded string group 3' => [fn() => new SassCalculation('calc', [
            new SassCalculationGroup(new SassString('A + - B'), 3),
        ]), fn() => new SassCalculation('calc', [new SassString('(((A + - B)))')]), true],
        '96: decoded string group 1' => [fn() => new SassCalculation('calc', [
            new SassCalculationGroup(new SassString('var(--x, " + -")'), 1),
        ]), fn() => new SassCalculation(
            'calc',
            [new SassString('(var(--x, " + -"))')],
        ), true],
        '97: decoded string group 2' => [fn() => new SassCalculation('calc', [
            new SassCalculationGroup(new SassString('var(--x, " + -")'), 2),
        ]), fn() => new SassCalculation(
            'calc',
            [new SassString('((var(--x, " + -")))')],
        ), true],
        '98: decoded string group 3' => [fn() => new SassCalculation('calc', [
            new SassCalculationGroup(new SassString('var(--x, " + -")'), 3),
        ]), fn() => new SassCalculation(
            'calc',
            [new SassString('(((var(--x, " + -"))))')],
        ), true],
        '99: decoded string group 1' => [fn() => new SassCalculation('calc', [
            new SassCalculationGroup(new SassString('é😀'), 1),
        ]), fn() => new SassCalculation('calc', [new SassString('(é😀)')]), true],
        '100: decoded string group 2' => [fn() => new SassCalculation('calc', [
            new SassCalculationGroup(new SassString('é😀'), 2),
        ]), fn() => new SassCalculation('calc', [new SassString('((é😀))')]), true],
        '101: decoded string group 3' => [fn() => new SassCalculation('calc', [
            new SassCalculationGroup(new SassString('é😀'), 3),
        ]), fn() => new SassCalculation('calc', [new SassString('(((é😀)))')]), true],
        '102: decoded string group 1' => [fn() => new SassCalculation('calc', [
            new SassCalculationGroup(new SassString('
'), 1),
        ]), fn() => new SassCalculation('calc', [new SassString('(
)')]), true],
        '103: decoded string group 2' => [fn() => new SassCalculation('calc', [
            new SassCalculationGroup(new SassString('
'), 2),
        ]), fn() => new SassCalculation('calc', [new SassString('((
))')]), true],
        '104: decoded string group 3' => [fn() => new SassCalculation('calc', [
            new SassCalculationGroup(new SassString('
'), 3),
        ]), fn() => new SassCalculation('calc', [new SassString('(((
)))')]), true],
        '105: decoded string group 1' => [fn() => new SassCalculation('calc', [
            new SassCalculationGroup(new SassString('\\e000'), 1),
        ]), fn() => new SassCalculation('calc', [new SassString('(\\e000)')]), true],
        '106: decoded string group 2' => [fn() => new SassCalculation('calc', [
            new SassCalculationGroup(new SassString('\\e000'), 2),
        ]), fn() => new SassCalculation('calc', [new SassString('((\\e000))')]), true],
        '107: decoded string group 3' => [fn() => new SassCalculation('calc', [
            new SassCalculationGroup(new SassString('\\e000'), 3),
        ]), fn() => new SassCalculation('calc', [new SassString('(((\\e000)))')]), true],
        '108: sequence identity 0' => [fn() => new SassCalculation('calc', [
            new SassCalculationSequence([
                new SassCssFunction('var', [new SassString('--x')]),
                new SassCssFunction('var', [new SassString('--y')]),
            ]),
        ]), fn() => new SassCalculation(
            'calc',
            [new SassString('var(--x) var(--y)')],
        ), true],
        '109: sequence identity 1' => [fn() => new SassCalculation('calc', [
            new SassCalculationGroup(new SassCalculationSequence([
                new SassCssFunction('var', [new SassString('--x')]),
                new SassCssFunction('var', [new SassString('--y')]),
            ]), 1),
        ]), fn() => new SassCalculation(
            'calc',
            [new SassCalculationGroup(new SassString('var(--x) var(--y)'), 1)],
        ), true],
        '110: sequence identity 3' => [fn() => new SassCalculation('calc', [
            new SassCalculationGroup(new SassCalculationSequence([
                new SassCssFunction('var', [new SassString('--x')]),
                new SassCssFunction('var', [new SassString('--y')]),
            ]), 3),
        ]), fn() => new SassCalculation(
            'calc',
            [new SassCalculationGroup(new SassString('var(--x) var(--y)'), 3)],
        ), true],
        '111: sequence identity 0' => [fn() => new SassCalculation('calc', [
            new SassCalculationSequence([
                new SassCssFunction('var', [new SassString('--x')]),
                new SassNumber(1, 'in'),
            ]),
        ]), fn() => new SassCalculation(
            'calc',
            [
                new SassCalculationSequence([
                    new SassCssFunction('var', [new SassString('--x')]),
                    new SassNumber(96, 'px'),
                ]),

            ],
        ), false],
        '112: sequence identity 1' => [fn() => new SassCalculation('calc', [
            new SassCalculationGroup(new SassCalculationSequence([
                new SassCssFunction('var', [new SassString('--x')]),
                new SassNumber(1, 'in'),
            ]), 1),
        ]), fn() => new SassCalculation(
            'calc',
            [
                new SassCalculationGroup(new SassCalculationSequence([
                    new SassCssFunction('var', [new SassString('--x')]),
                    new SassNumber(96, 'px'),
                ]), 1),

            ],
        ), false],
        '113: sequence identity 3' => [fn() => new SassCalculation('calc', [
            new SassCalculationGroup(new SassCalculationSequence([
                new SassCssFunction('var', [new SassString('--x')]),
                new SassNumber(1, 'in'),
            ]), 3),
        ]), fn() => new SassCalculation(
            'calc',
            [
                new SassCalculationGroup(new SassCalculationSequence([
                    new SassCssFunction('var', [new SassString('--x')]),
                    new SassNumber(96, 'px'),
                ]), 3),

            ],
        ), false],
        '114: sequence identity 0' => [fn() => new SassCalculation('calc', [
            new SassCalculationSequence([
                new SassCssFunction('var', [new SassString('--x')]),
                new SassNumber(INF, 'px'),
            ]),
        ]), fn() => new SassCalculation(
            'calc',
            [new SassString('var(--x) calc(infinity * 1px)')],
        ), true],
        '115: sequence identity 1' => [fn() => new SassCalculation('calc', [
            new SassCalculationGroup(new SassCalculationSequence([
                new SassCssFunction('var', [new SassString('--x')]),
                new SassNumber(INF, 'px'),
            ]), 1),
        ]), fn() => new SassCalculation(
            'calc',
            [new SassCalculationGroup(new SassString('var(--x) calc(infinity * 1px)'), 1)],
        ), true],
        '116: sequence identity 3' => [fn() => new SassCalculation('calc', [
            new SassCalculationGroup(new SassCalculationSequence([
                new SassCssFunction('var', [new SassString('--x')]),
                new SassNumber(INF, 'px'),
            ]), 3),
        ]), fn() => new SassCalculation(
            'calc',
            [new SassCalculationGroup(new SassString('var(--x) calc(infinity * 1px)'), 3)],
        ), true],
        '117: sequence identity 0' => [fn() => new SassCalculation('calc', [
            new SassCalculationSequence([
                new SassCssFunction('var', [new SassString('--x')]),
                new SassString('null'),
            ]),
        ]), fn() => new SassCalculation('calc', [new SassString('var(--x) null')]), true],
        '118: sequence identity 1' => [fn() => new SassCalculation('calc', [
            new SassCalculationGroup(new SassCalculationSequence([
                new SassCssFunction('var', [new SassString('--x')]),
                new SassString('null'),
            ]), 1),
        ]), fn() => new SassCalculation(
            'calc',
            [new SassCalculationGroup(new SassString('var(--x) null'), 1)],
        ), true],
        '119: sequence identity 3' => [fn() => new SassCalculation('calc', [
            new SassCalculationGroup(new SassCalculationSequence([
                new SassCssFunction('var', [new SassString('--x')]),
                new SassString('null'),
            ]), 3),
        ]), fn() => new SassCalculation(
            'calc',
            [new SassCalculationGroup(new SassString('var(--x) null'), 3)],
        ), true],
        '120: sequence identity 0' => [fn() => new SassCalculation('calc', [
            new SassCalculationSequence([
                new SassCssFunction('var', [new SassString('--x')]),
                new SassString(''),
            ]),
        ]), fn() => new SassCalculation('calc', [new SassString('var(--x) ')]), true],
        '121: sequence identity 1' => [fn() => new SassCalculation('calc', [
            new SassCalculationGroup(new SassCalculationSequence([
                new SassCssFunction('var', [new SassString('--x')]),
                new SassString(''),
            ]), 1),
        ]), fn() => new SassCalculation(
            'calc',
            [new SassCalculationGroup(new SassString('var(--x) '), 1)],
        ), true],
        '122: sequence identity 3' => [fn() => new SassCalculation('calc', [
            new SassCalculationGroup(new SassCalculationSequence([
                new SassCssFunction('var', [new SassString('--x')]),
                new SassString(''),
            ]), 3),
        ]), fn() => new SassCalculation(
            'calc',
            [new SassCalculationGroup(new SassString('var(--x) '), 3)],
        ), true],
        '123: typed operation +/False' => [fn() => new SassCalculation('calc', [
            new SassCalculationOperation(
                CalculationOperator::from('+'),
                new SassCssFunction(
                    'var',
                    [new SassString('--x')],
                ),
                new SassNumber(1, 'in'),
            ),
        ]), fn() => new SassCalculation(
            'calc',
            [
                new SassCalculationOperation(
                    CalculationOperator::from('+'),
                    new SassString('var(--x)'),
                    new SassNumber(96, 'px'),
                ),

            ],
        ), true],
        '124: opaque operation +' => [fn() => new SassCalculation('calc', [
            new SassCalculationOperation(
                CalculationOperator::from('+'),
                new SassCssFunction(
                    'var',
                    [new SassString('--x')],
                ),
                new SassCssFunction('foo', [new SassNumber(1, 'in')]),
            ),
        ]), fn() => new SassCalculation(
            'calc',
            [
                new SassCalculationOperation(
                    CalculationOperator::from('+'),
                    new SassString('var(--x)'),
                    new SassCssFunction('foo', [new SassNumber(96, 'px')]),
                ),

            ],
        ), false],
        '125: grouped sequence operation +' => [fn() => new SassCalculation('calc', [
            new SassCalculationOperation(
                CalculationOperator::from('+'),
                new SassCssFunction(
                    'var',
                    [new SassString('--x')],
                ),
                new SassCalculationGroup(
                    new SassCalculationSequence([

                        new SassCssFunction('var', [new SassString('--y')]),
                        new SassNumber(1, 'px'),

                    ]),
                    2,
                ),
            ),
        ]), fn() => new SassCalculation(
            'calc',
            [
                new SassCalculationOperation(
                    CalculationOperator::from('+'),
                    new SassString('var(--x)'),
                    new SassString('((var(--y) 1px))'),
                ),

            ],
        ), true],
        '126: typed operation +/True' => [fn() => new SassCalculation('calc', [
            new SassCalculationOperation(
                CalculationOperator::from('+'),
                new SassNumber(
                    1,
                    'in',
                ),
                new SassCssFunction('var', [new SassString('--x')]),
            ),
        ]), fn() => new SassCalculation(
            'calc',
            [
                new SassCalculationOperation(
                    CalculationOperator::from('+'),
                    new SassNumber(
                        96,
                        'px',
                    ),
                    new SassString('var(--x)'),
                ),

            ],
        ), true],
        '127: opaque operation +' => [fn() => new SassCalculation('calc', [
            new SassCalculationOperation(
                CalculationOperator::from('+'),
                new SassCssFunction(
                    'var',
                    [new SassString('--x')],
                ),
                new SassCssFunction('foo', [new SassNumber(1, 'in')]),
            ),
        ]), fn() => new SassCalculation(
            'calc',
            [
                new SassCalculationOperation(
                    CalculationOperator::from('+'),
                    new SassString('var(--x)'),
                    new SassCssFunction('foo', [new SassNumber(96, 'px')]),
                ),

            ],
        ), false],
        '128: grouped sequence operation +' => [fn() => new SassCalculation('calc', [
            new SassCalculationOperation(
                CalculationOperator::from('+'),
                new SassCssFunction(
                    'var',
                    [new SassString('--x')],
                ),
                new SassCalculationGroup(
                    new SassCalculationSequence([

                        new SassCssFunction('var', [new SassString('--y')]),
                        new SassNumber(1, 'px'),

                    ]),
                    2,
                ),
            ),
        ]), fn() => new SassCalculation(
            'calc',
            [
                new SassCalculationOperation(
                    CalculationOperator::from('+'),
                    new SassString('var(--x)'),
                    new SassString('((var(--y) 1px))'),
                ),

            ],
        ), true],
        '129: typed operation -/False' => [fn() => new SassCalculation('calc', [
            new SassCalculationOperation(
                CalculationOperator::from('-'),
                new SassCssFunction(
                    'var',
                    [new SassString('--x')],
                ),
                new SassNumber(1, 'in'),
            ),
        ]), fn() => new SassCalculation(
            'calc',
            [
                new SassCalculationOperation(
                    CalculationOperator::from('-'),
                    new SassString('var(--x)'),
                    new SassNumber(96, 'px'),
                ),

            ],
        ), true],
        '130: opaque operation -' => [fn() => new SassCalculation('calc', [
            new SassCalculationOperation(
                CalculationOperator::from('-'),
                new SassCssFunction(
                    'var',
                    [new SassString('--x')],
                ),
                new SassCssFunction('foo', [new SassNumber(1, 'in')]),
            ),
        ]), fn() => new SassCalculation(
            'calc',
            [
                new SassCalculationOperation(
                    CalculationOperator::from('-'),
                    new SassString('var(--x)'),
                    new SassCssFunction('foo', [new SassNumber(96, 'px')]),
                ),

            ],
        ), false],
        '131: grouped sequence operation -' => [fn() => new SassCalculation('calc', [
            new SassCalculationOperation(
                CalculationOperator::from('-'),
                new SassCssFunction(
                    'var',
                    [new SassString('--x')],
                ),
                new SassCalculationGroup(
                    new SassCalculationSequence([

                        new SassCssFunction('var', [new SassString('--y')]),
                        new SassNumber(1, 'px'),

                    ]),
                    2,
                ),
            ),
        ]), fn() => new SassCalculation(
            'calc',
            [
                new SassCalculationOperation(
                    CalculationOperator::from('-'),
                    new SassString('var(--x)'),
                    new SassString('((var(--y) 1px))'),
                ),

            ],
        ), true],
        '132: typed operation -/True' => [fn() => new SassCalculation('calc', [
            new SassCalculationOperation(
                CalculationOperator::from('-'),
                new SassNumber(
                    1,
                    'in',
                ),
                new SassCssFunction('var', [new SassString('--x')]),
            ),
        ]), fn() => new SassCalculation(
            'calc',
            [
                new SassCalculationOperation(
                    CalculationOperator::from('-'),
                    new SassNumber(
                        96,
                        'px',
                    ),
                    new SassString('var(--x)'),
                ),

            ],
        ), true],
        '133: opaque operation -' => [fn() => new SassCalculation('calc', [
            new SassCalculationOperation(
                CalculationOperator::from('-'),
                new SassCssFunction(
                    'var',
                    [new SassString('--x')],
                ),
                new SassCssFunction('foo', [new SassNumber(1, 'in')]),
            ),
        ]), fn() => new SassCalculation(
            'calc',
            [
                new SassCalculationOperation(
                    CalculationOperator::from('-'),
                    new SassString('var(--x)'),
                    new SassCssFunction('foo', [new SassNumber(96, 'px')]),
                ),

            ],
        ), false],
        '134: grouped sequence operation -' => [fn() => new SassCalculation('calc', [
            new SassCalculationOperation(
                CalculationOperator::from('-'),
                new SassCssFunction(
                    'var',
                    [new SassString('--x')],
                ),
                new SassCalculationGroup(
                    new SassCalculationSequence([

                        new SassCssFunction('var', [new SassString('--y')]),
                        new SassNumber(1, 'px'),

                    ]),
                    2,
                ),
            ),
        ]), fn() => new SassCalculation(
            'calc',
            [
                new SassCalculationOperation(
                    CalculationOperator::from('-'),
                    new SassString('var(--x)'),
                    new SassString('((var(--y) 1px))'),
                ),

            ],
        ), true],
        '135: typed operation */False' => [fn() => new SassCalculation('calc', [
            new SassCalculationOperation(
                CalculationOperator::from('*'),
                new SassCssFunction(
                    'var',
                    [new SassString('--x')],
                ),
                new SassNumber(1, 'in'),
            ),
        ]), fn() => new SassCalculation(
            'calc',
            [
                new SassCalculationOperation(
                    CalculationOperator::from('*'),
                    new SassString('var(--x)'),
                    new SassNumber(96, 'px'),
                ),

            ],
        ), true],
        '136: opaque operation *' => [fn() => new SassCalculation('calc', [
            new SassCalculationOperation(
                CalculationOperator::from('*'),
                new SassCssFunction(
                    'var',
                    [new SassString('--x')],
                ),
                new SassCssFunction('foo', [new SassNumber(1, 'in')]),
            ),
        ]), fn() => new SassCalculation(
            'calc',
            [
                new SassCalculationOperation(
                    CalculationOperator::from('*'),
                    new SassString('var(--x)'),
                    new SassCssFunction('foo', [new SassNumber(96, 'px')]),
                ),

            ],
        ), false],
        '137: grouped sequence operation *' => [fn() => new SassCalculation('calc', [
            new SassCalculationOperation(
                CalculationOperator::from('*'),
                new SassCssFunction(
                    'var',
                    [new SassString('--x')],
                ),
                new SassCalculationGroup(
                    new SassCalculationSequence([

                        new SassCssFunction('var', [new SassString('--y')]),
                        new SassNumber(1, 'px'),

                    ]),
                    2,
                ),
            ),
        ]), fn() => new SassCalculation(
            'calc',
            [
                new SassCalculationOperation(
                    CalculationOperator::from('*'),
                    new SassString('var(--x)'),
                    new SassString('((var(--y) 1px))'),
                ),

            ],
        ), true],
        '138: typed operation */True' => [fn() => new SassCalculation('calc', [
            new SassCalculationOperation(
                CalculationOperator::from('*'),
                new SassNumber(
                    1,
                    'in',
                ),
                new SassCssFunction('var', [new SassString('--x')]),
            ),
        ]), fn() => new SassCalculation(
            'calc',
            [
                new SassCalculationOperation(
                    CalculationOperator::from('*'),
                    new SassNumber(
                        96,
                        'px',
                    ),
                    new SassString('var(--x)'),
                ),

            ],
        ), true],
        '139: opaque operation *' => [fn() => new SassCalculation('calc', [
            new SassCalculationOperation(
                CalculationOperator::from('*'),
                new SassCssFunction(
                    'var',
                    [new SassString('--x')],
                ),
                new SassCssFunction('foo', [new SassNumber(1, 'in')]),
            ),
        ]), fn() => new SassCalculation(
            'calc',
            [
                new SassCalculationOperation(
                    CalculationOperator::from('*'),
                    new SassString('var(--x)'),
                    new SassCssFunction('foo', [new SassNumber(96, 'px')]),
                ),

            ],
        ), false],
        '140: grouped sequence operation *' => [fn() => new SassCalculation('calc', [
            new SassCalculationOperation(
                CalculationOperator::from('*'),
                new SassCssFunction(
                    'var',
                    [new SassString('--x')],
                ),
                new SassCalculationGroup(
                    new SassCalculationSequence([

                        new SassCssFunction('var', [new SassString('--y')]),
                        new SassNumber(1, 'px'),

                    ]),
                    2,
                ),
            ),
        ]), fn() => new SassCalculation(
            'calc',
            [
                new SassCalculationOperation(
                    CalculationOperator::from('*'),
                    new SassString('var(--x)'),
                    new SassString('((var(--y) 1px))'),
                ),

            ],
        ), true],
        '141: typed operation //False' => [fn() => new SassCalculation('calc', [
            new SassCalculationOperation(
                CalculationOperator::from('/'),
                new SassCssFunction(
                    'var',
                    [new SassString('--x')],
                ),
                new SassNumber(1, 'in'),
            ),
        ]), fn() => new SassCalculation(
            'calc',
            [
                new SassCalculationOperation(
                    CalculationOperator::from('/'),
                    new SassString('var(--x)'),
                    new SassNumber(96, 'px'),
                ),

            ],
        ), true],
        '142: opaque operation /' => [fn() => new SassCalculation('calc', [
            new SassCalculationOperation(
                CalculationOperator::from('/'),
                new SassCssFunction(
                    'var',
                    [new SassString('--x')],
                ),
                new SassCssFunction('foo', [new SassNumber(1, 'in')]),
            ),
        ]), fn() => new SassCalculation(
            'calc',
            [
                new SassCalculationOperation(
                    CalculationOperator::from('/'),
                    new SassString('var(--x)'),
                    new SassCssFunction('foo', [new SassNumber(96, 'px')]),
                ),

            ],
        ), false],
        '143: grouped sequence operation /' => [fn() => new SassCalculation('calc', [
            new SassCalculationOperation(
                CalculationOperator::from('/'),
                new SassCssFunction(
                    'var',
                    [new SassString('--x')],
                ),
                new SassCalculationGroup(
                    new SassCalculationSequence([

                        new SassCssFunction('var', [new SassString('--y')]),
                        new SassNumber(1, 'px'),

                    ]),
                    2,
                ),
            ),
        ]), fn() => new SassCalculation(
            'calc',
            [
                new SassCalculationOperation(
                    CalculationOperator::from('/'),
                    new SassString('var(--x)'),
                    new SassString('((var(--y) 1px))'),
                ),

            ],
        ), true],
        '144: typed operation //True' => [fn() => new SassCalculation('calc', [
            new SassCalculationOperation(
                CalculationOperator::from('/'),
                new SassNumber(
                    1,
                    'in',
                ),
                new SassCssFunction('var', [new SassString('--x')]),
            ),
        ]), fn() => new SassCalculation(
            'calc',
            [
                new SassCalculationOperation(
                    CalculationOperator::from('/'),
                    new SassNumber(
                        96,
                        'px',
                    ),
                    new SassString('var(--x)'),
                ),

            ],
        ), true],
        '145: opaque operation /' => [fn() => new SassCalculation('calc', [
            new SassCalculationOperation(
                CalculationOperator::from('/'),
                new SassCssFunction(
                    'var',
                    [new SassString('--x')],
                ),
                new SassCssFunction('foo', [new SassNumber(1, 'in')]),
            ),
        ]), fn() => new SassCalculation(
            'calc',
            [
                new SassCalculationOperation(
                    CalculationOperator::from('/'),
                    new SassString('var(--x)'),
                    new SassCssFunction('foo', [new SassNumber(96, 'px')]),
                ),

            ],
        ), false],
        '146: grouped sequence operation /' => [fn() => new SassCalculation('calc', [
            new SassCalculationOperation(
                CalculationOperator::from('/'),
                new SassCssFunction(
                    'var',
                    [new SassString('--x')],
                ),
                new SassCalculationGroup(
                    new SassCalculationSequence([

                        new SassCssFunction('var', [new SassString('--y')]),
                        new SassNumber(1, 'px'),

                    ]),
                    2,
                ),
            ),
        ]), fn() => new SassCalculation(
            'calc',
            [
                new SassCalculationOperation(
                    CalculationOperator::from('/'),
                    new SassString('var(--x)'),
                    new SassString('((var(--y) 1px))'),
                ),

            ],
        ), true],
        '147: nested calculation min' => [fn() => new SassCalculation('min', [
            new SassCssFunction('var', [new SassString('--x')]),
            new SassCalculation('min', [
                new SassCssFunction('var', [new SassString('--y')]),
                new SassNumber(1, 'px'),
            ]),
        ]), fn() => new SassCalculation(
            'min',
            [
                new SassString('var(--x)'),
                new SassCalculation('min', [
                    new SassString('var(--y)'),
                    new SassNumber(1, 'px'),
                ]),

            ],
        ), true],
        '148: nested calculation max' => [fn() => new SassCalculation('max', [
            new SassCssFunction('var', [new SassString('--x')]),
            new SassCalculation('min', [
                new SassCssFunction('var', [new SassString('--y')]),
                new SassNumber(1, 'px'),
            ]),
        ]), fn() => new SassCalculation(
            'max',
            [
                new SassString('var(--x)'),
                new SassCalculation('min', [
                    new SassString('var(--y)'),
                    new SassNumber(1, 'px'),
                ]),

            ],
        ), true],
        '149: nested calculation hypot' => [fn() => new SassCalculation('hypot', [
            new SassCssFunction('var', [new SassString('--x')]),
            new SassCalculation('min', [
                new SassCssFunction('var', [new SassString('--y')]),
                new SassNumber(1, 'px'),
            ]),
        ]), fn() => new SassCalculation(
            'hypot',
            [
                new SassString('var(--x)'),
                new SassCalculation('min', [
                    new SassString('var(--y)'),
                    new SassNumber(1, 'px'),
                ]),

            ],
        ), true],
        '150: nested calculation atan2' => [fn() => new SassCalculation('atan2', [
            new SassCssFunction('var', [new SassString('--x')]),
            new SassCalculation('min', [
                new SassCssFunction('var', [new SassString('--y')]),
                new SassNumber(1, 'px'),
            ]),
        ]), fn() => new SassCalculation(
            'atan2',
            [
                new SassString('var(--x)'),
                new SassCalculation('min', [
                    new SassString('var(--y)'),
                    new SassNumber(1, 'px'),
                ]),

            ],
        ), true],
        '151: nested calculation calc-size' => [fn() => new SassCalculation('calc-size', [
            new SassCssFunction('var', [new SassString('--x')]),
            new SassCalculation('min', [
                new SassCssFunction('var', [new SassString('--y')]),
                new SassNumber(1, 'px'),
            ]),
        ]), fn() => new SassCalculation(
            'calc-size',
            [
                new SassString('var(--x)'),
                new SassCalculation('min', [
                    new SassString('var(--y)'),
                    new SassNumber(1, 'px'),
                ]),

            ],
        ), true],
    ]);

    it(
        'preserves numeric identity while normalizing redundant mathematical groups',
        function () {
            $number  = new SassNumber(NAN, 'px');
            $call    = new SassCssFunction('var', [new SassString('--x')]);
            $group   = new SassCalculationGroup(new SassCalculationOperation(
                CalculationOperator::Add,
                $call,
                $number,
            ), 3);
            $input   = new SassCalculation('min', [$group, new SassString('var(--y)')]);
            $builder = new CssFunctionResultBuilder();
            $ready   = $builder->prepareCalculation($input);

            expect($ready->arguments[0])->toBeInstanceOf(SassCalculationOperation::class);
            /** @var SassCalculationOperation $operation */
            $operation = $ready->arguments[0];
            expect($group->parenthesized)->toBe(3)
                ->and($operation->right)->toBe($number)
                ->and($operation->left)->toEqual(new SassString('var(--x)'))
                ->and($group->value->left)->toBe($call)
                ->and(CalculationComparison::equals($ready, $ready))->toBeTrue()
                ->and($builder->prepareCalculation($ready))->toBe($ready);
        },
    );

    it('preserves unchanged mathematical subtrees without evaluating them', function () {
        $number = new SassNumber(-1.0 * 0.0, 'px');
        $group  = new SassCalculationGroup(new SassCalculationOperation(
            CalculationOperator::Add,
            new SassString('var(--x)'),
            $number,
        ), 2);
        $input  = new SassCalculation('calc', [$group]);

        $builder = new CssFunctionResultBuilder();
        $ready   = $builder->prepareCalculation($input);

        expect($ready->arguments[0])->toBe($group->value)
            ->and($builder->prepareCalculation($ready))->toBe($ready)
            ->and($group->value->right)->toBe($number);
    });

    it('requires opaque grouping preparation before equality identity shortcuts', function () {
        $input   = new SassCalculation('calc', [
            new SassCalculationGroup(new SassCalculationGroup(new SassString(
                'var(--x)',
            ), 2), 1),
        ]);
        $builder = new CssFunctionResultBuilder();

        expect(fn() => CalculationComparison::equals($input, $input))->toThrow(
            LogicException::class,
            'Grouped calculation strings must be prepared',
        );
        $ready = $builder->prepareCalculation($input);
        expect($ready->arguments[0])->toEqual(new SassString('(((var(--x))))'))
            ->and(CalculationComparison::equals($ready, new SassCalculation('calc', [
                new SassString('(((var(--x))))'),
            ])), )->toBeTrue()
            ->and(CalculationComparison::equals($ready, new SassCalculation('calc', [
                new SassString('var(--x)'),
            ])), )->toBeFalse();
    });

    it('validates the entire calculation before any output callback', function () {
        $serializer = new class implements ValueSerializerInterface {
            public int $calls = 0;

            public function serialize(SassValue $value, Style $style = Style::EXPANDED): string
            {
                $this->calls++;

                return 'serialized';
            }

            public function serializeCalculationOperand(
                SassNumber $number,
                Style $style = Style::EXPANDED,
                bool $canonicalArgument = false,
            ): string {
                $this->calls++;

                return 'operand';
            }
        };

        $input = new SassCalculation('min', [
            new SassCssFunction('foo', [new SassNumber(1)]),
            new SassString('invalid', true),
        ]);

        expect(
            fn() => (new CssFunctionResultBuilder($serializer))->prepareCalculation($input),
        )->toThrow(
            Bugo\SCSS\Exceptions\InvalidCssValueException::class,
        )
            ->and($serializer->calls)->toBe(0);
    });
});
