<?php

declare(strict_types=1);

namespace Bugo\SCSS\Handlers;

use Bugo\SCSS\Builtins\FunctionRegistry;
use Bugo\SCSS\Handlers\Block\DeferredChunkManager;
use Bugo\SCSS\Handlers\Block\MixinHandler;
use Bugo\SCSS\Handlers\Rule\ChildrenCompilationStep;
use Bugo\SCSS\Handlers\Rule\CompilationStepInterface;
use Bugo\SCSS\Handlers\Rule\NestedPropertyCheckStep;
use Bugo\SCSS\Handlers\Rule\OutputFormattingStep;
use Bugo\SCSS\Handlers\Rule\RuleCompilationContext;
use Bugo\SCSS\Handlers\Rule\SelectorResolutionStep;
use Bugo\SCSS\NodeDispatcherInterface;
use Bugo\SCSS\Nodes\IncludeNode;
use Bugo\SCSS\Nodes\ModuleVarDeclarationNode;
use Bugo\SCSS\Nodes\RuleNode;
use Bugo\SCSS\Nodes\SupportsNode;
use Bugo\SCSS\Nodes\VariableDeclarationNode;
use Bugo\SCSS\Runtime\AtRuleContextEntry;
use Bugo\SCSS\Runtime\TraversalContext;
use Bugo\SCSS\Services\AstValueEvaluatorInterface;
use Bugo\SCSS\Services\AtRootCompiler;
use Bugo\SCSS\Services\CallableParameterBinder;
use Bugo\SCSS\Services\CallArgumentResolver;
use Bugo\SCSS\Services\DiagnosticService;
use Bugo\SCSS\Services\ImportedCssQualifier;
use Bugo\SCSS\Services\Interpolation;
use Bugo\SCSS\Services\MetaModuleConfiguration;
use Bugo\SCSS\Services\Module;
use Bugo\SCSS\Services\ModuleVariableAssignerInterface;
use Bugo\SCSS\Services\Render;
use Bugo\SCSS\Services\Selector;
use Bugo\SCSS\Services\Text;
use Bugo\SCSS\Services\VariableAssignment;
use Bugo\SCSS\States\CallableDepth;
use Bugo\SCSS\Style;
use Closure;

use function implode;
use function str_starts_with;
use function strtolower;
use function trim;

final readonly class BlockNodeHandler
{
    private MixinHandler $mixin;

    /** @var list<CompilationStepInterface> */
    private array $compilationSteps;

    private OutputFormattingStep $outputFormattingStep;

    /** @param Closure(): CallableDepth $callableDepth */
    public function __construct(
        private NodeDispatcherInterface $dispatcher,
        private Style $style,
        CallableParameterBinder $parameterBinder,
        AstValueEvaluatorInterface $defaultValues,
        CallArgumentResolver $callArguments,
        FunctionRegistry $registry,
        private Module $module,
        Closure $callableDepth,
        private Render $render,
        private Selector $selector,
        private DeferredChunkManager $chunks,
        private ModuleVariableAssignerInterface $moduleVariableAssigner,
        DiagnosticService $diagnostics,
        Interpolation $interpolation,
        ImportedCssQualifier $importedCss,
        private Text $text,
        private AtRootCompiler $atRoot,
        private VariableAssignment $variables,
        MetaModuleConfiguration $moduleConfiguration,
        bool $dartSassCompatibility = false,
    ) {
        $this->mixin = new MixinHandler(
            $parameterBinder,
            $defaultValues,
            $callArguments,
            $registry,
            $this->module,
            $callableDepth,
            $this->selector,
            $this->chunks,
            $importedCss,
            $this->render,
            $moduleConfiguration,
            $dartSassCompatibility,
        );

        $this->compilationSteps = [
            new SelectorResolutionStep(
                $interpolation,
                $this->selector,
                $this->render,
                $diagnostics,
            ),
            new NestedPropertyCheckStep($this->chunks, $this->render),
            new ChildrenCompilationStep(
                $this->dispatcher,
                $this->render,
                $this->chunks,
                $dartSassCompatibility ? $this->atRoot : null,
            ),
        ];

        $this->outputFormattingStep = new OutputFormattingStep(
            $this->render,
            $this->selector,
            $this->chunks,
        );
    }

    public function handleInclude(IncludeNode $node, TraversalContext $ctx): string
    {
        return $this->mixin->handleInclude($node, $ctx);
    }

    public function handleRule(RuleNode $node, TraversalContext $ctx): string
    {
        $ctx->env->enterScope();

        if (str_starts_with(strtolower($node->selector), '@function --')) {
            $ctx->env->getCurrentScope()->setInsideCssFunctionBody(true);
        }

        $outputState = $this->render->outputState();

        $outputState->deferral->atRootStack[]        = [];
        $outputState->deferral->bubblingStack[]      = [];
        $outputState->deferral->currentRuleHasOutput = false;

        if ($outputState->deferral->atRootStyleRuleCount !== null) {
            $outputState->deferral->atRootStyleRuleCount++;
        }

        $ruleCtx = new RuleCompilationContext(
            node: $node,
            outerCtx: $ctx,
            prefix: $this->render->indentPrefix($ctx->indent),
            childCtx: new TraversalContext($ctx->env, $ctx->indent + 1),
        );

        try {
            foreach ($this->compilationSteps as $step) {
                $result = $step->execute($ruleCtx);

                if ($result !== null) {
                    return $result;
                }
            }

            return $this->outputFormattingStep->execute($ruleCtx);
        } finally {
            $ctx->env->exitScope();
        }
    }

    public function handleSupports(SupportsNode $node, TraversalContext $ctx): string
    {
        $output         = '';
        $prefix         = $this->render->indentPrefix($ctx->indent);
        $condition      = $this->text->resolveSupportsCondition(
            $node->condition,
            $ctx->env,
            $node,
        );
        $headerPosition = $this->render->savePosition();

        $this->render->appendChunk($output, $prefix . '@supports ' . $condition . ' {');

        $parentAtRuleStack = $ctx->env->getCurrentScope()->ruleExecutionState()->atRuleStack() ?? [];

        $currentAtRuleStack   = $parentAtRuleStack;
        $currentAtRuleStack[] = AtRuleContextEntry::supports(trim($condition));

        $outputState = $this->render->outputState();
        $outputState->deferral->atRuleStack[] = [];

        $ctx->env->enterScope();
        $ctx->env->getCurrentScope()->ruleExecutionState()->setAtRuleStack($currentAtRuleStack);

        $childCtx = new TraversalContext($ctx->env, $ctx->indent + 1);

        $hasContent = false;
        $bodyChunks = [];

        $collectMappings = $this->render->collectSourceMappings();

        try {
            foreach ($node->body as $child) {
                if ($child instanceof VariableDeclarationNode) {
                    $scope = $ctx->env->getCurrentScope();

                    $this->variables->assign(
                        $child->name,
                        $child->value,
                        $child->global ? $scope->getGlobalScope() : $scope,
                        $ctx->env,
                        $child->default,
                        $child->line,
                    );

                    continue;
                }

                if ($child instanceof ModuleVarDeclarationNode) {
                    $this->moduleVariableAssigner->assign($child, $ctx->env);

                    continue;
                }

                if ($collectMappings) {
                    $this->render->appendChunk($output, "\n");
                }

                $compiled = $this->render->trimAndAdjustState(
                    $this->dispatcher->compileWithContext($child, $childCtx),
                );

                if ($compiled === '') {
                    continue;
                }

                if ($collectMappings) {
                    $output .= $compiled;
                } else {
                    $bodyChunks[] = $compiled;
                }

                $hasContent = true;
            }
        } finally {
            $ctx->env->exitScope();
        }

        $outsideChunks = $this->atRoot->drainEscapes();

        if ($hasContent) {
            if (! $collectMappings) {
                $output .= "\n" . implode("\n", $bodyChunks);
            }

            $output = $this->render->trimTrailingNewlines($output);

            $this->render->appendChunk($output, "\n" . $prefix . '}');
        } else {
            if ($outsideChunks !== []) {
                $separator = $this->render->outputSeparator();
                $outside   = implode($separator, $outsideChunks);

                if ($this->style === Style::EXPANDED) {
                    return $outside . "\n";
                }

                return $outside;
            }

            $this->render->restorePosition($headerPosition);

            return '';
        }

        if ($outsideChunks !== []) {
            $separator = $this->render->outputSeparator();

            $output .= $separator . implode($separator, $outsideChunks);
        }

        if ($this->style === Style::EXPANDED) {
            if ($this->render->collectSourceMappings()) {
                $dummy = '';

                $this->render->appendChunk($dummy, "\n");
            }

            return $output . "\n";
        }

        return $output;
    }
}
