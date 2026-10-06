<?php

declare(strict_types=1);

use Bugo\SCSS\CompilerContext;
use Bugo\SCSS\Exceptions\InvalidLoopBoundaryException;
use Bugo\SCSS\Nodes\AtRootNode;
use Bugo\SCSS\Nodes\ColorNode;
use Bugo\SCSS\Nodes\CommentNode;
use Bugo\SCSS\Nodes\DeclarationNode;
use Bugo\SCSS\Nodes\DirectiveNode;
use Bugo\SCSS\Nodes\ForNode;
use Bugo\SCSS\Nodes\IfNode;
use Bugo\SCSS\Nodes\ModuleVarDeclarationNode;
use Bugo\SCSS\Nodes\NullNode;
use Bugo\SCSS\Nodes\NumberNode;
use Bugo\SCSS\Nodes\RuleNode;
use Bugo\SCSS\Nodes\StringNode;
use Bugo\SCSS\Nodes\SupportsNode;
use Bugo\SCSS\Nodes\VariableDeclarationNode;
use Bugo\SCSS\Nodes\VariableReferenceNode;
use Bugo\SCSS\Output\DeferredAtRuleChunk;
use Bugo\SCSS\Parser;
use Bugo\SCSS\Runtime\AtRuleContextEntry;
use Bugo\SCSS\Runtime\Environment;
use Bugo\SCSS\Runtime\Scope;
use Bugo\SCSS\Selector\SelectorTokenizer;
use Bugo\SCSS\Services\AstValueEvaluatorInterface;
use Bugo\SCSS\Services\AstValueFormatterInterface;
use Bugo\SCSS\Services\ModuleVariableAssigner;
use Bugo\SCSS\Services\Selector;
use Bugo\SCSS\Style;
use Bugo\SCSS\Values\NamedColorCompressor;
use Tests\Support\RuntimeFactory;

describe('Selector', function () {
    beforeEach(function () {
        $this->ctx      = new CompilerContext();
        $this->runtime  = RuntimeFactory::createRuntime(context: $this->ctx);
        $this->selector = $this->runtime->selector();
    });

    describe('combineMediaQueryPreludes()', function () {
        it('joins outer and inner with "and"', function () {
            expect($this->selector->combineMediaQueryPreludes('screen', '(min-width: 10px)'))
                ->toBe('screen and (min-width: 10px)');
        });

        it('returns inner when outer is empty', function () {
            expect($this->selector->combineMediaQueryPreludes('', '(max-width: 600px)'))
                ->toBe('(max-width: 600px)');
        });

        it('returns outer when inner is empty', function () {
            expect($this->selector->combineMediaQueryPreludes('print', ''))
                ->toBe('print');
        });

        it('joins two feature queries', function () {
            expect($this->selector->combineMediaQueryPreludes('(min-width: 600px)', '(orientation: landscape)'))
                ->toBe('(min-width: 600px) and (orientation: landscape)');
        });

        it('combines non-empty media prelude parts after selector list normalization', function () {
            expect($this->selector->combineMediaQueryPreludes('screen, ', ', (color)'))
                ->toBe('screen and (color)');
        });
    });

    describe('resolveNestedSelector()', function () {
        it('returns selector unchanged when selector list or parent list is empty', function () {
            expect($this->selector->resolveNestedSelector('', '.button'))->toBe('')
                ->and($this->selector->resolveNestedSelector('.icon', ''))->toBe('.icon');
        });

        it('replaces & with parent selector', function () {
            expect($this->selector->resolveNestedSelector('&:hover', '.button'))
                ->toBe('.button:hover');
        });

        it('returns child unchanged when no & present', function () {
            expect($this->selector->resolveNestedSelector('.icon', '.button'))
                ->toBe('.icon');
        });

        it('handles multiple & references', function () {
            expect($this->selector->resolveNestedSelector('&.active, &:focus', '.btn'))
                ->toContain('.btn.active');
        });
    });

    describe('combineNestedSelectorWithParent()', function () {
        it('returns selector unchanged when selector list or parent list is empty', function () {
            expect($this->selector->combineNestedSelectorWithParent('', '.button'))->toBe('')
                ->and($this->selector->combineNestedSelectorWithParent('.icon', ''))->toBe('.icon');
        });

        it('appends child after parent with space', function () {
            expect($this->selector->combineNestedSelectorWithParent('.icon', '.button'))
                ->toBe('.button .icon');
        });

        it('prepends parent to element child', function () {
            expect($this->selector->combineNestedSelectorWithParent('span', '.nav'))
                ->toBe('.nav span');
        });

    });

    describe('splitTopLevelSelectorList()', function () {
        it('splits comma-separated selectors', function () {
            expect($this->selector->splitTopLevelSelectorList('.a, .b, .c'))
                ->toBe(['.a', '.b', '.c']);
        });

        it('does not split inside :not()', function () {
            expect($this->selector->splitTopLevelSelectorList('.a, :not(.b, .c), .d'))
                ->toBe(['.a', ':not(.b, .c)', '.d']);
        });

        it('returns single selector as one-element array', function () {
            expect($this->selector->splitTopLevelSelectorList('.only'))
                ->toBe(['.only']);
        });
    });

    describe('optimizeRuleBlock()', function () {
        it('returns short rule blocks unchanged', function () {
            $input = ".a {\n}";

            expect($this->selector->optimizeRuleBlock($input))->toBe($input);
        });

        it('returns two-line rule blocks unchanged even when they contain multiple declarations on one line', function () {
            $input = ".a {\n  color: red; margin: 0;";

            expect($this->selector->optimizeRuleBlock($input))->toBe($input);
        });

        it('keeps repeated identical declarations', function () {
            $result = $this->selector->optimizeRuleBlock(".a {\n  color: red;\n  color: red;\n}");

            expect($result)->toBe(".a {\n  color: red;\n  color: red;\n}");
        });

        it('keeps both values when property repeated with different values', function () {
            $result = $this->selector->optimizeRuleBlock(".a {\n  color: red;\n  color: blue;\n}");

            expect($result)->toContain('color: red')
                ->and($result)->toContain('color: blue');
        });

        it('leaves block unchanged when no duplicates', function () {
            $input  = ".a {\n  color: red;\n  margin: 0;\n}";
            $result = $this->selector->optimizeRuleBlock($input);

            expect($result)->toBe($input);
        });

        it('returns blocks without declarations unchanged', function () {
            $input = ".a {\n  .b {\n  }\n}";

            expect($this->selector->optimizeRuleBlock($input))->toBe($input);
        });

        it('returns nested-only blocks with inner blank lines unchanged when no declarations were collected', function () {
            $input = ".a {\n\n  .b {\n  }\n}";

            expect($this->selector->optimizeRuleBlock($input))->toBe($input);
        });

        it('removes inner blank lines while keeping repeated declarations', function () {
            $input = ".a {\n  color: red;\n\n  color: red;\n}";

            expect($this->selector->optimizeRuleBlock($input))->toBe(".a {\n  color: red;\n  color: red;\n}");
        });
    });

    describe('optimizeAdjacentSiblingRuleBlocks()', function () {
        it('keeps a trailing sibling block without closing brace unchanged', function () {
            $input = ".a {\n  color: red;\n  margin: 0;";

            expect($this->selector->optimizeAdjacentSiblingRuleBlocks($input))->toBe($input);
        });

        it('keeps adjacent sibling blocks separate when selectors do not match', function () {
            $input = ".a {\n  color: red;\n}\n\n.b {\n  color: blue;\n}";

            expect($this->selector->optimizeAdjacentSiblingRuleBlocks($input))->toBe($input);
        });
    });

    describe('normalizeBubblingNodeForSelector()', function () {
        it('returns nodes unchanged when selector is empty', function () {
            $node = new DirectiveNode('media', '(width > 10px)', [], true);

            expect($this->selector->normalizeBubblingNodeForSelector($node, ''))->toBe($node)
                ->and($this->selector->normalizeBubblingNodeForSelector(new SupportsNode('(display: grid)'), ''))
                ->toEqual(new SupportsNode('(display: grid)'));
        });

        it('returns non-bubbling block directives unchanged when selector is not empty', function () {
            $node = new DirectiveNode('custom', 'value', [], false);

            expect($this->selector->normalizeBubblingNodeForSelector($node, '.parent'))->toBe($node);
        });
    });

    describe('drainDeferredAtRuleEscapes()', function () {
        it('drains the active session and preserves outer chunks across nested runs', function () {
            $idle = $this->ctx->enterCompilation('outer.scss');

            $outer = $this->ctx->session()->outputState;
            $outer->deferral->atRuleStack = [
                [new DeferredAtRuleChunk(1, 'outer')],
                [new DeferredAtRuleChunk(2, 'nested')],
            ];

            $previous = $this->ctx->enterCompilation('inner.scss');

            $inner = $this->ctx->session()->outputState;
            $inner->deferral->atRuleStack = [[new DeferredAtRuleChunk(1, 'inner')]];

            expect($this->selector->drainDeferredAtRuleEscapes())->toBe(['inner'])
                ->and($inner->deferral->atRuleStack)->toBe([])
                ->and($outer->deferral->atRuleStack)->toHaveCount(2);

            $this->ctx->leaveCompilation($previous);

            expect($this->selector->drainDeferredAtRuleEscapes())->toBe([])
                ->and($outer->deferral->atRuleStack)->toEqual([
                    [new DeferredAtRuleChunk(1, 'outer'), new DeferredAtRuleChunk(1, 'nested')],
                ])
                ->and($this->selector->drainDeferredAtRuleEscapes())->toBe(['outer', 'nested']);

            $this->ctx->leaveCompilation($idle);
            $this->ctx->enterCompilation('next.scss');

            expect($this->selector->drainDeferredAtRuleEscapes())->toBe([]);
        });

        it('skips empty deferred chunks', function () {
            $this->ctx->session()->outputState->deferral->atRuleStack = [[new DeferredAtRuleChunk(1, '')]];

            expect($this->selector->drainDeferredAtRuleEscapes())->toBe([])
                ->and($this->ctx->session()->outputState->deferral->atRuleStack)->toBe([]);
        });

        it('moves deeper deferred chunks to the parent stack level', function () {
            $this->ctx->session()->outputState->deferral->atRuleStack = [
                [],
                [
                    new DeferredAtRuleChunk(2, 'nested'),
                ],
            ];

            $result = $this->selector->drainDeferredAtRuleEscapes();

            expect($result)->toBe([])
                ->and($this->ctx->session()->outputState->deferral->atRuleStack)->toEqual([
                    [new DeferredAtRuleChunk(1, 'nested')],
                ]);
        });

        it('returns deferred chunks outside when no parent at-rule level exists', function () {
            $this->ctx->session()->outputState->deferral->atRuleStack = [[new DeferredAtRuleChunk(2, 'outside')]];

            expect($this->selector->drainDeferredAtRuleEscapes())->toBe(['outside'])
                ->and($this->ctx->session()->outputState->deferral->atRuleStack)->toBe([]);
        });
    });

    describe('getCurrentParentSelector()', function () {
        it('does not use a Sass variable as the parent selector', function () {
            $env = new Environment();
            $env->getCurrentScope()->setVariable('__parent_selector', new StringNode('.fake'));

            expect($this->selector->getCurrentParentSelector($env))->toBeNull();
        });
    });

    describe('parseNestedPropertyBlockSelector()', function () {
        it('accepts names with a leading hyphen and rejects invalid characters', function () {
            expect($this->selector->parseNestedPropertyBlockSelector('-foo: bar'))->toBe([
                'property' => '-foo',
                'value'    => 'bar',
            ])->and($this->selector->parseNestedPropertyBlockSelector('foo!: bar'))->toBeNull()
                ->and($this->selector->parseNestedPropertyBlockSelector('-: bar'))->toBeNull();
        });
    });

    describe('compileNestedPropertyBlockChildren()', function () {
        beforeEach(function () {
            $valueEvaluator = new class implements AstValueEvaluatorInterface {
                public function evaluate($node, Environment $env): Bugo\SCSS\Nodes\AstNode
                {
                    if ($node instanceof StringNode && $node->value === 'nullish') {
                        return new NullNode();
                    }

                    return $node;
                }
            };

            $this->testSelector = new Selector(
                Style::COMPRESSED,
                $this->runtime->render(),
                $this->runtime->text(),
                new SelectorTokenizer(),
                $this->runtime->dispatcher(),
                $this->runtime->extends(),
                new ModuleVariableAssigner($this->ctx->functionRegistry, $this->runtime->evaluation()),
                new NamedColorCompressor(),
                $valueEvaluator,
                new class implements AstValueFormatterInterface {
                    public function format($node, Environment $env): string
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

            $result = $this->testSelector->compileNestedPropertyBlockChildren([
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

            $result = $this->testSelector->compileNestedPropertyBlockChildren([
                new DeclarationNode('style', new StringNode('nullish')),
                new DeclarationNode('color', new StringNode('red')),
            ], $env, 0, 'border');

            expect($result)->toBe('border-color: #f00;');
        });

        it('ignores non-rule children and rules without nested-property selectors', function () {
            $env = new Environment();

            $result = $this->testSelector->compileNestedPropertyBlockChildren([
                new StringNode('ignored'),
                new RuleNode('.child', [
                    new DeclarationNode('shade', new StringNode('blue')),
                ]),
            ], $env, 0, 'border');

            expect($result)->toBe('');
        });

        it('skips empty nested-property rule output and appends non-empty nested chunks', function () {
            $env = new Environment();

            $result = $this->testSelector->compileNestedPropertyBlockChildren([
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

            $result = $this->testSelector->compileNestedPropertyBlockChildren([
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

            expect($this->testSelector->compileNestedPropertyBlockChildren($children, new Environment(), 0, 'edge'))
                ->toBe('outline-edge-width: 2px;')
                ->and(fn() => $this->testSelector->compileNestedPropertyBlockChildren(
                    [new ForNode('i', new StringNode('bad'), new NumberNode(3), true)],
                    new Environment(),
                    0,
                    'edge',
                ))->toThrow(InvalidLoopBoundaryException::class)
                ->and($inner->nestedPropertyName)->toBe('outline')
                ->and($outer->nestedPropertyName)->toBe('border');

            $this->ctx->leaveCompilation($previous);

            expect($this->testSelector->compileNestedPropertyBlockChildren($children, new Environment(), 0, 'edge'))
                ->toBe('border-edge-width: 2px;')
                ->and($outer->nestedPropertyName)->toBe('border');

            $this->ctx->leaveCompilation($idle);
            $this->ctx->enterCompilation('next.scss');

            expect($this->testSelector->compileNestedPropertyBlockChildren($children, new Environment(), 0, 'edge'))
                ->toBe('edge-width: 2px;')
                ->and($this->ctx->session()->outputState->nestedPropertyName)->toBeNull();
        });

        it('converts numeric string boundaries of for nodes inside nested property blocks', function () {
            $env = new Environment();

            $result = $this->testSelector->compileNestedPropertyBlockChildren([
                new ForNode('i', new StringNode('1'), new StringNode('3'), false, [
                    new DeclarationNode('style', new StringNode('red')),
                ]),
            ], $env, 0, 'border');

            expect($result)->toBe("border-style: #f00;\nborder-style: #f00;");
        });

        it('throws for non-numeric for-loop boundaries inside nested property blocks', function () {
            $env = new Environment();

            expect(fn() => $this->testSelector->compileNestedPropertyBlockChildren(
                [new ForNode('i', new StringNode('bad'), new NumberNode(3), true)],
                $env,
                0,
                'border',
            ))->toThrow(InvalidLoopBoundaryException::class)
                ->and(fn() => $this->testSelector->compileNestedPropertyBlockChildren(
                    [new ForNode('i', new NumberNode(1), new StringNode('bad'), true)],
                    $env,
                    0,
                    'border',
                ))->toThrow(InvalidLoopBoundaryException::class);
        });

        it('handles unresolved variable references as for-loop boundaries inside nested property blocks', function () {
            $env = new Environment();

            expect(fn() => $this->testSelector->compileNestedPropertyBlockChildren(
                [new ForNode('i', new VariableReferenceNode('undefined'), new NumberNode(3), true)],
                $env,
                0,
                'border',
            ))->toThrow(InvalidLoopBoundaryException::class);
        });

        it('attaches a comment to the previous same-line declaration inside nested property blocks', function () {
            $env = new Environment();

            $result = $this->testSelector->compileNestedPropertyBlockChildren([
                new DeclarationNode('style', new StringNode('red'), 1, 1),
                new CommentNode('x', false, 1, 1),
            ], $env, 0, 'border');

            expect($result)->toContain('border-style: #f00; /*x*/');
        });

        it('sets the flow control parent selector default when compiling nested conditionals', function () {
            $env = new Environment();

            $this->testSelector->compileNestedPropertyBlockChildren([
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

                $result = $this->testSelector->compileNestedPropertyBlockChildren([], $env, 0, 'border', 'nullish');

                expect($result)->toBe('border: ;');
            });

            it('interpolates interpolation markers in the formatted base value', function () {
                $env = new Environment();
                $env->getCurrentScope()->setVariable('x', new StringNode('1'));

                $result = $this->testSelector->compileNestedPropertyBlockChildren([], $env, 0, 'border', 'a#{$x}b');

                expect($result)->toBe('border: a1b;');
            });
        });
    });

    it('keeps the raw nested property base value when its evaluation throws', function () {
        $env = new Environment();

        $result = $this->selector->compileNestedPropertyBlockChildren([], $env, 0, 'border', '$missing-var');

        expect($result)->toBe('border: $missing-var;');
    });

    describe('normalizeSelectorList()', function () {
        it('returns the selector unchanged when all parts are blank', function () {
            expect($this->selector->normalizeSelectorList(' , , '))->toBe(' , , ');
        });

        it('joins parts with a newline when blank parts between them contain newlines', function () {
            expect($this->selector->normalizeSelectorList("a, \n, b"))->toBe("a,\nb");
        });

        it('joins parts with a newline when the previous part ends with one', function () {
            expect($this->selector->normalizeSelectorList("a\n, b"))->toBe("a,\nb");
        });
    });

    describe('mergeMediaQueryPreludes()', function () {
        it('falls back to string combination when the prelude cannot be parsed as queries', function () {
            expect($this->selector->mergeMediaQueryPreludes('???', 'screen'))->toBe('??? and screen');
        });

        it('returns null when two negated queries have different types', function () {
            expect($this->selector->mergeMediaQueryPreludes('not screen', 'not print'))->toBeNull();
        });
    });

    describe('mergeMediaPreludeParts()', function () {
        it('keeps a single part when the other prelude is empty or all', function () {
            expect($this->selector->combineMediaQueryPreludes('all', 'screen'))->toBe('screen')
                ->and($this->selector->combineMediaQueryPreludes('screen', 'all'))->toBe('screen');
        });
    });

    it('delegates comment stripping to the text service', function () {
        expect($this->selector->stripAllComments('a { /* x */ color: red; }'))->toBe('a {  color: red; }');
    });

    describe('compileAtRootBody()', function () {
        it('preserves the current stack when at-root query rules normalize to an empty list', function () {
            $env = new Environment();
            $env->getCurrentScope()->ruleExecutionState()->setAtRuleStack([
                AtRuleContextEntry::directive('media'),
            ]);

            $result = $this->selector->compileAtRootBody(
                new AtRootNode(
                    [new DeclarationNode('color', new StringNode('red'))],
                    'with',
                    [' ', ''],
                ),
                $env,
            );

            expect($result)->toBe([
                'chunk' => "@media {\n  color: red;\n}",
                'escapeLevels' => 1,
            ]);
        });

        it('keeps rule context only for matching at-root query modes and rules', function () {
            $env = new Environment();
            $env->getCurrentScope()->ruleExecutionState()->setParentSelector(new StringNode('.parent'));
            $env->getCurrentScope()->ruleExecutionState()->setAtRuleStack([
                AtRuleContextEntry::supports('(display: grid)'),
            ]);

            $withSupports = $this->selector->compileAtRootBody(
                new AtRootNode(
                    [new DeclarationNode('color', new StringNode('red'))],
                    'with',
                    ['supports'],
                ),
                $env,
            );

            $withRule = $this->selector->compileAtRootBody(
                new AtRootNode(
                    [new DeclarationNode('color', new StringNode('red'))],
                    'with',
                    ['rule'],
                ),
                $env,
            );

            $withoutRule = $this->selector->compileAtRootBody(
                new AtRootNode(
                    [new DeclarationNode('color', new StringNode('red'))],
                    'without',
                    ['rule'],
                ),
                $env,
            );

            $invalidMode = $this->selector->compileAtRootBody(
                new AtRootNode(
                    [new DeclarationNode('color', new StringNode('red'))],
                    'invalid',
                    ['rule'],
                ),
                $env,
            );

            expect($withSupports['chunk'])->toBe("@supports (display: grid) {\n  color: red;\n}")
                ->and($withRule['chunk'])->toBe('.parent {' . "\n  color: red;\n}")
                ->and($withoutRule['chunk'])->toBe("@supports (display: grid) {\n  color: red;\n}")
                ->and($invalidMode['chunk'])->toBe("@supports (display: grid) {\n  color: red;\n}");
        });

        it('drops unmatched directive entries from at-root query filtering', function () {
            $env = new Environment();
            $env->getCurrentScope()->ruleExecutionState()->setAtRuleStack([
                AtRuleContextEntry::directive('font-face'),
            ]);

            $result = $this->selector->compileAtRootBody(
                new AtRootNode(
                    [new DeclarationNode('color', new StringNode('red'))],
                    'with',
                    ['media'],
                ),
                $env,
            );

            expect($result)->toBe([
                'chunk'        => 'color: red;',
                'escapeLevels' => 1,
            ]);
        });

        it('resolves parent references in kept rules inside at-root bodies', function () {
            $env = new Environment();
            $env->getCurrentScope()->ruleExecutionState()->setParentSelector(new StringNode('.parent'));

            $result = $this->selector->compileAtRootBody(
                new AtRootNode([
                    new RuleNode('&-child', [
                        new DeclarationNode('color', new StringNode('red')),
                    ]),
                ], 'with', ['rule']),
                $env,
            );

            expect($result['chunk'])->toContain('.parent-child');
        });

        it('wraps declarations with the parent selector but leaves rules and nested at-root nodes unchanged', function () {
            $env = new Environment();
            $env->getCurrentScope()->ruleExecutionState()->setParentSelector(new StringNode('.parent'));

            $result = $this->selector->compileAtRootBody(
                new AtRootNode([
                    new RuleNode('.child', []),
                    new AtRootNode([]),
                    new DeclarationNode('color', new StringNode('red')),
                ], 'with', ['rule']),
                $env,
            );

            expect($result['chunk'])->toBe(".parent {\n  color: red;\n}")
                ->and($result['escapeLevels'])->toBe(0);
        });
    });

    it('normalizes supports and media children with the parent selector and wraps declarations', function () {
        $supports = $this->selector->normalizeBubblingNodeForSelector(
            new SupportsNode('(display: grid)', [
                new RuleNode('.child', []),
                new DeclarationNode('color', new StringNode('red')),
            ]),
            '.parent',
        );

        $media = $this->selector->normalizeBubblingNodeForSelector(
            new DirectiveNode('media', 'screen', [
                new RuleNode('&:hover', []),
                new DeclarationNode('color', new StringNode('red')),
            ], true),
            '.parent',
        );

        expect($supports)->toBeInstanceOf(SupportsNode::class)
            ->and($supports->body[0])->toBeInstanceOf(RuleNode::class)
            ->and($supports->body[0]->selector)->toBe('.parent .child')
            ->and($supports->body[1])->toBeInstanceOf(RuleNode::class)
            ->and($supports->body[1]->selector)->toBe('.parent')
            ->and($media)->toBeInstanceOf(DirectiveNode::class)
            ->and($media->body[0])->toBeInstanceOf(RuleNode::class)
            ->and($media->body[0]->selector)->toBe('.parent:hover')
            ->and($media->body[1])->toBeInstanceOf(RuleNode::class)
            ->and($media->body[1]->selector)->toBe('.parent');
    });

    it('does not attach the parent selector for non-bubbling directive bodies', function () {
        $directive = $this->selector->normalizeBubblingNodeForSelector(
            new DirectiveNode('font-face', '', [
                new RuleNode('.child', []),
                new DeclarationNode('color', new StringNode('red')),
            ], true),
            '.parent',
        );

        expect($directive)->toBeInstanceOf(DirectiveNode::class)
            ->and($directive->body[0])->toBeInstanceOf(RuleNode::class)
            ->and($directive->body[0]->selector)->toBe('.child')
            ->and($directive->body[1])->toBeInstanceOf(DeclarationNode::class)
            ->and($directive->body[1]->property)->toBe('color');
    });

    it('keeps at-root nodes inside bubbling directive bodies', function () {
        $supports = $this->selector->normalizeBubblingNodeForSelector(
            new SupportsNode('(display: grid)', [
                new AtRootNode([]),
            ]),
            '.parent',
        );

        expect($supports)->toBeInstanceOf(SupportsNode::class)
            ->and($supports->body[0])->toBeInstanceOf(AtRootNode::class);
    });

    it('leaves non-directive non-supports bubbling nodes unchanged', function () {
        $node = new AtRootNode([]);

        expect($this->selector->normalizeBubblingNodeForSelector($node, '.parent'))->toBe($node);
    });
});
