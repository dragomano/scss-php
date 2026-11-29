<?php

declare(strict_types=1);

use Bugo\SCSS\Services\ArithmeticEvaluator;
use Bugo\SCSS\Values\SassList;
use Bugo\SCSS\Values\SassNumber;
use Bugo\SCSS\Values\SassString;

describe('ArithmeticEvaluator', function () {
    beforeEach(function () {
        $this->evaluator = new ArithmeticEvaluator();
    });

    it('evaluate() returns null for non-space-separated list', function () {
        $list = new SassList([new SassNumber(1.0), new SassNumber(2.0)], 'comma');

        expect($this->evaluator->evaluate($list, true))->toBeNull();
    });

    it('evaluate() collapses unary minus', function () {
        // [-] [5] — unary minus applied to 5
        $list = new SassList(
            [new SassString('-'), new SassNumber(
                5.0,
                null,
                false,
            )],
            'space',
        );

        $result = $this->evaluator->evaluate($list, false);

        expect($result)->toBeInstanceOf(SassNumber::class);

        if (! $result instanceof SassNumber) {
            throw new RuntimeException('Expected SassNumber result.');
        }

        expect((float) $result->value)->toBe(-5.0);
    });

    it('evaluate() collapses unary plus', function () {
        $list = new SassList(
            [new SassString('+'), new SassNumber(
                5.0,
                null,
                false,
            )],
            'space',
        );

        $result = $this->evaluator->evaluate($list, false);

        expect($result)->toBeInstanceOf(SassNumber::class);

        if (! $result instanceof SassNumber) {
            throw new RuntimeException('Expected SassNumber result.');
        }

        expect((float) $result->value)->toBe(5.0);
    });

    it('evaluate() computes simple arithmetic expression', function () {
        // 3 + 4 → 7
        $list = new SassList(
            [
                new SassNumber(
                    3.0,
                    null,
                    false,
                ),
                new SassString('+'),
                new SassNumber(
                    4.0,
                    null,
                    false,
                ),
            ],
            'space',
        );

        $result = $this->evaluator->evaluate($list, false);

        expect($result)->toBeInstanceOf(SassNumber::class);

        if (! $result instanceof SassNumber) {
            throw new RuntimeException('Expected SassNumber result.');
        }

        expect((float) $result->value)->toBe(7.0);
    });

    it('evaluate() returns null for strict lists with unsupported operators', function () {
        $list = new SassList(
            [
                new SassNumber(
                    3.0,
                    null,
                    false,
                ),
                new SassString('^'),
                new SassNumber(
                    4.0,
                    null,
                    false,
                ),
            ],
            'space',
        );

        expect($this->evaluator->evaluate($list, false))->toBeNull();
    });

    it('evaluate() collapses the remaining unary sign after folding segments', function () {
        // [-] [+] 2 + 2 → unary collapsing kicks in again after segment folding
        $list = new SassList(
            [
                new SassString('-'),
                new SassString('+'),
                new SassNumber(
                    2.0,
                    null,
                    false,
                ),
                new SassString('+'),
                new SassNumber(
                    2.0,
                    null,
                    false,
                ),
            ],
            'space',
        );

        $result = $this->evaluator->evaluate($list, false);

        expect($result)->toBeInstanceOf(SassNumber::class);

        if (! $result instanceof SassNumber) {
            throw new RuntimeException('Expected SassNumber result.');
        }

        expect((float) $result->value)->toBe(-4.0);
    });

    it(
        'evaluate() propagates non-finite numeric results through subsequent operators',
        function () {
            $inf = INF;
            $list = new SassList(
                [
                    new SassNumber(
                        -5.0,
                        null,
                        false,
                    ),
                    new SassString('%'),
                    new SassNumber(
                        $inf,
                        null,
                        false,
                    ),
                    new SassString('+'),
                    new SassNumber(
                        2.0,
                        null,
                        false,
                    ),
                ],
                'space',
            );

            $result = $this->evaluator->evaluate($list, false);

            expect($result)->toBeInstanceOf(SassNumber::class);

            /** @var SassNumber $result */
            expect($result->value)->toBeNan();
        },
    );

    it('leaves incompatible addition intact inside calculations', function () {
        $list = new SassList([
            new SassNumber(1, 'px'),
            new SassString('+'),
            new SassNumber(2, '%'),
        ]);

        expect($this->evaluator->evaluate($list, true, insideCalc: true))->toBeNull();
    });
});
