<?php

declare(strict_types=1);

namespace Bugo\SCSS\Services;

use Bugo\SCSS\Exceptions\CompilationSyntaxException;
use Bugo\SCSS\ExpressionParserInterface;
use Bugo\SCSS\Nodes\AstNode;
use Bugo\SCSS\Parser\Exceptions\SyntaxException;
use Bugo\SCSS\Parser\ParsedStylesheet;
use Bugo\SCSS\Parser\ParseOptions;
use Bugo\SCSS\Parser\Syntax;
use Bugo\SCSS\StylesheetParserInterface;

final readonly class CompilerFrontend implements ExpressionParserInterface
{
    public function __construct(
        private StylesheetParserInterface&ExpressionParserInterface $parser,
    ) {}

    public function parse(string $source, Syntax $syntax = Syntax::SCSS): ParsedStylesheet
    {
        try {
            return $this->parser->parse($source, new ParseOptions(syntax: $syntax));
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
