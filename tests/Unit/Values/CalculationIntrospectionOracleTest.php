<?php

declare(strict_types=1);

use Bugo\SCSS\Output\CssFunctionResultBuilder;
use Bugo\SCSS\Output\NumberSerializer;
use Bugo\SCSS\Output\ValueSerializer;
use Bugo\SCSS\Values\CalculationIntrospection;
use Bugo\SCSS\Values\CalculationOperator;
use Bugo\SCSS\Values\CalculationSimplifier;
use Bugo\SCSS\Values\SassCalculation;
use Bugo\SCSS\Values\SassCalculationGroup;
use Bugo\SCSS\Values\SassCalculationOperation;
use Bugo\SCSS\Values\SassNumber;
use Bugo\SCSS\Values\SassString;
use Bugo\SCSS\Values\SassValueType;

describe('Calculation metadata query oracle', function () {
    it(
        'preserves Dart calculation names argument types and operation strings',
        function (SassCalculation $input, array $expected) {
            $snapshot = serialize($input);
            $value    = (new CalculationSimplifier())->simplify($input);

            expect($value)->toBeInstanceOf(SassCalculation::class);

            /** @var SassCalculation $value */
            $value        = (new CssFunctionResultBuilder())->prepareCalculation($value);
            $prepared     = serialize($value);
            $query        = new CalculationIntrospection();
            $name         = $query->name($value);
            $arguments    = $query->arguments($value);
            $serializer   = new ValueSerializer(numberSerializer: new NumberSerializer(
                inspect: true,
            ));
            $observations = [
                $serializer->serialize($name),
                $arguments->separator,
                $arguments->bracketed ? 'true' : 'false',
                (string) count($arguments->items),
            ];

            foreach ($arguments->items as $index => $argument) {
                $observations[] = SassValueType::fromValue($argument)->value;
                $observations[] = $serializer->serialize($argument);

                if ($argument instanceof SassString) {
                    $observations[] = (string) $argument->length();
                    expect($argument->quoted)->toBeFalse();
                }

                if (! $value->arguments[$index] instanceof SassCalculationOperation) {
                    expect($argument)->toBe($value->arguments[$index]);
                }
            }

            expect($observations)->toBe($expected)->and($name->quoted)->toBeTrue()
                ->and(serialize($input))->toBe($snapshot)->and(serialize($value))->toBe(
                    $prepared,
                );
        },
    )->with([
        '0: function abs' => [fn() => new SassCalculation('abs', [
            new SassString('var(--x)'),
        ]), ['"abs"', 'comma', 'false', '1', 'string', 'var(--x)', '8']],
        '1: function acos' => [fn() => new SassCalculation('acos', [
            new SassString('var(--x)'),
        ]), ['"acos"', 'comma', 'false', '1', 'string', 'var(--x)', '8']],
        '2: function asin' => [fn() => new SassCalculation('asin', [
            new SassString('var(--x)'),
        ]), ['"asin"', 'comma', 'false', '1', 'string', 'var(--x)', '8']],
        '3: function atan' => [fn() => new SassCalculation('atan', [
            new SassString('var(--x)'),
        ]), ['"atan"', 'comma', 'false', '1', 'string', 'var(--x)', '8']],
        '4: function atan2' => [fn() => new SassCalculation('atan2', [
            new SassString('var(--x)'),
            new SassNumber(2, null),
        ]), ['"atan2"', 'comma', 'false', '2', 'string', 'var(--x)', '8', 'number', '2']],
        '5: function clamp' => [fn() => new SassCalculation('clamp', [
            new SassNumber(0, 'px'),
            new SassString('var(--x)'),
            new SassNumber(10, 'px'),
        ]), [
            '"clamp"',
            'comma',
            'false',
            '3',
            'number',
            '0px',
            'string',
            'var(--x)',
            '8',
            'number',
            '10px',
        ]],
        '6: function cos' => [fn() => new SassCalculation('cos', [
            new SassString('var(--x)'),
        ]), ['"cos"', 'comma', 'false', '1', 'string', 'var(--x)', '8']],
        '7: function exp' => [fn() => new SassCalculation('exp', [
            new SassString('var(--x)'),
        ]), ['"exp"', 'comma', 'false', '1', 'string', 'var(--x)', '8']],
        '8: function hypot' => [fn() => new SassCalculation('hypot', [
            new SassString('var(--x)'),
        ]), ['"hypot"', 'comma', 'false', '1', 'string', 'var(--x)', '8']],
        '9: function log' => [fn() => new SassCalculation('log', [
            new SassString('var(--x)'),
        ]), ['"log"', 'comma', 'false', '1', 'string', 'var(--x)', '8']],
        '10: function max' => [fn() => new SassCalculation('max', [
            new SassString('var(--x)'),
        ]), ['"max"', 'comma', 'false', '1', 'string', 'var(--x)', '8']],
        '11: function min' => [fn() => new SassCalculation('min', [
            new SassString('var(--x)'),
        ]), ['"min"', 'comma', 'false', '1', 'string', 'var(--x)', '8']],
        '12: function mod' => [fn() => new SassCalculation('mod', [
            new SassString('var(--x)'),
            new SassNumber(2, null),
        ]), ['"mod"', 'comma', 'false', '2', 'string', 'var(--x)', '8', 'number', '2']],
        '13: function pow' => [fn() => new SassCalculation('pow', [
            new SassString('var(--x)'),
            new SassNumber(2, null),
        ]), ['"pow"', 'comma', 'false', '2', 'string', 'var(--x)', '8', 'number', '2']],
        '14: function rem' => [fn() => new SassCalculation('rem', [
            new SassString('var(--x)'),
            new SassNumber(2, null),
        ]), ['"rem"', 'comma', 'false', '2', 'string', 'var(--x)', '8', 'number', '2']],
        '15: function round' => [fn() => new SassCalculation('round', [
            new SassString('var(--x)'),
            new SassNumber(2, null),
        ]), ['"round"', 'comma', 'false', '2', 'string', 'var(--x)', '8', 'number', '2']],
        '16: function sign' => [fn() => new SassCalculation('sign', [
            new SassString('var(--x)'),
        ]), ['"sign"', 'comma', 'false', '1', 'string', 'var(--x)', '8']],
        '17: function sin' => [fn() => new SassCalculation('sin', [
            new SassString('var(--x)'),
        ]), ['"sin"', 'comma', 'false', '1', 'string', 'var(--x)', '8']],
        '18: function sqrt' => [fn() => new SassCalculation('sqrt', [
            new SassString('var(--x)'),
        ]), ['"sqrt"', 'comma', 'false', '1', 'string', 'var(--x)', '8']],
        '19: function tan' => [fn() => new SassCalculation('tan', [
            new SassString('var(--x)'),
        ]), ['"tan"', 'comma', 'false', '1', 'string', 'var(--x)', '8']],
        '20: function calc' => [fn() => new SassCalculation('calc', [
            new SassString('var(--x)'),
        ]), ['"calc"', 'comma', 'false', '1', 'string', 'var(--x)', '8']],
        '21: function calc-size' => [fn() => new SassCalculation('calc-size', [
            new SassString('any'),
            new SassString('var(--x)'),
        ]), [
            '"calc-size"',
            'comma',
            'false',
            '2',
            'string',
            'any',
            '3',
            'string',
            'var(--x)',
            '8',
        ]],
        '22: mixed typed min' => [fn() => new SassCalculation('min', [
            new SassNumber(1, 'px'),
            new SassString('var(--x)'),
            new SassCalculation('min', [new SassNumber(1, 'px'), new SassNumber(2, '%')]),
        ]), [
            '"min"',
            'comma',
            'false',
            '3',
            'number',
            '1px',
            'string',
            'var(--x)',
            '8',
            'calculation',
            'min(1px, 2%)',
        ]],
        '23: mixed typed max' => [fn() => new SassCalculation('max', [
            new SassNumber(1, 'px'),
            new SassString('var(--x)'),
            new SassCalculation('min', [new SassNumber(1, 'px'), new SassNumber(2, '%')]),
        ]), [
            '"max"',
            'comma',
            'false',
            '3',
            'number',
            '1px',
            'string',
            'var(--x)',
            '8',
            'calculation',
            'min(1px, 2%)',
        ]],
        '24: mixed typed hypot' => [fn() => new SassCalculation('hypot', [
            new SassNumber(1, 'px'),
            new SassString('var(--x)'),
            new SassCalculation('min', [new SassNumber(1, 'px'), new SassNumber(2, '%')]),
        ]), [
            '"hypot"',
            'comma',
            'false',
            '3',
            'number',
            '1px',
            'string',
            'var(--x)',
            '8',
            'calculation',
            'min(1px, 2%)',
        ]],
        '25: mixed typed clamp' => [fn() => new SassCalculation('clamp', [
            new SassNumber(1, 'px'),
            new SassNumber(2, '%'),
            new SassString('var(--x)'),
        ]), [
            '"clamp"',
            'comma',
            'false',
            '3',
            'number',
            '1px',
            'number',
            '2%',
            'string',
            'var(--x)',
            '8',
        ]],
        '26: operation ++/False/0' => [fn() => new SassCalculation('calc', [
            new SassCalculationOperation(
                CalculationOperator::from('+'),
                new SassCalculationOperation(
                    CalculationOperator::from('+'),
                    new SassString('var(--x)'),
                    new SassNumber(2, 'px'),
                ),
                new SassString('var(--y)'),
            ),
        ]), [
            '"calc"',
            'comma',
            'false',
            '1',
            'string',
            'var(--x) + 2px + var(--y)',
            '25',
        ]],
        '27: operation ++/False/2' => [fn() => new SassCalculation('calc', [
            new SassCalculationOperation(
                CalculationOperator::from('+'),
                new SassCalculationGroup(
                    new SassCalculationOperation(
                        CalculationOperator::from('+'),
                        new SassString('var(--x)'),
                        new SassNumber(2, 'px'),
                    ),
                    2,
                ),
                new SassString('var(--y)'),
            ),
        ]), [
            '"calc"',
            'comma',
            'false',
            '1',
            'string',
            'var(--x) + 2px + var(--y)',
            '25',
        ]],
        '28: operation ++/True/0' => [fn() => new SassCalculation('calc', [
            new SassCalculationOperation(
                CalculationOperator::from('+'),
                new SassString('var(--y)'),
                new SassCalculationOperation(
                    CalculationOperator::from('+'),
                    new SassString('var(--x)'),
                    new SassNumber(2, 'px'),
                ),
            ),
        ]), [
            '"calc"',
            'comma',
            'false',
            '1',
            'string',
            'var(--y) + var(--x) + 2px',
            '25',
        ]],
        '29: operation ++/True/2' => [fn() => new SassCalculation('calc', [
            new SassCalculationOperation(
                CalculationOperator::from('+'),
                new SassString('var(--y)'),
                new SassCalculationGroup(
                    new SassCalculationOperation(
                        CalculationOperator::from('+'),
                        new SassString('var(--x)'),
                        new SassNumber(2, 'px'),
                    ),
                    2,
                ),
            ),
        ]), [
            '"calc"',
            'comma',
            'false',
            '1',
            'string',
            'var(--y) + var(--x) + 2px',
            '25',
        ]],
        '30: operation +-/False/0' => [fn() => new SassCalculation('calc', [
            new SassCalculationOperation(
                CalculationOperator::from('+'),
                new SassCalculationOperation(
                    CalculationOperator::from('-'),
                    new SassString('var(--x)'),
                    new SassNumber(2, 'px'),
                ),
                new SassString('var(--y)'),
            ),
        ]), [
            '"calc"',
            'comma',
            'false',
            '1',
            'string',
            'var(--x) - 2px + var(--y)',
            '25',
        ]],
        '31: operation +-/False/2' => [fn() => new SassCalculation('calc', [
            new SassCalculationOperation(
                CalculationOperator::from('+'),
                new SassCalculationGroup(
                    new SassCalculationOperation(
                        CalculationOperator::from('-'),
                        new SassString('var(--x)'),
                        new SassNumber(2, 'px'),
                    ),
                    2,
                ),
                new SassString('var(--y)'),
            ),
        ]), [
            '"calc"',
            'comma',
            'false',
            '1',
            'string',
            'var(--x) - 2px + var(--y)',
            '25',
        ]],
        '32: operation +-/True/0' => [fn() => new SassCalculation('calc', [
            new SassCalculationOperation(
                CalculationOperator::from('+'),
                new SassString('var(--y)'),
                new SassCalculationOperation(
                    CalculationOperator::from('-'),
                    new SassString('var(--x)'),
                    new SassNumber(2, 'px'),
                ),
            ),
        ]), [
            '"calc"',
            'comma',
            'false',
            '1',
            'string',
            'var(--y) + var(--x) - 2px',
            '25',
        ]],
        '33: operation +-/True/2' => [fn() => new SassCalculation('calc', [
            new SassCalculationOperation(
                CalculationOperator::from('+'),
                new SassString('var(--y)'),
                new SassCalculationGroup(
                    new SassCalculationOperation(
                        CalculationOperator::from('-'),
                        new SassString('var(--x)'),
                        new SassNumber(2, 'px'),
                    ),
                    2,
                ),
            ),
        ]), [
            '"calc"',
            'comma',
            'false',
            '1',
            'string',
            'var(--y) + var(--x) - 2px',
            '25',
        ]],
        '34: operation +*/False/0' => [fn() => new SassCalculation('calc', [
            new SassCalculationOperation(
                CalculationOperator::from('+'),
                new SassCalculationOperation(
                    CalculationOperator::from('*'),
                    new SassString('var(--x)'),
                    new SassNumber(2, 'px'),
                ),
                new SassString('var(--y)'),
            ),
        ]), [
            '"calc"',
            'comma',
            'false',
            '1',
            'string',
            'var(--x) * 2px + var(--y)',
            '25',
        ]],
        '35: operation +*/False/2' => [fn() => new SassCalculation('calc', [
            new SassCalculationOperation(
                CalculationOperator::from('+'),
                new SassCalculationGroup(
                    new SassCalculationOperation(
                        CalculationOperator::from('*'),
                        new SassString('var(--x)'),
                        new SassNumber(2, 'px'),
                    ),
                    2,
                ),
                new SassString('var(--y)'),
            ),
        ]), [
            '"calc"',
            'comma',
            'false',
            '1',
            'string',
            'var(--x) * 2px + var(--y)',
            '25',
        ]],
        '36: operation +*/True/0' => [fn() => new SassCalculation('calc', [
            new SassCalculationOperation(
                CalculationOperator::from('+'),
                new SassString('var(--y)'),
                new SassCalculationOperation(
                    CalculationOperator::from('*'),
                    new SassString('var(--x)'),
                    new SassNumber(2, 'px'),
                ),
            ),
        ]), [
            '"calc"',
            'comma',
            'false',
            '1',
            'string',
            'var(--y) + var(--x) * 2px',
            '25',
        ]],
        '37: operation +*/True/2' => [fn() => new SassCalculation('calc', [
            new SassCalculationOperation(
                CalculationOperator::from('+'),
                new SassString('var(--y)'),
                new SassCalculationGroup(
                    new SassCalculationOperation(
                        CalculationOperator::from('*'),
                        new SassString('var(--x)'),
                        new SassNumber(2, 'px'),
                    ),
                    2,
                ),
            ),
        ]), [
            '"calc"',
            'comma',
            'false',
            '1',
            'string',
            'var(--y) + var(--x) * 2px',
            '25',
        ]],
        '38: operation +//False/0' => [fn() => new SassCalculation('calc', [
            new SassCalculationOperation(
                CalculationOperator::from('+'),
                new SassCalculationOperation(
                    CalculationOperator::from('/'),
                    new SassString('var(--x)'),
                    new SassNumber(2, 'px'),
                ),
                new SassString('var(--y)'),
            ),
        ]), [
            '"calc"',
            'comma',
            'false',
            '1',
            'string',
            'var(--x) / 2px + var(--y)',
            '25',
        ]],
        '39: operation +//False/2' => [fn() => new SassCalculation('calc', [
            new SassCalculationOperation(
                CalculationOperator::from('+'),
                new SassCalculationGroup(
                    new SassCalculationOperation(
                        CalculationOperator::from('/'),
                        new SassString('var(--x)'),
                        new SassNumber(2, 'px'),
                    ),
                    2,
                ),
                new SassString('var(--y)'),
            ),
        ]), [
            '"calc"',
            'comma',
            'false',
            '1',
            'string',
            'var(--x) / 2px + var(--y)',
            '25',
        ]],
        '40: operation +//True/0' => [fn() => new SassCalculation('calc', [
            new SassCalculationOperation(
                CalculationOperator::from('+'),
                new SassString('var(--y)'),
                new SassCalculationOperation(
                    CalculationOperator::from('/'),
                    new SassString('var(--x)'),
                    new SassNumber(2, 'px'),
                ),
            ),
        ]), [
            '"calc"',
            'comma',
            'false',
            '1',
            'string',
            'var(--y) + var(--x) / 2px',
            '25',
        ]],
        '41: operation +//True/2' => [fn() => new SassCalculation('calc', [
            new SassCalculationOperation(
                CalculationOperator::from('+'),
                new SassString('var(--y)'),
                new SassCalculationGroup(
                    new SassCalculationOperation(
                        CalculationOperator::from('/'),
                        new SassString('var(--x)'),
                        new SassNumber(2, 'px'),
                    ),
                    2,
                ),
            ),
        ]), [
            '"calc"',
            'comma',
            'false',
            '1',
            'string',
            'var(--y) + var(--x) / 2px',
            '25',
        ]],
        '42: operation -+/False/0' => [fn() => new SassCalculation('calc', [
            new SassCalculationOperation(
                CalculationOperator::from('-'),
                new SassCalculationOperation(
                    CalculationOperator::from('+'),
                    new SassString('var(--x)'),
                    new SassNumber(2, 'px'),
                ),
                new SassString('var(--y)'),
            ),
        ]), [
            '"calc"',
            'comma',
            'false',
            '1',
            'string',
            'var(--x) + 2px - var(--y)',
            '25',
        ]],
        '43: operation -+/False/2' => [fn() => new SassCalculation('calc', [
            new SassCalculationOperation(
                CalculationOperator::from('-'),
                new SassCalculationGroup(
                    new SassCalculationOperation(
                        CalculationOperator::from('+'),
                        new SassString('var(--x)'),
                        new SassNumber(2, 'px'),
                    ),
                    2,
                ),
                new SassString('var(--y)'),
            ),
        ]), [
            '"calc"',
            'comma',
            'false',
            '1',
            'string',
            'var(--x) + 2px - var(--y)',
            '25',
        ]],
        '44: operation -+/True/0' => [fn() => new SassCalculation('calc', [
            new SassCalculationOperation(
                CalculationOperator::from('-'),
                new SassString('var(--y)'),
                new SassCalculationOperation(
                    CalculationOperator::from('+'),
                    new SassString('var(--x)'),
                    new SassNumber(2, 'px'),
                ),
            ),
        ]), [
            '"calc"',
            'comma',
            'false',
            '1',
            'string',
            'var(--y) - (var(--x) + 2px)',
            '27',
        ]],
        '45: operation -+/True/2' => [fn() => new SassCalculation('calc', [
            new SassCalculationOperation(
                CalculationOperator::from('-'),
                new SassString('var(--y)'),
                new SassCalculationGroup(
                    new SassCalculationOperation(
                        CalculationOperator::from('+'),
                        new SassString('var(--x)'),
                        new SassNumber(2, 'px'),
                    ),
                    2,
                ),
            ),
        ]), [
            '"calc"',
            'comma',
            'false',
            '1',
            'string',
            'var(--y) - (var(--x) + 2px)',
            '27',
        ]],
        '46: operation --/False/0' => [fn() => new SassCalculation('calc', [
            new SassCalculationOperation(
                CalculationOperator::from('-'),
                new SassCalculationOperation(
                    CalculationOperator::from('-'),
                    new SassString('var(--x)'),
                    new SassNumber(2, 'px'),
                ),
                new SassString('var(--y)'),
            ),
        ]), [
            '"calc"',
            'comma',
            'false',
            '1',
            'string',
            'var(--x) - 2px - var(--y)',
            '25',
        ]],
        '47: operation --/False/2' => [fn() => new SassCalculation('calc', [
            new SassCalculationOperation(
                CalculationOperator::from('-'),
                new SassCalculationGroup(
                    new SassCalculationOperation(
                        CalculationOperator::from('-'),
                        new SassString('var(--x)'),
                        new SassNumber(2, 'px'),
                    ),
                    2,
                ),
                new SassString('var(--y)'),
            ),
        ]), [
            '"calc"',
            'comma',
            'false',
            '1',
            'string',
            'var(--x) - 2px - var(--y)',
            '25',
        ]],
        '48: operation --/True/0' => [fn() => new SassCalculation('calc', [
            new SassCalculationOperation(
                CalculationOperator::from('-'),
                new SassString('var(--y)'),
                new SassCalculationOperation(
                    CalculationOperator::from('-'),
                    new SassString('var(--x)'),
                    new SassNumber(2, 'px'),
                ),
            ),
        ]), [
            '"calc"',
            'comma',
            'false',
            '1',
            'string',
            'var(--y) - (var(--x) - 2px)',
            '27',
        ]],
        '49: operation --/True/2' => [fn() => new SassCalculation('calc', [
            new SassCalculationOperation(
                CalculationOperator::from('-'),
                new SassString('var(--y)'),
                new SassCalculationGroup(
                    new SassCalculationOperation(
                        CalculationOperator::from('-'),
                        new SassString('var(--x)'),
                        new SassNumber(2, 'px'),
                    ),
                    2,
                ),
            ),
        ]), [
            '"calc"',
            'comma',
            'false',
            '1',
            'string',
            'var(--y) - (var(--x) - 2px)',
            '27',
        ]],
        '50: operation -*/False/0' => [fn() => new SassCalculation('calc', [
            new SassCalculationOperation(
                CalculationOperator::from('-'),
                new SassCalculationOperation(
                    CalculationOperator::from('*'),
                    new SassString('var(--x)'),
                    new SassNumber(2, 'px'),
                ),
                new SassString('var(--y)'),
            ),
        ]), [
            '"calc"',
            'comma',
            'false',
            '1',
            'string',
            'var(--x) * 2px - var(--y)',
            '25',
        ]],
        '51: operation -*/False/2' => [fn() => new SassCalculation('calc', [
            new SassCalculationOperation(
                CalculationOperator::from('-'),
                new SassCalculationGroup(
                    new SassCalculationOperation(
                        CalculationOperator::from('*'),
                        new SassString('var(--x)'),
                        new SassNumber(2, 'px'),
                    ),
                    2,
                ),
                new SassString('var(--y)'),
            ),
        ]), [
            '"calc"',
            'comma',
            'false',
            '1',
            'string',
            'var(--x) * 2px - var(--y)',
            '25',
        ]],
        '52: operation -*/True/0' => [fn() => new SassCalculation('calc', [
            new SassCalculationOperation(
                CalculationOperator::from('-'),
                new SassString('var(--y)'),
                new SassCalculationOperation(
                    CalculationOperator::from('*'),
                    new SassString('var(--x)'),
                    new SassNumber(2, 'px'),
                ),
            ),
        ]), [
            '"calc"',
            'comma',
            'false',
            '1',
            'string',
            'var(--y) - var(--x) * 2px',
            '25',
        ]],
        '53: operation -*/True/2' => [fn() => new SassCalculation('calc', [
            new SassCalculationOperation(
                CalculationOperator::from('-'),
                new SassString('var(--y)'),
                new SassCalculationGroup(
                    new SassCalculationOperation(
                        CalculationOperator::from('*'),
                        new SassString('var(--x)'),
                        new SassNumber(2, 'px'),
                    ),
                    2,
                ),
            ),
        ]), [
            '"calc"',
            'comma',
            'false',
            '1',
            'string',
            'var(--y) - var(--x) * 2px',
            '25',
        ]],
        '54: operation -//False/0' => [fn() => new SassCalculation('calc', [
            new SassCalculationOperation(
                CalculationOperator::from('-'),
                new SassCalculationOperation(
                    CalculationOperator::from('/'),
                    new SassString('var(--x)'),
                    new SassNumber(2, 'px'),
                ),
                new SassString('var(--y)'),
            ),
        ]), [
            '"calc"',
            'comma',
            'false',
            '1',
            'string',
            'var(--x) / 2px - var(--y)',
            '25',
        ]],
        '55: operation -//False/2' => [fn() => new SassCalculation('calc', [
            new SassCalculationOperation(
                CalculationOperator::from('-'),
                new SassCalculationGroup(
                    new SassCalculationOperation(
                        CalculationOperator::from('/'),
                        new SassString('var(--x)'),
                        new SassNumber(2, 'px'),
                    ),
                    2,
                ),
                new SassString('var(--y)'),
            ),
        ]), [
            '"calc"',
            'comma',
            'false',
            '1',
            'string',
            'var(--x) / 2px - var(--y)',
            '25',
        ]],
        '56: operation -//True/0' => [fn() => new SassCalculation('calc', [
            new SassCalculationOperation(
                CalculationOperator::from('-'),
                new SassString('var(--y)'),
                new SassCalculationOperation(
                    CalculationOperator::from('/'),
                    new SassString('var(--x)'),
                    new SassNumber(2, 'px'),
                ),
            ),
        ]), [
            '"calc"',
            'comma',
            'false',
            '1',
            'string',
            'var(--y) - var(--x) / 2px',
            '25',
        ]],
        '57: operation -//True/2' => [fn() => new SassCalculation('calc', [
            new SassCalculationOperation(
                CalculationOperator::from('-'),
                new SassString('var(--y)'),
                new SassCalculationGroup(
                    new SassCalculationOperation(
                        CalculationOperator::from('/'),
                        new SassString('var(--x)'),
                        new SassNumber(2, 'px'),
                    ),
                    2,
                ),
            ),
        ]), [
            '"calc"',
            'comma',
            'false',
            '1',
            'string',
            'var(--y) - var(--x) / 2px',
            '25',
        ]],
        '58: operation *+/False/0' => [fn() => new SassCalculation('calc', [
            new SassCalculationOperation(
                CalculationOperator::from('*'),
                new SassCalculationOperation(
                    CalculationOperator::from('+'),
                    new SassString('var(--x)'),
                    new SassNumber(2, 'px'),
                ),
                new SassString('var(--y)'),
            ),
        ]), [
            '"calc"',
            'comma',
            'false',
            '1',
            'string',
            '(var(--x) + 2px) * var(--y)',
            '27',
        ]],
        '59: operation *+/False/2' => [fn() => new SassCalculation('calc', [
            new SassCalculationOperation(
                CalculationOperator::from('*'),
                new SassCalculationGroup(
                    new SassCalculationOperation(
                        CalculationOperator::from('+'),
                        new SassString('var(--x)'),
                        new SassNumber(2, 'px'),
                    ),
                    2,
                ),
                new SassString('var(--y)'),
            ),
        ]), [
            '"calc"',
            'comma',
            'false',
            '1',
            'string',
            '(var(--x) + 2px) * var(--y)',
            '27',
        ]],
        '60: operation *+/True/0' => [fn() => new SassCalculation('calc', [
            new SassCalculationOperation(
                CalculationOperator::from('*'),
                new SassString('var(--y)'),
                new SassCalculationOperation(
                    CalculationOperator::from('+'),
                    new SassString('var(--x)'),
                    new SassNumber(2, 'px'),
                ),
            ),
        ]), [
            '"calc"',
            'comma',
            'false',
            '1',
            'string',
            'var(--y) * (var(--x) + 2px)',
            '27',
        ]],
        '61: operation *+/True/2' => [fn() => new SassCalculation('calc', [
            new SassCalculationOperation(
                CalculationOperator::from('*'),
                new SassString('var(--y)'),
                new SassCalculationGroup(
                    new SassCalculationOperation(
                        CalculationOperator::from('+'),
                        new SassString('var(--x)'),
                        new SassNumber(2, 'px'),
                    ),
                    2,
                ),
            ),
        ]), [
            '"calc"',
            'comma',
            'false',
            '1',
            'string',
            'var(--y) * (var(--x) + 2px)',
            '27',
        ]],
        '62: operation *-/False/0' => [fn() => new SassCalculation('calc', [
            new SassCalculationOperation(
                CalculationOperator::from('*'),
                new SassCalculationOperation(
                    CalculationOperator::from('-'),
                    new SassString('var(--x)'),
                    new SassNumber(2, 'px'),
                ),
                new SassString('var(--y)'),
            ),
        ]), [
            '"calc"',
            'comma',
            'false',
            '1',
            'string',
            '(var(--x) - 2px) * var(--y)',
            '27',
        ]],
        '63: operation *-/False/2' => [fn() => new SassCalculation('calc', [
            new SassCalculationOperation(
                CalculationOperator::from('*'),
                new SassCalculationGroup(
                    new SassCalculationOperation(
                        CalculationOperator::from('-'),
                        new SassString('var(--x)'),
                        new SassNumber(2, 'px'),
                    ),
                    2,
                ),
                new SassString('var(--y)'),
            ),
        ]), [
            '"calc"',
            'comma',
            'false',
            '1',
            'string',
            '(var(--x) - 2px) * var(--y)',
            '27',
        ]],
        '64: operation *-/True/0' => [fn() => new SassCalculation('calc', [
            new SassCalculationOperation(
                CalculationOperator::from('*'),
                new SassString('var(--y)'),
                new SassCalculationOperation(
                    CalculationOperator::from('-'),
                    new SassString('var(--x)'),
                    new SassNumber(2, 'px'),
                ),
            ),
        ]), [
            '"calc"',
            'comma',
            'false',
            '1',
            'string',
            'var(--y) * (var(--x) - 2px)',
            '27',
        ]],
        '65: operation *-/True/2' => [fn() => new SassCalculation('calc', [
            new SassCalculationOperation(
                CalculationOperator::from('*'),
                new SassString('var(--y)'),
                new SassCalculationGroup(
                    new SassCalculationOperation(
                        CalculationOperator::from('-'),
                        new SassString('var(--x)'),
                        new SassNumber(2, 'px'),
                    ),
                    2,
                ),
            ),
        ]), [
            '"calc"',
            'comma',
            'false',
            '1',
            'string',
            'var(--y) * (var(--x) - 2px)',
            '27',
        ]],
        '66: operation **/False/0' => [fn() => new SassCalculation('calc', [
            new SassCalculationOperation(
                CalculationOperator::from('*'),
                new SassCalculationOperation(
                    CalculationOperator::from('*'),
                    new SassString('var(--x)'),
                    new SassNumber(2, 'px'),
                ),
                new SassString('var(--y)'),
            ),
        ]), [
            '"calc"',
            'comma',
            'false',
            '1',
            'string',
            'var(--x) * 2px * var(--y)',
            '25',
        ]],
        '67: operation **/False/2' => [fn() => new SassCalculation('calc', [
            new SassCalculationOperation(
                CalculationOperator::from('*'),
                new SassCalculationGroup(
                    new SassCalculationOperation(
                        CalculationOperator::from('*'),
                        new SassString('var(--x)'),
                        new SassNumber(2, 'px'),
                    ),
                    2,
                ),
                new SassString('var(--y)'),
            ),
        ]), [
            '"calc"',
            'comma',
            'false',
            '1',
            'string',
            'var(--x) * 2px * var(--y)',
            '25',
        ]],
        '68: operation **/True/0' => [fn() => new SassCalculation('calc', [
            new SassCalculationOperation(
                CalculationOperator::from('*'),
                new SassString('var(--y)'),
                new SassCalculationOperation(
                    CalculationOperator::from('*'),
                    new SassString('var(--x)'),
                    new SassNumber(2, 'px'),
                ),
            ),
        ]), [
            '"calc"',
            'comma',
            'false',
            '1',
            'string',
            'var(--y) * var(--x) * 2px',
            '25',
        ]],
        '69: operation **/True/2' => [fn() => new SassCalculation('calc', [
            new SassCalculationOperation(
                CalculationOperator::from('*'),
                new SassString('var(--y)'),
                new SassCalculationGroup(
                    new SassCalculationOperation(
                        CalculationOperator::from('*'),
                        new SassString('var(--x)'),
                        new SassNumber(2, 'px'),
                    ),
                    2,
                ),
            ),
        ]), [
            '"calc"',
            'comma',
            'false',
            '1',
            'string',
            'var(--y) * var(--x) * 2px',
            '25',
        ]],
        '70: operation *//False/0' => [fn() => new SassCalculation('calc', [
            new SassCalculationOperation(
                CalculationOperator::from('*'),
                new SassCalculationOperation(
                    CalculationOperator::from('/'),
                    new SassString('var(--x)'),
                    new SassNumber(2, 'px'),
                ),
                new SassString('var(--y)'),
            ),
        ]), [
            '"calc"',
            'comma',
            'false',
            '1',
            'string',
            'var(--x) / 2px * var(--y)',
            '25',
        ]],
        '71: operation *//False/2' => [fn() => new SassCalculation('calc', [
            new SassCalculationOperation(
                CalculationOperator::from('*'),
                new SassCalculationGroup(
                    new SassCalculationOperation(
                        CalculationOperator::from('/'),
                        new SassString('var(--x)'),
                        new SassNumber(2, 'px'),
                    ),
                    2,
                ),
                new SassString('var(--y)'),
            ),
        ]), [
            '"calc"',
            'comma',
            'false',
            '1',
            'string',
            'var(--x) / 2px * var(--y)',
            '25',
        ]],
        '72: operation *//True/0' => [fn() => new SassCalculation('calc', [
            new SassCalculationOperation(
                CalculationOperator::from('*'),
                new SassString('var(--y)'),
                new SassCalculationOperation(
                    CalculationOperator::from('/'),
                    new SassString('var(--x)'),
                    new SassNumber(2, 'px'),
                ),
            ),
        ]), [
            '"calc"',
            'comma',
            'false',
            '1',
            'string',
            'var(--y) * var(--x) / 2px',
            '25',
        ]],
        '73: operation *//True/2' => [fn() => new SassCalculation('calc', [
            new SassCalculationOperation(
                CalculationOperator::from('*'),
                new SassString('var(--y)'),
                new SassCalculationGroup(
                    new SassCalculationOperation(
                        CalculationOperator::from('/'),
                        new SassString('var(--x)'),
                        new SassNumber(2, 'px'),
                    ),
                    2,
                ),
            ),
        ]), [
            '"calc"',
            'comma',
            'false',
            '1',
            'string',
            'var(--y) * var(--x) / 2px',
            '25',
        ]],
        '74: operation /+/False/0' => [fn() => new SassCalculation('calc', [
            new SassCalculationOperation(
                CalculationOperator::from('/'),
                new SassCalculationOperation(
                    CalculationOperator::from('+'),
                    new SassString('var(--x)'),
                    new SassNumber(2, 'px'),
                ),
                new SassString('var(--y)'),
            ),
        ]), [
            '"calc"',
            'comma',
            'false',
            '1',
            'string',
            '(var(--x) + 2px) / var(--y)',
            '27',
        ]],
        '75: operation /+/False/2' => [fn() => new SassCalculation('calc', [
            new SassCalculationOperation(
                CalculationOperator::from('/'),
                new SassCalculationGroup(
                    new SassCalculationOperation(
                        CalculationOperator::from('+'),
                        new SassString('var(--x)'),
                        new SassNumber(2, 'px'),
                    ),
                    2,
                ),
                new SassString('var(--y)'),
            ),
        ]), [
            '"calc"',
            'comma',
            'false',
            '1',
            'string',
            '(var(--x) + 2px) / var(--y)',
            '27',
        ]],
        '76: operation /+/True/0' => [fn() => new SassCalculation('calc', [
            new SassCalculationOperation(
                CalculationOperator::from('/'),
                new SassString('var(--y)'),
                new SassCalculationOperation(
                    CalculationOperator::from('+'),
                    new SassString('var(--x)'),
                    new SassNumber(2, 'px'),
                ),
            ),
        ]), [
            '"calc"',
            'comma',
            'false',
            '1',
            'string',
            'var(--y) / (var(--x) + 2px)',
            '27',
        ]],
        '77: operation /+/True/2' => [fn() => new SassCalculation('calc', [
            new SassCalculationOperation(
                CalculationOperator::from('/'),
                new SassString('var(--y)'),
                new SassCalculationGroup(
                    new SassCalculationOperation(
                        CalculationOperator::from('+'),
                        new SassString('var(--x)'),
                        new SassNumber(2, 'px'),
                    ),
                    2,
                ),
            ),
        ]), [
            '"calc"',
            'comma',
            'false',
            '1',
            'string',
            'var(--y) / (var(--x) + 2px)',
            '27',
        ]],
        '78: operation /-/False/0' => [fn() => new SassCalculation('calc', [
            new SassCalculationOperation(
                CalculationOperator::from('/'),
                new SassCalculationOperation(
                    CalculationOperator::from('-'),
                    new SassString('var(--x)'),
                    new SassNumber(2, 'px'),
                ),
                new SassString('var(--y)'),
            ),
        ]), [
            '"calc"',
            'comma',
            'false',
            '1',
            'string',
            '(var(--x) - 2px) / var(--y)',
            '27',
        ]],
        '79: operation /-/False/2' => [fn() => new SassCalculation('calc', [
            new SassCalculationOperation(
                CalculationOperator::from('/'),
                new SassCalculationGroup(
                    new SassCalculationOperation(
                        CalculationOperator::from('-'),
                        new SassString('var(--x)'),
                        new SassNumber(2, 'px'),
                    ),
                    2,
                ),
                new SassString('var(--y)'),
            ),
        ]), [
            '"calc"',
            'comma',
            'false',
            '1',
            'string',
            '(var(--x) - 2px) / var(--y)',
            '27',
        ]],
        '80: operation /-/True/0' => [fn() => new SassCalculation('calc', [
            new SassCalculationOperation(
                CalculationOperator::from('/'),
                new SassString('var(--y)'),
                new SassCalculationOperation(
                    CalculationOperator::from('-'),
                    new SassString('var(--x)'),
                    new SassNumber(2, 'px'),
                ),
            ),
        ]), [
            '"calc"',
            'comma',
            'false',
            '1',
            'string',
            'var(--y) / (var(--x) - 2px)',
            '27',
        ]],
        '81: operation /-/True/2' => [fn() => new SassCalculation('calc', [
            new SassCalculationOperation(
                CalculationOperator::from('/'),
                new SassString('var(--y)'),
                new SassCalculationGroup(
                    new SassCalculationOperation(
                        CalculationOperator::from('-'),
                        new SassString('var(--x)'),
                        new SassNumber(2, 'px'),
                    ),
                    2,
                ),
            ),
        ]), [
            '"calc"',
            'comma',
            'false',
            '1',
            'string',
            'var(--y) / (var(--x) - 2px)',
            '27',
        ]],
        '82: operation /*/False/0' => [fn() => new SassCalculation('calc', [
            new SassCalculationOperation(
                CalculationOperator::from('/'),
                new SassCalculationOperation(
                    CalculationOperator::from('*'),
                    new SassString('var(--x)'),
                    new SassNumber(2, 'px'),
                ),
                new SassString('var(--y)'),
            ),
        ]), [
            '"calc"',
            'comma',
            'false',
            '1',
            'string',
            'var(--x) * 2px / var(--y)',
            '25',
        ]],
        '83: operation /*/False/2' => [fn() => new SassCalculation('calc', [
            new SassCalculationOperation(
                CalculationOperator::from('/'),
                new SassCalculationGroup(
                    new SassCalculationOperation(
                        CalculationOperator::from('*'),
                        new SassString('var(--x)'),
                        new SassNumber(2, 'px'),
                    ),
                    2,
                ),
                new SassString('var(--y)'),
            ),
        ]), [
            '"calc"',
            'comma',
            'false',
            '1',
            'string',
            'var(--x) * 2px / var(--y)',
            '25',
        ]],
        '84: operation /*/True/0' => [fn() => new SassCalculation('calc', [
            new SassCalculationOperation(
                CalculationOperator::from('/'),
                new SassString('var(--y)'),
                new SassCalculationOperation(
                    CalculationOperator::from('*'),
                    new SassString('var(--x)'),
                    new SassNumber(2, 'px'),
                ),
            ),
        ]), [
            '"calc"',
            'comma',
            'false',
            '1',
            'string',
            'var(--y) / (var(--x) * 2px)',
            '27',
        ]],
        '85: operation /*/True/2' => [fn() => new SassCalculation('calc', [
            new SassCalculationOperation(
                CalculationOperator::from('/'),
                new SassString('var(--y)'),
                new SassCalculationGroup(
                    new SassCalculationOperation(
                        CalculationOperator::from('*'),
                        new SassString('var(--x)'),
                        new SassNumber(2, 'px'),
                    ),
                    2,
                ),
            ),
        ]), [
            '"calc"',
            'comma',
            'false',
            '1',
            'string',
            'var(--y) / (var(--x) * 2px)',
            '27',
        ]],
        '86: operation ///False/0' => [fn() => new SassCalculation('calc', [
            new SassCalculationOperation(
                CalculationOperator::from('/'),
                new SassCalculationOperation(
                    CalculationOperator::from('/'),
                    new SassString('var(--x)'),
                    new SassNumber(2, 'px'),
                ),
                new SassString('var(--y)'),
            ),
        ]), [
            '"calc"',
            'comma',
            'false',
            '1',
            'string',
            'var(--x) / 2px / var(--y)',
            '25',
        ]],
        '87: operation ///False/2' => [fn() => new SassCalculation('calc', [
            new SassCalculationOperation(
                CalculationOperator::from('/'),
                new SassCalculationGroup(
                    new SassCalculationOperation(
                        CalculationOperator::from('/'),
                        new SassString('var(--x)'),
                        new SassNumber(2, 'px'),
                    ),
                    2,
                ),
                new SassString('var(--y)'),
            ),
        ]), [
            '"calc"',
            'comma',
            'false',
            '1',
            'string',
            'var(--x) / 2px / var(--y)',
            '25',
        ]],
        '88: operation ///True/0' => [fn() => new SassCalculation('calc', [
            new SassCalculationOperation(
                CalculationOperator::from('/'),
                new SassString('var(--y)'),
                new SassCalculationOperation(
                    CalculationOperator::from('/'),
                    new SassString('var(--x)'),
                    new SassNumber(2, 'px'),
                ),
            ),
        ]), [
            '"calc"',
            'comma',
            'false',
            '1',
            'string',
            'var(--y) / (var(--x) / 2px)',
            '27',
        ]],
        '89: operation ///True/2' => [fn() => new SassCalculation('calc', [
            new SassCalculationOperation(
                CalculationOperator::from('/'),
                new SassString('var(--y)'),
                new SassCalculationGroup(
                    new SassCalculationOperation(
                        CalculationOperator::from('/'),
                        new SassString('var(--x)'),
                        new SassNumber(2, 'px'),
                    ),
                    2,
                ),
            ),
        ]), [
            '"calc"',
            'comma',
            'false',
            '1',
            'string',
            'var(--y) / (var(--x) / 2px)',
            '27',
        ]],
        '90: numeric INFNone+' => [fn() => new SassCalculation('calc', [
            new SassCalculationOperation(
                CalculationOperator::from('+'),
                new SassString('var(--x)'),
                new SassNumber(INF, null),
            ),
        ]), ['"calc"', 'comma', 'false', '1', 'string', 'var(--x) + infinity', '19']],
        '91: numeric INFNone/' => [fn() => new SassCalculation('calc', [
            new SassCalculationOperation(
                CalculationOperator::from('/'),
                new SassString('var(--x)'),
                new SassNumber(INF, null),
            ),
        ]), ['"calc"', 'comma', 'false', '1', 'string', 'var(--x) / infinity', '19']],
        '92: numeric -INFpx+' => [fn() => new SassCalculation('calc', [
            new SassCalculationOperation(
                CalculationOperator::from('+'),
                new SassString('var(--x)'),
                new SassNumber(-INF, 'px'),
            ),
        ]), [
            '"calc"',
            'comma',
            'false',
            '1',
            'string',
            'var(--x) - infinity * 1px',
            '25',
        ]],
        '93: numeric -INFpx/' => [fn() => new SassCalculation('calc', [
            new SassCalculationOperation(
                CalculationOperator::from('/'),
                new SassString('var(--x)'),
                new SassNumber(-INF, 'px'),
            ),
        ]), [
            '"calc"',
            'comma',
            'false',
            '1',
            'string',
            'var(--x) / (-infinity * 1px)',
            '28',
        ]],
        '94: numeric NANpx+' => [fn() => new SassCalculation('calc', [
            new SassCalculationOperation(
                CalculationOperator::from('+'),
                new SassString('var(--x)'),
                new SassNumber(NAN, 'px'),
            ),
        ]), ['"calc"', 'comma', 'false', '1', 'string', 'var(--x) + NaN * 1px', '20']],
        '95: numeric NANpx/' => [fn() => new SassCalculation('calc', [
            new SassCalculationOperation(
                CalculationOperator::from('/'),
                new SassString('var(--x)'),
                new SassNumber(NAN, 'px'),
            ),
        ]), ['"calc"', 'comma', 'false', '1', 'string', 'var(--x) / (NaN * 1px)', '22']],
        '96: numeric -0None+' => [fn() => new SassCalculation('calc', [
            new SassCalculationOperation(
                CalculationOperator::from('+'),
                new SassString('var(--x)'),
                new SassNumber(-1.0 * 0.0, null),
            ),
        ]), ['"calc"', 'comma', 'false', '1', 'string', 'var(--x) + -0', '13']],
        '97: numeric -0None/' => [fn() => new SassCalculation('calc', [
            new SassCalculationOperation(
                CalculationOperator::from('/'),
                new SassString('var(--x)'),
                new SassNumber(-1.0 * 0.0, null),
            ),
        ]), ['"calc"', 'comma', 'false', '1', 'string', 'var(--x) / -0', '13']],
        '98: numeric -1e-12px+' => [fn() => new SassCalculation('calc', [
            new SassCalculationOperation(
                CalculationOperator::from('+'),
                new SassString('var(--x)'),
                new SassNumber(-1e-12, 'px'),
            ),
        ]), ['"calc"', 'comma', 'false', '1', 'string', 'var(--x) + 0px', '14']],
        '99: numeric -1e-12px/' => [fn() => new SassCalculation('calc', [
            new SassCalculationOperation(
                CalculationOperator::from('/'),
                new SassString('var(--x)'),
                new SassNumber(-1e-12, 'px'),
            ),
        ]), ['"calc"', 'comma', 'false', '1', 'string', 'var(--x) / 0px', '14']],
        '100: numeric -1e-11px+' => [fn() => new SassCalculation('calc', [
            new SassCalculationOperation(
                CalculationOperator::from('+'),
                new SassString('var(--x)'),
                new SassNumber(-1e-11, 'px'),
            ),
        ]), [
            '"calc"',
            'comma',
            'false',
            '1',
            'string',
            'var(--x) - 0.00000000001px',
            '26',
        ]],
        '101: numeric -1e-11px/' => [fn() => new SassCalculation('calc', [
            new SassCalculationOperation(
                CalculationOperator::from('/'),
                new SassString('var(--x)'),
                new SassNumber(-1e-11, 'px'),
            ),
        ]), [
            '"calc"',
            'comma',
            'false',
            '1',
            'string',
            'var(--x) / -0.00000000001px',
            '27',
        ]],
        '102: numeric -2px+' => [fn() => new SassCalculation('calc', [
            new SassCalculationOperation(
                CalculationOperator::from('+'),
                new SassString('var(--x)'),
                new SassNumber(-2, 'px'),
            ),
        ]), ['"calc"', 'comma', 'false', '1', 'string', 'var(--x) - 2px', '14']],
        '103: numeric -2px/' => [fn() => new SassCalculation('calc', [
            new SassCalculationOperation(
                CalculationOperator::from('/'),
                new SassString('var(--x)'),
                new SassNumber(-2, 'px'),
            ),
        ]), ['"calc"', 'comma', 'false', '1', 'string', 'var(--x) / -2px', '15']],
        '104: numeric 1.123456789123px+' => [fn() => new SassCalculation('calc', [
            new SassCalculationOperation(
                CalculationOperator::from('+'),
                new SassString('var(--x)'),
                new SassNumber(1.123456789123, 'px'),
            ),
        ]), [
            '"calc"',
            'comma',
            'false',
            '1',
            'string',
            'var(--x) + 1.123456789123px',
            '27',
        ]],
        '105: numeric 1.123456789123px/' => [fn() => new SassCalculation('calc', [
            new SassCalculationOperation(
                CalculationOperator::from('/'),
                new SassString('var(--x)'),
                new SassNumber(1.123456789123, 'px'),
            ),
        ]), [
            '"calc"',
            'comma',
            'false',
            '1',
            'string',
            'var(--x) / 1.123456789123px',
            '27',
        ]],
        '106: numeric 1e+25None+' => [fn() => new SassCalculation('calc', [
            new SassCalculationOperation(
                CalculationOperator::from('+'),
                new SassString('var(--x)'),
                new SassNumber(1e+25, null),
            ),
        ]), [
            '"calc"',
            'comma',
            'false',
            '1',
            'string',
            'var(--x) + 10000000000000000000000000',
            '37',
        ]],
        '107: numeric 1e+25None/' => [fn() => new SassCalculation('calc', [
            new SassCalculationOperation(
                CalculationOperator::from('/'),
                new SassString('var(--x)'),
                new SassNumber(1e+25, null),
            ),
        ]), [
            '"calc"',
            'comma',
            'false',
            '1',
            'string',
            'var(--x) / 10000000000000000000000000',
            '37',
        ]],
        '108: numeric 1e-25None+' => [fn() => new SassCalculation('calc', [
            new SassCalculationOperation(
                CalculationOperator::from('+'),
                new SassString('var(--x)'),
                new SassNumber(1e-25, null),
            ),
        ]), ['"calc"', 'comma', 'false', '1', 'string', 'var(--x) + 0', '12']],
        '109: numeric 1e-25None/' => [fn() => new SassCalculation('calc', [
            new SassCalculationOperation(
                CalculationOperator::from('/'),
                new SassString('var(--x)'),
                new SassNumber(1e-25, null),
            ),
        ]), ['"calc"', 'comma', 'false', '1', 'string', 'var(--x) / 0', '12']],
        '110: opaque \'var(--x)\'' => [fn() => new SassCalculation('calc', [
            new SassString('var(--x)'),
        ]), ['"calc"', 'comma', 'false', '1', 'string', 'var(--x)', '8']],
        '111: opaque \'a b\'' => [fn() => new SassCalculation('calc', [
            new SassString('a b'),
        ]), ['"calc"', 'comma', 'false', '1', 'string', 'a b', '3']],
        '112: opaque \'(var(--x))\'' => [fn() => new SassCalculation('calc', [
            new SassString('(var(--x))'),
        ]), ['"calc"', 'comma', 'false', '1', 'string', '(var(--x))', '10']],
        '113: opaque \'foo("x")\'' => [fn() => new SassCalculation('calc', [
            new SassString('foo("x")'),
        ]), ['"calc"', 'comma', 'false', '1', 'string', 'foo("x")', '8']],
        '114: opaque \'a\\\\b\'' => [fn() => new SassCalculation('calc', [
            new SassString('a\\b'),
        ]), ['"calc"', 'comma', 'false', '1', 'string', 'a\\b', '3']],
        '115: opaque \'a\\nb\'' => [fn() => new SassCalculation('calc', [
            new SassString("a\x0ab"),
        ]), ['"calc"', 'comma', 'false', '1', 'string', 'a b', '3']],
        '116: opaque \'a\\rb\'' => [fn() => new SassCalculation('calc', [
            new SassString("a\x0db"),
        ]), ['"calc"', 'comma', 'false', '1', 'string', "a\x0db", '3']],
        '117: opaque \'a\\tb\'' => [fn() => new SassCalculation('calc', [
            new SassString("a\x09b"),
        ]), ['"calc"', 'comma', 'false', '1', 'string', "a\x09b", '3']],
        '118: opaque \'a\\x0cb\'' => [fn() => new SassCalculation('calc', [
            new SassString("a\x0cb"),
        ]), ['"calc"', 'comma', 'false', '1', 'string', "a\x0cb", '3']],
        '119: opaque \'λ色\'' => [fn() => new SassCalculation('calc', [
            new SassString('λ色'),
        ]), ['"calc"', 'comma', 'false', '1', 'string', 'λ色', '2']],
        '120: opaque \'\'' => [fn() => new SassCalculation('calc', [new SassString('')]), [
            '"calc"',
            'comma',
            'false',
            '1',
            'string',
            '',
            '0',
        ]],
        '121: opaque \'"quoted-looking"\'' => [fn() => new SassCalculation('calc', [
            new SassString('"quoted-looking"'),
        ]), ['"calc"', 'comma', 'false', '1', 'string', '"quoted-looking"', '16']],
        '122: nested calculation min' => [fn() => new SassCalculation('min', [
            new SassCalculation('min', [new SassNumber(1, 'px'), new SassNumber(2, '%')]),
            new SassString('var(--x)'),
        ]), [
            '"min"',
            'comma',
            'false',
            '2',
            'calculation',
            'min(1px, 2%)',
            'string',
            'var(--x)',
            '8',
        ]],
        '123: nested calculation pow' => [fn() => new SassCalculation('pow', [
            new SassCalculation('min', [new SassNumber(1, 'px'), new SassNumber(2, '%')]),
            new SassString('var(--x)'),
        ]), [
            '"pow"',
            'comma',
            'false',
            '2',
            'calculation',
            'min(1px, 2%)',
            'string',
            'var(--x)',
            '8',
        ]],
        '124: nested calculation calc-size' => [fn() => new SassCalculation('calc-size', [
            new SassString('any'),
            new SassCalculation('min', [new SassNumber(1, 'px'), new SassNumber(2, '%')]),
        ]), [
            '"calc-size"',
            'comma',
            'false',
            '2',
            'string',
            'any',
            '3',
            'calculation',
            'min(1px, 2%)',
        ]],
        '125: opaque group 1' => [fn() => new SassCalculation('calc', [
            new SassCalculationGroup(new SassString('var(--x)'), 1),
        ]), ['"calc"', 'comma', 'false', '1', 'string', '(var(--x))', '10']],
        '126: opaque group 3' => [fn() => new SassCalculation('calc', [
            new SassCalculationGroup(new SassString('var(--x)'), 3),
        ]), ['"calc"', 'comma', 'false', '1', 'string', '(((var(--x))))', '14']],
        '127: inspect boundary 1.000000000001' => [fn() => new SassCalculation('calc', [
            new SassCalculationOperation(
                CalculationOperator::from('+'),
                new SassString('var(--x)'),
                new SassNumber(1.000000000001, 'px'),
            ),
        ]), ['"calc"', 'comma', 'false', '1', 'string', 'var(--x) + 1px', '14']],
        '128: inspect boundary 1.000000000006' => [fn() => new SassCalculation('calc', [
            new SassCalculationOperation(
                CalculationOperator::from('+'),
                new SassString('var(--x)'),
                new SassNumber(1.000000000006, 'px'),
            ),
        ]), [
            '"calc"',
            'comma',
            'false',
            '1',
            'string',
            'var(--x) + 1.000000000006px',
            '27',
        ]],
        '129: inspect boundary -1.000000000001' => [fn() => new SassCalculation('calc', [
            new SassCalculationOperation(
                CalculationOperator::from('+'),
                new SassString('var(--x)'),
                new SassNumber(-1.000000000001, 'px'),
            ),
        ]), ['"calc"', 'comma', 'false', '1', 'string', 'var(--x) - 1px', '14']],
        '130: inspect boundary -1.000000000006' => [fn() => new SassCalculation('calc', [
            new SassCalculationOperation(
                CalculationOperator::from('+'),
                new SassString('var(--x)'),
                new SassNumber(-1.000000000006, 'px'),
            ),
        ]), [
            '"calc"',
            'comma',
            'false',
            '1',
            'string',
            'var(--x) - 1.000000000006px',
            '27',
        ]],
        '131: inspect boundary 4.999e-12' => [fn() => new SassCalculation('calc', [
            new SassCalculationOperation(
                CalculationOperator::from('+'),
                new SassString('var(--x)'),
                new SassNumber(4.999e-12, 'px'),
            ),
        ]), ['"calc"', 'comma', 'false', '1', 'string', 'var(--x) + 0px', '14']],
        '132: inspect boundary 5e-12' => [fn() => new SassCalculation('calc', [
            new SassCalculationOperation(
                CalculationOperator::from('+'),
                new SassString('var(--x)'),
                new SassNumber(5e-12, 'px'),
            ),
        ]), ['"calc"', 'comma', 'false', '1', 'string', 'var(--x) + 0px', '14']],
        '133: inspect boundary 5.001e-12' => [fn() => new SassCalculation('calc', [
            new SassCalculationOperation(
                CalculationOperator::from('+'),
                new SassString('var(--x)'),
                new SassNumber(5.001e-12, 'px'),
            ),
        ]), [
            '"calc"',
            'comma',
            'false',
            '1',
            'string',
            'var(--x) + 0.000000000005001px',
            '30',
        ]],
        '134: inspect boundary -4.999e-12' => [fn() => new SassCalculation('calc', [
            new SassCalculationOperation(
                CalculationOperator::from('+'),
                new SassString('var(--x)'),
                new SassNumber(-4.999e-12, 'px'),
            ),
        ]), ['"calc"', 'comma', 'false', '1', 'string', 'var(--x) + 0px', '14']],
        '135: inspect boundary -5e-12' => [fn() => new SassCalculation('calc', [
            new SassCalculationOperation(
                CalculationOperator::from('+'),
                new SassString('var(--x)'),
                new SassNumber(-5e-12, 'px'),
            ),
        ]), ['"calc"', 'comma', 'false', '1', 'string', 'var(--x) + 0px', '14']],
        '136: inspect boundary -5.001e-12' => [fn() => new SassCalculation('calc', [
            new SassCalculationOperation(
                CalculationOperator::from('+'),
                new SassString('var(--x)'),
                new SassNumber(-5.001e-12, 'px'),
            ),
        ]), [
            '"calc"',
            'comma',
            'false',
            '1',
            'string',
            'var(--x) - 0.000000000005001px',
            '30',
        ]],
        '137: inspect boundary 1e-11' => [fn() => new SassCalculation('calc', [
            new SassCalculationOperation(
                CalculationOperator::from('+'),
                new SassString('var(--x)'),
                new SassNumber(1e-11, 'px'),
            ),
        ]), [
            '"calc"',
            'comma',
            'false',
            '1',
            'string',
            'var(--x) + 0.00000000001px',
            '26',
        ]],
        '138: inspect boundary -1e-11' => [fn() => new SassCalculation('calc', [
            new SassCalculationOperation(
                CalculationOperator::from('+'),
                new SassString('var(--x)'),
                new SassNumber(-1e-11, 'px'),
            ),
        ]), [
            '"calc"',
            'comma',
            'false',
            '1',
            'string',
            'var(--x) - 0.00000000001px',
            '26',
        ]],
    ]);
});
