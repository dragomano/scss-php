<?php

declare(strict_types=1);

use Bugo\SCSS\Nodes\AstNode;
use Bugo\SCSS\Nodes\NumberNode;
use Bugo\SCSS\Output\ValueSerializer;
use Bugo\SCSS\Parser;
use Bugo\SCSS\Runtime\Environment;
use Bugo\SCSS\Services\AstValueEvaluatorInterface;
use Bugo\SCSS\Services\AstValueFormatterInterface;
use Bugo\SCSS\Services\Condition;
use Bugo\SCSS\Services\Interpolation;
use Bugo\SCSS\Services\Text;
use Bugo\SCSS\Services\ValueComparator;
use Bugo\SCSS\States\ConditionCacheState;
use Bugo\SCSS\Values\ValueFactory;

describe('Condition cache isolation', function () {
    beforeEach(function () {
        $this->cache = new ConditionCacheState();

        $factory = new ValueFactory();

        $values = new class implements AstValueEvaluatorInterface {
            public function evaluate(AstNode $node, Environment $env): AstNode
            {
                return $node;
            }
        };

        $formatter = new class ($factory) implements AstValueFormatterInterface {
            public function __construct(private readonly ValueFactory $factory) {}

            public function format(AstNode $node, Environment $env): string
            {
                return (new ValueSerializer())->serialize($this->factory->fromAst($node));
            }
        };

        $parser = new Parser();

        $this->condition = new Condition(
            fn(): ConditionCacheState => $this->cache,
            $parser,
            new Text($parser, $values, $formatter, new Interpolation($parser, $values, $formatter)),
            $values,
            new ValueComparator($factory, $formatter),
        );

        $this->env = new Environment();
    });

    it('evaluates conditions with explicit collaborators and no compiler context', function () {
        expect($this->condition->evaluate('true and 1 < 2', $this->env))->toBeTrue()
            ->and($this->condition->evaluate('3 > 2', $this->env))->toBeTrue();
    });

    it('uses the active parsed and literal caches and restores the previous ones', function () {
        expect($this->condition->evaluate('1 < 2', $this->env))->toBeTrue();

        $outer       = $this->cache;
        $outerParsed = $outer->parsed;

        $this->cache = new ConditionCacheState();
        $this->cache->literalValue['1'] = new NumberNode(3);

        expect($this->condition->evaluate('1 < 2', $this->env))->toBeFalse()
            ->and($outer->parsed)->toBe($outerParsed)
            ->and($outer->literalValue['1'])->toEqual(new NumberNode(1));

        $inner = $this->cache;

        $this->cache = $outer;

        expect($this->condition->evaluate('1 < 2', $this->env))->toBeTrue()
            ->and($inner->literalValue['1'])->toEqual(new NumberNode(3));
    });

    it('resolves operator splits from the active cache on every operation', function () {
        expect($this->condition->splitTopLevelByOperator('a and b', 'and'))->toBe(['a', 'b']);

        $outer = $this->cache;

        $this->cache = new ConditionCacheState();
        $this->cache->split["and\0a and b"] = ['inner'];

        expect($this->condition->splitTopLevelByOperator('a and b', 'and'))->toBe(['inner']);

        $this->cache = $outer;

        expect($this->condition->splitTopLevelByOperator('a and b', 'and'))->toBe(['a', 'b']);
    });

    it('uses comparison entries from the active cache', function () {
        $outer = $this->cache;

        $this->cache = new ConditionCacheState();
        $this->cache->comparison['1 < 2'] = ['2', '<', '1'];

        expect($this->condition->evaluate('1 < 2', $this->env))->toBeFalse()
            ->and($outer->comparison)->toBe([]);

        $this->cache = $outer;

        expect($this->condition->evaluate('1 < 2', $this->env))->toBeTrue();
    });
});
