<?php

declare(strict_types=1);

use Bugo\SCSS\CompilerContext;
use Bugo\SCSS\Exceptions\InvalidLoopBoundaryException;
use Bugo\SCSS\Exceptions\SassErrorException;
use Bugo\SCSS\Exceptions\UndefinedSymbolException;
use Bugo\SCSS\NodeDispatcherInterface;
use Bugo\SCSS\Nodes\AstNode;
use Bugo\SCSS\Nodes\CommentNode;
use Bugo\SCSS\Nodes\DeclarationNode;
use Bugo\SCSS\Nodes\ForNode;
use Bugo\SCSS\Nodes\IfNode;
use Bugo\SCSS\Nodes\ModuleVarDeclarationNode;
use Bugo\SCSS\Nodes\NullNode;
use Bugo\SCSS\Nodes\NumberNode;
use Bugo\SCSS\Nodes\RuleNode;
use Bugo\SCSS\Nodes\StringNode;
use Bugo\SCSS\Nodes\VariableDeclarationNode;
use Bugo\SCSS\Nodes\VariableReferenceNode;
use Bugo\SCSS\Runtime\Environment;
use Bugo\SCSS\Runtime\Scope;
use Bugo\SCSS\Runtime\TraversalContext;
use Bugo\SCSS\Services\AstValueEvaluatorInterface;
use Bugo\SCSS\Services\Interpolation;
use Bugo\SCSS\Services\ModuleVariableAssigner;
use Bugo\SCSS\Services\NestedPropertyCompiler;
use Bugo\SCSS\Style;
use Bugo\SCSS\Values\NamedColorCompressor;
use Bugo\SCSS\Values\SassString;
use Bugo\SCSS\Values\SassValue;
use Tests\Support\RuntimeFactory;

describe('NestedPropertyCompiler', function () {
    beforeEach(function () {
        $this->ctx = new CompilerContext();
        $this->runtime = RuntimeFactory::createRuntime(context: $this->ctx);
        $this->compiler = RuntimeFactory::createNestedPropertyCompiler(
            $this->runtime,
            $this->ctx->functionRegistry,
        );
    });

    describe('compile()', function () {
        beforeEach(function () {
            $valueEvaluator = new class implements AstValueEvaluatorInterface {
                public function evaluate(AstNode $node, Environment $env): SassValue
                {
                    if ($node instanceof StringNode && $node->value === 'nullish') {
                        return (new \Bugo\SCSS\Values\ValueFactory())->fromAst(new NullNode());
                    }

                    return (new \Bugo\SCSS\Values\ValueFactory())->fromAst($node);
                }
            };

            $this->testCompiler = new NestedPropertyCompiler(
                Style::COMPRESSED,
                $this->runtime->render(),
                RuntimeFactory::createInterpolation($this->runtime),
                $this->runtime->dispatcher(),
                new ModuleVariableAssigner(
                    $this->ctx->functionRegistry,
                    $this->runtime->evaluation(),
                ),
                new NamedColorCompressor(),
                $valueEvaluator,
                $this->runtime->frontend(),
            );
        });

        it('applies variable and module declarations without producing output', function () {
            $env         = new Environment();
            $moduleScope = new Scope();
            $moduleScope->setVariableLocal('accent', new SassString('initial'));

            $env->getCurrentScope()->addModule('theme', $moduleScope);

            $result = $this->testCompiler->compile(
                [
                    new VariableDeclarationNode('local-var', new StringNode('set')),
                    new ModuleVarDeclarationNode(
                        'theme',
                        'accent',
                        new StringNode('x'),
                    ),
                ],
                $env,
                0,
                'border',
            );

            /** @var SassString $assignedValue */
            $assignedValue = $moduleScope->findVariableEntry('accent')?->value;

            expect($result)->toBe('')
                ->and($env->getCurrentScope()->getVariable('local-var'))->toBeInstanceOf(
                    SassString::class,
                )
                ->and($assignedValue)->toBeInstanceOf(SassString::class)
                ->and($assignedValue->value)->toBe('x');
        });

        it('skips null values and compresses named colors when required', function () {
            $env = new Environment();

            $result = $this->testCompiler->compile(
                [
                    new DeclarationNode('style', new StringNode('nullish')),
                    new DeclarationNode('color', new StringNode('red')),
                ],
                $env,
                0,
                'border',
            );

            expect($result)->toBe('border-color: #f00;');
        });

        it(
            'ignores non-rule children and rules without nested-property selectors',
            function () {
                $env = new Environment();

                $result = $this->testCompiler->compile(
                    [
                        new StringNode('ignored'),
                        new RuleNode('.child', [
                            new DeclarationNode('shade', new StringNode('blue')),
                        ]),
                    ],
                    $env,
                    0,
                    'border',
                );

                expect($result)->toBe('');
            },
        );

        it(
            'skips empty nested-property rule output and appends non-empty nested chunks',
            function () {
                $env = new Environment();

                $result = $this->testCompiler->compile(
                    [
                        new RuleNode('accent:', []),
                        new RuleNode('accent:', [
                            new DeclarationNode('shade', new StringNode('blue')),
                        ]),
                    ],
                    $env,
                    0,
                    'border',
                    'solid',
                );

                expect($result)->toBe("border: solid;\nborder-accent-shade: #00f;");
            },
        );

        it('prefixes the active nested property during recursion and restores it', function () {
            $env = new Environment();

            $this->ctx->session()->outputState->nestedPropertyName = 'border';

            $result = $this->testCompiler->compile(
                [
                    new DeclarationNode('style', new StringNode('solid')),
                ],
                $env,
                0,
                'style',
                null,
            );

            expect($result)->toBe('border-style-style: solid;')
                ->and($this->ctx->session()->outputState->nestedPropertyName)->toBe('border');
        });

        it(
            'reads nested properties from the active session and restores them after errors',
            function () {
                $idle = $this->ctx->enterCompilation('outer.scss');

                $outer = $this->ctx->session()->outputState;
                $outer->nestedPropertyName = 'border';

                $previous = $this->ctx->enterCompilation('inner.scss');

                $inner = $this->ctx->session()->outputState;
                $inner->nestedPropertyName = 'outline';

                $children = [new DeclarationNode('width', new StringNode('2px'))];

                expect($this->testCompiler->compile($children, new Environment(), 0, 'edge'))
                    ->toBe('outline-edge-width: 2px;')
                    ->and(fn() => $this->testCompiler->compile(
                        [new ForNode(
                            'i',
                            new StringNode('bad'),
                            new NumberNode(3),
                            true,
                        )],
                        new Environment(),
                        0,
                        'edge',
                    ))->toThrow(InvalidLoopBoundaryException::class)
                    ->and($inner->nestedPropertyName)->toBe('outline')
                    ->and($outer->nestedPropertyName)->toBe('border');

                $this->ctx->leaveCompilation($previous);

                expect($this->testCompiler->compile($children, new Environment(), 0, 'edge'))
                    ->toBe('border-edge-width: 2px;')
                    ->and($outer->nestedPropertyName)->toBe('border');

                $this->ctx->leaveCompilation($idle);
                $this->ctx->enterCompilation('next.scss');

                expect($this->testCompiler->compile($children, new Environment(), 0, 'edge'))
                    ->toBe('edge-width: 2px;')
                    ->and($this->ctx->session()->outputState->nestedPropertyName)->toBeNull();
            },
        );

        it(
            'converts numeric string boundaries of for nodes inside nested property blocks',
            function () {
                $env = new Environment();

                $result = $this->testCompiler->compile(
                    [
                        new ForNode(
                            'i',
                            new StringNode('1'),
                            new StringNode('3'),
                            false,
                            [
                                new DeclarationNode('style', new StringNode('red')),
                            ],
                        ),
                    ],
                    $env,
                    0,
                    'border',
                );

                expect($result)->toBe("border-style: #f00;\nborder-style: #f00;");
            },
        );

        it(
            'throws for non-numeric for-loop boundaries inside nested property blocks',
            function () {
                $env = new Environment();

                expect(fn() => $this->testCompiler->compile(
                    [new ForNode(
                        'i',
                        new StringNode('bad'),
                        new NumberNode(3),
                        true,
                    )],
                    $env,
                    0,
                    'border',
                ))->toThrow(InvalidLoopBoundaryException::class)
                    ->and(fn() => $this->testCompiler->compile(
                        [new ForNode(
                            'i',
                            new NumberNode(1),
                            new StringNode('bad'),
                            true,
                        )],
                        $env,
                        0,
                        'border',
                    ))->toThrow(InvalidLoopBoundaryException::class);
            },
        );

        it(
            'handles unresolved variable references as for-loop boundaries inside nested property blocks',
            function () {
                $env = new Environment();

                expect(fn() => $this->compiler->compile(
                    [
                        new ForNode(
                            'i',
                            new VariableReferenceNode('undefined'),
                            new NumberNode(3),
                            true,
                        ),
                    ],
                    $env,
                    0,
                    'border',
                ))->toThrow(UndefinedSymbolException::class, 'Undefined variable: $undefined');
            },
        );

        it(
            'attaches a comment to the previous same-line declaration inside nested property blocks',
            function () {
                $env = new Environment();

                $result = $this->testCompiler->compile(
                    [
                        new DeclarationNode(
                            'style',
                            new StringNode('red'),
                            1,
                            1,
                        ),
                        new CommentNode(
                            'x',
                            false,
                            1,
                            1,
                        ),
                    ],
                    $env,
                    0,
                    'border',
                );

                expect($result)->toContain('border-style: #f00; /*x*/');
            },
        );

        it(
            'sets the flow control parent selector default when compiling nested conditionals',
            function () {
                $env = new Environment();

                $this->testCompiler->compile(
                    [
                        new IfNode('true', [
                            new DeclarationNode('style', new StringNode('red')),
                        ]),
                    ],
                    $env,
                    0,
                    'border',
                );

                expect($env->getCurrentScope()->ruleExecutionState()->parentSelector())->toBe(
                    '',
                );
            },
        );

        describe('base value evaluation', function () {
            it('emits an empty value for null evaluation results', function () {
                $env = new Environment();

                $result = $this->testCompiler->compile(
                    [],
                    $env,
                    0,
                    'border',
                    'nullish',
                );

                expect($result)->toBe('border: ;');
            });

            it('preserves interpolation markers in the formatted base value', function () {
                $env = new Environment();
                $env->getCurrentScope()->setVariable('x', new SassString('1'));

                $result = $this->testCompiler->compile(
                    [],
                    $env,
                    0,
                    'border',
                    'a#{$x}b',
                );

                expect($result)->toBe('border: a#{$x}b;');
            });
        });
    });

    it('formats a prepared child value without reinterpreting its text', function () {
        $env       = new Environment();
        $source    = new VariableReferenceNode('value');
        $evaluated = new SassString('#{$must-not-evaluate}', true);
        $values    = mock(AstValueEvaluatorInterface::class);
        $values->shouldReceive('evaluate')->once()->with($source, $env)->andReturn($evaluated);
        $interpolation = mock(Interpolation::class);
        $interpolation->shouldReceive('interpolateText')->once()->with(
            'family',
            $env,
            Mockery::type(DeclarationNode::class),
        )->andReturn('family');

        $compiler = new NestedPropertyCompiler(
            Style::EXPANDED,
            $this->runtime->render(),
            $interpolation,
            $this->runtime->dispatcher(),
            new ModuleVariableAssigner(
                $this->ctx->functionRegistry,
                $this->runtime->evaluation(),
            ),
            new NamedColorCompressor(),
            $values,
            $this->runtime->frontend(),
        );

        expect($compiler->compile([new DeclarationNode('family', $source)], $env, 0, 'font'))
            ->toBe('font-family: "#{$must-not-evaluate}";');
    });

    it(
        'restores the property, lexical scope and mapped position when a recursive for body throws',
        function (bool $collectMappings) {
            $env = new Environment();
            $scope = $env->getCurrentScope();
            $state = $this->runtime->render()->outputState();
            $state->nestedPropertyName = 'border';
            $render = $this->runtime->render();
            $this->ctx->session()->sourceMapState->collectMappings = $collectMappings;
            $output = '';
            $render->appendChunk(
                $output,
                'before',
                new CommentNode(
                    'before',
                    false,
                    1,
                    1,
                ),
            );
            $saved = $render->savePosition();

            $dispatcher = mock(NodeDispatcherInterface::class);
            $dispatcher->shouldReceive('compileWithContext')->once()->andReturnUsing(
                function (AstNode $node, TraversalContext $ctx) use (
                    $scope,
                    $state,
                    $render
                ): never {
                    expect($node)->toBeInstanceOf(IfNode::class)
                        ->and($ctx->env->getCurrentScope())->not->toBe($scope)
                        ->and($state->nestedPropertyName)->toBe('border-edge');

                    $discarded = '';
                    $render->appendChunk(
                        $discarded,
                        'discarded',
                        new CommentNode(
                            'discarded',
                            false,
                            2,
                            1,
                        ),
                    );

                    throw new SassErrorException('nested property failed');
                },
            );

            $compiler = new NestedPropertyCompiler(
                Style::EXPANDED,
                $this->runtime->render(),
                RuntimeFactory::createInterpolation($this->runtime),
                $dispatcher,
                new ModuleVariableAssigner(
                    $this->ctx->functionRegistry,
                    $this->runtime->evaluation(),
                ),
                new NamedColorCompressor(),
                $this->runtime->evaluation(),
                $this->runtime->frontend(),
            );

            expect(fn() => $compiler->compile([
                new ForNode(
                    'i',
                    new NumberNode(1),
                    new NumberNode(2),
                    true,
                    [
                        new IfNode('true', []),
                    ],
                ),
            ], $env, 0, 'edge'))->toThrow(SassErrorException::class, 'nested property failed');

            expect($env->getCurrentScope())->toBe($scope)
                ->and($state->nestedPropertyName)->toBe('border');

            if ($collectMappings) {
                expect($render->savePosition())->toBe($saved);
            }
        },
    )->with([false, true]);

    it(
        'restores the captured property state when dispatch switches compilation sessions and throws',
        function () {
            $idle = $this->ctx->enterCompilation('outer.scss');
            $outerSession = $this->ctx->session();
            $outer = $outerSession->outputState;
            $outer->nestedPropertyName = 'border';

            $dispatcher = mock(NodeDispatcherInterface::class);
            $dispatcher->shouldReceive('compileWithContext')->once()->andReturnUsing(
                function (AstNode $node, TraversalContext $ctx) use ($outer): never {
                    expect($node)->toBeInstanceOf(IfNode::class)
                        ->and($outer->nestedPropertyName)->toBe('border-edge');

                    $this->ctx->enterCompilation('inner.scss');
                    $this->ctx->session()->outputState->nestedPropertyName = 'inner';

                    throw new SassErrorException('inner compilation failed');
                },
            );

            $compiler = new NestedPropertyCompiler(
                Style::EXPANDED,
                $this->runtime->render(),
                RuntimeFactory::createInterpolation($this->runtime),
                $dispatcher,
                new ModuleVariableAssigner(
                    $this->ctx->functionRegistry,
                    $this->runtime->evaluation(),
                ),
                new NamedColorCompressor(),
                $this->runtime->evaluation(),
                $this->runtime->frontend(),
            );

            try {
                expect(fn() => $compiler->compile(
                    [
                        new IfNode('true', []),
                    ],
                    new Environment(),
                    0,
                    'edge',
                ), )
                    ->toThrow(SassErrorException::class, 'inner compilation failed');

                expect($outer->nestedPropertyName)->toBe('border')
                    ->and($this->ctx->session()->outputState->nestedPropertyName)->toBe(
                        'inner',
                    );

                $this->ctx->leaveCompilation($outerSession);

                expect($this->runtime->render()->outputState())->toBe($outer)
                    ->and($outer->nestedPropertyName)->toBe('border');
            } finally {
                $this->ctx->leaveCompilation($idle);
            }
        },
    );

    it('keeps the raw nested property base value when its evaluation throws', function () {
        $env = new Environment();

        $result = $this->compiler->compile(
            [],
            $env,
            0,
            'border',
            '$missing-var',
        );

        expect($result)->toBe('border: $missing-var;');
    });
});
