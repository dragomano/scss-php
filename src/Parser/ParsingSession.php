<?php

declare(strict_types=1);

namespace Bugo\SCSS\Parser;

use Bugo\SCSS\ExpressionParserInterface;
use Bugo\SCSS\Lexer\Token;
use Bugo\SCSS\Lexer\Tokenizer;
use Bugo\SCSS\Lexer\TokenStream;
use Bugo\SCSS\Lexer\TokenType;
use Bugo\SCSS\Nodes\AstNode;
use Bugo\SCSS\Nodes\CommentNode;
use Bugo\SCSS\Nodes\DirectiveNode;
use Bugo\SCSS\Nodes\ForwardNode;
use Bugo\SCSS\Nodes\ModuleVarDeclarationNode;
use Bugo\SCSS\Nodes\RootNode;
use Bugo\SCSS\Nodes\RuleNode;
use Bugo\SCSS\Nodes\StringNode;
use Bugo\SCSS\Nodes\UseNode;
use Bugo\SCSS\Nodes\VariableDeclarationNode;
use Bugo\SCSS\Parser\Exceptions\DirectiveOrderException;

use function str_starts_with;
use function strtolower;
use function trim;

final class ParsingSession implements
    CallableDirectiveParsingContextInterface,
    InlineValueParserInterface,
    RuleParserContextInterface
{
    private readonly TokenStream $stream;

    private int $blockDepth = 0;

    private int $cssFunctionBodyDepth = 0;

    private DirectiveParser $directives;

    private RuleParser $rules;

    private ValueParser $values;

    public function __construct(
        string $source,
        Tokenizer $tokenizer,
        private readonly ExpressionParserInterface $expressionParser,
        private readonly ParseOptions $options,
    ) {
        $this->stream = new TokenStream(
            $tokenizer->tokenize($source, $options),
            Tokenizer::normalizeLineEndings($source),
        );

        $this->initSubParsers();
    }

    public function parse(): RootNode
    {
        return new RootNode($this->parseStatements());
    }

    public function parseRuleFromSelector(string $selector, int $line = 1, int $column = 1): RuleNode
    {
        $this->stream->skipWhitespace();

        if (! $this->stream->is(TokenType::LBRACE)) {
            return new RuleNode($selector, [], $line, $column);
        }

        $openBraceLine = $this->stream->current()->line;

        $this->stream->advance();

        $this->blockDepth++;

        $isCssFunctionBody = str_starts_with(strtolower(trim($selector)), '@function --');

        if ($isCssFunctionBody) {
            $this->cssFunctionBodyDepth++;
        }

        try {
            $children = $this->parseStatements(true);
        } finally {
            if ($isCssFunctionBody) {
                $this->cssFunctionBodyDepth--;
            }
        }

        if ($this->stream->is(TokenType::RBRACE)) {
            $this->blockDepth--;

            $this->stream->advance();
        }

        return new RuleNode($selector, $children, $line, $column, $openBraceLine);
    }

    public function parseInlineValue(string $expression): AstNode
    {
        $expr = trim($expression);

        if ($expr === '') {
            return new StringNode('');
        }

        return $this->expressionParser->parseInlineExpression($expr, $this->options);
    }

    public function isInsideBraces(): bool
    {
        return $this->blockDepth > 0;
    }

    public function isInsideCssFunctionBody(): bool
    {
        return $this->cssFunctionBodyDepth > 0;
    }

    /**
     * @return array<int, AstNode>
     */
    public function parseBlock(): array
    {
        $body = [];

        $this->stream->skipWhitespace();

        if ($this->stream->consume(TokenType::LBRACE)) {
            $this->blockDepth++;

            $body = $this->parseStatementsInsideBlock();

            $this->blockDepth--;

            $this->stream->consume(TokenType::RBRACE);
        }

        return $body;
    }

    /**
     * @return array<int, AstNode>
     */
    public function parseStatementsInsideBlock(): array
    {
        $statements = [];
        $loopCount  = 0;

        while (! $this->stream->isEof()) {
            $loopCount++;

            if ($loopCount > 1000) {
                break;
            }

            $this->stream->skipWhitespace();

            if (
                $this->stream->is(TokenType::COMMENT_LOUD)
                || $this->stream->is(TokenType::COMMENT_PRESERVED)
            ) {
                $token = $this->stream->current();

                $statements[] = new CommentNode(
                    $token->value,
                    $token->type === TokenType::COMMENT_PRESERVED,
                    $token->line,
                    $token->column,
                );

                $this->stream->advance();

                continue;
            }

            if ($this->stream->is(TokenType::RBRACE)) {
                break;
            }

            if ($this->stream->is(TokenType::SEMICOLON)) {
                $this->stream->advance();

                continue;
            }

            $statement = $this->parseStatement();

            if ($statement !== null) {
                $statements[] = $statement;
            } else {
                break;
            }
        }

        return $statements;
    }

    public function consumeIdentifier(): string
    {
        return $this->values->consumeIdentifier();
    }

    public function incrementBlockDepth(): void
    {
        $this->blockDepth++;
    }

    public function decrementBlockDepth(): void
    {
        $this->blockDepth--;
    }

    /**
     * @return array<int, AstNode>
     */
    private function parseStatements(bool $insideBlock = false): array
    {
        $statements             = [];
        $seenNonModuleStatement = false;

        while (! $this->stream->isEof()) {
            $this->stream->skipWhitespace();

            if ($this->stream->isEof()) {
                break;
            }

            if (
                $this->stream->is(TokenType::COMMENT_LOUD)
                || $this->stream->is(TokenType::COMMENT_PRESERVED)
            ) {
                $token = $this->stream->current();

                $statements[] = new CommentNode(
                    $token->value,
                    $token->type === TokenType::COMMENT_PRESERVED,
                    $token->line,
                    $token->column,
                    $this->isSameLineAfterClosingBrace($token),
                );

                $this->stream->advance();

                continue;
            }

            if ($insideBlock && $this->stream->is(TokenType::RBRACE)) {
                break;
            }

            $startToken = $this->stream->current();
            $statement  = $this->parseStatement();

            if ($statement !== null) {
                if (! $insideBlock) {
                    if ($statement instanceof UseNode || $statement instanceof ForwardNode) {
                        if ($seenNonModuleStatement) {
                            throw new DirectiveOrderException(
                                $statement instanceof UseNode ? 'use' : 'forward',
                                $startToken->line,
                                $startToken->column,
                            );
                        }
                    } elseif (
                        ! ($statement instanceof VariableDeclarationNode)
                        && ! ($statement instanceof ModuleVarDeclarationNode)
                        && ! ($statement instanceof DirectiveNode && $statement->name === 'charset')
                    ) {
                        $seenNonModuleStatement = true;
                    }
                }

                $statements[] = $statement;
            }
        }

        return $statements;
    }

    private function parseStatement(): ?AstNode
    {
        $this->stream->skipWhitespace();

        if ($this->stream->isEof()) {
            return null;
        }

        if ($this->stream->is(TokenType::AT)) {
            return $this->directives->parseDirective();
        }

        if ($this->stream->is(TokenType::DOLLAR)) {
            return $this->rules->parseVariableDeclaration();
        }

        if ($this->stream->is(TokenType::IDENTIFIER)) {
            $moduleVarDeclaration = $this->rules->parseModuleVarDeclaration();

            if ($moduleVarDeclaration !== null) {
                return $moduleVarDeclaration;
            }
        }

        return $this->rules->parseRuleOrDeclaration();
    }

    private function isSameLineAfterClosingBrace(Token $commentToken): bool
    {
        $position = $this->stream->getPosition();

        for ($i = $position - 1; $i >= 0; $i--) {
            $this->stream->setPosition($i);

            $token = $this->stream->current();

            if ($token->type === TokenType::WHITESPACE || $token->type === TokenType::COMMENT_SILENT) {
                continue;
            }

            $this->stream->setPosition($position);

            return $token->type === TokenType::RBRACE && $token->line === $commentToken->line;
        }

        $this->stream->setPosition($position);

        return false;
    }

    private function initSubParsers(): void
    {
        $this->values = new ValueParser(
            $this->stream,
            $this,
        );

        $this->rules = new RuleParser(
            $this->stream,
            $this->values,
            $this,
            $this->options->trackSourceLocations,
        );

        $this->directives = new DirectiveParser(
            $this->stream,
            $this,
            $this,
            $this->values,
            $this->values,
        );
    }

}
