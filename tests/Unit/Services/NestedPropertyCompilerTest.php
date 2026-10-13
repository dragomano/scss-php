<?php

declare(strict_types=1);

use Bugo\SCSS\CompilerContext;
use Bugo\SCSS\Exceptions\InvalidLoopBoundaryException;
use Bugo\SCSS\Exceptions\SassErrorException;
use Bugo\SCSS\NodeDispatcherInterface;
use Bugo\SCSS\Nodes\AstNode;
use Bugo\SCSS\Nodes\ColorNode;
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
use Bugo\SCSS\Parser;
use Bugo\SCSS\Runtime\Environment;
use Bugo\SCSS\Runtime\Scope;
use Bugo\SCSS\Runtime\TraversalContext;
use Bugo\SCSS\Services\AstValueEvaluatorInterface;
use Bugo\SCSS\Services\AstValueFormatterInterface;
use Bugo\SCSS\Services\ModuleVariableAssigner;
use Bugo\SCSS\Services\NestedPropertyCompiler;
use Bugo\SCSS\Style;
use Bugo\SCSS\Values\NamedColorCompressor;
use Tests\Support\RuntimeFactory;

describe('NestedPropertyCompiler', function () {
    beforeEach(function () {
        $this->ctx = new CompilerContext();
        $this->runtime = RuntimeFactory::createRuntime(context: $this->ctx);
        $this->compiler = RuntimeFactory::createNestedPropertyCompiler($this->runtime, $this->ctx->functionRegistry);
    });

    describe('compile()', function () {
        beforeEach(function () {
            $valueEvaluator = new class implements AstValueEvaluatorInterface {
                public function evaluate(AstNode $node, Environment $env): AstNode
                {
                    if ($node instanceof StringNode && $node->value === 'nullish') {
                        return new NullNode();
                    }

                    return $node;
                }
            };

            $this->testCompiler = new NestedPropertyCompiler(
                Style::COMPRESSED,
                $this->runtime->render(),
                RuntimeFactory::createInterpolation($this->runtime),
                $this->runtime->dispatcher(),
                new ModuleVariableAssigner($this->ctx->functionRegistry, $this->runtime->evaluation()),
                new NamedColorCompressor(),
                $valueEvaluator,
                new class implements AstValueFormatterInterface {
                    public function format(AstNode $node, Environment $env): string
                    {
                        if ($node instanceof StringNode || $node instanceof ColorNode) {
                            return $node->value;
                        }

                        return '';
                    }
                },
                new Parser(),
            );
        });

        it('applies variable and module declarations without producing output', function () {
            $env         = new Environment();
            $moduleScope = new Scope();

            $env->getCurrentScope()->addModule('theme', $moduleScope);

            $result = $this->testCompiler->compile([
                new VariableDeclarationNode('local-var', new StringNode('set')),
                new ModuleVarDeclarationNode('theme', 'accent', new StringNode('x')),
            ], $env, 0, 'border');

            /** @var StringNode $assignedValue */
            $assignedValue = $moduleScope->getAstVariable('accent');

            expect($result)->toBe('')
                ->and($env->getCurrentScope()->getVariable('local-var'))->toBeInstanceOf(StringNode::class)
                ->and($assignedValue)->toBeInstanceOf(StringNode::class)
                ->and($assignedValue->value)->toBe('x');
        });

        it('skips null values and compresses named colors when required', function () {
            $env = new Environment();

            $result = $this->testCompiler->compile([
                new DeclarationNode('style', new StringNode('nullish')),
                new DeclarationNode('color', new StringNode('red')),
            ], $env, 0, 'border');

            expect($result)->toBe('border-color: #f00;');
        });

        it('ignores non-rule children and rules without nested-property selectors', function () {
            $env = new Environment();

            $result = $this->testCompiler->compile([
                new StringNode('ignored'),
                new RuleNode('.child', [
                    new DeclarationNode('shade', new StringNode('blue')),
                ]),
            ], $env, 0, 'border');

            expect($result)->toBe('');
        });

        it('skips empty nested-property rule output and appends non-empty nested chunks', function () {
            $env = new Environment();

            $result = $this->testCompiler->compile([
                new RuleNode('accent:', []),
                new RuleNode('accent:', [
                    new DeclarationNode('shade', new StringNode('blue')),
                ]),
            ], $env, 0, 'border', 'solid');

            expect($result)->toBe("border: solid;\nborder-accent-shade: #00f;");
        });

        it('prefixes the active nested property during recursion and restores it', function () {
            $env = new Environment();

            $this->ctx->session()->outputState->nestedPropertyName = 'border';

            $result = $this->testCompiler->compile([
                new DeclarationNode('style', new StringNode('solid')),
            ], $env, 0, 'style', null);

            expect($result)->toBe('border-style-style: solid;')
                ->and($this->ctx->session()->outputState->nestedPropertyName)->toBe('border');
        });

        it('reads nested properties from the active session and restores them after errors', function () {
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
                    [new ForNode('i', new StringNode('bad'), new NumberNode(3), true)],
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
        });

        it('converts numeric string boundaries of for nodes inside nested property blocks', function () {
            $env = new Environment();

            $result = $this->testCompiler->compile([
                new ForNode('i', new StringNode('1'), new StringNode('3'), false, [
                    new DeclarationNode('style', new StringNode('red')),
                ]),
            ], $env, 0, 'border');

            expect($result)->toBe("border-style: #f00;\nborder-style: #f00;");
        });

        it('throws for non-numeric for-loop boundaries inside nested property blocks', function () {
            $env = new Environment();

            expect(fn() => $this->testCompiler->compile(
                [new ForNode('i', new StringNode('bad'), new NumberNode(3), true)],
                $env,
                0,
                'border',
            ))->toThrow(InvalidLoopBoundaryException::class)
                ->and(fn() => $this->testCompiler->compile(
                    [new ForNode('i', new NumberNode(1), new StringNode('bad'), true)],
                    $env,
                    0,
                    'border',
                ))->toThrow(InvalidLoopBoundaryException::class);
        });

        it('handles unresolved variable references as for-loop boundaries inside nested property blocks', function () {
            $env = new Environment();

            expect(fn() => $this->testCompiler->compile(
                [new ForNode('i', new VariableReferenceNode('undefined'), new NumberNode(3), true)],
                $env,
                0,
                'border',
            ))->toThrow(InvalidLoopBoundaryException::class);
        });

        it('attaches a comment to the previous same-line declaration inside nested property blocks', function () {
            $env = new Environment();

            $result = $this->testCompiler->compile([
                new DeclarationNode('style', new StringNode('red'), 1, 1),
                new CommentNode('x', false, 1, 1),
            ], $env, 0, 'border');

            expect($result)->toContain('border-style: #f00; /*x*/');
        });

        it('sets the flow control parent selector default when compiling nested conditionals', function () {
            $env = new Environment();

            $this->testCompiler->compile([
                new IfNode('true', [
                    new DeclarationNode('style', new StringNode('red')),
                ]),
            ], $env, 0, 'border');

            expect($env->getCurrentScope()->ruleExecutionState()->parentSelector())
                ->toBeInstanceOf(StringNode::class);
        });

        describe('base value evaluation', function () {
            it('emits an empty value for null evaluation results', function () {
                $env = new Environment();

                $result = $this->testCompiler->compile([], $env, 0, 'border', 'nullish');

                expect($result)->toBe('border: ;');
            });

            it('interpolates interpolation markers in the formatted base value', function () {
                $env = new Environment();
                $env->getCurrentScope()->setVariable('x', new StringNode('1'));

                $result = $this->testCompiler->compile([], $env, 0, 'border', 'a#{$x}b');

                expect($result)->toBe('border: a1b;');
            });
        });
    });

    it('restores the property and lexical scope when a recursive for body throws', function () {
        $env = new Environment();
        $scope = $env->getCurrentScope();
        $state = $this->runtime->render()->outputState();
        $state->nestedPropertyName = 'border';

        $dispatcher = mock(NodeDispatcherInterface::class);
        $dispatcher->shouldReceive('compileWithContext')->once()->andReturnUsing(
            function (AstNode $node, TraversalContext $ctx) use ($scope, $state): never {
                expect($node)->toBeInstanceOf(IfNode::class)
                    ->and($ctx->env->getCurrentScope())->not->toBe($scope)
                    ->and($state->nestedPropertyName)->toBe('border-edge');

                throw new SassErrorException('nested property failed');
            },
        );

        $compiler = new NestedPropertyCompiler(
            Style::EXPANDED,
            $this->runtime->render(),
            RuntimeFactory::createInterpolation($this->runtime),
            $dispatcher,
            new ModuleVariableAssigner($this->ctx->functionRegistry, $this->runtime->evaluation()),
            new NamedColorCompressor(),
            $this->runtime->evaluation(),
            mock(AstValueFormatterInterface::class),
            $this->runtime->frontend(),
        );

        expect(fn() => $compiler->compile([
            new ForNode('i', new NumberNode(1), new NumberNode(2), true, [new IfNode('true', [])]),
        ], $env, 0, 'edge'))->toThrow(SassErrorException::class, 'nested property failed');

        expect($env->getCurrentScope())->toBe($scope)
            ->and($state->nestedPropertyName)->toBe('border');
    });

    it('restores the captured property state when dispatch switches compilation sessions and throws', function () {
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
            new ModuleVariableAssigner($this->ctx->functionRegistry, $this->runtime->evaluation()),
            new NamedColorCompressor(),
            $this->runtime->evaluation(),
            mock(AstValueFormatterInterface::class),
            $this->runtime->frontend(),
        );

        try {
            expect(fn() => $compiler->compile([new IfNode('true', [])], new Environment(), 0, 'edge'))
                ->toThrow(SassErrorException::class, 'inner compilation failed');

            expect($outer->nestedPropertyName)->toBe('border')
                ->and($this->ctx->session()->outputState->nestedPropertyName)->toBe('inner');

            $this->ctx->leaveCompilation($outerSession);

            expect($this->runtime->render()->outputState())->toBe($outer)
                ->and($outer->nestedPropertyName)->toBe('border');
        } finally {
            $this->ctx->leaveCompilation($idle);
        }
    });

    it('keeps the raw nested property base value when its evaluation throws', function () {
        $env = new Environment();

        $result = $this->compiler->compile([], $env, 0, 'border', '$missing-var');

        expect($result)->toBe('border: $missing-var;');
    });

});
