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
use Bugo\SCSS\Nodes\DeclarationNode;
use Bugo\SCSS\Nodes\DirectiveNode;
use Bugo\SCSS\Nodes\ForwardNode;
use Bugo\SCSS\Nodes\ImportNode;
use Bugo\SCSS\Nodes\ModuleVarDeclarationNode;
use Bugo\SCSS\Nodes\RootNode;
use Bugo\SCSS\Nodes\RuleNode;
use Bugo\SCSS\Nodes\SourcePosition;
use Bugo\SCSS\Nodes\StringNode;
use Bugo\SCSS\Nodes\UseNode;
use Bugo\SCSS\Nodes\VariableDeclarationNode;
use Bugo\SCSS\Parser\Exceptions\DirectiveOrderException;

use function max;
use function str_contains;
use function str_starts_with;
use function strlen;
use function strpos;
use function strrpos;
use function strtolower;
use function substr;
use function substr_count;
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
        ?SassSourcePositions $positions = null,
        int $inlinePrefixLength = 0,
    ) {
        $tokens = $tokenizer->tokenize($source, $options);

        $positions?->remap($tokens);

        $source   = Tokenizer::normalizeLineEndings($source);
        $tracking = $options->sourceTracking;
        $origin   = null;

        if ($tracking !== null) {
            if ($positions !== null) {
                $positionAt = $positions->positionAt(...);
            } else {
                $locate = $tracking->positionAt;

                $positionAt = static function (int $offset) use (
                    $source,
                    $inlinePrefixLength,
                    $locate
                ): SourcePosition {
                    if ($locate !== null) {
                        return $locate(max(0, $offset - $inlinePrefixLength));
                    }

                    $prefix  = substr($source, 0, $offset);
                    $newline = strrpos("\n" . $prefix, "\n");

                    return new SourcePosition(
                        substr_count($prefix, "\n") + 1,
                        $offset - (int) $newline + 1,
                    );
                };
            }

            $origin = new SourceSpan(
                $source,
                $tracking->file,
                $positionAt,
                $tracking->positionAt !== null,
            );

            if ($tracking->positionAt !== null) {
                foreach ($tokens as $index => $token) {
                    $tokens[$index] = $token->withSourcePosition(
                        $token->type === TokenType::EOF
                            ? $origin->end()
                            : $origin->position($token->start),
                    );
                }
            }
        }

        $this->stream = new TokenStream($tokens, $source, $origin, $tracking?->record);

        $this->initSubParsers();
    }

    public function parse(): RootNode
    {
        return new RootNode($this->parseStatements());
    }

    public function parseRuleFromSelector(
        string $selector,
        int $line = 1,
        int $column = 1,
    ): RuleNode {
        $this->stream->skipWhitespace();

        if (! $this->stream->is(TokenType::LBRACE)) {
            return new RuleNode(
                $selector,
                [],
                $line,
                $column,
            );
        }

        $openBrace = $this->stream->current();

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

        return new RuleNode(
            $selector,
            $children,
            $line,
            $column,
            $openBrace->line,
            $openBrace->layoutPositionFor($openBrace->line, $openBrace->column),
        );
    }

    public function parseInlineValue(string $expression, ?SourceSpan $source = null): AstNode
    {
        $expr = trim($expression);

        if ($expr === '') {
            return new StringNode('');
        }

        $options  = $this->options;
        $tracking = $options->sourceTracking;

        if ($source !== null && $tracking !== null) {
            $offset = strpos($source->text, $expr);

            $fragment = $offset === false ? $source : $source->slice($offset, strlen($expr));

            $options = new ParseOptions(
                $options->syntax,
                $options->trackSourceLocations,
                new SourceTracking(
                    $tracking->file,
                    $tracking->record,
                    $fragment->position(...),
                ),
            );
        }

        return $this->expressionParser->parseInlineExpression($expr, $options);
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

        while (! $this->stream->isEof()) {
            $this->stream->skipWhitespace();

            if (
                $this->stream->is(TokenType::COMMENT_LOUD)
                || $this->stream->is(TokenType::COMMENT_PRESERVED)
            ) {
                $token = $this->stream->current();

                $statements[] = $this->createCommentNode($token);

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

            $start     = $this->stream->getPosition();
            $statement = $this->parseStatement();

            if ($statement === null) {
                break;
            }

            $this->stream->requireProgress($start, 'block statement');

            $statements[] = $statement;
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

                $statements[] = $this->createCommentNode(
                    $token,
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
                        && ! (
                            $statement instanceof DirectiveNode
                            && $statement->name === 'charset'
                        )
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
        $start = $this->stream->current()->start;
        $node  = $this->parseStatementNode();

        if ($node === null) {
            return null;
        }

        $needsSource = match (true) {
            $node instanceof RuleNode => str_contains($node->selector, '#{') || str_contains(
                $node->selector,
                ':',
            ),
            $node instanceof DeclarationNode => str_contains($node->property, '#{'),
            $node instanceof DirectiveNode => str_contains($node->prelude, '(')
                || str_contains($node->prelude, '#{') || str_contains($node->name, '#{'),
            default => $node instanceof ImportNode,
        };

        return $needsSource ? $this->stream->record($node, $start) : $node;
    }

    private function parseStatementNode(): ?AstNode
    {
        $this->stream->skipWhitespace();

        if ($this->stream->isEof()) {
            return null;
        }

        $start = $this->stream->current();

        if ($start->type === TokenType::AT) {
            return $this->directives->parseDirective();
        }

        if ($start->type === TokenType::DOLLAR) {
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

    private function createCommentNode(
        Token $token,
        bool $afterClosingBrace = false,
    ): CommentNode {
        $comment = new CommentNode(
            $token->value,
            $token->type === TokenType::COMMENT_PRESERVED,
            $token->line,
            $token->column,
            $afterClosingBrace,
            $token->layoutPositionFor($token->line, $token->column),
        );

        if (str_contains($comment->value, '#{')) {
            $start = $token->start + ($comment->isPreserved ? 3 : 2);

            return $this->stream->record(
                $comment,
                $start,
                $start + strlen($token->value),
            );
        }

        return $comment;
    }

    private function isSameLineAfterClosingBrace(Token $commentToken): bool
    {
        $position = $this->stream->getPosition();

        for ($i = $position - 1; $i >= 0; $i--) {
            $this->stream->setPosition($i);

            $token = $this->stream->current();

            if (
                $token->type === TokenType::WHITESPACE
                || $token->type === TokenType::COMMENT_SILENT
            ) {
                continue;
            }

            $this->stream->setPosition($position);

            return $token->type === TokenType::RBRACE
                && $token->layoutLine() === $commentToken->layoutLine();
        }

        $this->stream->setPosition($position);

        return false;
    }

    private function initSubParsers(): void
    {
        $this->values = new ValueParser($this->stream, $this);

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
