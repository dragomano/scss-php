<?php

declare(strict_types=1);

namespace Bugo\SCSS\Services;

use Bugo\SCSS\Nodes\ArgumentNode;
use Bugo\SCSS\Nodes\AstNode;
use Bugo\SCSS\Runtime\Environment;
use Bugo\SCSS\Runtime\ResolvedCallArguments;
use Bugo\SCSS\Runtime\Scope;
use Bugo\SCSS\Services\Evaluation\EvaluationOptions;
use Bugo\SCSS\Services\Evaluation\ValueEvaluatorInterface;

final readonly class Evaluator implements AstValueEvaluatorInterface, ValueEvaluatorInterface
{
    public function __construct(
        private Condition $condition,
        private UserFunctionExecutor $userFunction,
        private VariableDeclarationApplierInterface $variableDeclarationApplier,
        private EachLoopBinderInterface $eachLoopBinder,
        private CallArgumentResolver $callArguments,
        private ValueEvaluatorInterface $registry,
    ) {}

    public function evaluateValue(AstNode $node, Environment $env, ?EvaluationOptions $options = null): AstNode
    {
        return $this->registry->evaluate(
            $node,
            $env,
            $options ?? EvaluationOptions::default(),
        );
    }

    public function evaluate(AstNode $node, Environment $env, ?EvaluationOptions $options = null): AstNode
    {
        return $this->evaluateValue($node, $env, options: $options);
    }

    public function applyVariableDeclaration(AstNode $node, Environment $env): bool
    {
        return $this->variableDeclarationApplier->apply($node, $env);
    }

    public function evaluateFunctionCondition(string $condition, Environment $env, ?int $line = null): bool
    {
        return $this->condition->evaluate($condition, $env, $line);
    }

    /**
     * @return array<int, AstNode>
     */
    public function eachIterableItems(AstNode $value): array
    {
        return $this->eachLoopBinder->items($value);
    }

    /**
     * @param array<int, string> $variables
     */
    public function assignEachVariables(array $variables, AstNode $item, Environment $env): void
    {
        $this->eachLoopBinder->assign($variables, $item, $env);
    }

    /**
     * @return array<int, AstNode>
     */
    public function parseContentCallArguments(string $prelude): array
    {
        return $this->callArguments->parseContentCallArguments($prelude);
    }

    /**
     * @param array<int, AstNode> $arguments
     */
    public function resolveCallArguments(array $arguments, Environment $env): ResolvedCallArguments
    {
        return $this->callArguments->resolveCallArguments($arguments, $env);
    }

    /**
     * @param array<int, ArgumentNode> $parameters
     * @param array<int, AstNode> $resolvedPositional
     * @param array<string, AstNode> $resolvedNamed
     */
    public function bindParametersToCurrentScope(
        array $parameters,
        array $resolvedPositional,
        array $resolvedNamed,
        Scope $scope,
        Environment $env,
        string $restSeparator = 'comma',
    ): void {
        $this->userFunction->bindParametersToCurrentScope(
            $parameters,
            $resolvedPositional,
            $resolvedNamed,
            $scope,
            $env,
            $restSeparator,
        );
    }

    /**
     * @param array<int, AstNode> $arguments
     * @return array<int, AstNode>
     */
    public function expandCallArguments(array $arguments, Environment $env): array
    {
        return $this->callArguments->expandCallArguments($arguments, $env);
    }

}
