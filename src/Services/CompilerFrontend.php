<?php

declare(strict_types=1);

namespace Bugo\SCSS\Services;

use Bugo\SCSS\Exceptions\CompilationSyntaxException;
use Bugo\SCSS\ExpressionParserInterface;
use Bugo\SCSS\Nodes\AstNode;
use Bugo\SCSS\Normalizers\NormalizerPipeline;
use Bugo\SCSS\Parser\Exceptions\SyntaxException;
use Bugo\SCSS\Parser\ParseOptions;
use Bugo\SCSS\StylesheetParserInterface;
use Bugo\SCSS\Syntax;

final readonly class CompilerFrontend implements ExpressionParserInterface
{
    public function __construct(
        private StylesheetParserInterface&ExpressionParserInterface $parser,
        private NormalizerPipeline $normalizers = new NormalizerPipeline(),
    ) {}

    public function parse(string $source, Syntax $syntax = Syntax::SCSS): ParsedStylesheet
    {
        $source = $this->normalizers->process($source, $syntax);

        try {
            return new ParsedStylesheet(
                $this->parser->parse($source, new ParseOptions(plainCss: $syntax === Syntax::CSS)),
                $source,
            );
        } catch (SyntaxException $syntaxException) {
            throw new CompilationSyntaxException($syntaxException);
        }
    }

    public function parseInlineExpression(string $expr, ParseOptions $options = new ParseOptions()): AstNode
    {
        try {
            return $this->parser->parseInlineExpression($expr, $options);
        } catch (SyntaxException $syntaxException) {
            throw new CompilationSyntaxException($syntaxException);
        }
    }
}
