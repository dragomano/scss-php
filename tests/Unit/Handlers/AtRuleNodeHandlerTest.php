<?php

declare(strict_types=1);

use Bugo\SCSS\CompilerContext;
use Bugo\SCSS\Exceptions\SassErrorException;
use Bugo\SCSS\Handlers\AtRuleNodeHandler;
use Bugo\SCSS\Handlers\Block\DeferredChunkManager;
use Bugo\SCSS\NodeDispatcherInterface;
use Bugo\SCSS\Nodes\ArgumentNode;
use Bugo\SCSS\Nodes\AtRootNode;
use Bugo\SCSS\Nodes\ContentNode;
use Bugo\SCSS\Nodes\DeclarationNode;
use Bugo\SCSS\Nodes\DirectiveNode;
use Bugo\SCSS\Nodes\ErrorNode;
use Bugo\SCSS\Nodes\RuleNode;
use Bugo\SCSS\Nodes\StringNode;
use Bugo\SCSS\Nodes\VariableDeclarationNode;
use Bugo\SCSS\Nodes\VariableReferenceNode;
use Bugo\SCSS\Output\DeferredChunk;
use Bugo\SCSS\Output\GroupStartChunk;
use Bugo\SCSS\Output\OutputChunk;
use Bugo\SCSS\Runtime\AtRuleContextEntry;
use Bugo\SCSS\Runtime\ContentBlock;
use Bugo\SCSS\Runtime\RuleExecutionState;
use Bugo\SCSS\Runtime\Scope;
use Bugo\SCSS\Runtime\TraversalContext;
use Bugo\SCSS\Selector\SelectorTokenizer;
use Bugo\SCSS\Services\AstValueEvaluatorInterface;
use Bugo\SCSS\Services\AtRootCompiler;
use Bugo\SCSS\Services\CallableParameterBinder;
use Bugo\SCSS\Services\CallArgumentResolver;
use Bugo\SCSS\Services\Interpolation;
use Bugo\SCSS\Services\MediaQueryMerger;
use Bugo\SCSS\Services\Render;
use Bugo\SCSS\Services\Selector;
use Bugo\SCSS\Services\Text;
use Bugo\SCSS\Services\VariableDeclarationApplierInterface;
use Bugo\SCSS\States\OutputState;
use Bugo\SCSS\Values\SassString;
use Tests\Support\RuntimeFactory;

it('handles @at-root blocks', function () {
    $runtime = RuntimeFactory::createRuntime();
    $ctx     = RuntimeFactory::context();
    $node    = new AtRootNode([
        new RuleNode('.box', [new DeclarationNode('color', new StringNode('red'))]),
    ]);

    expect($runtime->dispatcher()->compileWithContext($node, $ctx))->toContain('.box');
});

it(
    'restores the temporary directive stack and scope when merged media dispatch throws',
    function () {
        $runtime   = RuntimeFactory::createRuntime();
        $ctx       = RuntimeFactory::context();
        $scope     = $ctx->env->getCurrentScope();
        $bodyState = null;

        $dispatcher = mock(NodeDispatcherInterface::class);
        $dispatcher->shouldReceive('compileWithContext')->once()->andReturnUsing(
            function (DirectiveNode $node, TraversalContext $bodyCtx) use (&$bodyState): never {
                $bodyState = $bodyCtx->env->getCurrentScope()->ruleExecutionState();
                expect($node->prelude)->toBe('screen and (min-width: 1)')
                    ->and($bodyState->atRuleStack())->toBe([]);

                throw new SassErrorException('merged directive failed');
            },
        );

        $variableDeclarationApplier = mock(VariableDeclarationApplierInterface::class);
        $variableDeclarationApplier->shouldReceive('apply')->once()->andReturn(false);

        $handler = new AtRuleNodeHandler(
            $dispatcher,
            new CallableParameterBinder(),
            mock(AstValueEvaluatorInterface::class),
            mock(CallArgumentResolver::class),
            $variableDeclarationApplier,
            $runtime->render(),
            $runtime->selector(),
            $runtime->deferredChunks(),
            RuntimeFactory::createInterpolation($runtime),
            $runtime->text(),
            new MediaQueryMerger(new SelectorTokenizer()),
            RuntimeFactory::createAtRootCompiler($runtime),
        );

        expect(fn() => $handler->handleDirective(new DirectiveNode('media', 'screen', [
            new DirectiveNode(
                'media',
                '(min-width: 1)',
                [],
                true,
            ),
        ], true), $ctx))->toThrow(SassErrorException::class, 'merged directive failed');
        expect($bodyState)->toBeInstanceOf(RuleExecutionState::class);
        /** @var RuleExecutionState $bodyState */
        expect($bodyState->atRuleStack())->toEqual(
            [AtRuleContextEntry::directive('media', 'screen')],
        )
            ->and($ctx->env->getCurrentScope())->toBe($scope)
            ->and($scope->ruleExecutionState()->atRuleStack())->toBeNull();
    },
);

it('returns an empty string for empty @at-root blocks', function () {
    $runtime = RuntimeFactory::createRuntime();
    $ctx     = RuntimeFactory::context();

    expect($runtime->dispatcher()->compileWithContext(new AtRootNode(), $ctx))->toBe('');
});

it('defers escaped @at-root chunks into the current at-rule stack', function () {
    $runtime = RuntimeFactory::createRuntime();
    $ctx     = RuntimeFactory::context();

    $ctx->env->getCurrentScope()->ruleExecutionState()->setAtRuleStack([
        AtRuleContextEntry::directive('media', 'screen'),
    ]);

    $outputState = $runtime->render()->outputState();
    $outputState->deferral->atRuleStack[] = [];

    $node = new AtRootNode([
        new RuleNode('.outside', [new DeclarationNode('color', new StringNode('red'))]),
    ]);

    expect($runtime->dispatcher()->compileWithContext($node, $ctx))->toBe('')
        ->and($outputState->deferral->atRuleStack[0])->toHaveCount(1)
        ->and($outputState->deferral->atRuleStack[0][0]->levels)->toBe(1)
        ->and($outputState->deferral->atRuleStack[0][0]->chunk)->toContain('@media screen');
});

it(
    'returns non-escaped @at-root chunks when a parent selector and root stack are present',
    function () {
        $runtime = RuntimeFactory::createRuntime();
        $ctx     = RuntimeFactory::context();

        $ctx->env->getCurrentScope()->ruleExecutionState()->setParentSelector('.host');

        $outputState = $runtime->render()->outputState();
        $outputState->deferral->atRuleStack[] = [];

        $node = new AtRootNode([
            new RuleNode('.outside', [new DeclarationNode('color', new StringNode('red'))]),
        ]);

        $result = $runtime->dispatcher()->compileWithContext($node, $ctx);

        expect($result)->toContain('.outside')
            ->toContain('color: red')
            ->and($outputState->deferral->atRuleStack[0])->toBe([]);
    },
);

it(
    'returns non-escaped @at-root chunks when a parent selector exists but root deferral is unavailable',
    function () {
        $runtime = RuntimeFactory::createRuntime();
        $ctx     = RuntimeFactory::context();

        $ctx->env->getCurrentScope()->ruleExecutionState()->setParentSelector('.host');

        $node = new AtRootNode([
            new RuleNode('.outside', [new DeclarationNode('color', new StringNode('red'))]),
        ]);

        expect($runtime->dispatcher()->compileWithContext($node, $ctx))->toContain('.outside')
            ->toContain('color: red');
    },
);

it(
    'defers non-escaped @at-root chunks into the deferred root stack when a parent selector is present',
    function () {
        $ctx = RuntimeFactory::context();
        $ctx->env->getCurrentScope()->ruleExecutionState()->setParentSelector('.host');

        $savedPosition = [1, 0, 0];
        $deferredChunk = new DeferredChunk(
            '.outside { color: red; }',
            1,
            0,
            [],
        );

        $outputState = new OutputState();
        $outputState->deferral->atRootStack[] = [];

        $dispatcher = mock(NodeDispatcherInterface::class);
        $render     = mock(Render::class);
        $selector   = mock(Selector::class);
        $chunks     = mock(DeferredChunkManager::class);

        $render->shouldReceive('savePosition')->once()->andReturn($savedPosition);
        $atRoot = mock(AtRootCompiler::class);
        $atRoot->shouldReceive('compile')->once()->andReturn([
            'chunk'           => '.outside { color: red; }',
            'escapeLevels'    => 0,
            'splitParentRule' => false,
        ]);

        $render->shouldReceive('createDeferredChunk')->once()->with(
            '.outside { color: red; }',
            $savedPosition,
        )
            ->andReturn($deferredChunk);
        $render->shouldReceive('outputState')->twice()->andReturn($outputState);
        $render->shouldReceive('restorePosition')->once()->with($savedPosition);
        $render->shouldReceive('appendOutputChunk')->zeroOrMoreTimes()->withArgs(
            /**
             * @param string $output
             * @param OutputChunk $chunk
             * @return bool
             */
            static function (string $output, OutputChunk $chunk): bool {
                return $chunk->content() === '.outside { color: red; }';
            },
        );

        $handler = new AtRuleNodeHandler(
            $dispatcher,
            new CallableParameterBinder(),
            mock(AstValueEvaluatorInterface::class),
            mock(CallArgumentResolver::class),
            mock(VariableDeclarationApplierInterface::class),
            $render,
            $selector,
            $chunks,
            mock(Interpolation::class),
            mock(Text::class),
            new MediaQueryMerger(new SelectorTokenizer()),
            $atRoot,
        );

        expect($handler->handleAtRoot(new AtRootNode(), $ctx))->toBe('');

        /** @var list<OutputChunk> $stack */
        $stack = $outputState->deferral->atRootStack[0];

        expect($stack)->toHaveCount(1)
            ->and($stack[0])->toBeInstanceOf(GroupStartChunk::class)
            ->and($stack[0]->inner())->toBe($deferredChunk);

        Mockery::close();
    },
);

it('handles block directives', function () {
    $runtime = RuntimeFactory::createRuntime();
    $ctx     = RuntimeFactory::context();
    $node    = new DirectiveNode(
        'media',
        'screen',
        [
            new RuleNode('.box', [new DeclarationNode('color', new StringNode('red'))]),
        ],
        true,
    );

    $expected = /** @lang text */ <<<'CSS'
    @media screen {
      .box {
        color: red;
      }
    }
    CSS;

    expect($runtime->dispatcher()->compileWithContext($node, $ctx))->toEqualCss($expected);
});

it('skips variable declarations while compiling directive bodies', function () {
    $runtime = RuntimeFactory::createRuntime();
    $ctx     = RuntimeFactory::context();
    $node    = new DirectiveNode(
        'media',
        'screen',
        [
            new VariableDeclarationNode('tone', new StringNode('red')),
            new RuleNode('.box', [
                new DeclarationNode('color', new VariableReferenceNode('tone')),
            ]),
        ],
        true,
    );

    $expected = /** @lang text */ <<<'CSS'
    @media screen {
      .box {
        color: red;
      }
    }
    CSS;

    expect($runtime->dispatcher()->compileWithContext($node, $ctx))->toEqualCss($expected);
});

it('ignores empty merged nested media chunks and keeps other directive content', function () {
    $runtime = RuntimeFactory::createRuntime();
    $ctx     = RuntimeFactory::context();
    $node    = new DirectiveNode(
        'media',
        'screen',
        [
            new DirectiveNode(
                'media',
                'print',
                [],
                true,
            ),
            new RuleNode('.box', [new DeclarationNode('color', new StringNode('red'))]),
        ],
        true,
    );

    $expected = /** @lang text */ <<<'CSS'
    @media screen {
      .box {
        color: red;
      }
    }
    CSS;

    expect($runtime->dispatcher()->compileWithContext($node, $ctx))->toEqualCss($expected);
});

it('renders merged nested media blocks before following parent media content', function () {
    $runtime = RuntimeFactory::createRuntime();
    $ctx     = RuntimeFactory::context();
    $node    = new DirectiveNode(
        'media',
        '(a: b)',
        [
            new DirectiveNode(
                'media',
                '(c: d)',
                [
                    new RuleNode('e', [new DeclarationNode('f', new StringNode('g'))]),
                ],
                true,
            ),
            new RuleNode('h', [new DeclarationNode('i', new StringNode('j'))]),
        ],
        true,
    );

    $expected = /** @lang text */ <<<'CSS'
    @media (a: b) and (c: d) {
      e {
        f: g;
      }
    }
    @media (a: b) {
      h {
        i: j;
      }
    }
    CSS;

    expect($runtime->dispatcher()->compileWithContext($node, $ctx))->toEqualCss($expected);
});

it(
    'returns an empty string for block directives with no rendered content or escaped chunks',
    function () {
        $runtime = RuntimeFactory::createRuntime();
        $ctx     = RuntimeFactory::context();

        expect($runtime->dispatcher()->compileWithContext(new DirectiveNode(
            'media',
            'screen',
            [],
            true,
        ), $ctx), )->toBe('');
    },
);

it(
    'joins multiple outside chunks when a directive body renders only escaped content',
    function () {
        $runtime = RuntimeFactory::createRuntime();
        $ctx     = RuntimeFactory::context();
        $node    = new DirectiveNode(
            'media',
            'screen',
            [
                new RuleNode('.a', [
                    new AtRootNode(
                        [
                            new RuleNode('.x', [
                                new DeclarationNode('color', new StringNode('red')),
                            ]),
                        ],
                        'without',
                        ['all'],
                    ),
                ]),
                new RuleNode('.b', [
                    new AtRootNode(
                        [
                            new RuleNode('.y', [
                                new DeclarationNode('color', new StringNode('blue')),
                            ]),
                        ],
                        'without',
                        ['all'],
                    ),
                ]),
            ],
            true,
        );

        $expected = ".x {\n  color: red;\n}\n" . Render::CONTINUATION_MARK . ".y {\n  color: blue;\n}";

        expect($runtime->dispatcher()->compileWithContext($node, $ctx))->toEqualCss($expected);
    },
);

it('returns an empty string for @content when there is no content block', function () {
    $runtime = RuntimeFactory::createRuntime();
    $ctx     = RuntimeFactory::context();

    expect($runtime->dispatcher()->compileWithContext(new ContentNode(), $ctx))->toBe('');
});

it('returns an empty string for @content when the passed content block is empty', function () {
    $runtime = RuntimeFactory::createRuntime();
    $ctx     = RuntimeFactory::context();

    $scope = $ctx->env->getCurrentScope();
    $scope->setContentBlock(new ContentBlock(true, [], [], $scope));

    expect($runtime->dispatcher()->compileWithContext(new ContentNode(), $ctx))->toBe('');
});

it('renders @content in its captured scope without parameters', function () {
    $runtime = RuntimeFactory::createRuntime();
    $ctx     = RuntimeFactory::context();
    $scope   = $ctx->env->getCurrentScope();

    $scope->setVariableLocal('tone', new SassString('red'));
    $scope->setContentBlock(new ContentBlock(true, [
        new DeclarationNode('color', new VariableReferenceNode('tone')),
        new DeclarationNode('background', new StringNode('blue')),
    ], [], $scope));

    $expected = /** @lang text */ <<<'CSS'
    color: red;
    background: blue;
    CSS;

    expect($runtime->dispatcher()->compileWithContext(new ContentNode(), $ctx))
        ->toEqualCss($expected);
});

it('propagates module global target into @content execution scope', function () {
    $runtime = RuntimeFactory::createRuntime();
    $ctx     = RuntimeFactory::context();
    $scope   = $ctx->env->getCurrentScope();

    $moduleTarget = new Scope();
    $moduleTarget->setVariableLocal('tone', new SassString('before'));
    $scope->setModuleGlobalTarget($moduleTarget);
    $scope->setContentBlock(new ContentBlock(true, [
        new VariableDeclarationNode(
            'tone',
            new StringNode('after'),
            true,
        ),
        new DeclarationNode('color', new StringNode('red')),
    ], [], new Scope()));

    $runtime->dispatcher()->compileWithContext(new ContentNode(), $ctx);

    expect($scope->moduleGlobalTarget())->toBe($moduleTarget)
        ->and($moduleTarget->getVariable('tone'))->toEqual(new SassString('after'))
        ->and($scope->hasVariable('tone'))->toBeFalse();
});

it('keeps at-root rendering metadata local to content execution', function () {
    $runtime = RuntimeFactory::createRuntime();
    $ctx     = RuntimeFactory::context();

    $scope = $ctx->env->getCurrentScope();
    $scope->ruleExecutionState()->setStripIncludedRuleParent(false);
    $scope->setContentBlock(new ContentBlock(
        true,
        [
            new DeclarationNode('color', new StringNode('red')),
        ],
        [],
        $scope,
    ), );
    $scope->ruleExecutionState()->setParentSelector('.host');
    $scope->ruleExecutionState()->markAtRootWithoutRule();

    expect($runtime->dispatcher()->compileWithContext(new ContentNode(), $ctx))
        ->toEqualCss('color: red;');
    expect($scope->ruleExecutionState()->stripsIncludedRuleParent())->toBeFalse();
});

it('wraps @content in the parent rule when the current at-rule stack requires it', function () {
    $runtime = RuntimeFactory::createRuntime();
    $ctx     = RuntimeFactory::context();
    $scope   = $ctx->env->getCurrentScope();

    $scope->ruleExecutionState()->setParentSelector('.host');

    $ctx->env->enterScope();

    $contentScope = $ctx->env->getCurrentScope();
    $contentScope->setContentBlock(new ContentBlock(true, [
        new DeclarationNode('color', new StringNode('red')),
    ], [], $contentScope));

    $ctx->env->getCurrentScope()->ruleExecutionState()->setAtRuleStack([
        AtRuleContextEntry::supports('(display: grid)'),
    ]);

    $expected = /** @lang text */ <<<'CSS'
    .host {
      color: red;
    }
    CSS;

    expect($runtime->dispatcher()->compileWithContext(new ContentNode(), $ctx))
        ->toEqualCss($expected);
});

it('skips empty compiled nodes inside @content blocks', function () {
    $runtime = RuntimeFactory::createRuntime();
    $ctx     = RuntimeFactory::context();
    $scope   = $ctx->env->getCurrentScope();

    $scope->setContentBlock(new ContentBlock(true, [
        new VariableDeclarationNode('tone', new StringNode('red')),
        new DeclarationNode('color', new VariableReferenceNode('tone')),
    ], [], $scope));

    expect($runtime->dispatcher()->compileWithContext(new ContentNode(), $ctx))
        ->toEqualCss('color: red;');
});

it('does not wrap @content when the at-rule stack contains non-directive entries', function () {
    $runtime = RuntimeFactory::createRuntime();
    $ctx     = RuntimeFactory::context();
    $scope   = $ctx->env->getCurrentScope();

    /** @var AtRuleContextEntry $layerEntry */
    $layerEntry = unserialize(
        str_replace(
            's:9:"directive"',
            's:5:"layer"',
            serialize(AtRuleContextEntry::directive('media')),
        ),
        ['allowed_classes' => [AtRuleContextEntry::class]],
    );

    $scope->ruleExecutionState()->setParentSelector('.host');

    $ctx->env->enterScope();

    $contentScope = $ctx->env->getCurrentScope();
    $contentScope->setContentBlock(new ContentBlock(true, [
        new DeclarationNode('color', new StringNode('red')),
    ], [], $contentScope));

    $ctx->env->getCurrentScope()->ruleExecutionState()->setAtRuleStack([$layerEntry]);

    expect($runtime->dispatcher()->compileWithContext(new ContentNode(), $ctx))
        ->toEqualCss('color: red;');
});

it(
    'drops empty children inside directive bodies while source mappings are collected',
    function () {
        $context = new CompilerContext();
        $context->session()->sourceMapState->startCollection();

        $runtime = RuntimeFactory::createRuntime(context: $context);
        $ctx     = RuntimeFactory::context();
        $node    = new DirectiveNode(
            'media',
            'screen',
            [
                new RuleNode('.a', [new DeclarationNode('color', new StringNode('red'))]),
                new DirectiveNode(
                    'charset',
                    'UTF-8',
                    [],
                    false,
                ),
                new RuleNode('.b', [new DeclarationNode('color', new StringNode('blue'))]),
            ],
            true,
        );

        $expected = /** @lang text */ <<<'CSS'
        @media screen {
          .a {
            color: red;
          }
          .b {
            color: blue;
          }
        }
        CSS;

        expect($runtime->dispatcher()->compileWithContext($node, $ctx))->toEqualCss($expected);
    },
);

it(
    'skips empty compiled children when @content runs inside a non-wrapping at-rule stack',
    function () {
        $runtime = RuntimeFactory::createRuntime();
        $ctx     = RuntimeFactory::context();
        $scope   = $ctx->env->getCurrentScope();

        $scope->ruleExecutionState()->setAtRuleStack([
            AtRuleContextEntry::directive('media', 'screen'),
        ]);
        $scope->setContentBlock(new ContentBlock(true, [
            new DirectiveNode(
                'charset',
                'UTF-8',
                [],
                false,
            ),
            new DeclarationNode('color', new StringNode('red')),
        ], [], $scope));

        expect($runtime->dispatcher()->compileWithContext(new ContentNode(), $ctx))
            ->toEqualCss('color: red;');
    },
);

it(
    'keeps private content parameters local when an outer variable has the same name',
    function () {
        $runtime  = RuntimeFactory::createRuntime();
        $ctx      = RuntimeFactory::context();
        $scope    = $ctx->env->getCurrentScope();
        $original = new SassString('original');

        $scope->setVariableLocal('__private', $original);
        $scope->setContentBlock(new ContentBlock(true, [
            new DeclarationNode('value', new VariableReferenceNode('__private')),
        ], [new ArgumentNode('__private')], $scope));

        expect($runtime->dispatcher()->compileWithContext(new ContentNode([
            new StringNode('updated'),
        ]), $ctx), )
            ->toEqualCss('value: updated;');
        expect($scope->findVariableEntry('__private')?->value)->toBe($original);
    },
);

it(
    'restores content execution scope after an error without replacing captured bindings',
    function () {
        $runtime        = RuntimeFactory::createRuntime();
        $ctx            = RuntimeFactory::context();
        $executionScope = $ctx->env->getCurrentScope();
        $caller         = new Scope();
        $outerContent   = new ContentBlock(
            true,
            [],
            [],
            $caller,
        );

        $caller->setContentBlock($outerContent);

        $failingContent = new ContentBlock(
            true,
            [
                new ErrorNode(new StringNode('content failure')),
            ],
            [],
            $caller,
        );

        $executionScope->setContentBlock($failingContent);

        expect(fn() => $runtime->dispatcher()->compileWithContext(new ContentNode(), $ctx))
            ->toThrow(SassErrorException::class, 'content failure');
        expect($ctx->env->getCurrentScope())->toBe($executionScope)
            ->and($executionScope->contentBlock())->toBe($failingContent)
            ->and($caller->contentBlock())->toBe($outerContent)
            ->and($caller->getVariables())->toBe([]);
    },
);
