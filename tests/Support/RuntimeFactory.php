<?php

declare(strict_types=1);

namespace Tests\Support;

use Bugo\SCSS\Builtins\FunctionRegistry;
use Bugo\SCSS\CompilerContext;
use Bugo\SCSS\CompilerOptions;
use Bugo\SCSS\CompilerRuntime;
use Bugo\SCSS\CompilerRuntimeFactory;
use Bugo\SCSS\ExpressionParserInterface;
use Bugo\SCSS\Loader;
use Bugo\SCSS\LoaderInterface;
use Bugo\SCSS\Nodes\AstNode;
use Bugo\SCSS\Nodes\RootNode;
use Bugo\SCSS\Output\ValueSerializer;
use Bugo\SCSS\Parser;
use Bugo\SCSS\Parser\ParsedStylesheet;
use Bugo\SCSS\Parser\ParseOptions;
use Bugo\SCSS\Runtime\Environment;
use Bugo\SCSS\Runtime\TraversalContext;
use Bugo\SCSS\Selector\BubblingNodeNormalizer;
use Bugo\SCSS\Selector\NestedSelectorCombiner;
use Bugo\SCSS\Selector\SelectorTokenizer;
use Bugo\SCSS\Services\ArithmeticEvaluator;
use Bugo\SCSS\Services\AtRootCompiler;
use Bugo\SCSS\Services\CallArgumentResolver;
use Bugo\SCSS\Services\CompilerFrontend;
use Bugo\SCSS\Services\CssArgumentEvaluator;
use Bugo\SCSS\Services\DeclarationValueEvaluator;
use Bugo\SCSS\Services\Evaluation\EvaluationOptions;
use Bugo\SCSS\Services\Interpolation;
use Bugo\SCSS\Services\ModuleVariableAssigner;
use Bugo\SCSS\Services\NestedPropertyCompiler;
use Bugo\SCSS\Services\SlashDivisionEvaluator;
use Bugo\SCSS\Services\VariableAssignment;
use Bugo\SCSS\Services\VariableDeclarationApplier;
use Bugo\SCSS\Services\VariableResolver;
use Bugo\SCSS\Style;
use Bugo\SCSS\StylesheetParserInterface;
use Bugo\SCSS\Values\NamedColorCompressor;
use Psr\Log\LoggerInterface;
use Psr\Log\NullLogger;

final class RuntimeFactory
{
    public static function createFrontend(ExpressionParserInterface $expressions): CompilerFrontend
    {
        return new CompilerFrontend(new class ($expressions) implements StylesheetParserInterface, ExpressionParserInterface {
            public function __construct(private readonly ExpressionParserInterface $expressions) {}

            public function parse(string $source, ParseOptions $options = new ParseOptions()): ParsedStylesheet
            {
                return (new Parser())->parse($source, $options);
            }

            public function parseInlineExpression(string $expr, ParseOptions $options = new ParseOptions()): AstNode
            {
                return $this->expressions->parseInlineExpression($expr);
            }
        });
    }

    public static function createRuntime(
        array $loadPaths = [],
        ?CompilerOptions $options = null,
        ?CompilerContext $context = null,
        ?LoaderInterface $loader = null,
        (StylesheetParserInterface&ExpressionParserInterface)|null $parser = null,
        ?LoggerInterface $logger = null,
    ): CompilerRuntime {
        return CompilerRuntimeFactory::create(
            $context ?? new CompilerContext(),
            $options ?? new CompilerOptions(),
            $loader ?? new Loader($loadPaths),
            $parser ?? new Parser(),
            $logger ?? new NullLogger(),
        );
    }

    public static function createInterpolation(
        ?CompilerRuntime $runtime = null,
        Style $style = Style::EXPANDED,
    ): Interpolation {
        $runtime ??= self::createRuntime();

        return new Interpolation(
            $runtime->frontend(),
            $runtime->evaluation(),
            new ValueSerializer(),
            new SlashDivisionEvaluator($runtime->evaluation(), new ArithmeticEvaluator()),
            $style,
            new VariableResolver($runtime->evaluation()),
        );
    }

    public static function createDeclarationValues(
        CompilerRuntime $runtime,
        Style $style = Style::EXPANDED,
    ): DeclarationValueEvaluator {
        $arithmetic = new ArithmeticEvaluator();

        return new DeclarationValueEvaluator(
            $style,
            $runtime->evaluation(),
            $arithmetic,
            new SlashDivisionEvaluator($runtime->evaluation(), $arithmetic),
        );
    }

    public static function createCallArgumentResolver(
        CompilerRuntime $runtime,
    ): CallArgumentResolver {
        $arithmetic = new ArithmeticEvaluator();
        $values     = new SlashDivisionEvaluator($runtime->evaluation(), $arithmetic);

        return new CallArgumentResolver(
            $values,
            $values,
            new SlashDivisionEvaluator(
                $runtime->evaluation(),
                $arithmetic,
                EvaluationOptions::default()->withSkipConcatenation(),
            ),
        );
    }

    public static function createCssArgumentEvaluator(
        CompilerRuntime $runtime,
    ): CssArgumentEvaluator {
        $arithmetic = new ArithmeticEvaluator();
        $values     = new SlashDivisionEvaluator($runtime->evaluation(), $arithmetic);

        return new CssArgumentEvaluator(
            $values,
            new SlashDivisionEvaluator(
                $runtime->evaluation(),
                $arithmetic,
                EvaluationOptions::default()->withSkipConcatenation(),
            ),
        );
    }

    public static function createVariableDeclarationApplier(
        CompilerRuntime $runtime,
        FunctionRegistry $registry,
    ): VariableDeclarationApplier {
        return new VariableDeclarationApplier(
            new ModuleVariableAssigner($registry, $runtime->evaluation()),
            new VariableAssignment($runtime->evaluation(), new VariableResolver($runtime->evaluation())),
        );
    }

    public static function createNestedPropertyCompiler(
        CompilerRuntime $runtime,
        FunctionRegistry $registry,
        Style $style = Style::EXPANDED,
    ): NestedPropertyCompiler {
        return new NestedPropertyCompiler(
            $style,
            $runtime->render(),
            self::createInterpolation($runtime, $style),
            $runtime->dispatcher(),
            new ModuleVariableAssigner($registry, $runtime->evaluation()),
            new NamedColorCompressor(),
            $runtime->evaluation(),
            $runtime->frontend(),
        );
    }

    public static function createAtRootCompiler(CompilerRuntime $runtime): AtRootCompiler
    {
        return new AtRootCompiler(
            $runtime->render(),
            $runtime->dispatcher(),
            new BubblingNodeNormalizer(new NestedSelectorCombiner(new SelectorTokenizer())),
        );
    }

    public static function parse(string $scss): RootNode
    {
        return (new Parser())->parse($scss)->ast;
    }

    public static function context(?Environment $env = null, int $indent = 0): TraversalContext
    {
        return new TraversalContext($env ?? new Environment(), $indent);
    }
}
