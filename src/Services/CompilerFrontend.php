<?php

declare(strict_types=1);

namespace Bugo\SCSS\Services;

use Bugo\SCSS\Exceptions\CompilationSyntaxException;
use Bugo\SCSS\ExpressionParserInterface;
use Bugo\SCSS\Nodes\AstNode;
use Bugo\SCSS\Nodes\SourcePosition;
use Bugo\SCSS\Parser\Exceptions\SyntaxException;
use Bugo\SCSS\Parser\ParsedStylesheet;
use Bugo\SCSS\Parser\ParseOptions;
use Bugo\SCSS\Parser\SourceSpan;
use Bugo\SCSS\Parser\SourceTracking;
use Bugo\SCSS\Parser\Syntax;
use Bugo\SCSS\SourceMap\SourceMapBuilder;
use Bugo\SCSS\States\SourceMapState;
use Bugo\SCSS\StylesheetParserInterface;
use Closure;
use Override;

use function strlen;
use function strpos;

final readonly class CompilerFrontend implements ExpressionParserInterface
{
    /**
     * @param ExpressionParserInterface&StylesheetParserInterface $parser
     * @param (Closure(): SourceMapState)|null $sourceMaps
     * @param SourceMapBuilder $mapping
     */
    public function __construct(
        private StylesheetParserInterface&ExpressionParserInterface $parser,
        private ?Closure $sourceMaps = null,
        private SourceMapBuilder $mapping = new SourceMapBuilder(),
    ) {}

    public function parse(
        string $source,
        Syntax $syntax = Syntax::SCSS,
        ?string $file = null,
    ): ParsedStylesheet {
        $tracking = $file === null || $this->sourceMaps === null
            ? null
            : new SourceTracking($file, ($this->sourceMaps)()->recordSpan(...));

        try {
            return $this->parser->parse(
                $source,
                new ParseOptions(syntax: $syntax, sourceTracking: $tracking),
            );
        } catch (SyntaxException $syntaxException) {
            throw new CompilationSyntaxException($syntaxException, $file);
        }
    }

    #[Override]
    public function parseInlineExpression(
        string $expr,
        ParseOptions $options = new ParseOptions(),
    ): AstNode {
        try {
            return $this->parser->parseInlineExpression($expr, $options);
        } catch (SyntaxException $syntaxException) {
            throw new CompilationSyntaxException(
                $syntaxException,
                $options->sourceTracking?->file,
            );
        }
    }

    public function sourceFor(?AstNode $owner, string $text): ?SourceSpan
    {
        if ($owner === null || $this->sourceMaps === null) {
            return null;
        }

        return $this->locate($text, ($this->sourceMaps)()->span($owner));
    }

    public function locate(string $text, ?SourceSpan $source): ?SourceSpan
    {
        if ($source === null || $text === $source->text) {
            return $source;
        }

        $offset = strpos($source->text, $text);

        if ($offset !== false) {
            return $source->slice($offset, strlen($text));
        }

        $offsets = $this->mapping->buildOldToNewOffsetMap($text, $source->text);

        return new SourceSpan(
            $text,
            $source->file,
            static fn(int $offset): SourcePosition => $source->position(
                $offsets[$offset] ?? 0,
            ),
            $source->reparsed,
        );
    }

    public function nextSpan(string $text, ?SourceSpan $source, int &$offset): ?SourceSpan
    {
        if ($source === null) {
            return null;
        }

        $start = strpos($source->text, $text, $offset);

        if ($start === false) {
            return $this->locate($text, $source->slice($offset));
        }

        $offset = $start + strlen($text);

        return $source->slice($start, strlen($text));
    }

    public function parseIn(string $expression, ?SourceSpan $source): AstNode
    {
        $source = $this->locate($expression, $source);

        if ($source === null || $this->sourceMaps === null) {
            return $this->parseInlineExpression($expression);
        }

        $tracking = new SourceTracking(
            $source->file,
            ($this->sourceMaps)()->recordSpan(...),
            $source->position(...),
        );

        return $this->parseInlineExpression(
            $expression,
            new ParseOptions(sourceTracking: $tracking),
        );
    }
}
