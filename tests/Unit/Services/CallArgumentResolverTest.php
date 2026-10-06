<?php

declare(strict_types=1);

use Bugo\SCSS\ExpressionParserInterface;
use Bugo\SCSS\Nodes\AstNode;
use Bugo\SCSS\Nodes\FunctionNode;
use Bugo\SCSS\Nodes\ListNode;
use Bugo\SCSS\Nodes\NamedArgumentNode;
use Bugo\SCSS\Nodes\NumberNode;
use Bugo\SCSS\Nodes\SpreadArgumentNode;
use Bugo\SCSS\Nodes\StringNode;
use Bugo\SCSS\Parser\ParseOptions;
use Bugo\SCSS\Runtime\Environment;
use Bugo\SCSS\Services\AstValueEvaluatorInterface;
use Bugo\SCSS\Services\CalculationArgumentNormalizer;
use Bugo\SCSS\Services\CallArgumentResolver;
use Bugo\SCSS\Services\CssArgumentEvaluator;
use Tests\Support\RuntimeFactory;

describe('CallArgumentResolver', function () {
    beforeEach(function () {
        $runtime = RuntimeFactory::createRuntime();

        $this->env      = new Environment();
        $this->resolver = $runtime->evaluation();
        $this->cssArg   = new CssArgumentEvaluator($this->resolver, new CalculationArgumentNormalizer());
        $this->evaluate = fn($node, $env) => $node;
    });

    it('returns an empty list when the content expression is not a function', function () {
        $resolver = new CallArgumentResolver(
            new class implements ExpressionParserInterface {
                public function parseInlineExpression(string $expr, ParseOptions $options = new ParseOptions()): AstNode
                {
                    return new StringNode($expr);
                }
            },
            $this->cssArg,
            new class ($this->evaluate) implements AstValueEvaluatorInterface {
                public function __construct(private readonly Closure $evaluate) {}

                public function evaluate(AstNode $node, Environment $env): AstNode
                {
                    return ($this->evaluate)($node, $env);
                }
            },
        );

        expect($resolver->parseContentCallArguments('(1, 2)'))->toBe([]);
    });

    it('returns an empty list when the content expression has an unexpected function name', function () {
        $resolver = new CallArgumentResolver(
            new class implements ExpressionParserInterface {
                public function parseInlineExpression(string $expr, ParseOptions $options = new ParseOptions()): AstNode
                {
                    return new FunctionNode('unexpected');
                }
            },
            $this->cssArg,
            new class ($this->evaluate) implements AstValueEvaluatorInterface {
                public function __construct(private readonly Closure $evaluate) {}

                public function evaluate(AstNode $node, Environment $env): AstNode
                {
                    return ($this->evaluate)($node, $env);
                }
            },
        );

        expect($resolver->parseContentCallArguments('(1, 2)'))->toBe([]);
    });


    it('collects named values from expanded spread call arguments', function () {
        $resolved = $this->resolver->resolveCallArguments([
            new SpreadArgumentNode(new ListNode([
                new NumberNode(1),
                new NamedArgumentNode('color', new StringNode('red')),
            ])),
        ], $this->env);

        $positional = $resolved->positional;
        $named      = $resolved->named;

        expect($positional)->toHaveCount(1)
            ->and($positional[0])->toBeInstanceOf(NumberNode::class)
            ->and($positional[0]->value)->toBe(1)
            ->and($named)->toHaveKey('color')
            ->and($named['color'])->toBeInstanceOf(StringNode::class)
            ->and($named['color']->value)->toBe('red');
    });
});
