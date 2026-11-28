<?php

declare(strict_types=1);

namespace Bugo\SCSS;

use Bugo\SCSS\Lexer\Tokenizer;
use Bugo\SCSS\Nodes\AstNode;
use Bugo\SCSS\Nodes\DeclarationNode;
use Bugo\SCSS\Nodes\RootNode;
use Bugo\SCSS\Nodes\RuleNode;
use Bugo\SCSS\Nodes\StringNode;
use Bugo\SCSS\Parser\Normalizers\NormalizerPipeline;
use Bugo\SCSS\Parser\ParsedStylesheet;
use Bugo\SCSS\Parser\ParseOptions;
use Bugo\SCSS\Parser\ParsingSession;
use Bugo\SCSS\Parser\SassSourcePositions;
use Bugo\SCSS\Parser\Syntax;

use function strlen;

final readonly class Parser implements ExpressionParserInterface, StylesheetParserInterface
{
    public function __construct(
        private Tokenizer $tokenizer = new Tokenizer(),
        private NormalizerPipeline $normalizers = new NormalizerPipeline(),
    ) {}

    public function parse(
        string $source,
        ParseOptions $options = new ParseOptions(),
    ): ParsedStylesheet {
        $positions = $options->syntax === Syntax::SASS && $options->trackSourceLocations
            ? new SassSourcePositions()
            : null;

        $normalized = $this->normalizers->process($source, $options->syntax, $positions);

        return new ParsedStylesheet(
            $this->parseNormalizedSource(
                $normalized,
                $options,
                $positions,
            ),
            $normalized,
            $options->syntax === Syntax::SASS ? $source : null,
        );
    }

    public function parseInlineExpression(
        string $expr,
        ParseOptions $options = new ParseOptions(),
    ): AstNode {
        $prefix = '.__tmp__ { __tmp__: ';

        $ast = $this->parseNormalizedSource(
            $prefix . $expr . '; }',
            $options,
            inlinePrefixLength: strlen($prefix),
        );

        $ruleNode    = $ast->children[0] ?? null;
        $declaration = $ruleNode instanceof RuleNode ? ($ruleNode->children[0] ?? null) : null;

        if (! $declaration instanceof DeclarationNode) {
            return new StringNode($expr);
        }

        return $declaration->value;
    }

    private function parseNormalizedSource(
        string $source,
        ParseOptions $options,
        ?SassSourcePositions $positions = null,
        int $inlinePrefixLength = 0,
    ): RootNode {
        return (new ParsingSession(
            $source,
            $this->tokenizer,
            $this,
            $options,
            $positions,
            $inlinePrefixLength,
        ))->parse();
    }
}
