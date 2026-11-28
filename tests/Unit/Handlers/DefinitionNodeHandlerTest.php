<?php

declare(strict_types=1);

use Bugo\SCSS\Nodes\FunctionDeclarationNode;
use Bugo\SCSS\Nodes\MixinNode;
use Bugo\SCSS\Nodes\ModuleVarDeclarationNode;
use Bugo\SCSS\Nodes\NumberNode;
use Bugo\SCSS\Nodes\VariableDeclarationNode;
use Bugo\SCSS\Runtime\Scope;
use Bugo\SCSS\Values\SassNumber;
use Tests\Support\RuntimeFactory;

it('registers functions mixins and variables in scope', function () {
    $runtime = RuntimeFactory::createRuntime();
    $ctx     = RuntimeFactory::context();

    $moduleScope = new Scope();
    $moduleScope->setVariable('tone', new SassNumber(1));

    $ctx->env->getCurrentScope()->addModule('theme', $moduleScope);

    $runtime->dispatcher()->compileWithContext(new FunctionDeclarationNode('size'), $ctx);
    $runtime->dispatcher()->compileWithContext(new MixinNode('box'), $ctx);
    $runtime->dispatcher()->compileWithContext(
        new VariableDeclarationNode('gap', new NumberNode(12, 'px')),
        $ctx,
    );
    $runtime->dispatcher()->compileWithContext(
        new ModuleVarDeclarationNode(
            'theme',
            'tone',
            new NumberNode(3),
        ),
        $ctx,
    );

    expect($ctx->env->getCurrentScope()->hasFunction('size'))->toBeTrue()
        ->and($ctx->env->getCurrentScope()->hasMixin('box'))->toBeTrue()
        ->and($ctx->env->getCurrentScope()->getVariable('gap'))->toBeInstanceOf(
            SassNumber::class,
        )
        ->and($moduleScope->getVariable('tone')->value)->toBe(3);
});
