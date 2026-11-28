<?php

declare(strict_types=1);

use Bugo\SCSS\Exceptions\CompilationSyntaxException;
use Bugo\SCSS\Exceptions\UndefinedSymbolException;
use Bugo\SCSS\ExpressionParserInterface;
use Bugo\SCSS\Nodes\AstNode;
use Bugo\SCSS\Nodes\NumberNode;
use Bugo\SCSS\Nodes\RootNode;
use Bugo\SCSS\Nodes\StringNode;
use Bugo\SCSS\Nodes\VariableReferenceNode;
use Bugo\SCSS\Output\ValueSerializer;
use Bugo\SCSS\Output\ValueSerializerInterface;
use Bugo\SCSS\Parser\Exceptions\SyntaxException;
use Bugo\SCSS\Parser\ParsedStylesheet;
use Bugo\SCSS\Parser\ParseOptions;
use Bugo\SCSS\Parser\Support\StringEscapeDecoder;
use Bugo\SCSS\Runtime\Environment;
use Bugo\SCSS\Runtime\Scope;
use Bugo\SCSS\Services\AstValueEvaluatorInterface;
use Bugo\SCSS\Services\CompilerFrontend;
use Bugo\SCSS\Services\Evaluation\ValueEvaluatorInterface;
use Bugo\SCSS\Services\Interpolation;
use Bugo\SCSS\Services\SlashDivisionEvaluator;
use Bugo\SCSS\Services\VariableResolver;
use Bugo\SCSS\Style;
use Bugo\SCSS\StylesheetParserInterface;
use Bugo\SCSS\Values\SassList;
use Bugo\SCSS\Values\SassNull;
use Bugo\SCSS\Values\SassNumber;
use Bugo\SCSS\Values\SassSlashOperator;
use Bugo\SCSS\Values\SassString;
use Bugo\SCSS\Values\SassValue;
use Tests\Support\RuntimeFactory;

describe('Interpolation', function () {
    beforeEach(function () {
        $this->interpolation = RuntimeFactory::createInterpolation();
        $this->env           = new Environment();
    });
    describe('interpolateText()', function () {
        it('replaces #{$var} with its value', function () {
            $this->env->getCurrentScope()->setVariable('name', new SassString('button'));

            expect($this->interpolation->interpolateText('.#{$name}', $this->env))->toBe(
                '.button',
            );
        });

        it('returns text unchanged when no interpolation present', function () {
            expect($this->interpolation->interpolateText('.plain', $this->env))->toBe('.plain');
        });

        it('handles multiple interpolations in one string', function () {
            $this->env->getCurrentScope()->setVariable('a', new SassString('x'));
            $this->env->getCurrentScope()->setVariable('b', new SassString('y'));

            expect($this->interpolation->interpolateText('#{$a}-#{$b}', $this->env))->toBe(
                'x-y',
            );
        });

        it('formats slash-separated lists in interpolations', function () {
            $this->env->getCurrentScope()->setVariable(
                'list',
                new SassList([new SassNumber(1), new SassNumber(2)], 'slash'),
            );

            expect($this->interpolation->interpolateText('#{$list}', $this->env))->toBe(
                '1 / 2',
            );
        });

        it('formats bracketed space-separated lists in interpolations', function () {
            $this->env->getCurrentScope()->setVariable(
                'list',
                new SassList(
                    [new SassString('alpha'), new SassString('beta')],
                    'space',
                    true,
                ),
            );

            expect($this->interpolation->interpolateText('#{$list}', $this->env))->toBe(
                '[alpha beta]',
            );
        });

        it('keeps trailing text when interpolation is not closed', function () {
            expect($this->interpolation->replaceInterpolations('a#{b', $this->env))->toBe(
                'a#{b',
            );
        });

        it('skips quoted braces when finding the end of an interpolation', function () {
            expect($this->interpolation->replaceInterpolations('#{ "}" }', $this->env))->toBe(
                '}',
            );
        });

        it(
            'skips loud comments with braces when finding the end of an interpolation',
            function () {
                expect(
                    $this->interpolation->replaceInterpolations('#{ a /* } */ b }', $this->env),
                )->toBe(
                    'a b',
                );
            },
        );

        it('preserves spacing of nested interpolation resolving to a space list', function () {
            expect(
                $this->interpolation->interpolateText('#{#{"["\'foo\'"]"}}', $this->env),
            )->toBe(
                '[ foo ]',
            );
        });

        it(
            'treats nested interpolation results as string literals inside expressions',
            function () {
                expect($this->interpolation->interpolateText('#{#{1}+#{2}}', $this->env))->toBe(
                    '12',
                );
            },
        );

        it('assembles quoted templates containing nested interpolations verbatim', function () {
            expect(
                $this->interpolation->interpolateText('"[#{"["\'foo\'"]"}]"', $this->env),
            )->toBe(
                '"[[ foo ]]"',
            );
        });
    });

    describe('interpolation edge cases', function () {
        it('returns empty string for empty interpolation expressions', function () {
            $result = $this->interpolation->interpolateText('#{}', $this->env);

            expect($result)->toBe('');
        });


        it(
            'returns original interpolation expression when parser does not yield a declaration',
            function () {
                $result = $this->interpolation->interpolateText(
                    '#{@if true {a:b}}',
                    $this->env,
                );

                expect($result)->toBe('@if true {a:b}');
            },
        );


        it(
            'returns original interpolation expression when parser does not yield a rule node',
            function () {
                $interpolation = new Interpolation(
                    RuntimeFactory::createFrontend(
                        new class implements ExpressionParserInterface {
                            public function parseInlineExpression(
                                string $expr,
                                ParseOptions $options = new ParseOptions(),
                            ): AstNode {
                                return new StringNode($expr);
                            }
                        },
                    ),
                    new class implements AstValueEvaluatorInterface {
                        public function evaluate(AstNode $node, Environment $env): SassValue
                        {
                            return (new \Bugo\SCSS\Values\ValueFactory())->fromAst($node);
                        }
                    },
                    new ValueSerializer(),
                    mock(SlashDivisionEvaluator::class),
                    Style::EXPANDED,
                    new VariableResolver(mock(ValueEvaluatorInterface::class)),
                );

                expect($interpolation->interpolateText('#{plain-token}', $this->env))->toBe(
                    'plain-token',
                );
            },
        );


        it('throws for interpolations with an empty variable name', function () {
            expect(fn() => $this->interpolation->interpolateText('#{$}', $this->env))
                ->toThrow(UndefinedSymbolException::class, 'Undefined variable: $');
        });


        it(
            'throws for interpolations whose variable token contains invalid characters',
            function () {
                expect(fn() => $this->interpolation->interpolateText('#{$foo!}', $this->env))
                    ->toThrow(UndefinedSymbolException::class, 'Undefined variable: $foo');
            },
        );


        it('still evaluates arithmetic interpolations', function () {
            $result = $this->interpolation->interpolateText('#{1 + 2}', $this->env);

            expect($result)->toBe('3');
        });


        it(
            'falls back to raw template content when quoted interpolation is never closed',
            function () {
                expect(
                    $this->interpolation->interpolateText('#{ "#{ "a{" x }" }', $this->env),
                )->toBe(
                    'a{ x',
                );
            },
        );


        it(
            'keeps nested interpolation as literal when its closing brace is missing',
            function () {
                expect(
                    $this->interpolation->interpolateText('#{ #{ "a{" x }}', $this->env),
                )->toBe(
                    'a{ x',
                );
            },
        );


        it(
            'skips escaped hashes when tracking quote state before nested interpolation',
            function () {
                expect($this->interpolation->interpolateText('#{a\\\\#{b}}', $this->env))->toBe(
                    'a\\\\ b',
                );
            },
        );


        it(
            'treats a quoted fragment with an inner quote before interpolation as a literal',
            function () {
                expect(
                    $this->interpolation->interpolateText('#{ "a"#{b}"" }', $this->env),
                )->toBe(
                    'a b ',
                );
            },
        );
    });
});

describe('Interpolation with explicit ports', function () {
    it(
        'keeps literal text and protects escaped hashes without using expression ports',
        function () {
            $parser    = mock(ExpressionParserInterface::class);
            $values    = mock(AstValueEvaluatorInterface::class);
            $serializer = mock(ValueSerializerInterface::class);

            $parser->shouldNotReceive('parseInlineExpression');
            $values->shouldNotReceive('evaluate');
            $serializer->shouldNotReceive('serialize');

            $interpolation = new Interpolation(
                RuntimeFactory::createFrontend($parser),
                $values,
                $serializer,
                mock(SlashDivisionEvaluator::class),
                Style::EXPANDED,
                new VariableResolver(mock(ValueEvaluatorInterface::class)),
            );
            $env           = new Environment();

            expect($interpolation->interpolateText('literal π', $env))->toBe('literal π')
                ->and($interpolation->replaceInterpolations('\\#{literal}', $env))
                ->toBe(StringEscapeDecoder::PROTECTED_HASH . '{literal}')
                ->and($interpolation->replaceInterpolations('#{"π"}', $env, true))->toBe('π');
        },
    );

    it(
        'passes expression nodes through evaluation and formatting in the same environment',
        function () {
            $parser    = mock(ExpressionParserInterface::class);
            $values    = mock(AstValueEvaluatorInterface::class);
            $serializer = mock(ValueSerializerInterface::class);
            $env       = new Environment();
            $parsed    = new NumberNode(1);
            $evaluated = new SassNumber(3, 'px');

            $parser->shouldReceive('parseInlineExpression')->once()->with('1 + 2')->andReturn(
                $parsed,
            );
            $values->shouldReceive('evaluate')->once()->with($parsed, $env)->andReturn(
                $evaluated,
            );
            $serializer->shouldReceive('serialize')->once()->with(
                $evaluated,
                Style::EXPANDED,
            )->andReturn('3px');

            expect((new Interpolation(
                RuntimeFactory::createFrontend($parser),
                $values,
                $serializer,
                mock(SlashDivisionEvaluator::class),
                Style::EXPANDED,
                new VariableResolver(mock(ValueEvaluatorInterface::class)),
            ))->replaceInterpolations('a#{1 + 2}b', $env), )
                ->toBe('a3pxb');
        },
    );

    it(
        'resolves a qualified variable without parsing and preserves list interpolation rules',
        function () {
            $parser    = mock(ExpressionParserInterface::class);
            $values    = mock(AstValueEvaluatorInterface::class);
            $serializer = mock(ValueSerializerInterface::class);
            $env       = new Environment();
            $number    = new SassNumber(2);

            $list = new SassList(
                [
                    new SassString("first\nsecond", true),
                    SassNull::instance(),
                    new SassSlashOperator(),
                    $number,
                ],
                'space',
                true,
            );

            $parser->shouldNotReceive('parseInlineExpression');

            $values->shouldNotReceive('evaluate');

            $theme = new Scope();
            $theme->setVariable('label', $list);
            $env->getCurrentScope()->addModule('theme', $theme);

            $serializer->shouldReceive('serialize')->once()->with(
                $list->items[2],
                Style::EXPANDED,
            )->andReturn('/');
            $serializer->shouldReceive('serialize')->once()->with(
                $number,
                Style::EXPANDED,
            )->andReturn('2');

            expect((new Interpolation(
                RuntimeFactory::createFrontend($parser),
                $values,
                $serializer,
                mock(SlashDivisionEvaluator::class),
                Style::EXPANDED,
                new VariableResolver(mock(ValueEvaluatorInterface::class)),
            ))->replaceInterpolations('#{$theme.label}', $env), )
                ->toBe('[first second/2]');
        },
    );

    it('passes a complete Unicode variable name to the expression parser', function () {
        $parser    = mock(ExpressionParserInterface::class);
        $values    = mock(AstValueEvaluatorInterface::class);
        $serializer = mock(ValueSerializerInterface::class);
        $env       = new Environment();
        $variable  = new VariableReferenceNode('имя');

        $parser->shouldReceive('parseInlineExpression')->once()->with('$имя')->andReturn(
            $variable,
        );
        $values->shouldReceive('evaluate')->once()->with($variable, $env)->andReturn(
            new SassString('значение'),
        );
        $serializer->shouldNotReceive('serialize');

        expect((new Interpolation(
            RuntimeFactory::createFrontend($parser),
            $values,
            $serializer,
            mock(SlashDivisionEvaluator::class),
            Style::EXPANDED,
            new VariableResolver(mock(ValueEvaluatorInterface::class)),
        ))->replaceInterpolations('#{$имя}', $env), )
            ->toBe('значение');
    });

    it(
        'preserves the compiler frontend syntax exception boundary',
        function () {
            $syntax = new class ('Invalid interpolation.', 7, 11) extends SyntaxException {};

            $parser = new class ($syntax) implements
                ExpressionParserInterface,
                StylesheetParserInterface {
                public function __construct(private readonly SyntaxException $syntax) {}

                public function parse(
                    string $source,
                    ParseOptions $options = new ParseOptions(),
                ): ParsedStylesheet {
                    return new ParsedStylesheet(new RootNode(), $source);
                }

                public function parseInlineExpression(
                    string $expr,
                    ParseOptions $options = new ParseOptions(),
                ): AstNode {
                    throw $this->syntax;
                }
            };

            $values	= mock(AstValueEvaluatorInterface::class);
            $serializer = mock(ValueSerializerInterface::class);

            $values->shouldNotReceive('evaluate');
            $serializer->shouldNotReceive('serialize');

            $interpolation = new Interpolation(
                new CompilerFrontend($parser),
                $values,
                $serializer,
                mock(SlashDivisionEvaluator::class),
                Style::EXPANDED,
                new VariableResolver(mock(ValueEvaluatorInterface::class)),
            );

            try {
                $interpolation->replaceInterpolations(
                    '#{invalid expression}',
                    new Environment(),
                );
                test()->fail('Expected a compilation syntax exception.');
            } catch (CompilationSyntaxException $exception) {
                expect($exception->getPrevious())->toBe($syntax)
                    ->and($exception->getMessage())->toBe('Invalid interpolation.')
                    ->and($exception->sourceLine)->toBe(7)
                    ->and($exception->sourceColumn)->toBe(11);
            }
        },
    );
});
