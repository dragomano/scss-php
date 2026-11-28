<?php

declare(strict_types=1);

use Bugo\SCSS\CompilerVisitor;
use Bugo\SCSS\Handlers\AtRuleNodeHandler;
use Bugo\SCSS\Handlers\BlockNodeHandler;
use Bugo\SCSS\Handlers\CommentNodeHandler;
use Bugo\SCSS\Handlers\DeclarationNodeHandler;
use Bugo\SCSS\Handlers\DefinitionNodeHandler;
use Bugo\SCSS\Handlers\DiagnosticNodeHandler;
use Bugo\SCSS\Handlers\FlowControlNodeHandler;
use Bugo\SCSS\Handlers\ModuleNodeHandler;
use Bugo\SCSS\Handlers\RootNodeHandler;
use Bugo\SCSS\Nodes\CommentNode;
use Bugo\SCSS\Nodes\StringNode;
use Bugo\SCSS\Runtime\Environment;
use Bugo\SCSS\Runtime\TraversalContext;

describe('CompilerVisitor', function () {
    it(
        'forwards the original node and traversal context with only handlers supplied',
        function () {
            $node = new CommentNode('routed', true);
            $ctx  = new TraversalContext(
                new Environment(),
                3,
                true,
            );

            $comment = mock(CommentNodeHandler::class);
            $comment->shouldReceive('handle')->once()->with($node, $ctx)->andReturn(
                '/*routed*/',
            );

            $visitor = new CompilerVisitor(
                mock(RootNodeHandler::class),
                mock(BlockNodeHandler::class),
                mock(DeclarationNodeHandler::class),
                mock(FlowControlNodeHandler::class),
                mock(AtRuleNodeHandler::class),
                mock(ModuleNodeHandler::class),
                mock(DiagnosticNodeHandler::class),
                $comment,
                mock(DefinitionNodeHandler::class),
            );

            expect($visitor->compile($node, $ctx))->toBe('/*routed*/')
                ->and(fn() => $visitor->compile(new StringNode('value'), $ctx))
                ->toThrow(
                    LogicException::class,
                    'Unsupported statement node: ' . StringNode::class,
                );

            Mockery::close();
        },
    );
});
