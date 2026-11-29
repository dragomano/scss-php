<?php

declare(strict_types=1);

namespace Bugo\SCSS\Services;

use Bugo\SCSS\Exceptions\FunctionReturnValueException;
use Bugo\SCSS\Nodes\AstNode;
use Bugo\SCSS\Nodes\DebugNode;
use Bugo\SCSS\Nodes\EachNode;
use Bugo\SCSS\Nodes\ErrorNode;
use Bugo\SCSS\Nodes\ForNode;
use Bugo\SCSS\Nodes\IfNode;
use Bugo\SCSS\Nodes\ReturnNode;
use Bugo\SCSS\Nodes\WarnNode;
use Bugo\SCSS\Nodes\WhileNode;
use Bugo\SCSS\Runtime\CallableDefinition;
use Bugo\SCSS\Runtime\Environment;
use Bugo\SCSS\States\CallableDepth;
use Bugo\SCSS\Values\SassNumber;
use Bugo\SCSS\Values\SassValue;
use Closure;

final readonly class UserFunctionExecutor
{
    /** @param Closure(): CallableDepth $callableDepth */
    public function __construct(
        private Closure $callableDepth,
        private Condition $condition,
        private CallableParameterBinder $parameterBinder,
        private AstValueEvaluatorInterface $valueEvaluator,
        private VariableDeclarationApplierInterface $variableDeclarationApplier,
        private EachLoopBinderInterface $eachLoopBinder,
        private AstValueEvaluatorInterface $slashDivisionValueEvaluator,
        private DiagnosticDirectiveHandlerInterface $diagnosticHandler,
        private LoopIterator $loopIterator,
    ) {}

    /**
     * @param array<int, SassValue> $positional
     * @param array<array-key, SassValue> $named
     */
    public function executeDefinition(
        string $name,
        CallableDefinition $function,
        array $positional,
        array $named,
        Environment $env,
        string $restSeparator = 'comma',
    ): SassValue {
        $depth = ($this->callableDepth)();
        $depth->enter('@function');

        try {
            return $this->runInCallableScope(
                $name,
                $function,
                $positional,
                $named,
                $env,
                $restSeparator,
            );
        } finally {
            $depth->leave();
        }
    }

    /**
     * @param array<int, SassValue> $positional
     * @param array<array-key, SassValue> $named
     */
    private function runInCallableScope(
        string $name,
        CallableDefinition $function,
        array $positional,
        array $named,
        Environment $env,
        string $restSeparator,
    ): SassValue {
        $callScope = $env->getCurrentScope();

        $env->enterScope($function->closureScope, $function->importDirectory);
        $env->getCurrentScope()->markAsCallableBody();

        $currentScope   = $env->getCurrentScope();
        $parentSelector = $callScope->ruleExecutionState()->parentSelector();

        if ($parentSelector !== null) {
            $currentScope->ruleExecutionState()->setParentSelector($parentSelector);
        }

        try {
            $rest = $this->parameterBinder->bind(
                $function->arguments,
                $positional,
                $named,
                $currentScope,
                fn(AstNode $defaultValue): SassValue => $this->valueEvaluator->evaluate(
                    $defaultValue,
                    $env,
                ),
                $restSeparator,
            );

            $result = $this->runStatements($function->body, $env);

            if ($result === null) {
                throw new FunctionReturnValueException($name);
            }

            $env->keywordAccess->requireUsed($rest);

            return $result;
        } finally {
            $env->exitScope();
        }
    }

    /**
     * @param array<int, AstNode> $statements
     */
    private function runStatements(array $statements, Environment $env): ?SassValue
    {
        foreach ($statements as $statement) {
            if ($this->variableDeclarationApplier->apply($statement, $env)) {
                continue;
            }

            if ($statement instanceof EachNode) {
                $iterableValue = $this->valueEvaluator->evaluate($statement->list, $env);
                $items         = $this->eachLoopBinder->items($iterableValue);

                $env->enterScope();

                try {
                    $env->getCurrentScope()->markAsFlowControlScope();

                    foreach ($items as $item) {
                        $this->eachLoopBinder->assign($statement->variables, $item, $env);

                        $result = $this->runStatements($statement->body, $env);

                        if ($result !== null) {
                            return $result;
                        }
                    }
                } finally {
                    $env->exitScope();
                }

                continue;
            }

            if ($statement instanceof ForNode) {
                $fromValue = $this->loopBoundary(
                    $this->valueEvaluator->evaluate($statement->from, $env),
                );

                $toValue = $this->loopBoundary(
                    $this->valueEvaluator->evaluate($statement->to, $env),
                );

                $unit   = $fromValue->unit;
                $from   = (int) $fromValue->value;
                $to     = (int) $toValue->value;
                $result = null;

                $env->enterScope();

                try {
                    $env->getCurrentScope()->markAsFlowControlScope();

                    $this->loopIterator->forLoop(
                        $from,
                        $to,
                        $statement->inclusive,
                        function (int $i) use ($statement, $unit, $env, &$result) {
                            $env->getCurrentScope()->setVariable(
                                $statement->variable,
                                new SassNumber($i, $unit),
                            );

                            $result = $this->runStatements($statement->body, $env);

                            return $result === null;
                        },
                    );
                } finally {
                    $env->exitScope();
                }

                if ($result !== null) {
                    return $result;
                }

                continue;
            }

            if ($statement instanceof ReturnNode) {
                return $this->slashDivisionValueEvaluator->evaluate($statement->value, $env);
            }

            if ($statement instanceof DebugNode) {
                $this->diagnosticHandler->handle(
                    DiagnosticType::DEBUG,
                    $statement->message,
                    $env,
                    $statement,
                );

                continue;
            }

            if ($statement instanceof WarnNode) {
                $this->diagnosticHandler->handle(
                    DiagnosticType::WARNING,
                    $statement->message,
                    $env,
                    $statement,
                );

                continue;
            }

            if ($statement instanceof ErrorNode) {
                $this->diagnosticHandler->handle(
                    DiagnosticType::ERROR,
                    $statement->message,
                    $env,
                    $statement,
                );
            }

            if ($statement instanceof WhileNode) {
                $result = null;

                $env->enterScope();

                try {
                    $env->getCurrentScope()->markAsFlowControlScope();

                    $this->loopIterator->whileLoop(
                        fn(): bool => $this->condition->evaluate(
                            $statement->condition,
                            $env,
                            origin: $statement,
                        ),
                        function () use ($statement, $env, &$result): bool {
                            $result = $this->runStatements($statement->body, $env);

                            return $result === null;
                        },
                    );
                } finally {
                    $env->exitScope();
                }

                if ($result !== null) {
                    return $result;
                }

                continue;
            }

            if ($statement instanceof IfNode) {
                if ($this->condition->evaluate(
                    $statement->condition,
                    $env,
                    origin: $statement,
                )) {
                    $result = $this->runIfBody($statement->body, $env);

                    if ($result !== null) {
                        return $result;
                    }

                    continue;
                }

                $executedElseIf = false;

                foreach ($statement->elseIfBranches as $branch) {
                    $condition = $branch->condition;
                    $body      = $branch->body;

                    if ($this->condition->evaluate($condition, $env, origin: $branch)) {
                        $executedElseIf = true;

                        $result = $this->runIfBody($body, $env);

                        if ($result !== null) {
                            return $result;
                        }

                        break;
                    }
                }

                if ($executedElseIf) {
                    continue;
                }

                $result = $this->runIfBody($statement->elseBody, $env);

                if ($result !== null) {
                    return $result;
                }
            }
        }

        return null;
    }

    /**
     * @param array<int, AstNode> $body
     */
    private function runIfBody(array $body, Environment $env): ?SassValue
    {
        $env->enterScope();

        try {
            $env->getCurrentScope()->markAsFlowControlScope();

            return $this->runStatements($body, $env);
        } finally {
            $env->exitScope();
        }
    }

    private function loopBoundary(SassValue $value): SassNumber
    {
        return $value instanceof SassNumber ? $value : new SassNumber(0);
    }
}
