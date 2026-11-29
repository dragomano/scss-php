<?php

declare(strict_types=1);

use Bugo\SCSS\CompilerContext;
use Bugo\SCSS\Exceptions\SassErrorException;
use Bugo\SCSS\Handlers\Block\DeferredChunkManager;
use Bugo\SCSS\Handlers\Rule\RuleCompilationContext;
use Bugo\SCSS\NodeDispatcherInterface;
use Bugo\SCSS\Nodes\AtRootNode;
use Bugo\SCSS\Nodes\DeclarationNode;
use Bugo\SCSS\Nodes\DirectiveNode;
use Bugo\SCSS\Nodes\NumberNode;
use Bugo\SCSS\Nodes\RuleNode;
use Bugo\SCSS\Nodes\StringNode;
use Bugo\SCSS\Nodes\SupportsNode;
use Bugo\SCSS\Nodes\VariableDeclarationNode;
use Bugo\SCSS\Output\RawChunk;
use Bugo\SCSS\Runtime\AtRuleContextEntry;
use Bugo\SCSS\Runtime\TraversalContext;
use Bugo\SCSS\Selector\BubblingNodeNormalizer;
use Bugo\SCSS\Selector\NestedSelectorCombiner;
use Bugo\SCSS\Selector\SelectorTokenizer;
use Bugo\SCSS\Services\MediaQueryMerger;
use Bugo\SCSS\Services\Render;
use Bugo\SCSS\Style;
use Bugo\SCSS\Values\SassBoolean;
use Tests\Support\RuntimeFactory;

describe('DeferredChunkManager', function () {
    beforeEach(function () {
        $this->compilerContext = new CompilerContext();

        $this->runtime = RuntimeFactory::createRuntime(context: $this->compilerContext);
        $this->ctx     = RuntimeFactory::context();

        $this->manager = new DeferredChunkManager(
            $this->runtime->dispatcher(),
            Style::EXPANDED,
            RuntimeFactory::createVariableDeclarationApplier(
                $this->runtime,
                $this->compilerContext->functionRegistry,
            ),
            $this->runtime->render(),
            $this->runtime->selector(),
            RuntimeFactory::createInterpolation($this->runtime),
            new NestedSelectorCombiner(new SelectorTokenizer()),
            $this->runtime->text(),
            new MediaQueryMerger(new SelectorTokenizer()),
            RuntimeFactory::createNestedPropertyCompiler(
                $this->runtime,
                $this->compilerContext->functionRegistry,
            ),
            new BubblingNodeNormalizer(new NestedSelectorCombiner(new SelectorTokenizer())),
            RuntimeFactory::createAtRootCompiler($this->runtime),
        );
    });

    it('restores the directive stack when a merged media chunk throws', function () {
        $scope    = $this->ctx->env->getCurrentScope();
        $supports = AtRuleContextEntry::supports('(display: grid)');

        $stack = [$supports, AtRuleContextEntry::directive('media', 'screen')];
        $scope->ruleExecutionState()->setAtRuleStack($stack);

        $dispatcher = mock(NodeDispatcherInterface::class);
        $dispatcher->shouldReceive('compileWithContext')->once()->andReturnUsing(
            function (DirectiveNode $node, TraversalContext $ctx) use ($supports): never {
                expect($node->prelude)->toBe('screen and (min-width: 1)')
                    ->and(
                        $ctx->env->getCurrentScope()->ruleExecutionState()->atRuleStack(),
                    )->toBe(
                        [$supports],
                    );

                throw new SassErrorException('merged media failed');
            },
        );

        $manager = new DeferredChunkManager(
            $dispatcher,
            Style::EXPANDED,
            RuntimeFactory::createVariableDeclarationApplier(
                $this->runtime,
                $this->compilerContext->functionRegistry,
            ),
            $this->runtime->render(),
            $this->runtime->selector(),
            RuntimeFactory::createInterpolation($this->runtime),
            new NestedSelectorCombiner(new SelectorTokenizer()),
            $this->runtime->text(),
            new MediaQueryMerger(new SelectorTokenizer()),
            RuntimeFactory::createNestedPropertyCompiler(
                $this->runtime,
                $this->compilerContext->functionRegistry,
            ),
            new BubblingNodeNormalizer(new NestedSelectorCombiner(new SelectorTokenizer())),
            RuntimeFactory::createAtRootCompiler($this->runtime),
        );

        expect(fn() => $manager->compileInterleavedBubblingChunk(
            '.host',
            $scope,
            new DirectiveNode(
                'media',
                '(min-width: 1)',
                [],
                true,
            ),
            $this->ctx,
        ))->toThrow(SassErrorException::class, 'merged media failed');

        expect($scope->ruleExecutionState()->atRuleStack())->toBe($stack);
    });

    it('returns false when there is no deferred at-rule stack', function () {
        expect($this->manager->appendDeferredAtRuleChunk(1, '@media print {}'))->toBeFalse();
    });

    it(
        'adds a newline between multiple leading root chunks when building the rule result',
        function () {
            $result = $this->manager->buildRuleResult(
                '',
                [new RawChunk('first'), new RawChunk('second')],
                [],
            );

            expect($result)->toBe("first\n" . Render::CONTINUATION_MARK . "second\n");
        },
    );

    it(
        'collects merged media chunks into leading root chunks when children were not rendered yet',
        function () {
            $scope = $this->ctx->env->getCurrentScope();
            $scope->ruleExecutionState()->setAtRuleStack([
                AtRuleContextEntry::directive('media', 'screen'),
            ]);

            $leading  = [];
            $trailing = [];
            $child    = new DirectiveNode(
                'media',
                '(min-width: 1)',
                [
                    new RuleNode('.item', [
                        new DeclarationNode('color', new StringNode('red')),
                    ]),
                ],
                true,
            );

            $this->manager->collectRuleBubblingChunk(
                $leading,
                $trailing,
                false,
                '.host',
                $scope,
                $child,
                $this->ctx,
            );

            expect($leading)->toHaveCount(1)
                ->and($leading[0]->content())->toContain('@media screen and (min-width: 1)')
                ->and($trailing)->toBe([])
                ->and($scope->ruleExecutionState()->atRuleStack())->toEqual([
                    AtRuleContextEntry::directive('media', 'screen'),
                ]);
        },
    );

    it('defers merged media chunks into the at-rule stack when available', function () {
        $scope = $this->ctx->env->getCurrentScope();
        $scope->ruleExecutionState()->setAtRuleStack([
            AtRuleContextEntry::directive('media', 'screen'),
        ]);

        $this->runtime->render()->outputState()->deferral->atRuleStack[] = [];

        $leading  = [];
        $trailing = [];
        $child    = new DirectiveNode(
            'media',
            '(min-width: 1)',
            [
                new RuleNode('.item', [new DeclarationNode('color', new StringNode('red'))]),
            ],
            true,
        );

        $this->manager->collectRuleBubblingChunk(
            $leading,
            $trailing,
            false,
            '.host',
            $scope,
            $child,
            $this->ctx,
        );

        expect($leading)->toBe([])
            ->and($trailing)->toBe([])
            ->and(
                $this->runtime->render()->outputState()->deferral->atRuleStack[0],
            )->toHaveCount(
                1,
            )
            ->and(
                $this->runtime->render()->outputState()->deferral->atRuleStack[0][0]->levels,
            )->toBe(
                1,
            )
            ->and($this->runtime->render()->outputState()->deferral->atRuleStack[0][0]->chunk)
            ->toContain('@media screen and (min-width: 1)');
    });

    it(
        'collects merged media chunks into trailing root chunks after children were rendered',
        function () {
            $scope = $this->ctx->env->getCurrentScope();
            $scope->ruleExecutionState()->setAtRuleStack([
                AtRuleContextEntry::directive('media', 'screen'),
            ]);

            $leading  = [];
            $trailing = [];
            $child    = new DirectiveNode(
                'media',
                '(min-width: 1)',
                [
                    new RuleNode('.item', [
                        new DeclarationNode('color', new StringNode('red')),
                    ]),
                ],
                true,
            );

            $this->manager->collectRuleBubblingChunk(
                $leading,
                $trailing,
                true,
                '.host',
                $scope,
                $child,
                $this->ctx,
            );

            expect($leading)->toBe([])
                ->and($trailing)->toHaveCount(1)
                ->and($trailing[0]->content())->toContain('@media screen and (min-width: 1)');
        },
    );

    it(
        'collects non-media bubbling chunks into trailing root chunks after children were rendered',
        function () {
            $scope    = $this->ctx->env->getCurrentScope();
            $leading  = [];
            $trailing = [];
            $child    = new SupportsNode('(display: grid)', [
                new RuleNode('.item', [new DeclarationNode('color', new StringNode('red'))]),
            ]);

            $this->manager->collectRuleBubblingChunk(
                $leading,
                $trailing,
                true,
                '.host',
                $scope,
                $child,
                $this->ctx,
            );

            expect($leading)->toBe([])
                ->and($trailing)->toHaveCount(1)
                ->and($trailing[0]->content())->toContain('@supports (display: grid)')
                ->and($trailing[0]->content())->toContain('.host .item');
        },
    );

    it('ignores empty @at-root chunks when collecting rule output', function () {
        $rule = new RuleCompilationContext(
            new RuleNode('.host'),
            $this->ctx,
            '',
            $this->ctx,
        );

        $this->manager->collectRuleAtRootChunk($rule, new AtRootNode());

        expect($rule->leadingRootChunks)->toBe([])
            ->and($rule->trailingRootChunks)->toBe([]);
    });

    it(
        'appends escaped @at-root chunks to trailing root chunks when deferral is unavailable',
        function () {
            $this->ctx->env->getCurrentScope()->ruleExecutionState()->setAtRuleStack([
                AtRuleContextEntry::directive('media', 'screen'),
            ]);

            $rule = new RuleCompilationContext(
                new RuleNode('.host'),
                $this->ctx,
                '',
                $this->ctx,
            );
            $child = new AtRootNode([
                new RuleNode('.outside', [
                    new DeclarationNode('color', new StringNode('red')),
                ]),
            ]);

            $this->manager->collectRuleAtRootChunk($rule, $child);

            expect($rule->trailingRootChunks)->toHaveCount(1)
                ->and($rule->trailingRootChunks[0]->content())->toContain('.outside')
                ->and($rule->trailingRootChunks[0]->content())->toContain('color: red');
        },
    );

    it(
        'collects non-escaped @at-root chunks into leading root chunks while the rule has no output',
        function () {
            $rule = new RuleCompilationContext(
                new RuleNode('.host'),
                $this->ctx,
                '',
                $this->ctx,
            );
            $child = new AtRootNode(
                [
                    new RuleNode('.outside', [
                        new DeclarationNode('color', new StringNode('red')),
                    ]),
                ],
                'without',
                ['all'],
            );

            $this->manager->collectRuleAtRootChunk($rule, $child);

            expect($rule->leadingRootChunks)->toHaveCount(1)
                ->and($rule->leadingRootChunks[0]->content())->toContain('.outside')
                ->and($rule->leadingRootChunks[0]->content())->toContain('color: red')
                ->and($rule->trailingRootChunks)->toBe([]);
        },
    );

    it(
        'returns immediately when there is no deferred at-root stack to interleave',
        function () {
            $output  = '.foo { color: red; }';
            $leading = [];
            $state   = new class {
                public bool $hasRendered = true;

                public bool $contains = false;
            };

            $this->manager->interleaveDeferredRootChunks(
                $output,
                $state->hasRendered,
                '',
                $state->contains,
                0,
                $leading,
            );

            expect($leading)->toBe([])
                ->and($output)->toBe('.foo { color: red; }')
                ->and($state->hasRendered)->toBeTrue()
                ->and($state->contains)->toBeFalse();
        },
    );

    it('returns immediately for empty included @at-root chunks', function () {
        $output = '';
        $state  = new class {
            public bool $first = true;
        };

        $this->manager->appendIncludeAtRootChunk(
            $output,
            $state->first,
            new AtRootNode(),
            $this->ctx,
        );
        $this->manager->appendOutputChunk(
            $output,
            $state->first,
            new RawChunk('.after {}'),
        );

        expect($output)->toBe('.after {}')
            ->and($state->first)->toBeFalse();
    });

    it(
        'appends escaped included @at-root chunks directly to output without a parent selector',
        function () {
            $this->ctx->env->getCurrentScope()->ruleExecutionState()->setAtRuleStack([
                AtRuleContextEntry::directive('media', 'screen'),
            ]);

            $output = '';
            $state  = new class {
                public bool $first = true;
            };
            $child  = new AtRootNode([
                new RuleNode('.outside', [
                    new DeclarationNode('color', new StringNode('red')),
                ]),
            ]);

            $this->manager->appendIncludeAtRootChunk(
                $output,
                $state->first,
                $child,
                $this->ctx,
            );

            expect($output)->toContain('.outside')
                ->and($output)->toContain('color: red')
                ->and($state->first)->toBeFalse();
        },
    );

    it(
        'appends empty included bubbling directives directly to output without a parent selector',
        function () {
            $output = '';
            $state  = new class {
                public bool $first = true;
            };
            $child  = new DirectiveNode(
                'foo',
                'bar',
                [],
                true,
            );

            $this->manager->appendIncludeBubblingChunk(
                $output,
                $state->first,
                $child,
                $this->ctx,
            );

            expect($output)->toBe('@foo bar {}')
                ->and($state->first)->toBeFalse();
        },
    );

    it(
        'returns immediately for included bubbling chunks that compile to an empty chunk',
        function () {
            $output = '';
            $state  = new class {
                public bool $first = true;
            };
            $child  = new RuleNode('@font-face', []);

            $this->manager->appendIncludeBubblingChunk(
                $output,
                $state->first,
                $child,
                $this->ctx,
            );

            expect($output)->toBe('')
                ->and($state->first)->toBeTrue();
        },
    );

    it(
        'defers @font-face include bubbling chunks to the at-root stack after children were rendered',
        function () {
            $outputState = $this->runtime->render()->outputState();
            $outputState->deferral->bubblingStack[] = [];
            $outputState->deferral->atRootStack[]   = [];

            $output = '';
            $state  = new class {
                public bool $first = true;
            };
            $child  = new RuleNode('@font-face', [
                new DeclarationNode('font-family', new StringNode('Custom')),
            ]);

            $this->manager->appendIncludeBubblingChunk(
                $output,
                $state->first,
                $child,
                $this->ctx,
                true,
            );

            expect($output)->toBe('')
                ->and($outputState->deferral->atRootStack[0])->toHaveCount(1)
                ->and($outputState->deferral->atRootStack[0][0]->content())->toContain(
                    '@font-face',
                );
        },
    );

    it('defers non-directive include bubbling chunks to the bubbling stack', function () {
        $outputState = $this->runtime->render()->outputState();
        $outputState->deferral->bubblingStack[] = [];

        $output = '';
        $state  = new class {
            public bool $first = true;
        };
        $child  = new RuleNode('.item', [
            new DeclarationNode('color', new StringNode('red')),
        ]);

        $this->manager->appendIncludeBubblingChunk(
            $output,
            $state->first,
            $child,
            $this->ctx,
        );

        expect($output)->toBe('')
            ->and($outputState->deferral->bubblingStack[0])->toHaveCount(1)
            ->and($outputState->deferral->bubblingStack[0][0]->content())->toContain('.item');
    });

    it(
        'defers supports include bubbling chunks when only the bubbling stack is available',
        function () {
            $outputState = $this->runtime->render()->outputState();
            $outputState->deferral->bubblingStack[] = [];

            $output = '';
            $state  = new class {
                public bool $first = true;
            };
            $child  = new SupportsNode('(display: grid)', [
                new RuleNode('.item', [new DeclarationNode('color', new StringNode('red'))]),
            ]);

            $this->manager->appendIncludeBubblingChunk(
                $output,
                $state->first,
                $child,
                $this->ctx,
            );

            expect($output)->toBe('')
                ->and($state->first)->toBeTrue()
                ->and($outputState->deferral->bubblingStack[0])->toHaveCount(1)
                ->and($outputState->deferral->bubblingStack[0][0]->content())->toContain(
                    '@supports (display: grid)',
                );
        },
    );

    it(
        'appends bubbling include chunks directly to output when no deferral stack is available',
        function () {
            $output = '';
            $state  = new class {
                public bool $first = true;
            };
            $child  = new SupportsNode('(display: grid)', [
                new RuleNode('.item', [new DeclarationNode('color', new StringNode('red'))]),
            ]);

            $this->manager->appendIncludeBubblingChunk(
                $output,
                $state->first,
                $child,
                $this->ctx,
            );

            expect($output)->toContain('@supports (display: grid)')
                ->and($output)->toContain('color: red')
                ->and($state->first)->toBeFalse();
        },
    );

    it('appends nested property include chunks directly to output', function () {
        $output = '';
        $state  = new class {
            public bool $first = true;
        };
        $child  = new RuleNode('font:', [
            new DeclarationNode('size', new NumberNode(12, 'px')),
        ]);

        $this->manager->appendIncludedRuleChunk(
            $output,
            $state->first,
            $child,
            $this->ctx,
        );

        expect($output)->toBe('font-size: 12px;')
            ->and($state->first)->toBeFalse();
    });

    it('returns immediately for included rules that compile to an empty chunk', function () {
        $output = '';
        $state  = new class {
            public bool $first = true;
        };
        $child  = new RuleNode('.empty', []);

        $this->manager->appendIncludedRuleChunk(
            $output,
            $state->first,
            $child,
            $this->ctx,
        );

        expect($output)->toBe('')
            ->and($state->first)->toBeTrue();
    });

    it('adds a newline before appending subsequent output chunks', function () {
        $output = '';
        $state  = new class {
            public bool $first = true;
        };

        $this->manager->appendOutputChunk(
            $output,
            $state->first,
            new RawChunk('first'),
        );
        $this->manager->appendOutputChunk(
            $output,
            $state->first,
            new RawChunk('second'),
        );

        expect($output)->toBe("first\n" . Render::CONTINUATION_MARK . 'second')
            ->and($state->first)->toBeFalse();
    });

    it('returns false when there is no deferred bubbling stack', function () {
        expect($this->manager->appendDeferredBubblingChunk(new RawChunk('chunk')))->toBeFalse();
    });

    it('returns an interleaved merged media chunk when deferral is unavailable', function () {
        $scope = $this->ctx->env->getCurrentScope();
        $scope->ruleExecutionState()->setAtRuleStack([
            AtRuleContextEntry::directive('media', 'screen'),
        ]);

        $child = new DirectiveNode(
            'media',
            '(min-width: 1)',
            [
                new RuleNode('.item', [new DeclarationNode('color', new StringNode('red'))]),
            ],
            true,
        );

        $chunk = $this->manager->compileInterleavedBubblingChunk(
            '.host',
            $scope,
            $child,
            $this->ctx,
        );

        expect($chunk)->not->toBeNull()
            ->and($chunk->content())->toContain('@media screen and (min-width: 1)')
            ->and($chunk->content())->toContain('.host .item')
            ->and($scope->ruleExecutionState()->atRuleStack())->toEqual([
                AtRuleContextEntry::directive('media', 'screen'),
            ]);
    });

    it(
        'defers interleaved merged media chunks into the at-rule stack when available',
        function () {
            $scope = $this->ctx->env->getCurrentScope();
            $scope->ruleExecutionState()->setAtRuleStack([
                AtRuleContextEntry::directive('media', 'screen'),
            ]);

            $this->runtime->render()->outputState()->deferral->atRuleStack[] = [];

            $child = new DirectiveNode(
                'media',
                '(min-width: 1)',
                [
                    new RuleNode('.item', [
                        new DeclarationNode('color', new StringNode('red')),
                    ]),
                ],
                true,
            );

            $chunk = $this->manager->compileInterleavedBubblingChunk(
                '.host',
                $scope,
                $child,
                $this->ctx,
            );

            expect($chunk)->toBeNull()
                ->and(
                    $this->runtime->render()->outputState()->deferral->atRuleStack[0],
                )->toHaveCount(
                    1,
                )
                ->and(
                    $this->runtime->render()->outputState()->deferral->atRuleStack[0][0]->levels,
                )->toBe(
                    1,
                )
                ->and(
                    $this->runtime->render()->outputState()->deferral->atRuleStack[0][0]->chunk,
                )
                ->toContain('@media screen and (min-width: 1)');
        },
    );

    it('returns an interleaved chunk for empty bubbling directives', function () {
        $chunk = $this->manager->compileInterleavedBubblingChunk(
            '.host',
            $this->ctx->env->getCurrentScope(),
            new DirectiveNode(
                'foo',
                'bar',
                [],
                true,
            ),
            $this->ctx,
        );

        expect($chunk)->not->toBeNull()
            ->and($chunk->content())->toBe('@foo bar {}');
    });

    it('returns null for non-media interleaved chunks that compile to nothing', function () {
        $chunk = $this->manager->compileInterleavedBubblingChunk(
            '.host',
            $this->ctx->env->getCurrentScope(),
            new RuleNode('.empty', []),
            $this->ctx,
        );

        expect($chunk)->toBeNull();
    });

    it('returns null for empty interleaved merged media chunks', function () {
        $scope = $this->ctx->env->getCurrentScope();
        $scope->ruleExecutionState()->setAtRuleStack([
            AtRuleContextEntry::directive('media', 'screen'),
        ]);

        $chunk = $this->manager->compileInterleavedBubblingChunk(
            '.host',
            $scope,
            new DirectiveNode(
                'media',
                'print',
                [],
                true,
            ),
            $this->ctx,
        );

        expect($chunk)->toBeNull()
            ->and($scope->ruleExecutionState()->atRuleStack())->toEqual([
                AtRuleContextEntry::directive('media', 'screen'),
            ]);
    });

    it(
        'finds the last media prelude even when newer non-media entries are above it on the stack',
        function () {
            $scope = $this->ctx->env->getCurrentScope();
            $scope->ruleExecutionState()->setAtRuleStack([
                AtRuleContextEntry::directive('media', 'screen'),
                AtRuleContextEntry::supports('(display: grid)'),
            ]);

            $chunk = $this->manager->compileInterleavedBubblingChunk(
                '.host',
                $scope,
                new DirectiveNode(
                    'media',
                    '(min-width: 1)',
                    [
                        new RuleNode('.item', [
                            new DeclarationNode('color', new StringNode('red')),
                        ]),
                    ],
                    true,
                ),
                $this->ctx,
            );

            expect($chunk)->not->toBeNull()
                ->and($chunk->content())->toContain('@media screen and (min-width: 1)')
                ->and($scope->ruleExecutionState()->atRuleStack())->toEqual([
                    AtRuleContextEntry::directive('media', 'screen'),
                    AtRuleContextEntry::supports('(display: grid)'),
                ]);
        },
    );

    it(
        'flushes trailing root chunks before appending standalone nested rule chunks',
        function () {
            $output             = ".host {\n  color: red;\n}";
            $trailingRootChunks = [new RawChunk(".outside {\n  color: blue;\n}")];
            $parent             = new RuleNode('.host', []);
            $child              = new RuleNode('.child', [
                new DeclarationNode('margin', new StringNode('0')),
            ]);

            $state = new class {
                public bool $hasRenderedChildren = true;

                public bool $containsStandaloneNestedRuleChunks = false;
            };

            $this->manager->collectNestedRuleChunk(
                $output,
                $state->hasRenderedChildren,
                '',
                '.host',
                $parent,
                $child,
                $state->containsStandaloneNestedRuleChunks,
                $trailingRootChunks,
                $this->ctx,
            );

            expect($output)->toContain(
                ".host {\n  color: red;\n}\n}\n" . Render::CONTINUATION_MARK . '.outside',
            )
                ->and($output)->toContain(
                    ".outside {\n  color: blue;\n}\n" . Render::CONTINUATION_MARK . '.host .child',
                )
                ->and($trailingRootChunks)->toBe([])
                ->and($state->containsStandaloneNestedRuleChunks)->toBeTrue();
        },
    );

    it(
        'appends included @at-root chunks directly to output when root deferral is unavailable',
        function () {
            $output = '';
            $state  = new class {
                public bool $first = true;
            };
            $child  = new AtRootNode([
                new RuleNode('.outside', [
                    new DeclarationNode('color', new StringNode('red')),
                ]),
            ]);

            $this->manager->appendIncludeAtRootChunk(
                $output,
                $state->first,
                $child,
                $this->ctx,
            );

            expect($output)->toContain('.outside')
                ->and($output)->toContain('color: red')
                ->and($state->first)->toBeFalse();
        },
    );

    it('returns early when a merged media chunk compiles to nothing', function () {
        $scope = $this->ctx->env->getCurrentScope();
        $scope->ruleExecutionState()->setAtRuleStack([
            AtRuleContextEntry::directive('media', 'screen'),
        ]);

        $output = '';
        $state  = new class {
            public bool $first = true;
        };
        $child  = new DirectiveNode(
            'media',
            'print',
            [],
            true,
        );

        $this->manager->appendIncludeBubblingChunk(
            $output,
            $state->first,
            $child,
            $this->ctx,
        );

        expect($output)->toBe('')
            ->and($state->first)->toBeTrue();
    });

    it(
        'appends a merged media chunk to output when at-rule deferral is unavailable',
        function () {
            $scope = $this->ctx->env->getCurrentScope();
            $scope->ruleExecutionState()->setAtRuleStack([
                AtRuleContextEntry::directive('media', 'screen'),
            ]);

            $output = '';
            $state  = new class {
                public bool $first = true;
            };
            $child  = new DirectiveNode(
                'media',
                '(min-width: 1)',
                [
                    new RuleNode('.item', [
                        new DeclarationNode('color', new StringNode('red')),
                    ]),
                ],
                true,
            );

            $this->manager->appendIncludeBubblingChunk(
                $output,
                $state->first,
                $child,
                $this->ctx,
            );

            expect($output)->toContain('@media screen and (min-width: 1)')
                ->and($output)->toContain('color: red')
                ->and($state->first)->toBeFalse();
        },
    );

    it(
        'falls back to combining media preludes when the merge cannot be represented',
        function () {
            $scope = $this->ctx->env->getCurrentScope();
            $scope->ruleExecutionState()->setAtRuleStack([
                AtRuleContextEntry::directive('media', 'not screen'),
            ]);

            $output = '';
            $state  = new class {
                public bool $first = true;
            };
            $child  = new DirectiveNode(
                'media',
                'not print',
                [
                    new RuleNode('.item', [
                        new DeclarationNode('color', new StringNode('red')),
                    ]),
                ],
                true,
            );

            $this->manager->appendIncludeBubblingChunk(
                $output,
                $state->first,
                $child,
                $this->ctx,
            );

            expect($output)->toContain('@media not screen and not print')
                ->and($output)->toContain('color: red')
                ->and($state->first)->toBeFalse();
        },
    );

    it(
        'splits the parent rule block around a bubbling directive with a renderable sibling',
        function () {
            $scope = $this->ctx->env->getCurrentScope();
            $scope->ruleExecutionState()->setParentSelector('.host');

            $body = [
                new DeclarationNode('color', new StringNode('red')),
                new DirectiveNode(
                    'media',
                    '(min-width: 1)',
                    [
                        new RuleNode('.m', [
                            new DeclarationNode('color', new StringNode('green')),
                        ]),
                    ],
                    true,
                ),
                new VariableDeclarationNode('x', new StringNode('y')),
                new RuleNode('.b', [new DeclarationNode('margin', new StringNode('0'))]),
            ];

            $result = $this->manager->compileBodyChunks(
                $body,
                $this->ctx,
                $scope,
            );

            expect($result)->toContain('@media (min-width: 1)')
                ->and($result)->toContain('.host .m')
                ->and($result)->toContain('.host .b');
        },
    );

    it(
        'strips implicit included parents while preserving explicit references',
        function (bool $stripParent, string $selector, string $expected) {
            $scope = $this->ctx->env->getCurrentScope();
            $scope->ruleExecutionState()->setParentSelector('.host');
            $scope->ruleExecutionState()->setStripIncludedRuleParent($stripParent);
            $scope->setVariableLocal(
                '__at_root_strip_parent',
                SassBoolean::fromBool(! $stripParent),
            );

            $body = [
                new RuleNode($selector, [new DeclarationNode('color', new StringNode('red'))]),
            ];

            expect($this->manager->compileBodyChunks($body, $this->ctx, $scope))
                ->toEqualCss($expected . " {\n  color: red;\n}");
        },
    )->with([
        'implicit parent stripped'  => [true, '.leaf', '.leaf'],
        'explicit parent preserved' => [true, '&.leaf', '.host.leaf'],
        'implicit parent retained'  => [false, '.leaf', '.host .leaf'],
    ]);
});
