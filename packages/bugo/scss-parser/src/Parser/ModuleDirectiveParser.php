<?php

declare(strict_types=1);

namespace Bugo\SCSS\Parser;

use Bugo\SCSS\Lexer\TokenStream;
use Bugo\SCSS\Lexer\TokenType;
use Bugo\SCSS\Nodes\AstNode;
use Bugo\SCSS\Nodes\ForwardNode;
use Bugo\SCSS\Nodes\ImportNode;
use Bugo\SCSS\Nodes\ListNode;
use Bugo\SCSS\Nodes\UseNode;
use Closure;

use function max;
use function strtolower;
use function trim;

final readonly class ModuleDirectiveParser
{
    public function __construct(
        private TokenStream $stream,
        private ModuleDirectiveContextInterface $context,
    ) {}

    public function parseUseDirective(): UseNode
    {
        $this->stream->skipWhitespaceAndComments();

        $path = $this->context->parseString();

        $namespace     = null;
        $configuration = [];

        $this->stream->skipWhitespaceAndComments();

        if (TokenStreamHelper::consumeKeyword($this->stream, 'as')) {
            $this->stream->skipWhitespaceAndComments();

            if ($this->stream->consume(TokenType::STAR)) {
                $namespace = '*';
            } else {
                $namespace = $this->context->consumeIdentifier();
            }
        }

        $this->stream->skipWhitespaceAndComments();

        if (TokenStreamHelper::consumeKeyword($this->stream, 'with')) {
            $this->stream->skipWhitespaceAndComments();

            $configuration = $this->parseUseConfiguration();
        }

        $this->stream->skipWhitespaceAndComments();

        TokenStreamHelper::consumeSemicolonFromStream($this->stream);

        return new UseNode($path, $namespace, $configuration);
    }

    public function parseImportDirective(): ImportNode
    {
        $this->stream->skipWhitespace();

        $imports = [];

        while (! $this->stream->isEof() && ! $this->stream->is(TokenType::SEMICOLON)) {
            $entry = $this->parseImportEntry();

            if ($entry !== '') {
                $imports[] = $entry;
            }

            if (! TokenStreamHelper::consumeCommaSeparator($this->stream)) {
                break;
            }
        }

        TokenStreamHelper::consumeSemicolonFromStream($this->stream);

        return new ImportNode($imports);
    }

    public function parseForwardDirective(): ForwardNode
    {
        $this->stream->skipWhitespaceAndComments();

        $path = $this->context->parseString();

        $prefix        = null;
        $visibility    = null;
        $members       = [];
        $configuration = [];

        while (! $this->stream->isEof() && ! $this->stream->is(TokenType::SEMICOLON)) {
            $this->stream->skipWhitespaceAndComments();

            if (! $this->stream->is(TokenType::IDENTIFIER)) {
                break;
            }

            $keyword = strtolower($this->stream->current()->value);

            if ($keyword === 'as') {
                TokenStreamHelper::consumeKeyword($this->stream, $keyword, true);

                $this->stream->skipWhitespaceAndComments();

                $prefix = $this->context->consumeIdentifier();

                $this->stream->skipWhitespaceAndComments();
                $this->stream->consume(TokenType::STAR);
            } elseif ($keyword === 'hide' || $keyword === 'show') {
                $visibility = $keyword;

                TokenStreamHelper::consumeKeyword($this->stream, $keyword, true);

                $this->stream->skipWhitespaceAndComments();

                while (! $this->stream->isEof() && ! $this->stream->is(TokenType::SEMICOLON)) {
                    $isVariable = $this->stream->consume(TokenType::DOLLAR) !== null;
                    $name       = $this->context->consumeIdentifier();

                    if ($name !== '') {
                        $members[] = $isVariable ? '$' . $name : $name;
                    }

                    if (! TokenStreamHelper::consumeCommaSeparator($this->stream)) {
                        break;
                    }
                }
            } elseif ($keyword === 'with') {
                TokenStreamHelper::consumeKeyword($this->stream, $keyword, true);

                $this->stream->skipWhitespaceAndComments();

                $configuration = $this->parseForwardConfiguration();
            } else {
                break;
            }
        }

        TokenStreamHelper::consumeSemicolonFromStream($this->stream);

        return new ForwardNode($path, $prefix, $visibility, $members, $configuration);
    }

    /**
     * @return array<string, AstNode>
     */
    private function parseUseConfiguration(): array
    {
        return $this->parseModuleConfiguration();
    }

    private function parseImportEntry(): string
    {
        $entry        = '';
        $parenDepth   = 0;
        $bracketDepth = 0;

        while (! $this->stream->isEof()) {
            $token = $this->stream->current();

            if (
                $parenDepth === 0
                && $bracketDepth === 0
                && (
                    $token->type === TokenType::COMMA
                    || $token->type === TokenType::SEMICOLON
                    || $token->type === TokenType::RBRACE
                )
            ) {
                break;
            }

            if ($token->type === TokenType::LPAREN) {
                $parenDepth++;
            } elseif ($token->type === TokenType::RPAREN) {
                $parenDepth = max(0, $parenDepth - 1);
            } elseif ($token->type === TokenType::LBRACKET) {
                $bracketDepth++;
            } elseif ($token->type === TokenType::RBRACKET) {
                $bracketDepth = max(0, $bracketDepth - 1);
            }

            if ($token->type === TokenType::WHITESPACE) {
                $entry .= ' ';
            } elseif ($token->type === TokenType::STRING) {
                $quote = $entry === '' && ($this->stream->source[$token->start] ?? '') === "'" ? "'" : '"';
                $entry .= $quote . ($token->rawValue ?? $token->value) . $quote;
            } else {
                $entry .= TokenStreamHelper::tokenToRawString($token->type, $token->value);
            }

            $this->stream->advance();
        }

        return trim($entry);
    }

    /**
     * @return array<string, array{value: AstNode, default: bool}>
     */
    private function parseForwardConfiguration(): array
    {
        return $this->parseModuleConfigurationWithDefaultModifier();
    }

    /**
     * @return array<string, AstNode>
     */
    private function parseModuleConfiguration(): array
    {
        return $this->parseModuleConfigurationEntries(
            static fn(AstNode $value): AstNode => $value,
        );
    }

    /**
     * @return array<string, array{value: AstNode, default: bool}>
     */
    private function parseModuleConfigurationWithDefaultModifier(): array
    {
        return $this->parseModuleConfigurationEntries(function (AstNode $value): array {
            $modifiers = $this->context->parseValueModifiers();

            return [
                'value'   => $value,
                'default' => $modifiers['default'],
            ];
        }, );
    }

    /**
     * @template TEntry of AstNode|array{value: AstNode, default: bool}
     *
     * @param Closure(AstNode): TEntry $buildEntry
     *
     * @return array<string, TEntry>
     */
    private function parseModuleConfigurationEntries(Closure $buildEntry): array
    {
        $configuration = [];

        if (! $this->stream->consume(TokenType::LPAREN)) {
            return $configuration;
        }

        while (! $this->stream->isEof()) {
            $this->stream->skipWhitespaceAndComments();

            if ($this->stream->consume(TokenType::RPAREN)) {
                break;
            }

            if (! $this->stream->consume(TokenType::DOLLAR)) {
                break;
            }

            $name = $this->context->consumeIdentifier();

            $this->stream->skipWhitespaceAndComments();

            if (! $this->stream->consume(TokenType::COLON)) {
                break;
            }

            $value = $this->context
                ->parseValueUntil([TokenType::COMMA, TokenType::RPAREN]) ?? new ListNode(
                    [],
                    'comma',
                );

            $configuration[$name] = $buildEntry($value);

            $this->stream->skipWhitespaceAndComments();

            if ($this->stream->consume(TokenType::COMMA)) {
                continue;
            }

            if ($this->stream->consume(TokenType::RPAREN)) {
                break;
            }
        }

        return $configuration;
    }
}
