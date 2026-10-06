<?php

declare(strict_types=1);

namespace Bugo\SCSS;

use Bugo\SCSS\Builtins\Color\Conversion\HexColorConverter;
use Bugo\SCSS\Handlers\AtRuleNodeHandler;
use Bugo\SCSS\Handlers\Block\DeferredChunkManager;
use Bugo\SCSS\Handlers\BlockNodeHandler;
use Bugo\SCSS\Handlers\CommentNodeHandler;
use Bugo\SCSS\Handlers\DeclarationNodeHandler;
use Bugo\SCSS\Handlers\DefinitionNodeHandler;
use Bugo\SCSS\Handlers\DiagnosticNodeHandler;
use Bugo\SCSS\Handlers\FlowControlNodeHandler;
use Bugo\SCSS\Handlers\ModuleNodeHandler;
use Bugo\SCSS\Handlers\RootNodeHandler;
use Bugo\SCSS\Nodes\AstNode;
use Bugo\SCSS\Nodes\ListNode;
use Bugo\SCSS\Nodes\RootNode;
use Bugo\SCSS\Nodes\StringNode;
use Bugo\SCSS\Runtime\Environment;
use Bugo\SCSS\Selector\SelectorTokenizer;
use Bugo\SCSS\Services\ArithmeticEvaluator;
use Bugo\SCSS\Services\ArithmeticListEvaluator;
use Bugo\SCSS\Services\AstValueFormatter;
use Bugo\SCSS\Services\CalculationArgumentNormalizer;
use Bugo\SCSS\Services\CalculationEvaluator;
use Bugo\SCSS\Services\CallableParameterBinder;
use Bugo\SCSS\Services\CallArgumentResolver;
use Bugo\SCSS\Services\ComparisonListEvaluator;
use Bugo\SCSS\Services\CompilerFrontend;
use Bugo\SCSS\Services\Condition;
use Bugo\SCSS\Services\ConditionalEvaluator;
use Bugo\SCSS\Services\CssArgumentEvaluator;
use Bugo\SCSS\Services\DiagnosticDirectiveHandler;
use Bugo\SCSS\Services\DiagnosticMessageEvaluator;
use Bugo\SCSS\Services\DiagnosticService;
use Bugo\SCSS\Services\EachLoopBinder;
use Bugo\SCSS\Services\Evaluation\EvaluationOptions;
use Bugo\SCSS\Services\Evaluation\EvaluationStrategyRegistry;
use Bugo\SCSS\Services\Evaluation\RecursiveValueEvaluator;
use Bugo\SCSS\Services\Evaluation\Strategy\ArgumentListNodeStrategy;
use Bugo\SCSS\Services\Evaluation\Strategy\DeprecatedExpressionStrategy;
use Bugo\SCSS\Services\Evaluation\Strategy\FunctionNodeStrategy;
use Bugo\SCSS\Services\Evaluation\Strategy\ListNodeStrategy;
use Bugo\SCSS\Services\Evaluation\Strategy\MapNodeStrategy;
use Bugo\SCSS\Services\Evaluation\Strategy\NamedArgumentNodeStrategy;
use Bugo\SCSS\Services\Evaluation\Strategy\PassthroughNodeStrategy;
use Bugo\SCSS\Services\Evaluation\Strategy\StringNodeStrategy;
use Bugo\SCSS\Services\Evaluation\Strategy\VariableReferenceStrategy;
use Bugo\SCSS\Services\Evaluator;
use Bugo\SCSS\Services\ExtendsGraphResolver;
use Bugo\SCSS\Services\ExtendsResolver;
use Bugo\SCSS\Services\FunctionCallEvaluator;
use Bugo\SCSS\Services\FunctionConditionEvaluator;
use Bugo\SCSS\Services\LoopIterator;
use Bugo\SCSS\Services\Module;
use Bugo\SCSS\Services\ModuleVariableAssigner;
use Bugo\SCSS\Services\ModuleVariableAssignerInterface;
use Bugo\SCSS\Services\PlainCssRenderer;
use Bugo\SCSS\Services\Render;
use Bugo\SCSS\Services\Selector;
use Bugo\SCSS\Services\SlashDivisionEvaluator;
use Bugo\SCSS\Services\StringConcatenationEvaluator;
use Bugo\SCSS\Services\Text;
use Bugo\SCSS\Services\UserFunctionExecutor;
use Bugo\SCSS\Services\VariableDeclarationApplier;
use Bugo\SCSS\Services\VariableResolver;
use Bugo\SCSS\States\ConditionCacheState;
use Bugo\SCSS\Values\NamedColorCompressor;
use Psr\Log\LoggerInterface;

final class CompilerRuntimeFactory
{
    private readonly CompilerFrontend $frontend;

    private readonly RecursiveValueEvaluator $recursiveEvaluation;

    private readonly AstValueFormatter $valueFormatter;

    private readonly VariableResolver $variables;

    private readonly CalculationArgumentNormalizer $calculationArgumentNormalizer;

    private readonly CompilerDispatcher $dispatcher;

    private readonly ArithmeticEvaluator $arithmetic;

    private readonly ArithmeticListEvaluator $arithmeticLists;

    private readonly SlashDivisionEvaluator $slashDivision;

    private readonly NamedColorCompressor $colors;

    private readonly DiagnosticDirectiveHandler $diagnosticDirectives;

    private ?DiagnosticService $diagnostics = null;

    private ?Condition $condition = null;

    private readonly Evaluator $evaluation;

    private ?ExtendsResolver $extends = null;

    private readonly Module $module;

    private ?Render $render = null;

    private ?Selector $selector = null;

    private ?SelectorTokenizer $selectorTokenizer = null;

    private ?Text $text = null;

    private ?DeferredChunkManager $deferredChunks = null;

    private ?PlainCssRenderer $plainCssRenderer = null;

    public static function create(
        CompilerContext $ctx,
        CompilerOptions $options,
        LoaderInterface $loader,
        StylesheetParserInterface&ExpressionParserInterface $parser,
        LoggerInterface $logger,
    ): CompilerRuntime {
        $factory      = new self($ctx, $options, $loader, $parser, $logger);
        $extendsGraph = $factory->createExtendsGraphResolver();
        $comment      = $factory->createCommentHandler();
        $atRule       = $factory->createAtRuleHandler();
        $block        = $factory->createBlockHandler();
        $declaration  = $factory->createDeclarationHandler();
        $definition   = $factory->createDefinitionHandler();
        $diagnostic   = $factory->createDiagnosticHandler();
        $flow         = $factory->createFlowHandler();
        $moduleLoad   = $factory->createModuleNodeHandler();
        $root         = $factory->createRootHandler();

        $factory->dispatcher->setVisitor(new CompilerVisitor(
            $root,
            $block,
            $declaration,
            $flow,
            $atRule,
            $moduleLoad,
            $diagnostic,
            $comment,
            $definition,
        ));

        return new CompilerRuntime(
            $factory->frontend,
            $factory->dispatcher,
            $factory->module,
            $factory->evaluation,
            $factory->condition(),
            $factory->extends(),
            $extendsGraph,
            $factory->selector(),
            $factory->text(),
            $factory->render(),
            $factory->plainCssRenderer(),
            $factory->diagnostics(),
            $factory->deferredChunks(),
        );
    }

    private function __construct(
        private readonly CompilerContext $ctx,
        private readonly CompilerOptions $options,
        private readonly LoaderInterface $loader,
        StylesheetParserInterface&ExpressionParserInterface $parser,
        private readonly LoggerInterface $logger,
    ) {
        $this->frontend                      = new CompilerFrontend($parser);
        $this->recursiveEvaluation           = new RecursiveValueEvaluator();
        $this->variables                     = new VariableResolver();
        $this->calculationArgumentNormalizer = new CalculationArgumentNormalizer();

        $this->valueFormatter = new AstValueFormatter(
            $this->ctx->valueFactory,
            $this->ctx->colorSerializer,
            $this->options->style,
            $this->recursiveEvaluation,
            $this->variables,
        );

        $this->arithmetic = new ArithmeticEvaluator();

        $this->arithmeticLists = new ArithmeticListEvaluator(
            $this->arithmetic,
            $this->valueFormatter,
        );

        $this->slashDivision = new SlashDivisionEvaluator(
            $this->recursiveEvaluation,
            $this->arithmetic,
        );

        $this->colors = new NamedColorCompressor();

        $this->diagnosticDirectives = $this->createDiagnosticDirectiveHandler();

        $this->dispatcher = new CompilerDispatcher();
        $this->module     = $this->createModule();
        $this->evaluation = $this->createEvaluator();
    }

    private function condition(): Condition
    {
        return $this->condition ??= $this->createCondition();
    }

    private function extends(): ExtendsResolver
    {
        return $this->extends ??= $this->createExtendsResolver();
    }

    private function selector(): Selector
    {
        return $this->selector ??= $this->createSelector();
    }

    private function selectorTokenizer(): SelectorTokenizer
    {
        return $this->selectorTokenizer ??= new SelectorTokenizer();
    }

    private function text(): Text
    {
        return $this->text ??= $this->createText();
    }

    private function render(): Render
    {
        return $this->render ??= $this->createRender();
    }

    private function plainCssRenderer(): PlainCssRenderer
    {
        return $this->plainCssRenderer ??= $this->createPlainCssRenderer();
    }

    private function diagnostics(): DiagnosticService
    {
        $ctx = $this->ctx;

        return $this->diagnostics ??= new DiagnosticService(
            static fn(): string => $ctx->session()->currentSourceFile,
            $this->options->verboseLogging,
            $this->logger,
        );
    }

    private function deferredChunks(): DeferredChunkManager
    {
        return $this->deferredChunks ??= $this->createDeferredChunkManager();
    }

    private function createModule(): Module
    {
        $dispatcher       = $this->dispatcher;
        $plainCssRenderer = $this->plainCssRenderer();

        return new Module(
            $this->ctx->functionRegistry,
            $this->ctx->moduleState(...),
            $this->ctx->extendsState(...),
            $this->loader,
            $this->frontend,
            $this->selector(),
            static fn(
                RootNode $ast,
                Environment $env,
                Syntax $syntax,
            ): string => $syntax === Syntax::CSS
                ? $plainCssRenderer->render($ast, $env)
                : $dispatcher->compile($ast, $env),
            $this->valueFormatter,
            $this->slashDivision,
        );
    }

    private function createPlainCssRenderer(): PlainCssRenderer
    {
        return new PlainCssRenderer(
            $this->dispatcher,
            $this->render(),
            $this->text(),
            $this->selector(),
        );
    }

    private function createEvaluator(): Evaluator
    {
        $condition       = $this->condition();
        $text            = $this->text();
        $selector        = $this->selector();
        $diagnostics     = $this->diagnosticDirectives;
        $parameterBinder = new CallableParameterBinder();

        $concatenation = new StringConcatenationEvaluator(
            $this->valueFormatter,
            $this->arithmetic,
            $condition->isTruthy(...),
        );

        $variableDeclarationApplier = new VariableDeclarationApplier(
            $this->createModuleVariableAssigner(),
            $this->slashDivision,
        );

        $eachLoopBinder = new EachLoopBinder($this->ctx->valueFactory, $this->slashDivision);

        $userFunction = new UserFunctionExecutor(
            $condition,
            $parameterBinder,
            $this->recursiveEvaluation,
            $variableDeclarationApplier,
            $eachLoopBinder,
            $this->slashDivision,
            $diagnostics,
            new LoopIterator(),
        );

        $calculation = new CalculationEvaluator($this->arithmeticLists);

        $comparison = new ComparisonListEvaluator(
            $condition,
            $this->ctx->valueFactory,
            $this->recursiveEvaluation,
            $this->slashDivision,
        );

        $conditional = new ConditionalEvaluator(
            $condition,
            $text,
            $this->slashDivision,
            $this->valueFormatter,
            $comparison,
            $this->ctx->valueFactory,
        );

        $cssArgument = new CssArgumentEvaluator(
            $this->slashDivision,
            $this->calculationArgumentNormalizer,
            new SlashDivisionEvaluator(
                $this->recursiveEvaluation,
                $this->arithmetic,
                EvaluationOptions::default()->withSkipConcatenation(),
            ),
        );

        $callArguments = new CallArgumentResolver(
            $this->frontend,
            $cssArgument,
            $this->slashDivision,
        );

        $functionCalls = new FunctionCallEvaluator(
            $this->ctx->functionRegistry,
            $this->ctx->moduleState(...),
            $this->options->style,
            $userFunction,
            $callArguments,
            $calculation,
            $this->calculationArgumentNormalizer,
            $conditional,
            new HexColorConverter(),
            $diagnostics,
            $this->recursiveEvaluation,
            $this->valueFormatter,
            $this->slashDivision,
            $this->logger,
            $this->module,
        );

        $arithmeticLists = $this->arithmeticLists;

        $registry = new EvaluationStrategyRegistry([
            new PassthroughNodeStrategy(),
            new FunctionNodeStrategy($functionCalls),
            new VariableReferenceStrategy(
                $this->recursiveEvaluation,
                $this->variables->resolve(...),
            ),
            new StringNodeStrategy(
                static fn(Environment $env): ?StringNode => $env->getCurrentScope()->ruleExecutionState()->parentSelector(),
                $this->ctx->valueFactory->createNullNode(...),
                static fn(string $value, Environment $env, bool $decoded = false): string => $text->replaceInterpolations($value, $env, $decoded),
            ),
            new ListNodeStrategy(
                $this->recursiveEvaluation,
                static fn(ListNode $list, Environment $env): ?AstNode => $conditional->evaluateLogicalList($list, $env),
                static fn(ListNode $list, bool $strict, Environment $env): ?AstNode => $arithmeticLists->evaluate($list, $strict, $env),
                static fn(ListNode $list, ?Environment $env, EvaluationOptions $options): ?AstNode => $concatenation->evaluate($list, $env, $options),
            ),
            new ArgumentListNodeStrategy($this->recursiveEvaluation),
            new MapNodeStrategy($this->recursiveEvaluation),
            new NamedArgumentNodeStrategy($this->recursiveEvaluation),
            new DeprecatedExpressionStrategy($this->recursiveEvaluation, $diagnostics),
        ]);

        $this->recursiveEvaluation->bind($registry);

        return new Evaluator(
            $this->options,
            $this->frontend,
            $selector,
            $text,
            $condition,
            $this->arithmetic,
            $this->slashDivision,
            $userFunction,
            $variableDeclarationApplier,
            $eachLoopBinder,
            $callArguments,
            $registry,
            $this->valueFormatter,
        );
    }

    private function createCondition(): Condition
    {
        $ctx = $this->ctx;

        return new Condition(
            $ctx->valueFactory,
            static fn(): ConditionCacheState => $ctx->session()->conditionCacheState,
            $this->frontend,
            $this->text(),
            $this->recursiveEvaluation,
            $this->valueFormatter,
        );
    }

    private function createExtendsResolver(): ExtendsResolver
    {
        return new ExtendsResolver(
            $this->ctx->extendsState(...),
            $this->text(),
            $this->selectorTokenizer(),
            $this->recursiveEvaluation,
            new FunctionConditionEvaluator($this->condition()),
            new VariableDeclarationApplier(
                $this->createModuleVariableAssigner(),
                $this->slashDivision,
            ),
            new EachLoopBinder(
                $this->ctx->valueFactory,
                $this->slashDivision,
            ),
            $this->valueFormatter,
            new LoopIterator(),
        );
    }

    private function createExtendsGraphResolver(): ExtendsGraphResolver
    {
        $ctx = $this->ctx;

        return new ExtendsGraphResolver(
            $ctx->extendsState(...),
            static function (
                string $parentId,
                string $url,
                string $path,
                string $content,
                RootNode $ast,
            ) use ($ctx): void {
                $ctx->session()->moduleState->prefetchModule(
                    $parentId,
                    $url,
                    $path,
                    $content,
                    $ast,
                );
            },
            $this->loader,
            $this->frontend,
            $this->extends(),
            $this->module,
        );
    }

    private function createSelector(): Selector
    {
        return new Selector(
            $this->options->style,
            $this->render(),
            $this->text(),
            $this->selectorTokenizer(),
            $this->dispatcher,
            $this->extends(),
            $this->createModuleVariableAssigner(),
            $this->colors,
            $this->recursiveEvaluation,
            $this->valueFormatter,
            $this->frontend,
        );
    }

    private function createText(): Text
    {
        return new Text(
            $this->frontend,
            $this->recursiveEvaluation,
            $this->valueFormatter,
        );
    }

    private function createRender(): Render
    {
        $ctx = $this->ctx;

        return new Render(
            $this->options,
            $this->valueFormatter,
            $ctx->renderer,
            $ctx->optimizer,
            $ctx->sourceMapGenerator,
            $ctx->outputState(...),
            $ctx->sourceMapState(...),
            $ctx->currentSourceFile(...),
        );
    }

    private function createCommentHandler(): CommentNodeHandler
    {
        return new CommentNodeHandler(
            $this->options->style,
            $this->evaluation,
            $this->render(),
        );
    }

    private function createAtRuleHandler(): AtRuleNodeHandler
    {
        return new AtRuleNodeHandler(
            $this->dispatcher,
            $this->evaluation,
            $this->render(),
            $this->selector(),
            $this->deferredChunks(),
        );
    }

    private function createBlockHandler(): BlockNodeHandler
    {
        return new BlockNodeHandler(
            $this->dispatcher,
            $this->options->style,
            $this->evaluation,
            $this->ctx->functionRegistry,
            $this->module,
            $this->render(),
            $this->selector(),
            $this->deferredChunks(),
            $this->createModuleVariableAssigner(),
            $this->diagnostics(),
        );
    }

    private function createDeferredChunkManager(): DeferredChunkManager
    {
        return new DeferredChunkManager(
            $this->dispatcher,
            $this->options->style,
            $this->evaluation,
            $this->render(),
            $this->selector(),
        );
    }

    private function createDeclarationHandler(): DeclarationNodeHandler
    {
        return new DeclarationNodeHandler(
            $this->evaluation,
            $this->render(),
            $this->text(),
            $this->arithmeticLists,
            $this->colors,
        );
    }

    private function createDefinitionHandler(): DefinitionNodeHandler
    {
        return new DefinitionNodeHandler(
            $this->slashDivision,
            $this->createModuleVariableAssigner(),
            $this->diagnostics(),
        );
    }

    private function createDiagnosticHandler(): DiagnosticNodeHandler
    {
        return new DiagnosticNodeHandler($this->diagnosticDirectives);
    }

    private function createFlowHandler(): FlowControlNodeHandler
    {
        return new FlowControlNodeHandler(
            $this->dispatcher,
            $this->evaluation,
            $this->render(),
            new LoopIterator(),
            $this->deferredChunks(),
            $this->selector(),
        );
    }

    private function createModuleNodeHandler(): ModuleNodeHandler
    {
        return new ModuleNodeHandler(
            $this->evaluation,
            $this->module,
            $this->render(),
            $this->selector(),
            $this->deferredChunks(),
        );
    }

    private function createRootHandler(): RootNodeHandler
    {
        return new RootNodeHandler($this->dispatcher, $this->render());
    }

    private function createModuleVariableAssigner(): ModuleVariableAssignerInterface
    {
        return new ModuleVariableAssigner(
            $this->ctx->functionRegistry,
            $this->recursiveEvaluation,
        );
    }

    private function createDiagnosticDirectiveHandler(): DiagnosticDirectiveHandler
    {
        return new DiagnosticDirectiveHandler(
            $this->options->style,
            new DiagnosticMessageEvaluator(
                $this->recursiveEvaluation,
                $this->arithmeticLists,
                $this->colors,
            ),
            $this->valueFormatter,
            $this->diagnostics(),
        );
    }
}
