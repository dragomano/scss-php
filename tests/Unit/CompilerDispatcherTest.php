<?php

declare(strict_types=1);

use Bugo\SCSS\CompilerDispatcher;
use Bugo\SCSS\Nodes\AtRootNode;
use Bugo\SCSS\Nodes\DeclarationNode;
use Bugo\SCSS\Nodes\RootNode;
use Bugo\SCSS\Nodes\RuleNode;
use Bugo\SCSS\Nodes\StatementNode;
use Bugo\SCSS\Nodes\StringNode;
use Bugo\SCSS\Runtime\Environment;
use Tests\Support\RuntimeFactory;

describe('CompilerDispatcher', function () {
    it('throws LogicException when visitor is not set', function () {
        $dispatcher = new CompilerDispatcher();

        $env  = new Environment();
        $node = new RootNode([]);

        expect(fn() => $dispatcher->compile($node, $env))
            ->toThrow(LogicException::class);
    });

    it('setVisitor() allows compile() to succeed', function () {
        $runtime = RuntimeFactory::createRuntime();

        $root = new RootNode([]);
        $env  = new Environment();

        $result = $runtime->dispatcher()->compile($root, $env);

        expect($result)->toBeString();
    });

    it('compile() returns empty string for empty root node', function () {
        $runtime = RuntimeFactory::createRuntime();

        $root = new RootNode([]);
        $env  = new Environment();

        $result = $runtime->dispatcher()->compile($root, $env);

        expect($result)->toBe('');
    });

    it('compileWithContext() accepts TraversalContext', function () {
        $runtime = RuntimeFactory::createRuntime();

        $root = new RootNode([]);
        $ctx  = RuntimeFactory::context();

        $result = $runtime->dispatcher()->compileWithContext($root, $ctx);

        expect($result)->toBe('');
    });

    it('compile() routes @at-root nodes to compiler handlers', function () {
        $runtime = RuntimeFactory::createRuntime();
        $env = new Environment();
        $node = new AtRootNode([
            new RuleNode('.outside', [
                new DeclarationNode('color', new StringNode('red')),
            ]),
        ]);

        $result = $runtime->dispatcher()->compile($node, $env);

        expect($result)->toContain('.outside')
            ->and($result)->toContain('color: red');
    });

    it('rejects syntax nodes without a compilation handler', function () {
        $dispatcher = RuntimeFactory::createRuntime()->dispatcher();
        $env        = new Environment();
        $unknown    = new class extends StatementNode {};

        expect(fn() => $dispatcher->compile(new StringNode('value'), $env))
            ->toThrow(LogicException::class, 'Unsupported statement node: ' . StringNode::class)
            ->and(fn() => $dispatcher->compile($unknown, $env))
            ->toThrow(LogicException::class, 'Unsupported statement node: ' . $unknown::class);
    });
});
