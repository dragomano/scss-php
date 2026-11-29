<?php

declare(strict_types=1);

use Bugo\SCSS\Exceptions\InvalidCssValueException;
use Bugo\SCSS\Output\CssFunctionResultBuilder;
use Bugo\SCSS\Output\ValueSerializerInterface;
use Bugo\SCSS\Style;
use Bugo\SCSS\Values\CalculationOperator;
use Bugo\SCSS\Values\SassCalculation;
use Bugo\SCSS\Values\SassCalculationGroup;
use Bugo\SCSS\Values\SassCalculationOperation;
use Bugo\SCSS\Values\SassCalculationSequence;
use Bugo\SCSS\Values\SassCssFunction;
use Bugo\SCSS\Values\SassList;
use Bugo\SCSS\Values\SassNull;
use Bugo\SCSS\Values\SassNumber;
use Bugo\SCSS\Values\SassSlashOperator;
use Bugo\SCSS\Values\SassString;
use Bugo\SCSS\Values\SassValue;

describe('Canonical calculation sequences and slash arguments', function () {
    it(
        'preserves prepared sequence fragments and their grouping',
        function (SassCalculation $input, bool $nested, string $expected) {
            $snapshot = serialize($input);
            $value    = (new Bugo\SCSS\Values\CalculationSimplifier())->simplify($input);
            $args     = $nested ? [
                new SassList(
                    [
                        new SassCssFunction('middle', [$value]),
                        SassNull::instance(),
                        new SassString('null'),
                    ],
                    'comma',
                    true,
                ),
            ] : [$value];
            $result   = (new CssFunctionResultBuilder())->build('outer', $args);

            expect($result->value)->toBe($expected)
                ->and($result->quoted)->toBeFalse()
                ->and(serialize($input))->toBe($snapshot);
        },
    )->with([
        '0: numeric adjacency 2/None/False' => [fn() => new SassCalculation('calc', [
            new SassCalculationSequence([new SassString('var(--a)'), new SassNumber(2, null)]),
        ]), false, 'outer(calc(var(--a) 2))'],
        '5: numeric adjacency 2/%/True' => [fn() => new SassCalculation('calc', [
            new SassCalculationSequence([new SassNumber(2, '%'), new SassString('var(--a)')]),
        ]), true, 'outer([middle(calc(2% var(--a))), null])'],
        '10: numeric adjacency -2/None/False' => [fn() => new SassCalculation('calc', [
            new SassCalculationSequence([new SassString('var(--a)'), new SassNumber(-2, null)]),
        ]), false, 'outer(calc(var(--a) -2))'],
        '15: numeric adjacency -2/%/True' => [fn() => new SassCalculation('calc', [
            new SassCalculationSequence([new SassNumber(-2, '%'), new SassString('var(--a)')]),
        ]), true, 'outer([middle(calc(-2% var(--a))), null])'],
        '20: numeric adjacency 0/None/False' => [fn() => new SassCalculation('calc', [
            new SassCalculationSequence([new SassString('var(--a)'), new SassNumber(0, null)]),
        ]), false, 'outer(calc(var(--a) 0))'],
        '25: numeric adjacency 0/%/True' => [fn() => new SassCalculation('calc', [
            new SassCalculationSequence([new SassNumber(0, '%'), new SassString('var(--a)')]),
        ]), true, 'outer([middle(calc(0% var(--a))), null])'],
        '30: numeric adjacency -0/None/False' => [fn() => new SassCalculation('calc', [
            new SassCalculationSequence([
                new SassString('var(--a)'),
                new SassNumber(-1.0 * 0.0, null),
            ]),
        ]), false, 'outer(calc(var(--a) -0))'],
        '35: numeric adjacency -0/%/True' => [fn() => new SassCalculation('calc', [
            new SassCalculationSequence([
                new SassNumber(-1.0 * 0.0, '%'),
                new SassString('var(--a)'),
            ]),
        ]), true, 'outer([middle(calc(-0% var(--a))), null])'],
        '40: numeric adjacency INF/None/False' => [fn() => new SassCalculation('calc', [
            new SassCalculationSequence([
                new SassString('var(--a)'),
                new SassNumber(INF, null),
            ]),
        ]), false, 'outer(calc(var(--a) calc(infinity)))'],
        '45: numeric adjacency INF/%/True' => [fn() => new SassCalculation('calc', [
            new SassCalculationSequence([new SassNumber(INF, '%'), new SassString('var(--a)')]),
        ]), true, 'outer([middle(calc(calc(infinity * 1%) var(--a))), null])'],
        '50: numeric adjacency -INF/None/False' => [fn() => new SassCalculation('calc', [
            new SassCalculationSequence([
                new SassString('var(--a)'),
                new SassNumber(-INF, null),
            ]),
        ]), false, 'outer(calc(var(--a) calc(-infinity)))'],
        '55: numeric adjacency -INF/%/True' => [fn() => new SassCalculation('calc', [
            new SassCalculationSequence([
                new SassNumber(-INF, '%'),
                new SassString('var(--a)'),
            ]),
        ]), true, 'outer([middle(calc(calc(-infinity * 1%) var(--a))), null])'],
        '60: numeric adjacency NAN/None/False' => [fn() => new SassCalculation('calc', [
            new SassCalculationSequence([
                new SassString('var(--a)'),
                new SassNumber(NAN, null),
            ]),
        ]), false, 'outer(calc(var(--a) calc(NaN)))'],
        '65: numeric adjacency NAN/%/True' => [fn() => new SassCalculation('calc', [
            new SassCalculationSequence([new SassNumber(NAN, '%'), new SassString('var(--a)')]),
        ]), true, 'outer([middle(calc(calc(NaN * 1%) var(--a))), null])'],
        '70: opaque adjacency \'\'' => [fn() => new SassCalculation('calc', [
            new SassCalculationSequence([new SassString('var(--a)'), new SassString('')]),
        ]), false, 'outer(calc(var(--a) ))'],
        '74: opaque adjacency \'null\'' => [fn() => new SassCalculation('calc', [
            new SassCalculationSequence([new SassString('var(--a)'), new SassString('null')]),
        ]), false, 'outer(calc(var(--a) null))'],
        '78: opaque adjacency \'A + - B\'' => [fn() => new SassCalculation('calc', [
            new SassCalculationSequence([
                new SassString('var(--a)'),
                new SassString('A + - B'),
            ]),
        ]), false, 'outer(calc(var(--a) A + - B))'],
        '82: opaque adjacency \'var(--a, " + -")\'' => [fn() => new SassCalculation('calc', [
            new SassCalculationSequence([
                new SassString('var(--a)'),
                new SassString('var(--a, " + -")'),
            ]),
        ]), false, 'outer(calc(var(--a) var(--a, " + -")))'],
        '86: opaque adjacency \'x y\'' => [fn() => new SassCalculation('calc', [
            new SassCalculationSequence([new SassString('var(--a)'), new SassString('x y')]),
        ]), false, 'outer(calc(var(--a) x y))'],
        '90: opaque adjacency \'/\'' => [fn() => new SassCalculation('calc', [
            new SassCalculationSequence([new SassString('var(--a)'), new SassString('/')]),
        ]), false, 'outer(calc(var(--a) /))'],
        '94: opaque adjacency \'\\\\e000\'' => [fn() => new SassCalculation('calc', [
            new SassCalculationSequence([new SassString('var(--a)'), new SassString('\\e000')]),
        ]), false, 'outer(calc(var(--a) \\e000))'],
        '98: opaque adjacency \'é\'' => [fn() => new SassCalculation('calc', [
            new SassCalculationSequence([new SassString('var(--a)'), new SassString('é')]),
        ]), false, 'outer(calc(var(--a) é))'],
        '102: opaque adjacency \'😀\'' => [fn() => new SassCalculation('calc', [
            new SassCalculationSequence([new SassString('var(--a)'), new SassString('😀')]),
        ]), false, 'outer(calc(var(--a) 😀))'],
        '106: function calc' => [fn() => new SassCalculation('calc', [
            new SassCalculationSequence([
                new SassString('var(--a)'),
                new SassString('var(--b)'),
            ]),
        ]), false, 'outer(calc(var(--a) var(--b)))'],
        '107: function min' => [fn() => new SassCalculation('min', [
            new SassCalculationSequence([
                new SassString('var(--a)'),
                new SassString('var(--b)'),
            ]),
            new SassNumber(2, 'px'),
        ]), false, 'outer(min(var(--a) var(--b), 2px))'],
        '108: function max' => [fn() => new SassCalculation('max', [
            new SassCalculationSequence([
                new SassString('var(--a)'),
                new SassString('var(--b)'),
            ]),
            new SassNumber(2, 'px'),
        ]), false, 'outer(max(var(--a) var(--b), 2px))'],
        '109: function hypot' => [fn() => new SassCalculation('hypot', [
            new SassCalculationSequence([
                new SassString('var(--a)'),
                new SassString('var(--b)'),
            ]),
            new SassNumber(2, 'px'),
        ]), false, 'outer(hypot(var(--a) var(--b), 2px))'],
        '110: function abs' => [fn() => new SassCalculation('abs', [
            new SassCalculationSequence([
                new SassString('var(--a)'),
                new SassString('var(--b)'),
            ]),
        ]), false, 'outer(abs(var(--a) var(--b)))'],
        '111: function sign' => [fn() => new SassCalculation('sign', [
            new SassCalculationSequence([
                new SassString('var(--a)'),
                new SassString('var(--b)'),
            ]),
        ]), false, 'outer(sign(var(--a) var(--b)))'],
        '112: function sin' => [fn() => new SassCalculation('sin', [
            new SassCalculationSequence([
                new SassString('var(--a)'),
                new SassString('var(--b)'),
            ]),
        ]), false, 'outer(sin(var(--a) var(--b)))'],
        '113: function round' => [fn() => new SassCalculation('round', [
            new SassCalculationSequence([
                new SassString('var(--a)'),
                new SassString('var(--b)'),
            ]),
        ]), false, 'outer(round(var(--a) var(--b)))'],
        '114: grouped adjacent 1 sequence' => [fn() => new SassCalculation('calc', [
            new SassCalculationSequence([
                new SassString('var(--a)'),
                new SassCalculationGroup(new SassCalculationSequence([
                    new SassString('var(--a)'),
                    new SassString('var(--b)'),
                ]), 1),
            ]),
        ]), false, 'outer(calc(var(--a) (var(--a) var(--b))))'],
        '115: grouped adjacent 1 op' => [fn() => new SassCalculation('calc', [
            new SassCalculationSequence([
                new SassString('var(--a)'),
                new SassCalculationGroup(new SassCalculationOperation(CalculationOperator::from(
                    '+',
                ), new SassString(
                    'var(--b)',
                ), new SassNumber(
                    1,
                    'px',
                )), 1),
            ]),
        ]), false, 'outer(calc(var(--a) (var(--b) + 1px)))'],
        '116: grouped adjacent 1 number' => [fn() => new SassCalculation('calc', [
            new SassCalculationSequence([
                new SassString('var(--a)'),
                new SassCalculationGroup(new SassNumber(2, 'px'), 1),
            ]),
        ]), false, 'outer(calc(var(--a) 2px))'],
        '117: grouped adjacent 1 string' => [fn() => new SassCalculation('calc', [
            new SassCalculationSequence([
                new SassString('var(--a)'),
                new SassCalculationGroup(new SassString('var(--a)'), 1),
            ]),
        ]), false, 'outer(calc(var(--a) (var(--a))))'],
        '118: grouped adjacent 1 calc' => [fn() => new SassCalculation('calc', [
            new SassCalculationSequence([
                new SassString('var(--a)'),
                new SassCalculationGroup(new SassCalculation('min', [
                    new SassNumber(1, 'px'),
                    new SassNumber(2, '%'),
                ]), 1),
            ]),
        ]), false, 'outer(calc(var(--a) min(1px, 2%)))'],
        '119: sequence operand +/1/False' => [fn() => new SassCalculation('calc', [
            new SassCalculationOperation(
                CalculationOperator::from('+'),
                new SassString('var(--x)'),
                new SassCalculationGroup(
                    new SassCalculationSequence([

                        new SassString('var(--a)'),
                        new SassNumber(2, 'px'),

                    ]),
                    1,
                ),
            ),
        ]), false, 'outer(calc(var(--x) + (var(--a) 2px)))'],
        '124: sequence operand */1/True' => [fn() => new SassCalculation('calc', [
            new SassCalculationOperation(
                CalculationOperator::from('*'),
                new SassCalculationGroup(
                    new SassCalculationSequence([

                        new SassString('var(--a)'),
                        new SassNumber(2, 'px'),

                    ]),
                    1,
                ),
                new SassString('var(--x)'),
            ),
        ]), false, 'outer(calc((var(--a) 2px) * var(--x)))'],
        '129: grouped adjacent 2 number' => [fn() => new SassCalculation('calc', [
            new SassCalculationSequence([
                new SassString('var(--a)'),
                new SassCalculationGroup(new SassNumber(2, 'px'), 2),
            ]),
        ]), false, 'outer(calc(var(--a) 2px))'],
        '134: sequence operand -/2/False' => [fn() => new SassCalculation('calc', [
            new SassCalculationOperation(
                CalculationOperator::from('-'),
                new SassString('var(--x)'),
                new SassCalculationGroup(
                    new SassCalculationSequence([

                        new SassString('var(--a)'),
                        new SassNumber(2, 'px'),

                    ]),
                    2,
                ),
            ),
        ]), false, 'outer(calc(var(--x) - ((var(--a) 2px))))'],
        '139: sequence operand //2/True' => [fn() => new SassCalculation('calc', [
            new SassCalculationOperation(
                CalculationOperator::from('/'),
                new SassCalculationGroup(
                    new SassCalculationSequence([

                        new SassString('var(--a)'),
                        new SassNumber(2, 'px'),

                    ]),
                    2,
                ),
                new SassString('var(--x)'),
            ),
        ]), false, 'outer(calc(((var(--a) 2px)) / var(--x)))'],
        '144: grouped adjacent 3 calc' => [fn() => new SassCalculation('calc', [
            new SassCalculationSequence([
                new SassString('var(--a)'),
                new SassCalculationGroup(new SassCalculation('min', [
                    new SassNumber(1, 'px'),
                    new SassNumber(2, '%'),
                ]), 3),
            ]),
        ]), false, 'outer(calc(var(--a) min(1px, 2%)))'],
        '149: sequence operand */3/False' => [fn() => new SassCalculation('calc', [
            new SassCalculationOperation(
                CalculationOperator::from('*'),
                new SassString('var(--x)'),
                new SassCalculationGroup(
                    new SassCalculationSequence([

                        new SassString('var(--a)'),
                        new SassNumber(2, 'px'),

                    ]),
                    3,
                ),
            ),
        ]), false, 'outer(calc(var(--x) * (((var(--a) 2px)))))'],
        '154: calc operand sequence/+' => [fn() => new SassCalculation('calc', [
            new SassCalculationOperation(
                CalculationOperator::from('+'),
                new SassString('var(--x)'),
                new SassCalculation(
                    'calc',
                    [
                        new SassCalculationSequence([
                            new SassString('var(--a)'),
                            new SassString('var(--b)'),
                        ]),

                    ],
                ),
            ),
        ]), false, 'outer(calc(var(--x) + (var(--a) var(--b))))'],
        '158: adjacent calc op' => [fn() => new SassCalculation('calc', [
            new SassCalculationSequence([
                new SassString('var(--a)'),
                new SassCalculation('calc', [
                    new SassCalculationOperation(
                        CalculationOperator::from('+'),
                        new SassString('var(--b)'),
                        new SassNumber(1, 'px'),
                    ),
                ]),
            ]),
        ]), false, 'outer(calc(var(--a) calc(var(--b) + 1px)))'],
        '159: calc operand op/+' => [fn() => new SassCalculation('calc', [
            new SassCalculationOperation(
                CalculationOperator::from('+'),
                new SassString('var(--x)'),
                new SassCalculation(
                    'calc',
                    [
                        new SassCalculationOperation(
                            CalculationOperator::from('+'),
                            new SassString('var(--b)'),
                            new SassNumber(1, 'px'),
                        ),

                    ],
                ),
            ),
        ]), false, 'outer(calc(var(--x) + var(--b) + 1px))'],
        '160: calc operand op/-' => [fn() => new SassCalculation('calc', [
            new SassCalculationOperation(
                CalculationOperator::from('-'),
                new SassString('var(--x)'),
                new SassCalculation(
                    'calc',
                    [
                        new SassCalculationOperation(
                            CalculationOperator::from('+'),
                            new SassString('var(--b)'),
                            new SassNumber(1, 'px'),
                        ),

                    ],
                ),
            ),
        ]), false, 'outer(calc(var(--x) - (var(--b) + 1px)))'],
        '161: calc operand op/*' => [fn() => new SassCalculation('calc', [
            new SassCalculationOperation(
                CalculationOperator::from('*'),
                new SassString('var(--x)'),
                new SassCalculation(
                    'calc',
                    [
                        new SassCalculationOperation(
                            CalculationOperator::from('+'),
                            new SassString('var(--b)'),
                            new SassNumber(1, 'px'),
                        ),

                    ],
                ),
            ),
        ]), false, 'outer(calc(var(--x) * (var(--b) + 1px)))'],
        '162: calc operand op//' => [fn() => new SassCalculation('calc', [
            new SassCalculationOperation(
                CalculationOperator::from('/'),
                new SassString('var(--x)'),
                new SassCalculation(
                    'calc',
                    [
                        new SassCalculationOperation(
                            CalculationOperator::from('+'),
                            new SassString('var(--b)'),
                            new SassNumber(1, 'px'),
                        ),

                    ],
                ),
            ),
        ]), false, 'outer(calc(var(--x) / (var(--b) + 1px)))'],
        '163: adjacent calc string' => [fn() => new SassCalculation('calc', [
            new SassCalculationSequence([
                new SassString('var(--a)'),
                new SassCalculation('calc', [new SassString('var(--b)')]),
            ]),
        ]), false, 'outer(calc(var(--a) calc(var(--b))))'],
        '164: calc operand string/+' => [fn() => new SassCalculation('calc', [
            new SassCalculationOperation(
                CalculationOperator::from('+'),
                new SassString('var(--x)'),
                new SassCalculation('calc', [new SassString('var(--b)')]),
            ),
        ]), false, 'outer(calc(var(--x) + (var(--b))))'],
        '165: calc operand string/-' => [fn() => new SassCalculation('calc', [
            new SassCalculationOperation(
                CalculationOperator::from('-'),
                new SassString('var(--x)'),
                new SassCalculation('calc', [new SassString('var(--b)')]),
            ),
        ]), false, 'outer(calc(var(--x) - (var(--b))))'],
        '166: calc operand string/*' => [fn() => new SassCalculation('calc', [
            new SassCalculationOperation(
                CalculationOperator::from('*'),
                new SassString('var(--x)'),
                new SassCalculation('calc', [new SassString('var(--b)')]),
            ),
        ]), false, 'outer(calc(var(--x) * (var(--b))))'],
        '167: calc operand string//' => [fn() => new SassCalculation('calc', [
            new SassCalculationOperation(
                CalculationOperator::from('/'),
                new SassString('var(--x)'),
                new SassCalculation('calc', [new SassString('var(--b)')]),
            ),
        ]), false, 'outer(calc(var(--x) / (var(--b))))'],
        '168: adjacent calc number' => [fn() => new SassCalculation('calc', [
            new SassCalculationSequence([
                new SassString('var(--a)'),
                new SassCalculation('calc', [new SassNumber(INF, 'px')]),
            ]),
        ]), false, 'outer(calc(var(--a) calc(infinity * 1px)))'],
        '169: calc operand number/+' => [fn() => new SassCalculation('calc', [
            new SassCalculationOperation(
                CalculationOperator::from('+'),
                new SassString('var(--x)'),
                new SassCalculation('calc', [new SassNumber(INF, 'px')]),
            ),
        ]), false, 'outer(calc(var(--x) + infinity * 1px))'],
        '170: calc operand number/-' => [fn() => new SassCalculation('calc', [
            new SassCalculationOperation(
                CalculationOperator::from('-'),
                new SassString('var(--x)'),
                new SassCalculation('calc', [new SassNumber(INF, 'px')]),
            ),
        ]), false, 'outer(calc(var(--x) - infinity * 1px))'],
        '171: calc operand number/*' => [fn() => new SassCalculation('calc', [
            new SassCalculationOperation(
                CalculationOperator::from('*'),
                new SassString('var(--x)'),
                new SassCalculation('calc', [new SassNumber(INF, 'px')]),
            ),
        ]), false, 'outer(calc(var(--x) * infinity * 1px))'],
        '172: calc operand number//' => [fn() => new SassCalculation('calc', [
            new SassCalculationOperation(
                CalculationOperator::from('/'),
                new SassString('var(--x)'),
                new SassCalculation('calc', [new SassNumber(INF, 'px')]),
            ),
        ]), false, 'outer(calc(var(--x) / (infinity * 1px)))'],
        '173: adjacent calc number' => [fn() => new SassCalculation('calc', [
            new SassCalculationSequence([
                new SassString('var(--a)'),
                new SassCalculation('calc', [new SassNumber(2, 'px*s')]),
            ]),
        ]), false, 'outer(calc(var(--a) calc(2px * 1s)))'],
        '176: calc operand number/*' => [fn() => new SassCalculation('calc', [
            new SassCalculationOperation(
                CalculationOperator::from('*'),
                new SassString('var(--x)'),
                new SassCalculation('calc', [new SassNumber(2, 'px*s')]),
            ),
        ]), false, 'outer(calc(var(--x) * 2px * 1s))'],
        '177: calc operand number//' => [fn() => new SassCalculation('calc', [
            new SassCalculationOperation(
                CalculationOperator::from('/'),
                new SassString('var(--x)'),
                new SassCalculation('calc', [new SassNumber(2, 'px*s')]),
            ),
        ]), false, 'outer(calc(var(--x) / (2px * 1s)))'],
        '178: long sequence 3' => [fn() => new SassCalculation('calc', [
            new SassCalculationSequence([
                new SassNumber(1, 'px'),
                new SassString('var(--a)'),
                new SassNumber(2, 'px'),
            ]),
        ]), false, 'outer(calc(1px var(--a) 2px))'],
        '179: long sequence 4' => [fn() => new SassCalculation('calc', [
            new SassCalculationSequence([
                new SassString('var(--a)'),
                new SassNumber(1, 'px'),
                new SassString('var(--b)'),
                new SassNumber(2, '%'),
            ]),
        ]), false, 'outer(calc(var(--a) 1px var(--b) 2%))'],
        '180: long sequence 2' => [fn() => new SassCalculation('calc', [
            new SassCalculationSequence([
                new SassString('var(--a)'),
                new SassCalculationOperation(
                    CalculationOperator::from('+'),
                    new SassNumber(
                        1,
                        'px',
                    ),
                    new SassNumber(2, 'px'),
                ),
            ]),
        ]), false, 'outer(calc(var(--a) 3px))'],
        '181: long sequence 2' => [fn() => new SassCalculation('calc', [
            new SassCalculationSequence([
                new SassString('var(--a)'),
                new SassCalculationGroup(new SassCalculationOperation(CalculationOperator::from(
                    '+',
                ), new SassNumber(
                    1,
                    'px',
                ), new SassNumber(
                    2,
                    '%',
                )), 1),
            ]),
        ]), false, 'outer(calc(var(--a) (1px + 2%)))'],
        '182: long sequence 2' => [fn() => new SassCalculation('calc', [
            new SassCalculationSequence([
                new SassString('var(--a)'),
                new SassCalculationSequence([
                    new SassString('var(--b)'),
                    new SassString('var(--x)'),
                ]),
            ]),
        ]), false, 'outer(calc(var(--a) var(--b) var(--x)))'],
        '186: explicit adjacent CSS call' => [fn() => new SassCalculation('calc', [
            new SassCalculationSequence([
                new SassString('var(--a)'),
                new SassCssFunction('var', [new SassString('--b')]),
            ]),
        ]), false, 'outer(calc(var(--a) var(--b)))'],
        '187: explicit adjacent CSS call' => [fn() => new SassCalculation('calc', [
            new SassCalculationSequence([
                new SassCalculationGroup(new SassCssFunction('var', [
                    new SassString('--b'),
                ]), 3),
                new SassNumber(2, 'px'),
            ]),
        ]), false, 'outer(calc((((var(--b)))) 2px))'],
        '188: explicit adjacent CSS call' => [fn() => new SassCalculation('calc', [
            new SassCalculationSequence([
                new SassString('var(--a)'),
                new SassCssFunction('var', [new SassString('--b'), new SassNumber(INF, 'px')]),
            ]),
        ]), false, 'outer(calc(var(--a) var(--b, calc(infinity * 1px))))'],
        '189: explicit adjacent CSS call' => [fn() => new SassCalculation('calc', [
            new SassCalculationSequence([
                new SassCssFunction('CALC', [new SassString('1px + -2px')]),
                new SassString('var(--a)'),
            ]),
        ]), false, 'outer(calc(CALC(1px + -2px) var(--a)))'],
        '190: explicit adjacent CSS call' => [fn() => new SassCalculation('calc', [
            new SassCalculationSequence([
                new SassString('var(--a)'),
                new SassCalculationGroup(new SassCssFunction('CALC', [
                    new SassString('1px + -2px'),
                ]), 2),
            ]),
        ]), false, 'outer(calc(var(--a) ((CALC(1px + -2px)))))'],
    ]);

    it(
        'compacts syntax slash markers while retaining Sass slash separators and literal strings',
        function (SassValue $input, bool $nested, string $expected) {
            $snapshot = serialize($input);
            $value    = new SassCssFunction('inner', [$input]);
            $args     = $nested ? [
                new SassList(
                    [
                        new SassCssFunction('middle', [$value]),
                        SassNull::instance(),
                        new SassString('null'),
                    ],
                    'comma',
                    true,
                ),
            ] : [$value];
            $result   = (new CssFunctionResultBuilder())->build('outer', $args);

            expect($result->value)->toBe($expected)
                ->and($result->quoted)->toBeFalse()
                ->and(serialize($input))->toBe($snapshot);
        },
    )->with([
        '0: raw slash' => [fn() => new SassList(
            [
                new SassString('a'),
                new SassSlashOperator(),
                new SassString('b'),
            ],
            'space',
            false,
        ), false, 'outer(inner(a/b))'],
        '1: raw slash' => [fn() => new SassList(
            [
                new SassString('a'),
                new SassSlashOperator(),
                new SassString('b'),
            ],
            'space',
            true,
        ), true, 'outer([middle(inner([a/b])), null])'],
        '2: raw slash' => [fn() => new SassList(
            [
                new SassString('a'),
                new SassSlashOperator(),
                new SassNumber(2, '%'),
            ],
            'space',
            false,
        ), false, 'outer(inner(a/2%))'],
        '3: raw slash' => [fn() => new SassList(
            [
                new SassString('a'),
                new SassSlashOperator(),
                new SassNumber(2, '%'),
            ],
            'space',
            true,
        ), true, 'outer([middle(inner([a/2%])), null])'],
        '4: raw slash' => [fn() => new SassList(
            [
                new SassString('a'),
                new SassSlashOperator(),
                SassNull::instance(),
            ],
            'space',
            false,
        ), false, 'outer(inner(a/))'],
        '5: raw slash' => [fn() => new SassList(
            [
                new SassString('a'),
                new SassSlashOperator(),
                SassNull::instance(),
            ],
            'space',
            true,
        ), true, 'outer([middle(inner([a/])), null])'],
        '6: raw slash' => [fn() => new SassList(
            [
                new SassString('a'),
                new SassSlashOperator(),
                new SassString('/'),
            ],
            'space',
            false,
        ), false, 'outer(inner(a//))'],
        '7: raw slash' => [fn() => new SassList(
            [
                new SassString('a'),
                new SassSlashOperator(),
                new SassString('/'),
            ],
            'space',
            true,
        ), true, 'outer([middle(inner([a//])), null])'],
        '8: raw slash' => [fn() => new SassList(
            [
                new SassNumber(0.5, 'px'),
                new SassSlashOperator(),
                new SassString('b'),
            ],
            'space',
            false,
        ), false, 'outer(inner(0.5px/b))'],
        '9: raw slash' => [fn() => new SassList(
            [
                new SassNumber(0.5, 'px'),
                new SassSlashOperator(),
                new SassString('b'),
            ],
            'space',
            true,
        ), true, 'outer([middle(inner([0.5px/b])), null])'],
        '10: raw slash' => [fn() => new SassList(
            [
                new SassNumber(0.5, 'px'),
                new SassSlashOperator(),
                new SassNumber(2, '%'),
            ],
            'space',
            false,
        ), false, 'outer(inner(0.5px/2%))'],
        '11: raw slash' => [fn() => new SassList(
            [
                new SassNumber(0.5, 'px'),
                new SassSlashOperator(),
                new SassNumber(2, '%'),
            ],
            'space',
            true,
        ), true, 'outer([middle(inner([0.5px/2%])), null])'],
        '12: raw slash' => [fn() => new SassList(
            [
                new SassNumber(0.5, 'px'),
                new SassSlashOperator(),
                SassNull::instance(),
            ],
            'space',
            false,
        ), false, 'outer(inner(0.5px/))'],
        '13: raw slash' => [fn() => new SassList(
            [
                new SassNumber(0.5, 'px'),
                new SassSlashOperator(),
                SassNull::instance(),
            ],
            'space',
            true,
        ), true, 'outer([middle(inner([0.5px/])), null])'],
        '14: raw slash' => [fn() => new SassList(
            [
                new SassNumber(0.5, 'px'),
                new SassSlashOperator(),
                new SassString('/'),
            ],
            'space',
            false,
        ), false, 'outer(inner(0.5px//))'],
        '15: raw slash' => [fn() => new SassList(
            [
                new SassNumber(0.5, 'px'),
                new SassSlashOperator(),
                new SassString('/'),
            ],
            'space',
            true,
        ), true, 'outer([middle(inner([0.5px//])), null])'],
        '16: raw slash' => [fn() => new SassList(
            [
                SassNull::instance(),
                new SassSlashOperator(),
                new SassString('b'),
            ],
            'space',
            false,
        ), false, 'outer(inner(/b))'],
        '17: raw slash' => [fn() => new SassList(
            [
                SassNull::instance(),
                new SassSlashOperator(),
                new SassString('b'),
            ],
            'space',
            true,
        ), true, 'outer([middle(inner([/b])), null])'],
        '18: raw slash' => [fn() => new SassList(
            [
                SassNull::instance(),
                new SassSlashOperator(),
                new SassNumber(2, '%'),
            ],
            'space',
            false,
        ), false, 'outer(inner(/2%))'],
        '19: raw slash' => [fn() => new SassList(
            [
                SassNull::instance(),
                new SassSlashOperator(),
                new SassNumber(2, '%'),
            ],
            'space',
            true,
        ), true, 'outer([middle(inner([/2%])), null])'],
        '20: raw slash' => [fn() => new SassList(
            [
                SassNull::instance(),
                new SassSlashOperator(),
                SassNull::instance(),
            ],
            'space',
            false,
        ), false, 'outer(inner(/))'],
        '21: raw slash' => [fn() => new SassList(
            [
                SassNull::instance(),
                new SassSlashOperator(),
                SassNull::instance(),
            ],
            'space',
            true,
        ), true, 'outer([middle(inner([/])), null])'],
        '22: raw slash' => [fn() => new SassList(
            [
                SassNull::instance(),
                new SassSlashOperator(),
                new SassString('/'),
            ],
            'space',
            false,
        ), false, 'outer(inner(//))'],
        '23: raw slash' => [fn() => new SassList(
            [
                SassNull::instance(),
                new SassSlashOperator(),
                new SassString('/'),
            ],
            'space',
            true,
        ), true, 'outer([middle(inner([//])), null])'],
        '24: raw slash' => [fn() => new SassList(
            [
                new SassString('null'),
                new SassSlashOperator(),
                new SassString('b'),
            ],
            'space',
            false,
        ), false, 'outer(inner(null/b))'],
        '25: raw slash' => [fn() => new SassList(
            [
                new SassString('null'),
                new SassSlashOperator(),
                new SassString('b'),
            ],
            'space',
            true,
        ), true, 'outer([middle(inner([null/b])), null])'],
        '26: raw slash' => [fn() => new SassList(
            [
                new SassString('null'),
                new SassSlashOperator(),
                new SassNumber(2, '%'),
            ],
            'space',
            false,
        ), false, 'outer(inner(null/2%))'],
        '27: raw slash' => [fn() => new SassList(
            [
                new SassString('null'),
                new SassSlashOperator(),
                new SassNumber(2, '%'),
            ],
            'space',
            true,
        ), true, 'outer([middle(inner([null/2%])), null])'],
        '28: raw slash' => [fn() => new SassList(
            [
                new SassString('null'),
                new SassSlashOperator(),
                SassNull::instance(),
            ],
            'space',
            false,
        ), false, 'outer(inner(null/))'],
        '29: raw slash' => [fn() => new SassList(
            [
                new SassString('null'),
                new SassSlashOperator(),
                SassNull::instance(),
            ],
            'space',
            true,
        ), true, 'outer([middle(inner([null/])), null])'],
        '30: raw slash' => [fn() => new SassList(
            [
                new SassString('null'),
                new SassSlashOperator(),
                new SassString('/'),
            ],
            'space',
            false,
        ), false, 'outer(inner(null//))'],
        '31: raw slash' => [fn() => new SassList(
            [
                new SassString('null'),
                new SassSlashOperator(),
                new SassString('/'),
            ],
            'space',
            true,
        ), true, 'outer([middle(inner([null//])), null])'],
        '32: nested raw slash' => [fn() => new SassList(
            [
                new SassSlashOperator(),
                new SassString('a'),
            ],
            'space',
            false,
        ), false, 'outer(inner(/a))'],
        '33: nested raw slash' => [fn() => new SassList(
            [
                new SassSlashOperator(),
                new SassString('a'),
            ],
            'space',
            true,
        ), false, 'outer(inner([/a]))'],
        '34: nested raw slash' => [fn() => new SassList(
            [
                new SassString('a'),
                new SassSlashOperator(),
                new SassSlashOperator(),
                new SassString('b'),
            ],
            'space',
            false,
        ), false, 'outer(inner(a//b))'],
        '35: nested raw slash' => [fn() => new SassList(
            [
                new SassString('a'),
                new SassSlashOperator(),
                new SassSlashOperator(),
                new SassString('b'),
            ],
            'space',
            true,
        ), false, 'outer(inner([a//b]))'],
        '36: nested raw slash' => [fn() => new SassList(
            [
                new SassSlashOperator(),
                new SassSlashOperator(),
                new SassString('a'),
            ],
            'space',
            false,
        ), false, 'outer(inner(//a))'],
        '37: nested raw slash' => [fn() => new SassList(
            [
                new SassSlashOperator(),
                new SassSlashOperator(),
                new SassString('a'),
            ],
            'space',
            true,
        ), false, 'outer(inner([//a]))'],
        '38: nested raw slash' => [fn() => new SassList(
            [
                new SassString('a'),
                new SassSlashOperator(),
                new SassString('b'),
                new SassSlashOperator(),
                new SassString('c'),
            ],
            'space',
            false,
        ), false, 'outer(inner(a/b/c))'],
        '39: nested raw slash' => [fn() => new SassList(
            [
                new SassString('a'),
                new SassSlashOperator(),
                new SassString('b'),
                new SassSlashOperator(),
                new SassString('c'),
            ],
            'space',
            true,
        ), false, 'outer(inner([a/b/c]))'],
        '40: nested raw slash' => [fn() => new SassList(
            [
                new SassString('a'),
                new SassSlashOperator(),
                new SassString('b'),
                new SassString('c'),
            ],
            'space',
            false,
        ), false, 'outer(inner(a/b c))'],
        '41: nested raw slash' => [fn() => new SassList(
            [
                new SassString('a'),
                new SassSlashOperator(),
                new SassString('b'),
                new SassString('c'),
            ],
            'space',
            true,
        ), false, 'outer(inner([a/b c]))'],
        '42: nested raw slash' => [fn() => new SassList(
            [
                new SassString('a'),
                new SassList(
                    [
                        new SassString('b'),
                        new SassSlashOperator(),
                        new SassString('c'),
                    ],
                    'space',
                    false,
                ),
            ],
            'space',
            false,
        ), false, 'outer(inner(a b/c))'],
        '43: nested raw slash' => [fn() => new SassList(
            [
                new SassString('a'),
                new SassList(
                    [
                        new SassString('b'),
                        new SassSlashOperator(),
                        new SassString('c'),
                    ],
                    'space',
                    false,
                ),
            ],
            'space',
            true,
        ), false, 'outer(inner([a b/c]))'],
        '44: nested raw slash' => [fn() => new SassList(
            [
                new SassList(
                    [
                        new SassString('a'),
                        new SassSlashOperator(),
                        new SassString('b'),
                    ],
                    'space',
                    false,
                ),
                new SassString('c'),
            ],
            'space',
            false,
        ), false, 'outer(inner(a/b c))'],
        '45: nested raw slash' => [fn() => new SassList(
            [
                new SassList(
                    [
                        new SassString('a'),
                        new SassSlashOperator(),
                        new SassString('b'),
                    ],
                    'space',
                    false,
                ),
                new SassString('c'),
            ],
            'space',
            true,
        ), false, 'outer(inner([a/b c]))'],
        '46: literal slash space' => [fn() => new SassList(
            [
                new SassString('a'),
                new SassString('/'),
                new SassString('b'),
            ],
            'space',
            false,
        ), true, 'outer([middle(inner(a / b)), null])'],
        '47: literal slash space' => [fn() => new SassList(
            [
                new SassString('a'),
                new SassString('/'),
                new SassString('b'),
            ],
            'space',
            true,
        ), true, 'outer([middle(inner([a / b])), null])'],
        '48: literal slash comma' => [fn() => new SassList(
            [
                new SassString('a'),
                new SassString('/'),
                new SassString('b'),
            ],
            'comma',
            false,
        ), true, 'outer([middle(inner(a, /, b)), null])'],
        '49: literal slash comma' => [fn() => new SassList(
            [
                new SassString('a'),
                new SassString('/'),
                new SassString('b'),
            ],
            'comma',
            true,
        ), true, 'outer([middle(inner([a, /, b])), null])'],
        '50: literal slash slash' => [fn() => new SassList(
            [
                new SassString('a'),
                new SassString('/'),
                new SassString('b'),
            ],
            'slash',
            false,
        ), true, 'outer([middle(inner(a / / / b)), null])'],
        '51: literal slash slash' => [fn() => new SassList(
            [
                new SassString('a'),
                new SassString('/'),
                new SassString('b'),
            ],
            'slash',
            true,
        ), true, 'outer([middle(inner([a / / / b])), null])'],
        '52: explicit CSS bar' => [fn() => new SassCssFunction('bar', [
            new SassList(
                [
                    new SassString('a'),
                    new SassSlashOperator(),
                    new SassString('b'),
                ],
                'space',
                false,
            ),
        ]), false, 'outer(inner(bar(a/b)))'],
        '53: explicit CSS calc' => [fn() => new SassCssFunction('calc', [
            new SassList(
                [
                    new SassString('a'),
                    new SassSlashOperator(),
                    new SassString('b'),
                ],
                'space',
                false,
            ),
        ]), false, 'outer(inner(calc(a/b)))'],
        '54: explicit CSS color' => [fn() => new SassCssFunction('color', [
            new SassList(
                [
                    new SassString('a'),
                    new SassSlashOperator(),
                    new SassString('b'),
                ],
                'space',
                false,
            ),
        ]), false, 'outer(inner(color(a/b)))'],
        '55: explicit CSS MIN' => [fn() => new SassCssFunction('MIN', [
            new SassList(
                [
                    new SassString('a'),
                    new SassSlashOperator(),
                    new SassString('b'),
                ],
                'space',
                false,
            ),
        ]), false, 'outer(inner(MIN(a/b)))'],
    ]);

    it(
        'rejects calculation sequences with missing arithmetic operators',
        function (SassValue $value) {
            expect(fn() => (new CssFunctionResultBuilder())->build('outer', [
                new SassCalculation('calc', [$value]),
            ]), )
                ->toThrow(InvalidCssValueException::class, 'Missing math operator.');
        },
    )->with([
        [fn() => new SassCalculationSequence([
            new SassNumber(1, 'px'),
            new SassNumber(2, 'px'),
        ])],
        [fn() => new SassCalculationSequence([
            new SassString('var(--x)'),
            new SassCalculationGroup(new SassNumber(1)),
            new SassNumber(2),
        ])],
        [fn() => new SassCalculationSequence([
            new SassCalculation('min', [new SassNumber(1, 'px'), new SassNumber(2, '%')]),
            new SassNumber(2),
        ])],
    ]);

    it('rejects non-calculation sequence shapes', function (SassCalculationSequence $value) {
        expect(fn() => (new CssFunctionResultBuilder())->build('outer', [
            new SassCalculation('calc', [$value]),
        ]), )
            ->toThrow(InvalidCssValueException::class, 'Unsupported calculation sequence.');
    })->with([
        [fn() => new SassCalculationSequence()],
        [fn() => new SassCalculationSequence([new SassString('var(--x)')], 'comma')],
        [fn() => new SassCalculationSequence([new SassString('var(--x)')], 'slash')],
        [fn() => new SassCalculationSequence([new SassString('var(--x)')], bracketed: true)],
    ]);

    it(
        'does not promote raw calculation operators or slash syntax into arithmetic',
        function (SassValue $token) {
            $sequence = new SassCalculationSequence([
                new SassString('var(--x)'),
                $token,
                new SassNumber(2),
            ]);

            expect(fn() => (new CssFunctionResultBuilder())->build('outer', [
                new SassCalculation('calc', [$sequence]),
            ]), )
                ->toThrow(LogicException::class, 'Canonical CSS argument is not prepared:');
        },
    )->with([
        [fn() => CalculationOperator::Add],
        [fn() => CalculationOperator::Subtract],
        [fn() => CalculationOperator::Multiply],
        [fn() => CalculationOperator::Divide],
        [fn() => new SassSlashOperator()],
    ]);

    it('retains syntax marker guards outside a space list', function (SassValue $value) {
        expect(fn() => (new CssFunctionResultBuilder())->build('outer', [$value]))->toThrow(
            LogicException::class,
        );
    })->with([
        [fn() => new SassCalculationSequence([new SassString('var(--x)')])],
        [fn() => new SassList([new SassSlashOperator()])],
        [fn() => new SassList([
            new SassString('a'),
            new SassSlashOperator(),
            new SassString('b'),
        ], 'comma')],
        [fn() => new SassList([
            new SassString('a'),
            new SassSlashOperator(),
            new SassString('b'),
        ], 'slash')],
    ]);

    it('validates nested sequence items before producing any output', function () {
        $serializer = new class implements ValueSerializerInterface {
            public array $calls = [];

            public function serialize(SassValue $value, Style $style = Style::EXPANDED): string
            {
                $this->calls[] = $value;

                return 'atom';
            }

            public function serializeCalculationOperand(
                SassNumber $number,
                Style $style = Style::EXPANDED,
                bool $canonicalArgument = false,
            ): string {
                $this->calls[] = $number;

                return 'operand';
            }
        };

        $valid   = new SassCalculation('calc', [
            new SassCalculationSequence([new SassString('var(--x)'), new SassNumber(INF)]),
        ]);
        $invalid = new SassCalculation('calc', [
            new SassCalculationSequence([
                new SassString('var(--x)'),
                new SassString('quoted', true),
            ]),
        ]);

        expect(fn() => (new CssFunctionResultBuilder($serializer))->build('outer', [
            $valid,
            new SassCssFunction('middle', [$invalid]),
        ]), )
            ->toThrow(InvalidCssValueException::class)
            ->and($serializer->calls)->toBe([]);
    });
});
