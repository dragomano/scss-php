<?php

declare(strict_types=1);

use Bugo\SCSS\Exceptions\CompilationSyntaxException;
use Bugo\SCSS\Exceptions\SassThrowable;
use Bugo\SCSS\ExpressionParserInterface;
use Bugo\SCSS\Nodes\NumberNode;
use Bugo\SCSS\Parser;
use Bugo\SCSS\Parser\Exceptions\DirectiveOrderException;
use Bugo\SCSS\Parser\Exceptions\UnexpectedTokenException;
use Bugo\SCSS\Parser\ParseOptions;
use Bugo\SCSS\Runtime\Environment;
use Bugo\SCSS\Services\CompilerFrontend;
use Bugo\SCSS\StylesheetParserInterface;
use Bugo\SCSS\Syntax;
use Tests\Support\RuntimeFactory;

describe('CompilerFrontend', function () {
    it('preserves stylesheet error messages, positions and causes', function (string $directive) {
        $frontend = new CompilerFrontend(new Parser());
        $source   = ".a { color: red; }\n  @$directive \"other\";";

        expect(fn() => $frontend->parse($source))
            ->toThrow(function (CompilationSyntaxException $exception) use ($directive) {
                expect($exception)->toBeInstanceOf(SassThrowable::class)
                    ->and($exception->getMessage())->toBe("@$directive rules must be written before any other rules.")
                    ->and($exception->sourceLine)->toBe(2)
                    ->and($exception->sourceColumn)->toBe(3)
                    ->and($exception->getPrevious())->toBeInstanceOf(DirectiveOrderException::class)
                    ->and($exception->getPrevious()?->getMessage())->toBe($exception->getMessage());
            });
    })->with(['use', 'forward']);

    it('preserves syntax errors from a custom expression parser', function () {
        $previous = new UnexpectedTokenException('RPAREN', 'EOF', 3, 7);
        $parser   = Mockery::mock(StylesheetParserInterface::class, ExpressionParserInterface::class);
        $parser->shouldReceive('parseInlineExpression')->with('broken(', Mockery::type(ParseOptions::class))
            ->once()->andThrow($previous);

        $frontend = new CompilerFrontend($parser);

        expect(fn() => $frontend->parseInlineExpression('broken('))
            ->toThrow(function (CompilationSyntaxException $exception) use ($previous) {
                expect($exception->getMessage())->toBe($previous->getMessage())
                    ->and($exception->sourceLine)->toBe(3)
                    ->and($exception->sourceColumn)->toBe(7)
                    ->and($exception->getPrevious())->toBe($previous);
            });
    });

    it('normalizes Sass and keeps expressions in Sass mode after a CSS stylesheet', function () {
        $frontend = new CompilerFrontend(new Parser());

        $parsed = $frontend->parse(".a\n  width: 24px", Syntax::SASS);

        expect($parsed->source)->toContain('{')->toContain('width: 24px;')
            ->and($parsed->ast->children[0]->selector)->toBe('.a')
            ->and($parsed->ast->children[0]->children[0]->value)->toBeInstanceOf(NumberNode::class);

        $source = ".a { width: 24px; }\n.b { width: 24px; }";
        $parsed = $frontend->parse($source, Syntax::CSS);

        expect($parsed->source)->toBe($source)
            ->and($parsed->ast->children[1]->line)->toBe(2);

        $value = $frontend->parseInlineExpression("24px // Sass comment\n");

        expect($value)->toBeInstanceOf(NumberNode::class);
        /** @var NumberNode $value */
        expect($value->value)->toBe(24)->and($value->unit)->toBe('px');
    });

    it('allows existing Sass error fallbacks to handle expression syntax errors', function () {
        $parser = Mockery::mock(StylesheetParserInterface::class, ExpressionParserInterface::class);
        $parser->shouldReceive('parseInlineExpression')->atLeast()->once()
            ->andThrow(new UnexpectedTokenException('IDENTIFIER', 'EOF', 1, 1));

        $runtime = RuntimeFactory::createRuntime(parser: $parser);

        expect($runtime->text()->resolveSupportsCondition('(width: 2 * 3)', new Environment()))->toBe('(width: 2 * 3)');
    });

    it('propagates internal parser failures', function () {
        $parser = Mockery::mock(StylesheetParserInterface::class, ExpressionParserInterface::class);
        $parser->shouldReceive('parse')->with('source', Mockery::type(ParseOptions::class))
            ->once()->andThrow(new LogicException('Internal parser failure'));

        $frontend = new CompilerFrontend($parser);

        expect(fn() => $frontend->parse('source'))->toThrow(LogicException::class, 'Internal parser failure');
    });
});
