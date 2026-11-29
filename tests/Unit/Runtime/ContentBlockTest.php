<?php

declare(strict_types=1);

use Bugo\SCSS\Nodes\ArgumentNode;
use Bugo\SCSS\Nodes\DeclarationNode;
use Bugo\SCSS\Nodes\StringNode;
use Bugo\SCSS\Runtime\ContentBlock;
use Bugo\SCSS\Runtime\Scope;

describe('ContentBlock scope bindings', function () {
    it('inherits the current parent binding without adding Sass variables', function () {
        $parent = new Scope();
        $child  = new Scope($parent);
        $leaf   = new Scope($child);

        expect($parent->contentBlock())->toBeNull()
            ->and($leaf->contentBlock())->toBeNull();

        $caller    = new Scope();
        $body      = [new DeclarationNode('color', new StringNode('red'))];
        $arguments = [new ArgumentNode('tone')];
        $first     = new ContentBlock(
            true,
            $body,
            $arguments,
            $caller,
        );

        $parent->setContentBlock($first);

        expect($leaf->contentBlock())->toBe($first)
            ->and($first->body)->toBe($body)
            ->and($first->arguments)->toBe($arguments)
            ->and($first->closureScope)->toBe($caller)
            ->and($parent->getVariables())->toBe([])
            ->and($child->getVariables())->toBe([]);

        $second = new ContentBlock(
            true,
            [],
            [],
            $caller,
        );

        $parent->setContentBlock($second);

        expect($leaf->contentBlock())->toBe($second);
    });

    it('masks an enclosing block with an explicit include without content', function () {
        $caller = new Scope();
        $parent = new Scope();
        $outer  = new ContentBlock(
            true,
            [
                new DeclarationNode('color', new StringNode('red')),
            ],
            [],
            $caller,
        );

        $parent->setContentBlock($outer);

        $child = new Scope($parent);
        $inner = new ContentBlock(
            false,
            [],
            [],
            $caller,
        );

        $child->setContentBlock($inner);

        $leaf = new Scope($child);

        expect($leaf->contentBlock())->toBe($inner)
            ->and($inner->hasContent)->toBeFalse()
            ->and($inner->body)->toBe([])
            ->and($parent->contentBlock())->toBe($outer);
    });

    it(
        'keeps an explicitly empty passed block and isolates independent scope trees',
        function () {
            $parent = new Scope();
            $parent->setContentBlock(new ContentBlock(
                true,
                [
                    new DeclarationNode('color', new StringNode('red')),
                ],
                [],
                $parent,
            ), );

            $child = new Scope($parent);
            $empty = new ContentBlock(
                true,
                [],
                [],
                $child,
            );

            $child->setContentBlock($empty);

            expect((new Scope($child))->contentBlock())->toBe($empty)
                ->and($empty->hasContent)->toBeTrue()
                ->and($empty->body)->toBe([])
                ->and((new Scope())->contentBlock())->toBeNull()
                ->and($child->getVariables())->toBe([]);
        },
    );
});
