<?php

declare(strict_types=1);

use Bugo\SCSS\CompilerContext;
use Bugo\SCSS\Exceptions\SassErrorException;
use Bugo\SCSS\NodeDispatcherInterface;
use Bugo\SCSS\Nodes\AstNode;
use Bugo\SCSS\Nodes\AtRootNode;
use Bugo\SCSS\Nodes\DeclarationNode;
use Bugo\SCSS\Nodes\RuleNode;
use Bugo\SCSS\Nodes\StringNode;
use Bugo\SCSS\Nodes\SupportsNode;
use Bugo\SCSS\Output\DeferredAtRuleChunk;
use Bugo\SCSS\Runtime\AtRuleContextEntry;
use Bugo\SCSS\Runtime\Environment;
use Bugo\SCSS\Runtime\TraversalContext;
use Bugo\SCSS\Selector\BubblingNodeNormalizer;
use Bugo\SCSS\Selector\NestedSelectorCombiner;
use Bugo\SCSS\Selector\SelectorTokenizer;
use Bugo\SCSS\Services\AtRootCompiler;
use Tests\Support\RuntimeFactory;

describe('AtRootCompiler', function () {
    beforeEach(function () {
        $this->ctx     = new CompilerContext();
        $this->runtime = RuntimeFactory::createRuntime(context: $this->ctx);
        $this->atRoot  = RuntimeFactory::createAtRootCompiler($this->runtime);
    });

    it(
        'restores the caller scope when dispatch throws with :queryMode rule',
        function (string $queryMode) {
            $env            = new Environment();
            $scope          = $env->getCurrentScope();
            $state          = $scope->ruleExecutionState();
            $parentSelector = '  .parent  ';
            $stack          = [AtRuleContextEntry::supports('(display: grid)')];

            $state->setParentSelector($parentSelector);
            $state->setAtRuleStack($stack);

            $child = new DeclarationNode('width', new StringNode('1px'));

            $dispatcher = mock(NodeDispatcherInterface::class);
            $dispatcher->shouldReceive('compileWithContext')->once()->andReturnUsing(
                function (AstNode $node, TraversalContext $ctx) use (
                    $env,
                    $scope,
                    $child,
                    $queryMode
                ): never {
                    $bodyState = $ctx->env->getCurrentScope()->ruleExecutionState();
                    expect($ctx->env)->toBe($env)
                        ->and($ctx->indent)->toBe(0)
                        ->and($ctx->env->getCurrentScope())->not->toBe($scope)
                        ->and($bodyState->atRootContext())->toBeTrue();

                    if ($queryMode === 'with') {
                        expect($bodyState->atRootExcludesRule())->toBeFalse()
                            ->and($node)->toBeInstanceOf(RuleNode::class);
                        /** @var RuleNode $node */
                        expect($node->selector)->toBe('.parent')
                            ->and($node->children)->toBe([$child]);
                    } else {
                        expect($bodyState->atRootExcludesRule())->toBeTrue()
                            ->and($node)->toBeInstanceOf(SupportsNode::class);
                        /** @var SupportsNode $node */
                        expect($node->condition)->toBe('(display: grid)')
                            ->and($node->body)->toBe([$child]);
                    }

                    throw new SassErrorException('at-root dispatch failed');
                },
            );

            $compiler = new AtRootCompiler(
                $this->runtime->render(),
                $dispatcher,
                new BubblingNodeNormalizer(new NestedSelectorCombiner(new SelectorTokenizer())),
            );

            expect(fn() => $compiler->compile(new AtRootNode([$child], $queryMode, [
                ' RULE ',
                'rule',
            ]), $env), )
                ->toThrow(SassErrorException::class, 'at-root dispatch failed');
            expect($env->getCurrentScope())->toBe($scope)
                ->and($state->parentSelector())->toBe($parentSelector)
                ->and($state->atRuleStack())->toBe($stack)
                ->and($state->atRootContext())->toBeNull()
                ->and($state->atRootExcludesRule())->toBeFalse();
        },
    )->with(['with', 'without']);

    describe('drainEscapes()', function () {
        it(
            'drains the active session and preserves outer chunks across nested runs',
            function () {
                $idle = $this->ctx->enterCompilation('outer.scss');

                $outer = $this->ctx->session()->outputState;
                $outer->deferral->atRuleStack = [
                    [new DeferredAtRuleChunk(1, 'outer')],
                    [new DeferredAtRuleChunk(2, 'nested')],
                ];

                $previous = $this->ctx->enterCompilation('inner.scss');

                $inner = $this->ctx->session()->outputState;
                $inner->deferral->atRuleStack = [[new DeferredAtRuleChunk(1, 'inner')]];

                expect($this->atRoot->drainEscapes())->toBe(['inner'])
                    ->and($inner->deferral->atRuleStack)->toBe([])
                    ->and($outer->deferral->atRuleStack)->toHaveCount(2);

                $this->ctx->leaveCompilation($previous);

                expect($this->atRoot->drainEscapes())->toBe([])
                    ->and($outer->deferral->atRuleStack)->toEqual([
                        [
                            new DeferredAtRuleChunk(1, 'outer'),
                            new DeferredAtRuleChunk(1, 'nested'),
                        ],
                    ])
                    ->and($this->atRoot->drainEscapes())->toBe(['outer', 'nested']);

                $this->ctx->leaveCompilation($idle);
                $this->ctx->enterCompilation('next.scss');

                expect($this->atRoot->drainEscapes())->toBe([]);
            },
        );

        it('skips empty deferred chunks', function () {
            $this->ctx->session()->outputState->deferral->atRuleStack = [[
                new DeferredAtRuleChunk(1, ''),
            ]];

            expect($this->atRoot->drainEscapes())->toBe([])
                ->and($this->ctx->session()->outputState->deferral->atRuleStack)->toBe([]);
        });

        it('moves deeper deferred chunks to the parent stack level', function () {
            $this->ctx->session()->outputState->deferral->atRuleStack = [
                [],
                [new DeferredAtRuleChunk(2, 'nested')],
            ];

            $result = $this->atRoot->drainEscapes();

            expect($result)->toBe([])
                ->and($this->ctx->session()->outputState->deferral->atRuleStack)->toEqual([
                    [new DeferredAtRuleChunk(1, 'nested')],
                ]);
        });

        it('returns deferred chunks outside when no parent at-rule level exists', function () {
            $this->ctx->session()->outputState->deferral->atRuleStack = [[
                new DeferredAtRuleChunk(2, 'outside'),
            ]];

            expect($this->atRoot->drainEscapes())->toBe(['outside'])
                ->and($this->ctx->session()->outputState->deferral->atRuleStack)->toBe([]);
        });
    });

    describe('compile()', function () {
        it(
            'preserves the current stack when at-root query rules normalize to an empty list',
            function () {
                $env = new Environment();
                $env->getCurrentScope()->ruleExecutionState()->setAtRuleStack([
                    AtRuleContextEntry::directive('media'),
                ]);

                $result = $this->atRoot->compile(
                    new AtRootNode(
                        [new DeclarationNode('color', new StringNode('red'))],
                        'with',
                        [' ', ''],
                    ),
                    $env,
                );

                expect($result)->toBe([
                    'chunk'           => "@media {\n  color: red;\n}",
                    'escapeLevels'    => 1,
                    'splitParentRule' => false,
                ]);
            },
        );

        it('keeps rule context only for matching at-root query modes and rules', function () {
            $env = new Environment();
            $env->getCurrentScope()->ruleExecutionState()->setParentSelector('.parent');
            $env->getCurrentScope()->ruleExecutionState()->setAtRuleStack([
                AtRuleContextEntry::supports('(display: grid)'),
            ]);

            $withSupports = $this->atRoot->compile(
                new AtRootNode(
                    [new DeclarationNode('color', new StringNode('red'))],
                    'with',
                    ['supports'],
                ),
                $env,
            );

            $withRule = $this->atRoot->compile(
                new AtRootNode(
                    [new DeclarationNode('color', new StringNode('red'))],
                    'with',
                    ['rule'],
                ),
                $env,
            );

            $withoutRule = $this->atRoot->compile(
                new AtRootNode(
                    [new DeclarationNode('color', new StringNode('red'))],
                    'without',
                    ['rule'],
                ),
                $env,
            );

            $invalidMode = $this->atRoot->compile(
                new AtRootNode(
                    [new DeclarationNode('color', new StringNode('red'))],
                    'invalid',
                    ['rule'],
                ),
                $env,
            );

            expect($withSupports['chunk'])->toBe(
                "@supports (display: grid) {\n  color: red;\n}",
            )
                ->and($withRule['chunk'])->toBe('.parent {' . "\n  color: red;\n}")
                ->and($withoutRule['chunk'])->toBe(
                    "@supports (display: grid) {\n  color: red;\n}",
                )
                ->and($invalidMode['chunk'])->toBe(
                    "@supports (display: grid) {\n  color: red;\n}",
                );
        });

        it('drops unmatched directive entries from at-root query filtering', function () {
            $env = new Environment();
            $env->getCurrentScope()->ruleExecutionState()->setAtRuleStack([
                AtRuleContextEntry::directive('font-face'),
            ]);

            $result = $this->atRoot->compile(
                new AtRootNode(
                    [new DeclarationNode('color', new StringNode('red'))],
                    'with',
                    ['media'],
                ),
                $env,
            );

            expect($result)->toBe([
                'chunk'           => 'color: red;',
                'escapeLevels'    => 1,
                'splitParentRule' => false,
            ]);
        });

        it('resolves parent references in kept rules inside at-root bodies', function () {
            $env = new Environment();
            $env->getCurrentScope()->ruleExecutionState()->setParentSelector('.parent');

            $result = $this->atRoot->compile(
                new AtRootNode(
                    [
                        new RuleNode('&-child', [
                            new DeclarationNode('color', new StringNode('red')),
                        ]),
                    ],
                    'with',
                    ['rule'],
                ),
                $env,
            );

            expect($result['chunk'])->toContain('.parent-child');
        });

        it(
            'wraps declarations with the parent selector but leaves rules and nested at-root nodes unchanged',
            function () {
                $env = new Environment();
                $env->getCurrentScope()->ruleExecutionState()->setParentSelector('.parent');

                $result = $this->atRoot->compile(
                    new AtRootNode(
                        [
                            new RuleNode('.child', []),
                            new AtRootNode([]),
                            new DeclarationNode('color', new StringNode('red')),
                        ],
                        'with',
                        ['rule'],
                    ),
                    $env,
                );

                expect($result['chunk'])->toBe(".parent {\n  color: red;\n}")
                    ->and($result['escapeLevels'])->toBe(0);
            },
        );
    });
});
