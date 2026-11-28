<?php

declare(strict_types=1);

use Bugo\SCSS\Nodes\AstNode;
use Bugo\SCSS\Nodes\AtRootNode;
use Bugo\SCSS\Nodes\ContentNode;
use Bugo\SCSS\Nodes\DeclarationNode;
use Bugo\SCSS\Nodes\DirectiveNode;
use Bugo\SCSS\Nodes\NumberNode;
use Bugo\SCSS\Nodes\RuleNode;
use Bugo\SCSS\Nodes\StringNode;
use Bugo\SCSS\Nodes\SupportsNode;
use Bugo\SCSS\Selector\BubblingNodeNormalizer;
use Bugo\SCSS\Selector\NestedSelectorCombiner;
use Bugo\SCSS\Selector\SelectorTokenizer;

describe('BubblingNodeNormalizer', function () {
    beforeEach(function () {
        $this->normalizer = new BubblingNodeNormalizer(new NestedSelectorCombiner(
            new SelectorTokenizer(),
        ));
    });

    it(
        'classifies ready syntax nodes without compilation context',
        function (AstNode $node, bool $expected) {
            expect(BubblingNodeNormalizer::isBubbling($node))->toBe($expected);
        },
    )->with([
        'supports'                  => [new SupportsNode('(display: grid)'), true],
        'media block'               => [new DirectiveNode(
            'media',
            'screen',
            [],
            true,
        ), true],
        'custom block'              => [new DirectiveNode(
            'custom',
            'value',
            [],
            true,
        ), true],
        'keyframes block'           => [
            new DirectiveNode(
                'keyframes',
                'pulse',
                [],
                true,
            ),
            true,
        ],
        'font-face block'           => [new DirectiveNode(
            'font-face',
            '',
            [],
            true,
        ), true],
        'directive without a block' => [new DirectiveNode('media', 'screen'), false],
        'font-face rule marker'     => [new RuleNode('@font-face', []), true],
        'uppercase rule marker'     => [new RuleNode('@FONT-FACE', []), false],
        'ordinary rule'             => [new RuleNode('.child', []), false],
        'at-root'                   => [new AtRootNode([]), false],
        'declaration'               => [
            new DeclarationNode('width', new NumberNode(1, 'px')),
            false,
        ],
        'value'                     => [new NumberNode(1), false],
    ]);

    it(
        'qualifies rules while preserving source coordinates and the original AST',
        function (string $selector, string $parent, string $expected) {
            $declaration = new DeclarationNode('width', new NumberNode(1, 'px'));
            $rule        = new RuleNode(
                $selector,
                [$declaration],
                17,
                4,
            );
            $qualified   = $this->normalizer->qualifyRule($rule, $parent);

            expect($qualified)->not->toBe($rule)
                ->and($qualified->selector)->toBe($expected)
                ->and($qualified->children)->toBe([$declaration])
                ->and($qualified->line)->toBe(17)
                ->and($qualified->column)->toBe(4)
                ->and($rule->selector)->toBe($selector);
        },
    )->with([
        'implicit parent' => ['.child', '.parent', '.parent .child'],
        'explicit parent' => ['&:hover', '.parent', '.parent:hover'],
        'selector lists'  => [
            '.child, .other',
            '.parent, .alternate',
            '.parent .child, .parent .other, .alternate .child, .alternate .other',
        ],
    ]);

    it('keeps content calls outside surrounding declaration groups', function () {
        $declaration = new DeclarationNode('width', new NumberNode(1, 'px'));
        $argument    = new NumberNode(2);
        $content     = new ContentNode([$argument]);
        $node        = new DirectiveNode(
            'media',
            'screen',
            [
                $declaration,
                $content,
                $declaration,
            ],
            true,
        );
        $normalized  = $this->normalizer->normalize($node, '.parent');

        expect($normalized)->toBeInstanceOf(DirectiveNode::class);
        /** @var DirectiveNode $normalized */
        expect($normalized->body)->toHaveCount(3)
            ->and($normalized->body[0])->toBeInstanceOf(RuleNode::class)
            ->and($normalized->body[1])->toBe($content)
            ->and($normalized->body[2])->toBeInstanceOf(RuleNode::class)
            ->and($content->arguments)->toBe([$argument])
            ->and(BubblingNodeNormalizer::isBubbling($content))->toBeFalse();
    });

    it(
        'preserves directive identity for font-face and keyframes bodies',
        function (string $name) {
            $node = new DirectiveNode(
                $name,
                'value',
                [new RuleNode('.child', [])],
                true,
            );

            expect($this->normalizer->normalize($node, '.parent'))->toBe($node);
        },
    )->with(['font-face', 'FONT-FACE', 'keyframes', '-webkit-keyframes', '-WEBKIT-KEYFRAMES']);

    it('converts a font-face rule marker while preserving its body', function () {
        $declaration = new DeclarationNode('font-family', new StringNode('Demo'));
        $node        = new RuleNode('@font-face', [$declaration]);
        $normalized  = $this->normalizer->normalize($node, '.parent');

        expect($normalized)->toBeInstanceOf(DirectiveNode::class);
        /** @var DirectiveNode $normalized */
        expect($normalized->name)->toBe('font-face')
            ->and($normalized->prelude)->toBe('')
            ->and($normalized->hasBlock)->toBeTrue()
            ->and($normalized->body)->toBe([$declaration])
            ->and($node->children)->toBe([$declaration]);
    });

    it(
        'keeps declaration runs, nested rules, supports and at-root boundaries in order',
        function () {
            $first      = new DeclarationNode('width', new NumberNode(1, 'px'));
            $middle     = new DeclarationNode('height', new NumberNode(2, 'px'));
            $last       = new DeclarationNode('opacity', new NumberNode(1));
            $rule       = new RuleNode(
                '.child',
                [],
                9,
                3,
            );
            $supports   = new SupportsNode('(display: grid)', [
                new DeclarationNode('display', new StringNode('grid')),
            ]);
            $atRoot     = new AtRootNode([]);
            $body       = [$first, $rule, $middle, $supports, $atRoot, $last];
            $node       = new DirectiveNode(
                'media',
                'screen',
                $body,
                true,
            );
            $normalized = $this->normalizer->normalize($node, '.parent');

            expect($normalized)->toBeInstanceOf(DirectiveNode::class);
            /** @var DirectiveNode $normalized */
            expect($normalized->body)->toHaveCount(6);
            /** @var RuleNode $firstGroup */
            $firstGroup = $normalized->body[0];
            /** @var RuleNode $qualifiedRule */
            $qualifiedRule = $normalized->body[1];
            /** @var RuleNode $middleGroup */
            $middleGroup = $normalized->body[2];
            /** @var RuleNode $lastGroup */
            $lastGroup = $normalized->body[5];

            expect($firstGroup->children)->toBe([$first])
                ->and($qualifiedRule->selector)->toBe('.parent .child')
                ->and($qualifiedRule->line)->toBe(9)
                ->and($qualifiedRule->column)->toBe(3)
                ->and($middleGroup->children)->toBe([$middle])
                ->and($normalized->body[3])->toBeInstanceOf(SupportsNode::class)
                ->and($normalized->body[4])->toBe($atRoot)
                ->and($lastGroup->children)->toBe([$last])
                ->and($node->body)->toBe($body)
                ->and($rule->selector)->toBe('.child');
        },
    );

    describe('normalize()', function () {
        it('returns nodes unchanged when selector is empty', function () {
            $node = new DirectiveNode(
                'media',
                '(width > 10px)',
                [],
                true,
            );

            expect($this->normalizer->normalize($node, ''))->toBe($node)
                ->and($this->normalizer->normalize(new SupportsNode('(display: grid)'), ''))
                ->toEqual(new SupportsNode('(display: grid)'));
        });

        it(
            'returns non-bubbling block directives unchanged when selector is not empty',
            function () {
                $node = new DirectiveNode(
                    'custom',
                    'value',
                    [],
                    false,
                );

                expect($this->normalizer->normalize($node, '.parent'))->toBe($node);
            },
        );
    });

    it(
        'normalizes supports and media children with the parent selector and wraps declarations',
        function () {
            $supports = $this->normalizer->normalize(
                new SupportsNode('(display: grid)', [
                    new RuleNode('.child', []),
                    new DeclarationNode('color', new StringNode('red')),
                ]),
                '.parent',
            );

            $media = $this->normalizer->normalize(
                new DirectiveNode(
                    'media',
                    'screen',
                    [
                        new RuleNode('&:hover', []),
                        new DeclarationNode('color', new StringNode('red')),
                    ],
                    true,
                ),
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
        },
    );

    it('does not attach the parent selector for non-bubbling directive bodies', function () {
        $directive = $this->normalizer->normalize(
            new DirectiveNode(
                'font-face',
                '',
                [
                    new RuleNode('.child', []),
                    new DeclarationNode('color', new StringNode('red')),
                ],
                true,
            ),
            '.parent',
        );

        expect($directive)->toBeInstanceOf(DirectiveNode::class)
            ->and($directive->body[0])->toBeInstanceOf(RuleNode::class)
            ->and($directive->body[0]->selector)->toBe('.child')
            ->and($directive->body[1])->toBeInstanceOf(DeclarationNode::class)
            ->and($directive->body[1]->property)->toBe('color');
    });

    it('keeps at-root nodes inside bubbling directive bodies', function () {
        $supports = $this->normalizer->normalize(
            new SupportsNode('(display: grid)', [new AtRootNode([])]),
            '.parent',
        );

        expect($supports)->toBeInstanceOf(SupportsNode::class)
            ->and($supports->body[0])->toBeInstanceOf(AtRootNode::class);
    });

    it('leaves non-directive non-supports bubbling nodes unchanged', function () {
        $node = new AtRootNode([]);

        expect($this->normalizer->normalize($node, '.parent'))->toBe($node);
    });
});
