<?php

declare(strict_types=1);

use Bugo\SCSS\Builtins\FunctionRegistry;
use Bugo\SCSS\Nodes\ArgumentNode;
use Bugo\SCSS\Nodes\BooleanNode;
use Bugo\SCSS\Nodes\ModuleVarDeclarationNode;
use Bugo\SCSS\Nodes\NullNode;
use Bugo\SCSS\Nodes\NumberNode;
use Bugo\SCSS\Nodes\ReturnNode;
use Bugo\SCSS\Nodes\StringNode;
use Bugo\SCSS\Runtime\CallableDefinition;
use Bugo\SCSS\Runtime\Environment;
use Bugo\SCSS\Runtime\Scope;
use Bugo\SCSS\Services\AstValueEvaluatorInterface;
use Bugo\SCSS\Services\ModuleExportMerger;
use Bugo\SCSS\Services\ModuleVariableAssigner;

describe('Module exports', function () {
    beforeEach(function () {
        $this->exports = new ModuleExportMerger();
    });

    it('skips functions that are not included by show visibility', function () {
        $from = new Scope();
        $to   = new Scope();

        $from->defineFunction('keep-me', [], []);
        $from->defineFunction('skip-me', [], []);

        $this->exports->merge($from, $to, visibility: 'show', members: ['keep-me']);

        expect($to->hasFunction('keep-me'))->toBeTrue()
            ->and($to->hasFunction('skip-me'))->toBeFalse();
    });

    it('skips already imported variables and mixins', function () {
        $from = new Scope();
        $to   = new Scope();

        $from->setVariableLocal('imported-var', new StringNode('red'));
        $from->markImportedMember('imported-var');
        $from->defineMixin('imported-mixin', [], []);
        $from->markImportedMember('imported-mixin');
        $from->defineMixin('own-mixin', [], []);

        $this->exports->merge($from, $to);

        expect($to->hasVariable('imported-var'))->toBeFalse()
            ->and($to->hasMixin('imported-mixin'))->toBeFalse()
            ->and($to->hasMixin('own-mixin'))->toBeTrue();
    });

    it('ignores empty forward members while exporting listed names', function () {
        $from = new Scope();
        $to   = new Scope();

        $from->defineFunction('keep-me', [], []);

        $this->exports->merge($from, $to, visibility: 'show', members: ['', 'keep-me']);

        expect($to->hasFunction('keep-me'))->toBeTrue();
    });

    it('keeps ready values and exports only local members without a prefix', function (?string $prefix) {
        $parent = new Scope();
        $parent->setVariableLocal('parent-value', new StringNode('parent'));
        $parent->defineMixin('parent-mixin', [], []);
        $parent->defineFunction('parent-function', [], []);

        $from   = new Scope($parent);
        $to     = new Scope();
        $values = ['null' => new NullNode(), 'false' => new BooleanNode(false), 'zero' => new NumberNode(0)];

        foreach ($values as $name => $value) {
            $from->setVariableLocal($name, $value);
        }

        $from->defineMixin('local-mixin', [], []);
        $from->defineFunction('local-function', [], []);

        $this->exports->merge($from, $to, $prefix);

        expect($to->getVariables())->toBe($values)
            ->and($from->getVariables())->toBe($values)
            ->and($to->getMixin('local-mixin'))->toBe($from->getMixin('local-mixin'))
            ->and($to->getFunction('local-function'))->toBe($from->getFunction('local-function'))
            ->and($to->hasMixin('parent-mixin'))->toBeFalse()
            ->and($to->hasFunction('parent-function'))->toBeFalse();
    })->with([null, '']);

    it('uses the normalized imported-member marker for every member kind', function () {
        $from = new Scope();
        $to   = new Scope();

        $from->setVariableLocal('shared-name', new NumberNode(1));
        $from->defineMixin('shared-name', [], []);
        $from->defineFunction('shared-name', [], []);
        $from->markImportedMember('shared_name');

        $this->exports->merge($from, $to, 'brand-');

        expect($to->getVariables())->toBe([])
            ->and($to->hasMixin('brand-shared-name'))->toBeFalse()
            ->and($to->hasFunction('brand-shared-name'))->toBeFalse();
    });

    it('tracks immediate forwarded and optional imported origins without flattening them', function (bool $trackImported) {
        $origin = new Scope();
        $from   = new Scope();
        $to     = new Scope();
        $value  = new NumberNode(4);

        $from->setVariableLocal('size_value', $value);
        $from->trackForwardedVariable('size-value', $origin, 'original');
        $from->trackImportedVariable('size-value', $origin, 'imported');

        $this->exports->merge($from, $to, 'brand_', trackImportedVariables: $trackImported);

        $expected = ['scope' => $from, 'name' => 'size-value'];

        expect($to->getVariable('brand-size-value'))->toBe($value)
            ->and($to->findForwardedVariableOrigin('brand_size_value'))->toBe($expected)
            ->and($to->findImportedVariableOrigin('brand-size-value'))->toBe($trackImported ? $expected : null)
            ->and($to->isImportedMember('brand-size-value'))->toBeFalse()
            ->and($from->findForwardedVariableOrigin('size-value'))->toBe(['scope' => $origin, 'name' => 'original']);
    })->with([false, true]);

    it('preserves namespace assignment through forwarded chains and imported local copies', function (bool $trackImported) {
        $origin      = new Scope();
        $from        = new Scope();
        $to          = new Scope();
        $initial     = new NumberNode(4);
        $replacement = new NumberNode(9);

        $origin->setVariableLocal('size', $initial);
        $from->setVariableLocal('size', $initial);
        $from->trackForwardedVariable('size', $origin, 'size');

        $this->exports->merge($from, $to, 'brand-', trackImportedVariables: $trackImported);

        $env = new Environment();
        $env->getCurrentScope()->addModule('theme', $to);

        $evaluation = mock(AstValueEvaluatorInterface::class);
        $evaluation->shouldReceive('evaluate')->once()->with($replacement, $env)->andReturn($replacement);

        $assigner = new ModuleVariableAssigner(new FunctionRegistry(), $evaluation);
        $assigner->assign(new ModuleVarDeclarationNode('theme', 'brand-size', $replacement), $env);

        expect($to->getVariable('brand-size'))->toBe($trackImported ? $replacement : $initial)
            ->and($from->getVariable('size'))->toBe($trackImported ? $initial : $replacement)
            ->and($origin->getVariable('size'))->toBe($trackImported ? $initial : $replacement);
    })->with([false, true]);

    it('separates variable and callable visibility using normalized exported names', function (?string $prefix, string $visibility, string $member, bool $variable, bool $callable) {
        $from = new Scope();
        $to   = new Scope();

        $from->setVariableLocal('shared_name', new NumberNode(1));
        $from->defineMixin('shared_name', [], []);
        $from->defineFunction('shared_name', [], []);

        $this->exports->merge($from, $to, $prefix, $visibility, ['', $member, $member]);

        $name = $prefix === null ? 'shared-name' : 'brand-shared-name';

        expect($to->hasVariable($name))->toBe($variable)
            ->and($to->hasMixin($name))->toBe($callable)
            ->and($to->hasFunction($name))->toBe($callable);
    })->with([
        [null, 'show', '$shared_name', true, false],
        [null, 'hide', '$shared_name', false, true],
        [null, 'show', 'shared_name', false, true],
        [null, 'hide', 'shared_name', true, false],
        ['brand_', 'show', '$brand_shared_name', true, false],
        ['brand_', 'hide', '$brand_shared_name', false, true],
        ['brand_', 'show', 'brand_shared_name', false, true],
        ['brand_', 'hide', 'brand_shared_name', true, false],
    ]);

    it('preserves empty member lists and the existing visibility fallback', function (string $visibility, bool $included) {
        $from = new Scope();
        $to   = new Scope();

        $from->setVariableLocal('value', new NumberNode(1));
        $from->defineMixin('value', [], []);
        $from->defineFunction('value', [], []);

        $this->exports->merge($from, $to, visibility: $visibility);

        expect($to->hasVariable('value'))->toBe($included)
            ->and($to->hasMixin('value'))->toBe($included)
            ->and($to->hasFunction('value'))->toBe($included);
    })->with([['show', false], ['hide', true], ['other', true]]);

    it('changes only callable closure scopes when rebasing is requested', function (bool $rebase) {
        $from            = new Scope();
        $to              = new Scope();
        $definitionScope = new Scope();
        $arguments       = [new ArgumentNode('amount', new NumberNode(3), true)];
        $body            = [new ReturnNode(new NumberNode(7))];
        $definition      = new CallableDefinition($arguments, $body, $definitionScope, 42);

        $from->setMixin('shared', $definition);
        $from->setFunction('shared', $definition);

        $this->exports->merge($from, $to, 'brand-', rebaseClosures: $rebase);

        foreach ([$to->getMixin('brand-shared'), $to->getFunction('brand-shared')] as $exported) {
            expect($exported === $definition)->toBe(! $rebase)
                ->and($exported->arguments)->toBe($arguments)
                ->and($exported->body)->toBe($body)
                ->and($exported->closureScope)->toBe($rebase ? $to : $definitionScope)
                ->and($exported->line)->toBe(42);
        }

        expect($from->getMixin('shared'))->toBe($definition)
            ->and($from->getFunction('shared'))->toBe($definition)
            ->and($definition->closureScope)->toBe($definitionScope);
    })->with([false, true]);

    it('preserves Scope write-through rules in flow-control targets', function () {
        $from   = new Scope();
        $parent = new Scope();
        $value  = new NumberNode(8);

        $from->setVariableLocal('size', $value);
        $parent->setVariableLocal('size', new NumberNode(1));

        $to = new Scope($parent);
        $to->markAsFlowControlScope();

        $this->exports->merge($from, $to);

        expect($parent->getVariable('size'))->toBe($value)
            ->and($to->getVariables())->toBe([])
            ->and($to->findForwardedVariableOrigin('size'))->toBe(['scope' => $from, 'name' => 'size']);
    });
});
