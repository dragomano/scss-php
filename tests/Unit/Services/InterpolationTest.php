<?php

declare(strict_types=1);

use Bugo\SCSS\Exceptions\CompilationSyntaxException;
use Bugo\SCSS\Exceptions\UndefinedSymbolException;
use Bugo\SCSS\ExpressionParserInterface;
use Bugo\SCSS\Nodes\AstNode;
use Bugo\SCSS\Nodes\ListNode;
use Bugo\SCSS\Nodes\NullNode;
use Bugo\SCSS\Nodes\NumberNode;
use Bugo\SCSS\Nodes\RootNode;
use Bugo\SCSS\Nodes\StringNode;
use Bugo\SCSS\Nodes\VariableReferenceNode;
use Bugo\SCSS\Parser\Exceptions\SyntaxException;
use Bugo\SCSS\Parser\ParsedStylesheet;
use Bugo\SCSS\Parser\ParseOptions;
use Bugo\SCSS\Parser\Support\StringEscapeDecoder;
use Bugo\SCSS\Runtime\Environment;
use Bugo\SCSS\Services\AstValueEvaluatorInterface;
use Bugo\SCSS\Services\AstValueFormatterInterface;
use Bugo\SCSS\Services\CompilerFrontend;
use Bugo\SCSS\Services\Interpolation;
use Bugo\SCSS\StylesheetParserInterface;
use Tests\Support\RuntimeFactory;

describe('Interpolation', function () {
    beforeEach(function () {
        $this->interpolation = RuntimeFactory::createInterpolation();
        $this->env           = new Environment();
    });
    describe('interpolateText()', function () {
        it('replaces #{$var} with its value', function () {
            $this->env->getCurrentScope()->setVariable('name', new StringNode('button'));

            expect($this->interpolation->interpolateText('.#{$name}', $this->env))->toBe('.button');
        });

        it('returns text unchanged when no interpolation present', function () {
            expect($this->interpolation->interpolateText('.plain', $this->env))->toBe('.plain');
        });

        it('handles multiple interpolations in one string', function () {
            $this->env->getCurrentScope()->setVariable('a', new StringNode('x'));
            $this->env->getCurrentScope()->setVariable('b', new StringNode('y'));

            expect($this->interpolation->interpolateText('#{$a}-#{$b}', $this->env))->toBe('x-y');
        });

        it('formats slash-separated lists in interpolations', function () {
            $this->env->getCurrentScope()->setVariable(
                'list',
                new ListNode([new NumberNode(1), new NumberNode(2)], 'slash'),
            );

            expect($this->interpolation->interpolateText('#{$list}', $this->env))->toBe('1 / 2');
        });

        it('formats bracketed space-separated lists in interpolations', function () {
            $this->env->getCurrentScope()->setVariable(
                'list',
                new ListNode([new StringNode('alpha'), new StringNode('beta')], 'space', true),
            );

            expect($this->interpolation->interpolateText('#{$list}', $this->env))->toBe('[alpha beta]');
        });

        it('keeps trailing text when interpolation is not closed', function () {
            expect($this->interpolation->replaceInterpolations('a#{b', $this->env))->toBe('a#{b');
        });

        it('skips quoted braces when finding the end of an interpolation', function () {
            expect($this->interpolation->replaceInterpolations('#{ "}" }', $this->env))->toBe('}');
        });

        it('skips loud comments with braces when finding the end of an interpolation', function () {
            expect($this->interpolation->replaceInterpolations('#{ a /* } */ b }', $this->env))->toBe('a b');
        });

        it('preserves spacing of nested interpolation resolving to a space list', function () {
            expect($this->interpolation->interpolateText('#{#{"["\'foo\'"]"}}', $this->env))->toBe('[ foo ]');
        });

        it('treats nested interpolation results as string literals inside expressions', function () {
            expect($this->interpolation->interpolateText('#{#{1}+#{2}}', $this->env))->toBe('12');
        });

        it('assembles quoted templates containing nested interpolations verbatim', function () {
            expect($this->interpolation->interpolateText('"[#{"["\'foo\'"]"}]"', $this->env))->toBe('"[[ foo ]]"');
        });
    });

    describe('interpolation edge cases', function () {
        it('returns empty string for empty interpolation expressions', function () {
            $result = $this->interpolation->interpolateText('#{}', $this->env);

            expect($result)->toBe('');
        });


        it('returns original interpolation expression when parser does not yield a declaration', function () {
            $result = $this->interpolation->interpolateText('#{@if true {a:b}}', $this->env);

            expect($result)->toBe('@if true {a:b}');
        });


        it('returns original interpolation expression when parser does not yield a rule node', function () {
            $interpolation = new Interpolation(
                new class implements ExpressionParserInterface {
                    public function parseInlineExpression(string $expr, ParseOptions $options = new ParseOptions()): AstNode
                    {
                        return new StringNode($expr);
                    }
                },
                new class implements AstValueEvaluatorInterface {
                    public function evaluate(AstNode $node, Environment $env): AstNode
                    {
                        return $node;
                    }
                },
                new class implements AstValueFormatterInterface {
                    public function format(AstNode $node, Environment $env): string
                    {
                        return '';
                    }
                },
            );

            expect($interpolation->interpolateText('#{plain-token}', $this->env))->toBe('plain-token');
        });


        it('throws for interpolations with an empty variable name', function () {
            expect(fn() => $this->interpolation->interpolateText('#{$}', $this->env))
                ->toThrow(UndefinedSymbolException::class, 'Undefined variable: $');
        });


        it('throws for interpolations whose variable token contains invalid characters', function () {
            expect(fn() => $this->interpolation->interpolateText('#{$foo!}', $this->env))
                ->toThrow(UndefinedSymbolException::class, 'Undefined variable: $foo');
        });


        it('still evaluates arithmetic interpolations', function () {
            $result = $this->interpolation->interpolateText('#{1 + 2}', $this->env);

            expect($result)->toBe('3');
        });


        it('falls back to raw template content when quoted interpolation is never closed', function () {
            expect($this->interpolation->interpolateText('#{ "#{ "a{" x }" }', $this->env))->toBe('a{ x');
        });


        it('keeps nested interpolation as literal when its closing brace is missing', function () {
            expect($this->interpolation->interpolateText('#{ #{ "a{" x }}', $this->env))->toBe('a{ x');
        });


        it('skips escaped hashes when tracking quote state before nested interpolation', function () {
            expect($this->interpolation->interpolateText('#{a\\\\#{b}}', $this->env))->toBe('a\\\\ b');
        });


        it('treats a quoted fragment with an inner quote before interpolation as a literal', function () {
            expect($this->interpolation->interpolateText('#{ "a"#{b}"" }', $this->env))->toBe('a b ');
        });
    });
});

describe('Interpolation with explicit ports', function () {
    it('keeps literal text and protects escaped hashes without using expression ports', function () {
        $parser    = mock(ExpressionParserInterface::class);
        $values    = mock(AstValueEvaluatorInterface::class);
        $formatter = mock(AstValueFormatterInterface::class);

        $parser->shouldNotReceive('parseInlineExpression');
        $values->shouldNotReceive('evaluate');
        $formatter->shouldNotReceive('format');

        $interpolation = new Interpolation($parser, $values, $formatter);
        $env           = new Environment();

        expect($interpolation->interpolateText('literal π', $env))->toBe('literal π')
            ->and($interpolation->replaceInterpolations('\\#{literal}', $env))
            ->toBe(StringEscapeDecoder::PROTECTED_HASH . '{literal}')
            ->and($interpolation->replaceInterpolations('#{"π"}', $env, true))->toBe('π');
    });

    it('passes expression nodes through evaluation and formatting in the same environment', function () {
        $parser    = mock(ExpressionParserInterface::class);
        $values    = mock(AstValueEvaluatorInterface::class);
        $formatter = mock(AstValueFormatterInterface::class);
        $env       = new Environment();
        $parsed    = new NumberNode(1);
        $evaluated = new NumberNode(3, 'px');

        $parser->shouldReceive('parseInlineExpression')->once()->with('1 + 2')->andReturn($parsed);
        $values->shouldReceive('evaluate')->once()->with($parsed, $env)->andReturn($evaluated);
        $formatter->shouldReceive('format')->once()->with($evaluated, $env)->andReturn('3px');

        expect((new Interpolation($parser, $values, $formatter))->replaceInterpolations('a#{1 + 2}b', $env))
            ->toBe('a3pxb');
    });

    it('resolves a qualified variable without parsing and preserves list interpolation rules', function () {
        $parser    = mock(ExpressionParserInterface::class);
        $values    = mock(AstValueEvaluatorInterface::class);
        $formatter = mock(AstValueFormatterInterface::class);
        $env       = new Environment();
        $number    = new NumberNode(2);

        $list = new ListNode([
            new StringNode("first\nsecond", true),
            new NullNode(),
            new StringNode('/', isSlashOperator: true),
            $number,
        ], 'space', true);

        $parser->shouldNotReceive('parseInlineExpression');

        $values->shouldReceive('evaluate')->once()->withArgs(
            fn(AstNode $node, Environment $actualEnv): bool => $node instanceof VariableReferenceNode
                && $node->name === 'theme.label'
                && $actualEnv === $env,
        )->andReturn($list);

        $formatter->shouldReceive('format')->once()->with($number, $env)->andReturn('2');

        expect((new Interpolation($parser, $values, $formatter))->replaceInterpolations('#{$theme.label}', $env))
            ->toBe('[first second/2]');
    });

    it('passes a complete Unicode variable name to the expression parser', function () {
        $parser    = mock(ExpressionParserInterface::class);
        $values    = mock(AstValueEvaluatorInterface::class);
        $formatter = mock(AstValueFormatterInterface::class);
        $env       = new Environment();
        $variable  = new VariableReferenceNode('имя');

        $parser->shouldReceive('parseInlineExpression')->once()->with('$имя')->andReturn($variable);
        $values->shouldReceive('evaluate')->once()->with($variable, $env)->andReturn(new StringNode('значение'));
        $formatter->shouldNotReceive('format');

        expect((new Interpolation($parser, $values, $formatter))->replaceInterpolations('#{$имя}', $env))
            ->toBe('значение');
    });

    it('preserves the compiler frontend syntax exception boundary', function () {
        $syntax = new class ('Invalid interpolation.', 7, 11) extends SyntaxException {};

        $parser = new class ($syntax) implements ExpressionParserInterface, StylesheetParserInterface {
            public function __construct(private readonly SyntaxException $syntax) {}

            public function parse(string $source, ParseOptions $options = new ParseOptions()): ParsedStylesheet
            {
                return new ParsedStylesheet(new RootNode(), $source);
            }

            public function parseInlineExpression(string $expr, ParseOptions $options = new ParseOptions()): AstNode
            {
                throw $this->syntax;
            }
        };

        $values    = mock(AstValueEvaluatorInterface::class);
        $formatter = mock(AstValueFormatterInterface::class);

        $values->shouldNotReceive('evaluate');
        $formatter->shouldNotReceive('format');

        $interpolation = new Interpolation(new CompilerFrontend($parser), $values, $formatter);

        try {
            $interpolation->replaceInterpolations('#{invalid expression}', new Environment());
            test()->fail('Expected a compilation syntax exception.');
        } catch (CompilationSyntaxException $exception) {
            expect($exception->getPrevious())->toBe($syntax)
                ->and($exception->getMessage())->toBe('Invalid interpolation.')
                ->and($exception->sourceLine)->toBe(7)
                ->and($exception->sourceColumn)->toBe(11);
        }
    });
});
