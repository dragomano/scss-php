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
use Bugo\SCSS\Parser;
use Bugo\SCSS\Runtime\Environment;
use Bugo\SCSS\Runtime\TraversalContext;
use Bugo\SCSS\Selector\BubblingNodeNormalizer;
use Bugo\SCSS\Selector\NestedSelectorCombiner;
use Bugo\SCSS\Selector\SelectorTokenizer;
use Bugo\SCSS\Services\ArithmeticEvaluator;
use Bugo\SCSS\Services\AstValueFormatterInterface;
use Bugo\SCSS\Services\AtRootCompiler;
use Bugo\SCSS\Services\DeclarationValueEvaluator;
use Bugo\SCSS\Services\Interpolation;
use Bugo\SCSS\Services\ModuleVariableAssigner;
use Bugo\SCSS\Services\NestedPropertyCompiler;
use Bugo\SCSS\Services\Render;
use Bugo\SCSS\Services\SlashDivisionEvaluator;
use Bugo\SCSS\Style;
use Bugo\SCSS\StylesheetParserInterface;
use Bugo\SCSS\Values\NamedColorCompressor;
use Psr\Log\LoggerInterface;
use Psr\Log\NullLogger;

final class RuntimeFactory
{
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

    public static function createInterpolation(?CompilerRuntime $runtime = null): Interpolation
    {
        $runtime ??= self::createRuntime();

        return new Interpolation(
            $runtime->frontend(),
            $runtime->evaluation(),
            self::formatter($runtime),
        );
    }

    public static function createDeclarationValues(CompilerRuntime $runtime, Style $style = Style::EXPANDED): DeclarationValueEvaluator
    {
        $arithmetic = new ArithmeticEvaluator();

        return new DeclarationValueEvaluator(
            $style,
            $runtime->frontend(),
            $runtime->evaluation(),
            $arithmetic,
            new SlashDivisionEvaluator($runtime->evaluation(), $arithmetic),
            self::formatter($runtime),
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
            self::createInterpolation($runtime),
            $runtime->dispatcher(),
            new ModuleVariableAssigner($registry, $runtime->evaluation()),
            new NamedColorCompressor(),
            $runtime->evaluation(),
            self::formatter($runtime),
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
        return (new Parser())->parse($scss);
    }

    public static function context(?Environment $env = null, int $indent = 0): TraversalContext
    {
        return new TraversalContext($env ?? new Environment(), $indent);
    }

    private static function formatter(CompilerRuntime $runtime): AstValueFormatterInterface
    {
        return new class ($runtime->render()) implements AstValueFormatterInterface {
            public function __construct(private readonly Render $render) {}

            public function format(AstNode $node, Environment $env): string
            {
                return $this->render->format($node, $env);
            }
        };
    }
}
