<?php

declare(strict_types=1);

use Bugo\SCSS\Nodes\ArgumentListNode;
use Bugo\SCSS\Nodes\AstNode;
use Bugo\SCSS\Nodes\NumberNode;
use Bugo\SCSS\Nodes\ReturnNode;
use Bugo\SCSS\Nodes\RootNode;
use Bugo\SCSS\Nodes\RuleNode;
use Bugo\SCSS\Nodes\StringNode;
use Bugo\SCSS\Runtime\Environment;
use Bugo\SCSS\Services\Evaluation\EvaluationOptions;
use Bugo\SCSS\Services\Evaluation\EvaluationStrategyInterface;
use Bugo\SCSS\Services\Evaluation\EvaluationStrategyRegistry;
use Bugo\SCSS\Services\Evaluation\RecursiveValueEvaluator;
use Bugo\SCSS\Services\Evaluation\Strategy\ArgumentListNodeStrategy;
use Bugo\SCSS\Services\Evaluation\Strategy\PassthroughNodeStrategy;
use Bugo\SCSS\Values\SassArgumentList;
use Bugo\SCSS\Values\SassNumber;
use Bugo\SCSS\Values\SassString;

describe('Evaluation strategy dispatch', function () {
    it(
        'rejects non-value syntax instead of returning it as an evaluated value',
        function (Closure $create) {
            $registry = new EvaluationStrategyRegistry([new PassthroughNodeStrategy()]);
            $node = $create();
            $env = new Environment();
            $options = EvaluationOptions::default();

            expect(fn() => $registry->evaluate($node, $env, $options))
                ->toThrow(
                    LogicException::class,
                    'No evaluation strategy registered for ' . $node::class . '.',
                );
            $number = new NumberNode(2);
            expect($registry->evaluate($number, $env, $options))->toEqual(new SassNumber(2));
        },
    )->with([
        [fn(): AstNode => new RootNode()],
        [fn(): AstNode => new RuleNode('.a')],
        [fn(): AstNode => new ReturnNode(new NumberNode(1))],
    ]);

    it('rejects evaluation when no strategy is registered', function () {
        $node = new NumberNode(1);

        expect(fn() => (new EvaluationStrategyRegistry([]))->evaluate(
            $node,
            new Environment(),
            EvaluationOptions::default(),
        ), )
            ->toThrow(
                LogicException::class,
                'No evaluation strategy registered for ' . NumberNode::class . '.',
            );
    });

    it('uses an injected strategy for nested positional and named arguments', function () {
        $strategy = new class implements EvaluationStrategyInterface {
            public function supports(AstNode $node): bool
            {
                return $node instanceof StringNode;
            }

            public function evaluate(
                AstNode $node,
                Environment $env,
                EvaluationOptions $options,
            ): SassString {
                /** @var StringNode $node */
                return new SassString($node->value, quoted: true);
            }
        };

        $evaluator = new RecursiveValueEvaluator();
        $evaluator->bind(new EvaluationStrategyRegistry([
            new ArgumentListNodeStrategy($evaluator),
            new PassthroughNodeStrategy(),
            $strategy,
        ]));

        $arguments = new ArgumentListNode(
            [new StringNode('first'), new NumberNode(2)],
            keywords: ['label' => new StringNode('second')],
        );

        expect($evaluator->evaluate($arguments, new Environment()))->toEqual(
            new SassArgumentList(
                [new SassString('first', quoted: true), new SassNumber(2)],
                keywords: ['label' => new SassString('second', quoted: true)],
            ),
        );
    });

    it(
        'caches the strategy while passing each node environment and options separately',
        function () {
            $first = new NumberNode(1);
            $second = new NumberNode(2);
            $firstResult = new SassNumber(3);
            $secondResult = new SassNumber(4);
            $firstEnv = new Environment();
            $secondEnv = new Environment();
            $default = EvaluationOptions::default();
            $options = $default->withSkipSlashArithmetic();
            $strategy = mock(EvaluationStrategyInterface::class);
            $strategy->shouldReceive('supports')->once()->with($first)->andReturnTrue();
            $strategy->shouldReceive('evaluate')->once()->with(
                $first,
                $firstEnv,
                $default,
            )->andReturn($firstResult);
            $strategy->shouldReceive('evaluate')->once()->with(
                $second,
                $secondEnv,
                $options,
            )->andReturn($secondResult);
            $registry = new EvaluationStrategyRegistry([$strategy]);

            expect($registry->evaluate($first, $firstEnv, $default))->toBe($firstResult);
            expect($registry->evaluate($second, $secondEnv, $options))->toBe($secondResult);
        },
    );

    it('uses the first matching strategy', function () {
        $node = new NumberNode(1);
        $result = new SassNumber(2);
        $first = mock(EvaluationStrategyInterface::class);
        $first->shouldReceive('supports')->once()->with($node)->andReturnTrue();
        $first->shouldReceive('evaluate')->once()->andReturn($result);
        $second = mock(EvaluationStrategyInterface::class);
        $second->shouldNotReceive('supports');
        $second->shouldNotReceive('evaluate');
        $registry = new EvaluationStrategyRegistry([$first, $second]);

        expect($registry->evaluate(
            $node,
            new Environment(),
            EvaluationOptions::default(),
        ), )->toBe($result);
    });

    it('propagates strategy errors and can reuse the same strategy afterward', function () {
        $node = new NumberNode(1);
        $result = new SassNumber(2);
        $env = new Environment();
        $options = EvaluationOptions::default();
        $error = new RuntimeException('Evaluation failed');
        $strategy = mock(EvaluationStrategyInterface::class);
        $strategy->shouldReceive('supports')->once()->with($node)->andReturnTrue();
        $strategy->shouldReceive('evaluate')->once()->with(
            $node,
            $env,
            $options,
        )->andThrow($error);
        $strategy->shouldReceive('evaluate')->once()->with(
            $node,
            $env,
            $options,
        )->andReturn($result);
        $registry = new EvaluationStrategyRegistry([$strategy]);

        expect(fn() => $registry->evaluate($node, $env, $options))
            ->toThrow(fn(RuntimeException $actual) => expect($actual)->toBe($error));
        expect($registry->evaluate($node, $env, $options))->toBe($result);
    });
});
