<?php

declare(strict_types=1);

namespace Bugo\SCSS;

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
use Bugo\SCSS\Nodes\ListNode;
use Bugo\SCSS\Nodes\RootNode;
use Bugo\SCSS\Output\ValueSerializer;
use Bugo\SCSS\Output\ValueSerializerInterface;
use Bugo\SCSS\Parser\Syntax;
use Bugo\SCSS\Runtime\ArgumentListKeywordAccess;
use Bugo\SCSS\Runtime\CompilationSession;
use Bugo\SCSS\Runtime\Environment;
use Bugo\SCSS\Selector\BubblingNodeNormalizer;
use Bugo\SCSS\Selector\NestedSelectorCombiner;
use Bugo\SCSS\Selector\SelectorTokenizer;
use Bugo\SCSS\Services\ArithmeticEvaluator;
use Bugo\SCSS\Services\ArithmeticListEvaluator;
use Bugo\SCSS\Services\AstValueFormatter;
use Bugo\SCSS\Services\AtRootCompiler;
use Bugo\SCSS\Services\CalculationEvaluator;
use Bugo\SCSS\Services\CallableParameterBinder;
use Bugo\SCSS\Services\CallArgumentResolver;
use Bugo\SCSS\Services\ComparisonListEvaluator;
use Bugo\SCSS\Services\CompilerFrontend;
use Bugo\SCSS\Services\Condition;
use Bugo\SCSS\Services\ConditionalEvaluator;
use Bugo\SCSS\Services\ConfigurableVariableCollector;
use Bugo\SCSS\Services\CssArgumentEvaluator;
use Bugo\SCSS\Services\DeclarationValueEvaluator;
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
use Bugo\SCSS\Services\Evaluation\Strategy\PassthroughNodeStrategy;
use Bugo\SCSS\Services\Evaluation\Strategy\StringNodeStrategy;
use Bugo\SCSS\Services\Evaluation\Strategy\VariableReferenceStrategy;
use Bugo\SCSS\Services\ExtendsGraphResolver;
use Bugo\SCSS\Services\ExtendsResolver;
use Bugo\SCSS\Services\ForwardConfigurationResolver;
use Bugo\SCSS\Services\FunctionCallEvaluator;
use Bugo\SCSS\Services\FunctionConditionEvaluator;
use Bugo\SCSS\Services\ImportedCssQualifier;
use Bugo\SCSS\Services\Interpolation;
use Bugo\SCSS\Services\LoopIterator;
use Bugo\SCSS\Services\MediaQueryMerger;
use Bugo\SCSS\Services\MetaModuleConfiguration;
use Bugo\SCSS\Services\Module;
use Bugo\SCSS\Services\ModuleExportMerger;
use Bugo\SCSS\Services\ModuleForwardValidator;
use Bugo\SCSS\Services\ModulePathResolver;
use Bugo\SCSS\Services\ModuleVariableAssigner;
use Bugo\SCSS\Services\ModuleVariableAssignerInterface;
use Bugo\SCSS\Services\NestedPropertyCompiler;
use Bugo\SCSS\Services\PlainCssRenderer;
use Bugo\SCSS\Services\Render;
use Bugo\SCSS\Services\Selector;
use Bugo\SCSS\Services\SlashDivisionEvaluator;
use Bugo\SCSS\Services\StringConcatenationEvaluator;
use Bugo\SCSS\Services\Text;
use Bugo\SCSS\Services\UserFunctionExecutor;
use Bugo\SCSS\Services\ValueComparator;
use Bugo\SCSS\Services\VariableAssignment;
use Bugo\SCSS\Services\VariableDeclarationApplier;
use Bugo\SCSS\Services\VariableResolver;
use Bugo\SCSS\States\ConditionCacheState;
use Bugo\SCSS\Values\NamedColorCompressor;
use Bugo\SCSS\Values\SassList;
use Bugo\SCSS\Values\SassValue;
use Bugo\SCSS\Values\Truthiness;
use Bugo\SCSS\Values\ValueFactory;
use Closure;
use Psr\Log\LoggerInterface;
use Psr\Log\NullLogger;

final class CompilerRuntimeFactory
{
    private readonly CompilerFrontend $frontend;

    private readonly RecursiveValueEvaluator $recursiveEvaluation;

    private readonly AstValueFormatter $valueFormatter;

    private readonly ValueSerializerInterface $valueSerializer;

    private readonly ValueComparator $comparator;

    private readonly Interpolation $interpolation;

    private readonly VariableResolver $variables;

    private readonly MetaModuleConfiguration $moduleConfiguration;

    private readonly CompilerDispatcher $dispatcher;

    private readonly ArithmeticEvaluator $arithmetic;

    private readonly ArithmeticListEvaluator $arithmeticLists;

    private readonly SlashDivisionEvaluator $slashDivision;

    private readonly EachLoopBinder $eachLoopBinder;

    private readonly VariableAssignment $variableAssignment;

    private readonly VariableDeclarationApplier $variableDeclarationApplier;

    private readonly CallArgumentResolver $callArguments;

    private readonly CssArgumentEvaluator $cssArguments;

    private readonly CallableParameterBinder $parameterBinder;

    private readonly NamedColorCompressor $colors;

    private readonly DiagnosticDirectiveHandler $diagnosticDirectives;

    private ?DiagnosticService $diagnostics = null;

    private ?Condition $condition = null;

    private ?ExtendsResolver $extends = null;

    private readonly Module $module;

    private readonly ModuleExportMerger $moduleExports;

    private readonly ModulePathResolver $modulePaths;

    private readonly NestedSelectorCombiner $nestedSelectors;

    private readonly BubblingNodeNormalizer $bubblingNodes;

    private readonly MediaQueryMerger $mediaQueries;

    private readonly ImportedCssQualifier $importedCss;

    private ?Render $render = null;

    private ?Selector $selector = null;

    private ?AtRootCompiler $atRoot = null;

    private readonly ValueFactory $values;

    private ?SelectorTokenizer $selectorTokenizer = null;

    private ?Text $text = null;

    private ?DeferredChunkManager $deferredChunks = null;

    private ?PlainCssRenderer $plainCssRenderer = null;

    /**
     * @param CompilerContext $ctx
     * @param CompilerOptions $options
     * @param LoaderInterface $loader
     * @param ExpressionParserInterface&StylesheetParserInterface $parser
     * @param LoggerInterface $logger
     * @param (Closure(ExtendsResolver, RootNode, Environment, string): void)|null $collectModule
     * @return CompilerRuntime
     */
    public static function create(
        CompilerContext $ctx,
        CompilerOptions $options,
        LoaderInterface $loader,
        StylesheetParserInterface&ExpressionParserInterface $parser,
        LoggerInterface $logger,
        ?Closure $collectModule = null,
    ): CompilerRuntime {
        $factory      = new self($ctx, $options, $loader, $parser, $logger, $collectModule);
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
            $factory->recursiveEvaluation,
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

    /**
     * @param CompilerContext $ctx
     * @param CompilerOptions $options
     * @param LoaderInterface $loader
     * @param ExpressionParserInterface&StylesheetParserInterface $parser
     * @param LoggerInterface $logger
     * @param (Closure(ExtendsResolver, RootNode, Environment, string): void)|null $collectModule
     */
    private function __construct(
        private readonly CompilerContext $ctx,
        private readonly CompilerOptions $options,
        private readonly LoaderInterface $loader,
        private readonly StylesheetParserInterface&ExpressionParserInterface $parser,
        private readonly LoggerInterface $logger,
        private readonly ?Closure $collectModule,
    ) {
        $this->frontend            = new CompilerFrontend($parser, $ctx->sourceMapState(...));
        $this->recursiveEvaluation = new RecursiveValueEvaluator();
        $this->values              = new ValueFactory(expressions: $this->frontend);

        $this->moduleConfiguration = new MetaModuleConfiguration($ctx->sourceMapState(...));
        $this->variables = new VariableResolver(
            $this->recursiveEvaluation,
            $this->options->outputRules->dartSassCompatibility,
            $ctx->sourceMapState(...),
        );

        $this->valueSerializer = new ValueSerializer($this->ctx->colorSerializer);

        $this->valueFormatter = new AstValueFormatter(
            $this->values,
            $this->ctx->colorSerializer,
            $this->options->style,
            $this->variables,
            $this->valueSerializer,
        );

        $this->comparator = new ValueComparator(
            $this->valueSerializer,
            $this->options->style,
            $this->options->outputRules->dartSassCompatibility,
        );

        $this->arithmetic = new ArithmeticEvaluator();

        $this->arithmeticLists = new ArithmeticListEvaluator(
            $this->arithmetic,
            $this->valueSerializer,
            $this->options->style,
        );

        $this->slashDivision = new SlashDivisionEvaluator($this->recursiveEvaluation);

        $this->eachLoopBinder = new EachLoopBinder($this->slashDivision);

        $this->interpolation = new Interpolation(
            $this->frontend,
            $this->recursiveEvaluation,
            $this->valueSerializer,
            $this->slashDivision,
            $this->options->style,
            $this->variables,
        );

        $this->variableAssignment   = new VariableAssignment(
            $this->slashDivision,
            $this->variables,
        );
        $this->colors               = new NamedColorCompressor();
        $this->nestedSelectors      = new NestedSelectorCombiner($this->selectorTokenizer());
        $this->bubblingNodes        = new BubblingNodeNormalizer($this->nestedSelectors);
        $this->mediaQueries         = new MediaQueryMerger($this->selectorTokenizer());
        $this->importedCss          = new ImportedCssQualifier($this->nestedSelectors);
        $this->diagnosticDirectives = $this->createDiagnosticDirectiveHandler();
        $this->moduleExports        = new ModuleExportMerger();

        $this->modulePaths = new ModulePathResolver(
            $loader,
            static fn(string $path): ?LoadedFile => $ctx->moduleState()->prefetchedFile($path),
            static fn(): ?string => $ctx->moduleState()->importDirectory,
        );

        $this->dispatcher = new CompilerDispatcher();

        $this->variableDeclarationApplier = new VariableDeclarationApplier(
            $this->createModuleVariableAssigner(),
            $this->variableAssignment,
        );

        $skipConcatenation = new SlashDivisionEvaluator(
            $this->recursiveEvaluation,
            EvaluationOptions::default()->withSkipConcatenation(),
        );

        $this->cssArguments = new CssArgumentEvaluator(
            $this->slashDivision,
            $skipConcatenation,
            $this->values,
        );

        $this->callArguments = new CallArgumentResolver(
            $this->slashDivision,
            $this->slashDivision,
            $skipConcatenation,
        );

        $this->parameterBinder = new CallableParameterBinder();
        $this->module          = $this->createModule();

        $this->bindEvaluationStrategies();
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
            $ctx->sourceMapState(...),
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
        $collector        = $this->collectModule;
        $extends          = $this->extends();

        return new Module(
            $this->ctx->functionRegistry,
            $this->ctx->moduleState(...),
            fn(): ArgumentListKeywordAccess => $this->ctx->session()->keywordAccess,
            $this->ctx->extendsState(...),
            $this->modulePaths,
            $this->frontend,
            static function (
                RootNode $ast,
                Environment $env,
                Syntax $syntax,
                string $moduleId,
            ) use ($dispatcher, $plainCssRenderer, $collector, $extends): string {
                if ($collector !== null) {
                    $collector($extends, $ast, $env, $moduleId);

                    return '';
                }

                return $syntax === Syntax::CSS
                    ? $plainCssRenderer->render($ast, $env)
                    : $dispatcher->compile($ast, $env);
            },
            new ForwardConfigurationResolver($this->slashDivision, $this->variables),
            $this->moduleExports,
            new ConfigurableVariableCollector($this->loader, $this->frontend),
            new ModuleForwardValidator($this->ctx->functionRegistry),
            $this->render(),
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

    private function bindEvaluationStrategies(): void
    {
        $condition   = $this->condition();
        $text        = $this->text();
        $diagnostics = $this->diagnosticDirectives;

        $concatenation = new StringConcatenationEvaluator(
            $this->valueSerializer,
            Truthiness::isTruthy(...),
            $this->options->style,
            $this->options->outputRules->dartSassCompatibility,
        );

        $userFunction = new UserFunctionExecutor(
            $this->ctx->callableDepth(...),
            $condition,
            $this->parameterBinder,
            $this->recursiveEvaluation,
            $this->variableDeclarationApplier,
            $this->eachLoopBinder,
            $this->slashDivision,
            $diagnostics,
            new LoopIterator(),
        );

        $calculation = new CalculationEvaluator($this->valueSerializer);

        $comparison = new ComparisonListEvaluator(
            $this->comparator,
            $this->arithmetic,
            $this->slashDivision,
        );

        $conditional = new ConditionalEvaluator(
            $condition,
            $this->comparator,
            $text,
            $this->interpolation,
            $this->slashDivision,
            $this->valueFormatter,
            $comparison,
            $this->valueSerializer,
            $concatenation,
        );

        $functionCalls = new FunctionCallEvaluator(
            $this->ctx->functionRegistry,
            $this->options->style,
            $userFunction,
            $this->callArguments,
            $this->cssArguments,
            $calculation,
            $conditional,
            $this->diagnostics(),
            $this->recursiveEvaluation,
            $this->slashDivision,
            $this->logger,
            $this->module,
            $this->valueSerializer,
            $this->moduleConfiguration,
            $this->options->outputRules->dartSassCompatibility,
        );

        $arithmeticLists = $this->arithmeticLists;

        $registry = new EvaluationStrategyRegistry([
            new PassthroughNodeStrategy($this->values),
            new FunctionNodeStrategy($functionCalls),
            new VariableReferenceStrategy($this->variables),
            new StringNodeStrategy($this->interpolation),
            new ListNodeStrategy(
                $this->recursiveEvaluation,
                static fn(ListNode $list, Environment $env): ?SassValue => $conditional->evaluateLogicalList(
                    $list,
                    $env,
                ),
                $comparison,
                static fn(SassList $list, bool $strict, Environment $env): ?SassValue => $arithmeticLists->evaluate(
                    $list,
                    $strict,
                    $env,
                ),
                static fn(SassList $list, ?Environment $env, EvaluationOptions $options): ?SassValue => $concatenation->evaluate(
                    $list,
                    $env,
                    $options,
                ),
                $this->values,
            ),
            new ArgumentListNodeStrategy($this->recursiveEvaluation),
            new MapNodeStrategy(
                $this->recursiveEvaluation,
                $this->variables,
                $this->ctx->sourceMapState(...),
                $this->options->outputRules->dartSassCompatibility ? $this->comparator : null,
            ),
            new DeprecatedExpressionStrategy($this->recursiveEvaluation, $this->diagnostics()),
        ]);

        $this->recursiveEvaluation->bind($registry);
    }

    private function createCondition(): Condition
    {
        $ctx = $this->ctx;

        return new Condition(
            static fn(): ConditionCacheState => $ctx->session()->conditionCacheState,
            $this->frontend,
            $this->text(),
            $this->recursiveEvaluation,
            $this->comparator,
            $this->variables,
        );
    }

    private function createExtendsResolver(): ExtendsResolver
    {
        return new ExtendsResolver(
            $this->ctx->extendsState(...),
            $this->interpolation,
            $this->selectorTokenizer(),
            $this->nestedSelectors,
            $this->recursiveEvaluation,
            new FunctionConditionEvaluator($this->condition()),
            $this->variableDeclarationApplier,
            $this->eachLoopBinder,
            $this->valueSerializer,
            new LoopIterator(),
            $this->callArguments,
            $this->parameterBinder,
            $this->slashDivision,
            $this->ctx->callableDepth(...),
            $this->text(),
            $this->collectModule !== null ? $this->dispatcher : null,
        );
    }

    private function createExtendsGraphResolver(): ExtendsGraphResolver
    {
        $ctx     = $this->ctx;
        $options = $this->options;
        $loader  = $this->loader;
        $parser  = $this->parser;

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
            static function (CompilationSession $session, Closure $collectModule) use (
                $ctx,
                $options,
                $loader,
                $parser
            ): array {
                $session->moduleState->prefetchedFiles = $ctx->moduleState()->prefetchedFiles;
                $session->moduleState->prefetchedAsts  = $ctx->moduleState()->prefetchedAsts;

                $runtime = self::create(
                    new CompilerContext(currentSession: $session),
                    $options,
                    $loader,
                    $parser,
                    new NullLogger(),
                    $collectModule,
                );

                return [$runtime->extends(), $runtime->module()];
            },
        );
    }

    private function atRoot(): AtRootCompiler
    {
        return $this->atRoot ??= new AtRootCompiler(
            $this->render(),
            $this->dispatcher,
            $this->bubblingNodes,
        );
    }

    private function createSelector(): Selector
    {
        return new Selector(
            $this->options->style,
            $this->selectorTokenizer(),
            $this->extends(),
            $this->options->outputRules->reduceDeclarations,
            $this->options->usesCanonicalCompressedSyntax(),
        );
    }

    private function createText(): Text
    {
        return new Text(
            $this->frontend,
            $this->recursiveEvaluation,
            $this->valueSerializer,
            $this->interpolation,
            $this->options->style,
            $this->variables,
        );
    }

    private function createRender(): Render
    {
        $ctx = $this->ctx;

        return new Render(
            $this->options,
            $ctx->renderer,
            $ctx->optimizer,
            $ctx->outputState(...),
            $ctx->sourceMapState(...),
            values: new ValueSerializer(
                $ctx->colorSerializer,
                outputRules: $this->options->outputRules,
                canonicalCompressedSyntax: $this->options->usesCanonicalCompressedSyntax(),
            ),
        );
    }

    private function createCommentHandler(): CommentNodeHandler
    {
        return new CommentNodeHandler(
            $this->options->style,
            $this->interpolation,
            $this->render(),
        );
    }

    private function createAtRuleHandler(): AtRuleNodeHandler
    {
        return new AtRuleNodeHandler(
            $this->dispatcher,
            $this->parameterBinder,
            $this->slashDivision,
            $this->callArguments,
            $this->variableDeclarationApplier,
            $this->render(),
            $this->selector(),
            $this->deferredChunks(),
            $this->interpolation,
            $this->text(),
            $this->mediaQueries,
            $this->atRoot(),
        );
    }

    private function createBlockHandler(): BlockNodeHandler
    {
        return new BlockNodeHandler(
            $this->dispatcher,
            $this->options->style,
            $this->parameterBinder,
            $this->slashDivision,
            $this->callArguments,
            $this->ctx->functionRegistry,
            $this->module,
            $this->ctx->callableDepth(...),
            $this->render(),
            $this->selector(),
            $this->deferredChunks(),
            $this->createModuleVariableAssigner(),
            $this->diagnostics(),
            $this->interpolation,
            $this->importedCss,
            $this->text(),
            $this->atRoot(),
            new VariableAssignment($this->recursiveEvaluation, $this->variables),
            $this->moduleConfiguration,
            $this->options->outputRules->dartSassCompatibility,
        );
    }

    private function createDeferredChunkManager(): DeferredChunkManager
    {
        return new DeferredChunkManager(
            $this->dispatcher,
            $this->options->style,
            $this->variableDeclarationApplier,
            $this->render(),
            $this->selector(),
            $this->interpolation,
            $this->nestedSelectors,
            $this->text(),
            $this->mediaQueries,
            new NestedPropertyCompiler(
                $this->options->style,
                $this->render(),
                $this->interpolation,
                $this->dispatcher,
                $this->createModuleVariableAssigner(),
                $this->colors,
                $this->recursiveEvaluation,
                $this->frontend,
                $this->options->outputRules->quantizeColors,
            ),
            $this->bubblingNodes,
            $this->atRoot(),
            $this->options->outputRules->dartSassCompatibility,
        );
    }

    private function createDeclarationHandler(): DeclarationNodeHandler
    {
        return new DeclarationNodeHandler(
            new DeclarationValueEvaluator(
                $this->options->style,
                $this->recursiveEvaluation,
                $this->slashDivision,
                $this->options->outputRules->quantizeColors,
            ),
            $this->render(),
            $this->interpolation,
            $this->arithmeticLists,
            $this->colors,
            $this->variables,
        );
    }

    private function createDefinitionHandler(): DefinitionNodeHandler
    {
        return new DefinitionNodeHandler(
            $this->variableAssignment,
            $this->createModuleVariableAssigner(),
            $this->diagnostics(),
            fn(): string => $this->ctx->moduleState()->importDirectory ?? '',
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
            $this->recursiveEvaluation,
            $this->variableDeclarationApplier,
            $this->condition(),
            $this->eachLoopBinder,
            $this->render(),
            new LoopIterator(),
            $this->deferredChunks(),
        );
    }

    private function createModuleNodeHandler(): ModuleNodeHandler
    {
        return new ModuleNodeHandler(
            $this->interpolation,
            $this->module,
            $this->moduleExports,
            $this->ctx->functionRegistry,
            $this->render(),
            $this->selector(),
            $this->deferredChunks(),
            $this->importedCss,
            $this->text(),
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
            $this->valueSerializer,
            $this->diagnostics(),
        );
    }
}
