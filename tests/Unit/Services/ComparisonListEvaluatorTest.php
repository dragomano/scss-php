<?php

declare(strict_types=1);

use Bugo\SCSS\Runtime\Environment;
use Bugo\SCSS\Services\ArithmeticEvaluator;
use Bugo\SCSS\Services\ComparisonListEvaluator;
use Bugo\SCSS\Services\Evaluation\ValueEvaluatorInterface;
use Bugo\SCSS\Services\SlashDivisionEvaluator;
use Bugo\SCSS\Services\ValueComparator;
use Bugo\SCSS\Values\SassBoolean;
use Bugo\SCSS\Values\SassList;
use Bugo\SCSS\Values\SassNumber;
use Bugo\SCSS\Values\SassString;

describe('ComparisonListEvaluator', function () {
    beforeEach(function () {
        $arithmetic = new ArithmeticEvaluator();
        $this->comparisons = new ComparisonListEvaluator(
            new ValueComparator(),
            $arithmetic,
            new SlashDivisionEvaluator(mock(ValueEvaluatorInterface::class)),
        );

        $this->env = new Environment();
    });

    it('returns null for malformed comparison lists', function () {
        $env = new Environment();

        expect($this->comparisons->evaluate(new SassList([
            new SassString('<'),
            new SassNumber(2.0),
        ], 'space'), $env))->toBeNull()
            ->and($this->comparisons->evaluate(new SassList([
                new SassNumber(1.0),
                new SassNumber(2.0),
                new SassString('<'),
            ], 'space'), $env))->toBeNull()
            ->and($this->comparisons->evaluate(new SassList([
                new SassNumber(1.0),
                new SassString('between'),
                new SassNumber(2.0),
            ], 'space'), $env))->toBeNull()
            ->and($this->comparisons->evaluate(new SassList([
                new SassNumber(1.0),
                new SassString('<'),
                new SassNumber(2.0),
            ], 'comma'), $env))->toBeNull();
    });

    it('compares scalar operands and continues chained comparisons', function () {
        $list = new SassList(
            [
                new SassNumber(1),
                new SassString('<'),
                new SassNumber(2),
                new SassString('=='),
                SassBoolean::fromBool(true),
            ],
            'space',
        );

        expect($this->comparisons->evaluate($list, $this->env))->toEqual(
            SassBoolean::fromBool(true),
        );
    });
});
