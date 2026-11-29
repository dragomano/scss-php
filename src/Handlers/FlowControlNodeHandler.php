<?php

declare(strict_types=1);

namespace Bugo\SCSS\Handlers;

use Bugo\SCSS\Handlers\Block\DeferredChunkManager;
use Bugo\SCSS\NodeDispatcherInterface;
use Bugo\SCSS\Nodes\AstNode;
use Bugo\SCSS\Nodes\CommentNode;
use Bugo\SCSS\Nodes\DeclarationNode;
use Bugo\SCSS\Nodes\EachNode;
use Bugo\SCSS\Nodes\ExtendNode;
use Bugo\SCSS\Nodes\ForNode;
use Bugo\SCSS\Nodes\IfNode;
use Bugo\SCSS\Nodes\RuleNode;
use Bugo\SCSS\Nodes\WhileNode;
use Bugo\SCSS\Runtime\TraversalContext;
use Bugo\SCSS\Selector\BubblingNodeNormalizer;
use Bugo\SCSS\Services\AstValueEvaluatorInterface;
use Bugo\SCSS\Services\Condition;
use Bugo\SCSS\Services\EachLoopBinderInterface;
use Bugo\SCSS\Services\LoopBoundary;
use Bugo\SCSS\Services\LoopIterator;
use Bugo\SCSS\Services\NestedPropertyParser;
use Bugo\SCSS\Services\Render;
use Bugo\SCSS\Services\VariableDeclarationApplierInterface;
use Bugo\SCSS\Utils\UnitConverter;
use Bugo\SCSS\Values\SassNumber;

use function round;
use function str_ends_with;

final readonly class FlowControlNodeHandler
{
    public function __construct(
        private NodeDispatcherInterface $dispatcher,
        private AstValueEvaluatorInterface $evaluation,
        private VariableDeclarationApplierInterface $variableDeclarationApplier,
        private Condition $condition,
        private EachLoopBinderInterface $eachLoopBinder,
        private Render $render,
        private LoopIterator $loopIterator,
        private DeferredChunkManager $chunks,
    ) {}

    public function handleIf(IfNode $node, TraversalContext $ctx): string
    {
        $output = '';
        $first  = true;
        $branch = null;

        if ($this->condition->evaluate($node->condition, $ctx->env, $node->line, $node)) {
            $branch = $node->body;
        } else {
            foreach ($node->elseIfBranches as $elseIfBranch) {
                $condition = $elseIfBranch->condition;
                $body      = $elseIfBranch->body;

                if ($this->condition->evaluate(
                    $condition,
                    $ctx->env,
                    $elseIfBranch->line,
                    $elseIfBranch,
                )) {
                    $branch = $body;

                    break;
                }
            }

            $branch ??= $node->elseBody;
        }

        $ctx->env->enterScope();

        try {
            $ctx->env->getCurrentScope()->markAsFlowControlScope();

            $bodyCtx = new TraversalContext($ctx->env, $ctx->indent);

            $this->compileBody($branch, $bodyCtx, $output, $first);
        } finally {
            $ctx->env->exitScope();
        }

        return $output;
    }

    public function handleEach(EachNode $node, TraversalContext $ctx): string
    {
        $output = '';
        $first  = true;

        $iterableValue = $this->evaluation->evaluate($node->list, $ctx->env);
        $items         = $this->eachLoopBinder->items($iterableValue);

        $ctx->env->enterScope();

        try {
            $ctx->env->getCurrentScope()->markAsFlowControlScope();

            $bodyCtx = new TraversalContext($ctx->env, $ctx->indent);

            foreach ($items as $item) {
                $this->eachLoopBinder->assign($node->variables, $item, $ctx->env);

                $this->compileBody($node->body, $bodyCtx, $output, $first);
            }
        } finally {
            $ctx->env->exitScope();
        }

        return $output;
    }

    public function handleFor(ForNode $node, TraversalContext $ctx): string
    {
        $output = '';
        $first  = true;
        $format = $this->render->formatLoopBoundary(...);

        $fromValue = LoopBoundary::requireNumber(
            $this->evaluation->evaluate($node->from, $ctx->env),
            $format,
        );

        $toValue = LoopBoundary::requireNumber(
            $this->evaluation->evaluate($node->to, $ctx->env),
            $format,
        );

        $unit = $fromValue->unit;
        $from = (int) $fromValue->value;

        $to = (int) round(UnitConverter::convert(
            (float) $toValue->value,
            $toValue->unit,
            $unit,
        ));

        $ctx->env->enterScope();

        try {
            $ctx->env->getCurrentScope()->markAsFlowControlScope();

            $bodyCtx = new TraversalContext($ctx->env, $ctx->indent);

            $this->loopIterator->forLoop(
                $from,
                $to,
                $node->inclusive,
                function (int $i) use ($node, $unit, $ctx, $bodyCtx, &$output, &$first) {
                    $ctx->env->getCurrentScope()->setVariable(
                        $node->variable,
                        new SassNumber($i, $unit),
                    );

                    $this->compileBody(
                        $node->body,
                        $bodyCtx,
                        $output,
                        $first,
                    );

                    return true;
                },
            );
        } finally {
            $ctx->env->exitScope();
        }

        return $output;
    }

    public function handleWhile(WhileNode $node, TraversalContext $ctx): string
    {
        $output = '';
        $first  = true;

        $ctx->env->enterScope();

        try {
            $ctx->env->getCurrentScope()->markAsFlowControlScope();

            $bodyCtx = new TraversalContext($ctx->env, $ctx->indent);

            $this->loopIterator->whileLoop(
                fn(): bool => $this->condition->evaluate(
                    $node->condition,
                    $ctx->env,
                    $node->line,
                    $node,
                ),
                function () use ($node, $bodyCtx, &$output, &$first): bool {
                    $this->compileBody(
                        $node->body,
                        $bodyCtx,
                        $output,
                        $first,
                    );

                    return true;
                },
            );
        } finally {
            $ctx->env->exitScope();
        }

        return $output;
    }

    /**
     * @param array<int, AstNode> $body
     */
    private function compileBody(
        array $body,
        TraversalContext $ctx,
        string &$output,
        bool &$first,
    ): void {
        $ruleState        = $ctx->env->getCurrentScope()->ruleExecutionState();
        $previousGuardSet = $ruleState->declarationsAreGuarded();

        $ruleState->setDeclarationGuard(true);

        try {
            foreach ($body as $child) {
                if ($this->variableDeclarationApplier->apply($child, $ctx->env)) {
                    continue;
                }

                if ($child instanceof ExtendNode) {
                    continue;
                }

                if (BubblingNodeNormalizer::isBubbling($child)) {
                    $this->chunks->appendIncludeBubblingChunk($output, $first, $child, $ctx);

                    continue;
                }

                if ($child instanceof RuleNode) {
                    $parentSelector = $ruleState->parentSelector();

                    if (
                        $parentSelector !== null
                        && $parentSelector !== ''
                        && ! $ruleState->atRootExcludesRule()
                    ) {
                        $childSelector   = $this->chunks->resolveRuleSelector($child, $ctx);
                        $isPropertyBlock = NestedPropertyParser::parse($childSelector) !== null;

                        if (! $isPropertyBlock) {
                            $dummyOutput = '';

                            $this->chunks->appendIncludedRuleChunk(
                                $dummyOutput,
                                $first,
                                $child,
                                $ctx,
                            );

                            continue;
                        }
                    }
                }

                $collectMappings = $this->render->collectSourceMappings();

                $saved = $collectMappings
                    && ! $child instanceof DeclarationNode
                    && ! $child instanceof CommentNode
                        ? $this->render->savePosition()
                        : null;

                $mappedChunk = null;

                try {
                    $compiled = $this->dispatcher->compileWithContext($child, $ctx);

                    if ($saved !== null) {
                        $mappedChunk = $this->render->createDeferredChunk($compiled, $saved);
                    }
                } finally {
                    if ($saved !== null) {
                        $this->render->restorePosition($saved);
                    }
                }

                if ($compiled === '') {
                    continue;
                }

                if (! $first && ! str_ends_with($output, "\n")) {
                    $this->render->appendChunk($output, "\n");
                }

                if ($mappedChunk !== null) {
                    $this->render->appendDeferredChunk($output, $mappedChunk);
                } elseif ($collectMappings) {
                    $this->render->appendChunk($output, $compiled, $child);
                } else {
                    $output .= $compiled;
                }

                $first   = false;
            }
        } finally {
            $ruleState->setDeclarationGuard($previousGuardSet);
        }
    }
}
