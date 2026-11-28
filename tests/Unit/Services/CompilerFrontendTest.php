<?php

declare(strict_types=1);

use Bugo\SCSS\Compiler;
use Bugo\SCSS\CompilerOptions;
use Bugo\SCSS\Exceptions\CompilationSyntaxException;
use Bugo\SCSS\Exceptions\SassThrowable;
use Bugo\SCSS\ExpressionParserInterface;
use Bugo\SCSS\Nodes\ColorNode;
use Bugo\SCSS\Nodes\DeclarationNode;
use Bugo\SCSS\Nodes\NumberNode;
use Bugo\SCSS\Nodes\RootNode;
use Bugo\SCSS\Nodes\RuleNode;
use Bugo\SCSS\Nodes\SourcePosition;
use Bugo\SCSS\Parser;
use Bugo\SCSS\Parser\Exceptions\DirectiveOrderException;
use Bugo\SCSS\Parser\Exceptions\SassSyntaxException;
use Bugo\SCSS\Parser\Exceptions\UnexpectedTokenException;
use Bugo\SCSS\Parser\ParsedStylesheet;
use Bugo\SCSS\Parser\ParseOptions;
use Bugo\SCSS\Parser\SourceSpan;
use Bugo\SCSS\Parser\Syntax;
use Bugo\SCSS\Runtime\Environment;
use Bugo\SCSS\Services\CompilerFrontend;
use Bugo\SCSS\Style;
use Bugo\SCSS\StylesheetParserInterface;
use Tests\Support\RuntimeFactory;

describe('CompilerFrontend', function () {
    it(
        'preserves stylesheet error messages, positions and causes',
        function (string $directive) {
            $frontend = new CompilerFrontend(new Parser());
            $source   = ".a { color: red; }\n  @$directive \"other\";";

            expect(fn() => $frontend->parse($source))
                ->toThrow(function (CompilationSyntaxException $exception) use ($directive) {
                    expect($exception)->toBeInstanceOf(SassThrowable::class)
                        ->and($exception->getMessage())->toBe(
                            "@$directive rules must be written before any other rules.",
                        )
                        ->and($exception->sourceLine)->toBe(2)
                        ->and($exception->sourceColumn)->toBe(3)
                        ->and($exception->getPrevious())->toBeInstanceOf(
                            DirectiveOrderException::class,
                        )
                        ->and($exception->getPrevious()?->getMessage())->toBe(
                            $exception->getMessage(),
                        );
                });
        },
    )->with(['use', 'forward']);

    it(
        'reports original Sass coordinates for a module directive after several dedents',
        function () {
            $source = ".parent\n  .inner\n    color: red\n\n.tail\n  width: 1px\n\n@use 'sass:math'";
            $frontend = new CompilerFrontend(new Parser());

            expect(fn() => $frontend->parse($source, Syntax::SASS))
                ->toThrow(function (CompilationSyntaxException $exception) {
                    expect([$exception->sourceLine, $exception->sourceColumn])->toBe([8, 1])
                        ->and($exception->getPrevious())->toBeInstanceOf(
                            DirectiveOrderException::class,
                        );
                });
        },
    );

    it('preserves syntax errors from a custom expression parser', function () {
        $previous = new UnexpectedTokenException(
            'RPAREN',
            'EOF',
            3,
            7,
        );
        $parser   = Mockery::mock(
            StylesheetParserInterface::class,
            ExpressionParserInterface::class,
        );
        $parser->shouldReceive('parseInlineExpression')->with(
            'broken(',
            Mockery::type(ParseOptions::class),
        )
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

    it(
        'parses functional color literals from an injected AST through the same parser contract',
        function () {
            $source  = '.probe { color: rgb(255, 0, 0); }';
            $literal = 'rgb(255, 0, 0)';
            $ast     = new RootNode([
                new RuleNode('.probe', [new DeclarationNode('color', new ColorNode($literal))]),
            ]);

            $parser = Mockery::mock(
                StylesheetParserInterface::class,
                ExpressionParserInterface::class,
            );
            $parser->shouldReceive('parse')->once()->with(
                $source,
                Mockery::type(ParseOptions::class),
            )
                ->andReturn(new ParsedStylesheet($ast, $source));
            $parser->shouldReceive('parseInlineExpression')->once()->with(
                $literal,
                Mockery::type(ParseOptions::class),
            )
                ->andReturn((new Parser())->parseInlineExpression($literal));

            $compiler = new Compiler(new CompilerOptions(
                style: Style::COMPRESSED,
            ), parser: $parser);

            expect($compiler->compileString($source))->toBe('.probe{color:red}');
        },
    );

    it(
        'normalizes Sass and keeps expressions in Sass mode after a CSS stylesheet',
        function () {
            $frontend = new CompilerFrontend(new Parser());

            $parsed = $frontend->parse(".a\n  width: 24px", Syntax::SASS);

            expect($parsed->source)->toContain('{')->toContain('width: 24px;')
                ->and($parsed->ast->children[0]->selector)->toBe('.a')
                ->and($parsed->ast->children[0]->children[0]->value)->toBeInstanceOf(
                    NumberNode::class,
                );

            $source = ".a { width: 24px; }\n.b { width: 24px; }";
            $parsed = $frontend->parse($source, Syntax::CSS);

            expect($parsed->source)->toBe($source)
                ->and($parsed->ast->children[1]->line)->toBe(2);

            $value = $frontend->parseInlineExpression("24px // Sass comment\n");

            expect($value)->toBeInstanceOf(NumberNode::class);
            /** @var NumberNode $value */
            expect($value->value)->toBe(24)->and($value->unit)->toBe('px');
        },
    );

    it('allows existing Sass error fallbacks to handle expression syntax errors', function () {
        $parser = Mockery::mock(
            StylesheetParserInterface::class,
            ExpressionParserInterface::class,
        );
        $parser->shouldReceive('parseInlineExpression')->atLeast()->once()
            ->andThrow(new UnexpectedTokenException('IDENTIFIER', 'EOF', 1, 1));

        $runtime = RuntimeFactory::createRuntime(parser: $parser);

        expect(
            $runtime->text()->resolveSupportsCondition('(width: 2 * 3)', new Environment()),
        )->toBe(
            '(width: 2 * 3)',
        );
    });

    it('propagates internal parser failures', function () {
        $parser = Mockery::mock(
            StylesheetParserInterface::class,
            ExpressionParserInterface::class,
        );
        $parser->shouldReceive('parse')->with('source', Mockery::type(ParseOptions::class))
            ->once()->andThrow(new LogicException('Internal parser failure'));

        $frontend = new CompilerFrontend($parser);

        expect(fn() => $frontend->parse('source'))->toThrow(
            LogicException::class,
            'Internal parser failure',
        );
    });
});


describe('CompilerFrontend stylesheet contract', function () {
    it('passes raw Sass and returns the parser result unchanged', function () {
        $source = "=example\n  width: 1px";
        $result = new ParsedStylesheet(new RootNode(), '@mixin example { width: 1px; }');
        $parser = Mockery::mock(
            StylesheetParserInterface::class,
            ExpressionParserInterface::class,
        );
        $parser->shouldReceive('parse')->once()->with(
            $source,
            Mockery::on(
                static fn(ParseOptions $options): bool => $options->syntax === Syntax::SASS && $options->trackSourceLocations,
            ),
        )->andReturn($result);

        expect((new CompilerFrontend($parser))->parse($source, Syntax::SASS))->toBe($result);
    });

    it(
        'bridges normalization errors and remains usable after a failed Sass parse',
        function () {
            $frontend = new CompilerFrontend(new Parser());

            expect(fn() => $frontend->parse(".a\n  color: rgb(1, 2", Syntax::SASS))
                ->toThrow(function (CompilationSyntaxException $error) {
                    expect($error->getMessage())->toBe(
                        "Expected closing ')' for '(' opened at line 2.",
                    )
                        ->and($error->sourceLine)->toBe(2)
                        ->and($error->sourceColumn)->toBe(1)
                        ->and($error->getPrevious())->toBeInstanceOf(SassSyntaxException::class)
                        ->and($error->getPrevious()?->getMessage())->toBe($error->getMessage());
                });

            expect(
                $frontend->parse(".ok\n  width: 2px", Syntax::SASS)->ast->children[0]->selector,
            )->toBe(
                '.ok',
            );
        },
    );

    it('finds an operand with rewritten whitespace inside its source span', function () {
        $frontend = new CompilerFrontend(new Parser());
        $source = new SourceSpan(
            'first; second( 3px )',
            'sample.scss',
            static fn(int $offset): SourcePosition => new SourcePosition(
                7,
                $offset + 1,
            ),
        );
        $offset = 0;

        expect($source->position(-1))->toEqual(new SourcePosition(7, 1))
            ->and($source->end())->toEqual(new SourcePosition(7, 21))
            ->and($source->slice(40)->position())->toEqual(new SourcePosition(7, 21));

        expect($frontend->nextSpan('first', $source, $offset)?->position())->toEqual(
            new SourcePosition(7, 1),
        )
            ->and($offset)->toBe(5);

        $second = $frontend->nextSpan(
            'second(3px)',
            $source,
            $offset,
        );

        expect($second?->file)->toBe('sample.scss')
            ->and($second?->position())->toEqual(new SourcePosition(7, 8))
            ->and($second?->position(7))->toEqual(new SourcePosition(7, 16));
    });
});
