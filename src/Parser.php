<?php

declare(strict_types=1);

namespace Bugo\SCSS;

use Bugo\SCSS\Lexer\Tokenizer;
use Bugo\SCSS\Nodes\AstNode;
use Bugo\SCSS\Nodes\DeclarationNode;
use Bugo\SCSS\Nodes\RootNode;
use Bugo\SCSS\Nodes\RuleNode;
use Bugo\SCSS\Nodes\StringNode;
use Bugo\SCSS\Parser\ParseOptions;
use Bugo\SCSS\Parser\ParsingSession;

final readonly class Parser implements ExpressionParserInterface, StylesheetParserInterface
{
    public function __construct(private Tokenizer $tokenizer = new Tokenizer()) {}

    public function parse(string $source, ParseOptions $options = new ParseOptions()): RootNode
    {
        return (new ParsingSession($source, $this->tokenizer, $this, $options))->parse();
    }

    public function parseInlineExpression(string $expr, ParseOptions $options = new ParseOptions()): AstNode
    {
        $ast = $this->parse(".__tmp__ { __tmp__: $expr; }", $options);

        $ruleNode    = $ast->children[0] ?? null;
        $declaration = $ruleNode instanceof RuleNode ? ($ruleNode->children[0] ?? null) : null;

        if (! $declaration instanceof DeclarationNode) {
            return new StringNode($expr);
        }

        return $declaration->value;
    }
}
