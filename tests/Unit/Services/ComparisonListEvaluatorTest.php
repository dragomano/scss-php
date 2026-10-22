<?php

declare(strict_types=1);

use Bugo\SCSS\Nodes\AstNode;
use Bugo\SCSS\Nodes\BooleanNode;
use Bugo\SCSS\Nodes\ListNode;
use Bugo\SCSS\Nodes\NumberNode;
use Bugo\SCSS\Nodes\StringNode;
use Bugo\SCSS\Output\ValueSerializer;
use Bugo\SCSS\Runtime\Environment;
use Bugo\SCSS\Services\AstValueEvaluatorInterface;
use Bugo\SCSS\Services\AstValueFormatterInterface;
use Bugo\SCSS\Services\ComparisonListEvaluator;
use Bugo\SCSS\Services\ValueComparator;
use Bugo\SCSS\Values\ValueFactory;

describe('ComparisonListEvaluator', function () {
    beforeEach(function () {
        $values = new class implements AstValueEvaluatorInterface {
            public function evaluate(AstNode $node, Environment $env): AstNode
            {
                return $node;
            }
        };

        $factory = new ValueFactory();

        $formatter = new class ($factory) implements AstValueFormatterInterface {
            public function __construct(private readonly ValueFactory $factory) {}

            public function format(AstNode $node, Environment $env): string
            {
                return (new ValueSerializer())->serialize($this->factory->fromAst($node));
            }
        };

        $comparator = new ValueComparator($factory, $formatter);

        $this->comparisons = new ComparisonListEvaluator(
            $comparator,
            $values,
            $values,
        );

        $this->env = new Environment();
    });

    it('returns null for malformed comparison lists', function () {
        $env = new Environment();

        expect($this->comparisons->evaluate(new ListNode([
            new StringNode('<'),
            new NumberNode(2.0),
        ], 'space'), $env))->toBeNull()
            ->and($this->comparisons->evaluate(new ListNode([
                new NumberNode(1.0),
                new NumberNode(2.0),
                new StringNode('<'),
            ], 'space'), $env))->toBeNull()
            ->and($this->comparisons->evaluate(new ListNode([
                new NumberNode(1.0),
                new StringNode('between'),
                new NumberNode(2.0),
            ], 'space'), $env))->toBeNull()
            ->and($this->comparisons->evaluate(new ListNode([
                new NumberNode(1.0),
                new StringNode('<'),
                new NumberNode(2.0),
            ], 'comma'), $env))->toBeNull();
    });

    it('compares scalar operands and continues chained comparisons', function () {
        $list = new ListNode(
            [
                new NumberNode(1),
                new StringNode('<'),
                new NumberNode(2),
                new StringNode('=='),
                new BooleanNode(true),
            ],
            'space',
        );

        expect($this->comparisons->evaluate($list, $this->env))->toEqual(new BooleanNode(true));
    });
});
