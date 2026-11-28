<?php

declare(strict_types=1);

use Bugo\SCSS\Output\ValueSerializer;
use Bugo\SCSS\Services\Evaluation\EvaluationOptions;
use Bugo\SCSS\Services\StringConcatenationEvaluator;
use Bugo\SCSS\Values\SassList;
use Bugo\SCSS\Values\SassNumber;
use Bugo\SCSS\Values\SassString;

describe('StringConcatenationEvaluator', function () {
    beforeEach(function () {
        $this->evaluator = new StringConcatenationEvaluator(new ValueSerializer());
    });

    describe('evaluate()', function () {
        it(
            'preserves a list when concatenation is disabled for the current expression',
            function () {
                $list = new SassList([
                    new SassString('sans'),
                    new SassString('+'),
                    new SassString('serif'),
                ], 'space');

                expect($this->evaluator->evaluate(
                    $list,
                    null,
                    EvaluationOptions::default()->withSkipConcatenation(),
                ), )->toBeNull()
                    ->and($this->evaluator->evaluate($list))->toEqual(
                        new SassString('sansserif'),
                    );
            },
        );
        it('returns null for non-space-separated list', function () {
            $list = new SassList([new SassString('a'), new SassString('b')], 'comma');

            expect($this->evaluator->evaluate($list))->toBeNull();
        });

        it('handles unary minus prefix', function () {
            $list = new SassList([new SassString('-'), new SassString('moz')], 'space');

            $result = $this->evaluator->evaluate($list);

            expect($result)->toBeInstanceOf(SassString::class)
                ->and($result->value)->toBe('-moz');
        });

        it('handles unary slash prefix', function () {
            $list = new SassList([new SassString('/'), new SassString('15px')], 'space');

            $result = $this->evaluator->evaluate($list);

            expect($result)->toBeInstanceOf(SassString::class)
                ->and($result->value)->toBe('/15px');
        });

        it('returns null when the leading unary chain operand is not foldable', function () {
            $list = new SassList([
                new SassString('-'),
                new SassString('+'),
                new SassString('-'),
            ], 'space');

            expect($this->evaluator->evaluate($list))->toBeNull();
        });

        it('folds a leading unary operator chain with a foldable operand', function () {
            $list = new SassList([
                new SassString('-'),
                new SassString('+'),
                new SassString('moz'),
            ], 'space');

            $result = $this->evaluator->evaluate($list);

            expect($result)->toBeInstanceOf(SassString::class)
                ->and($result->value)->toBe('-+moz');
        });

        it('returns null when the operand after a unary prefix is not foldable', function () {
            $list = new SassList([
                new SassString('-'),
                new SassString('and'),
                new SassString('x'),
            ], 'space');

            expect($this->evaluator->evaluate($list))->toBeNull();
        });

        it('keeps a non-operator tail attached after folding a unary prefix', function () {
            $list = new SassList(
                [
                    new SassString('-'),
                    new SassNumber(3, 'rem'),
                    new SassString('!important'),
                ],
                'space',
                parenthesized: 1,
            );

            expect($this->evaluator->evaluate($list))->toEqual(new SassList([
                new SassString('-3rem'),
                new SassString('!important'),
            ], 'space', parenthesized: 1));
        });

        it('collapses number plus unit suffix into dimension', function () {
            $list = new SassList([
                new SassNumber(42),
                new SassString('+'),
                new SassString('px'),
            ], 'space');

            $result = $this->evaluator->evaluate($list);

            expect($result)->toBeInstanceOf(SassNumber::class)
                ->and($result->value)->toBe(42)
                ->and($result->unit)->toBe('px');
        });

        it('concatenates unquoted identifier strings with plus operator', function () {
            $list = new SassList([
                new SassString('sans'),
                new SassString('+'),
                new SassString('serif'),
            ], 'space');

            $result = $this->evaluator->evaluate($list);

            expect($result)->toBeInstanceOf(SassString::class)
                ->and($result->value)->toBe('sansserif')
                ->and($result->quoted)->toBeFalse();
        });

        it('concatenates quoted strings with plus operator', function () {
            $list = new SassList([
                new SassString('hello', quoted: true),
                new SassString('+'),
                new SassString(' world', quoted: true),
            ], 'space');

            $result = $this->evaluator->evaluate($list);

            expect($result)->toBeInstanceOf(SassString::class)
                ->and($result->value)->toBe('hello world')
                ->and($result->quoted)->toBeTrue();
        });

        it(
            'keeps whitespace-padded operator strings as literal concatenation operands',
            function (array $items, string $expected) {
                expect($this->evaluator->evaluate(new SassList($items)))->toEqual(
                    new SassString($expected),
                );
            },
        )->with([
            'padded right operand' => [
                [new SassNumber(1.5, 'rem'), new SassString('+'), new SassString(' + ')],
                '1.5rem + ',
            ],
            'padded left operand' => [
                [new SassString(' + '), new SassString('+'), new SassNumber(2, 'px')],
                ' + 2px',
            ],
            'padded middle operand' => [
                [
                    new SassNumber(1.5, 'rem'),
                    new SassString('+'),
                    new SassString(' + '),
                    new SassString('+'),
                    new SassNumber(2, 'px'),
                ],
                '1.5rem + 2px',
            ],
        ]);

        it('concatenates with minus operator inserting hyphen', function () {
            $list = new SassList([
                new SassString('sans'),
                new SassString('-'),
                new SassString('serif'),
            ], 'space');

            $result = $this->evaluator->evaluate($list);

            expect($result)->toBeInstanceOf(SassString::class)
                ->and($result->value)->toBe('sans-serif');
        });

        it('returns null when operand count is even', function () {
            $list = new SassList([
                new SassString('a'),
                new SassString('+'),
                new SassString('b'),
                new SassString('+'),
            ], 'space');

            expect($this->evaluator->evaluate($list))->toBeNull();
        });

        it('returns null when operator is not plus or minus', function () {
            $list = new SassList([
                new SassString('a'),
                new SassString('*'),
                new SassString('b'),
            ], 'space');

            expect($this->evaluator->evaluate($list))->toBeNull();
        });

        it('returns null when no quoted strings and operands are not all strings', function () {
            $list = new SassList([
                new SassNumber(10, 'px'),
                new SassString('+'),
                new SassNumber(5, 'px'),
            ], 'space');

            expect($this->evaluator->evaluate($list))->toBeNull();
        });

        it('collapses number plus percent suffix into a dimension', function () {
            $list = new SassList([
                new SassNumber(42),
                new SassString('+'),
                new SassString('%'),
            ], 'space');

            $result = $this->evaluator->evaluate($list);

            expect($result)->toBeInstanceOf(SassNumber::class)
                ->and($result->value)->toBe(42)
                ->and($result->unit)->toBe('%');
        });

        it(
            'concatenates numbers with non-unit string suffixes like the reference compiler',
            function () {
                $invalidUnit = new SassList([
                    new SassNumber(42),
                    new SassString('+'),
                    new SassString('p2'),
                ], 'space');
                $emptyUnit   = new SassList([
                    new SassNumber(42),
                    new SassString('+'),
                    new SassString(''),
                ], 'space');

                $invalidResult = $this->evaluator->evaluate($invalidUnit);
                $emptyResult   = $this->evaluator->evaluate($emptyUnit);

                expect($invalidResult)->toBeInstanceOf(SassString::class)
                    ->and($invalidResult->value)->toBe('42p2')
                    ->and($emptyResult)->toBeInstanceOf(SassString::class)
                    ->and($emptyResult->value)->toBe('42');
            },
        );

        it(
            'concatenates numeric-like unquoted string operands like the reference compiler',
            function () {
                $leadingDigits = new SassList([
                    new SassString('12px'),
                    new SassString('+'),
                    new SassString('solid'),
                ], 'space');
                $leadingDot    = new SassList([
                    new SassString('.5rem'),
                    new SassString('+'),
                    new SassString('solid'),
                ], 'space');
                $signedDot     = new SassList([
                    new SassString('-.5rem'),
                    new SassString('+'),
                    new SassString('solid'),
                ], 'space');

                $digitsResult = $this->evaluator->evaluate($leadingDigits);
                $dotResult    = $this->evaluator->evaluate($leadingDot);
                $signedResult = $this->evaluator->evaluate($signedDot);

                expect($digitsResult)->toBeInstanceOf(SassString::class)
                    ->and($digitsResult->value)->toBe('12pxsolid')
                    ->and($dotResult)->toBeInstanceOf(SassString::class)
                    ->and($dotResult->value)->toBe('.5remsolid')
                    ->and($signedResult)->toBeInstanceOf(SassString::class)
                    ->and($signedResult->value)->toBe('-.5remsolid');
            },
        );

        it('does not treat empty unquoted strings as numeric-like operands', function () {
            $list = new SassList([
                new SassString(''),
                new SassString('+'),
                new SassString('solid'),
            ], 'space');

            $result = $this->evaluator->evaluate($list);

            expect($result)->toBeInstanceOf(SassString::class)
                ->and($result->value)->toBe('solid');
        });
    });

    it('leaves an expression with an open slash separator for its caller', function () {
        $list = new SassList([
            new SassString('before'), new SassString('+'), new SassString(
                'after',
            ), new \Bugo\SCSS\Values\SassSlashOperator(),
        ]);

        expect($this->evaluator->evaluate($list))->toBeNull();
    });
});
