<?php

declare(strict_types=1);

use Bugo\SCSS\Nodes\AstNode;
use Bugo\SCSS\Nodes\BooleanNode;
use Bugo\SCSS\Nodes\ElseIfNode;
use Bugo\SCSS\Nodes\ForNode;
use Bugo\SCSS\Nodes\FunctionDeclarationNode;
use Bugo\SCSS\Nodes\IfNode;
use Bugo\SCSS\Nodes\IncludeNode;
use Bugo\SCSS\Nodes\MixinNode;
use Bugo\SCSS\Nodes\NullNode;
use Bugo\SCSS\Nodes\NumberNode;
use Bugo\SCSS\Nodes\RootNode;
use Bugo\SCSS\Nodes\RuleNode;
use Bugo\SCSS\Nodes\StringNode;
use Bugo\SCSS\Nodes\VariableDeclarationNode;
use Bugo\SCSS\Runtime\Scope;
use Bugo\SCSS\Services\GlobalVariableSlotInitializer;

describe('Global variable slots', function () {
    beforeEach(function () {
        $this->scope = new Scope();
    });

    it('leaves empty bodies and expression nodes without variable slots', function () {
        GlobalVariableSlotInitializer::initialize([], $this->scope);
        GlobalVariableSlotInitializer::initialize([new StringNode('$missing')], $this->scope);

        expect($this->scope->getVariables())->toBe([]);
    });

    it('creates only missing global slots without evaluating or changing declarations', function (bool $default) {
        $value      = new StringNode('unresolved($missing)');
        $global     = new VariableDeclarationNode('global_name', $value, global: true, default: $default, line: 9);
        $local      = new VariableDeclarationNode('local_name', $value, default: true);
        $configured = new NumberNode(7);

        $this->scope->setConfiguredVariables(['global-name' => $configured]);

        GlobalVariableSlotInitializer::initialize([$global, $local], $this->scope);

        expect($this->scope->getAstVariable('global-name'))->toBeInstanceOf(NullNode::class)
            ->and($this->scope->hasVariable('local-name'))->toBeFalse()
            ->and($this->scope->getConfiguredVariables())->toBe(['global-name' => $configured])
            ->and($global->value)->toBe($value)
            ->and($global->line)->toBe(9)
            ->and($local->value)->toBe($value);
    })->with([false, true]);

    it('preserves existing values including false, zero, empty strings and Sass null', function (AstNode $value) {
        $this->scope->setVariableLocal('global-name', $value);

        $declaration = new VariableDeclarationNode('global_name', new StringNode('$missing'), global: true);

        GlobalVariableSlotInitializer::initialize([$declaration], $this->scope);

        expect($this->scope->getAstVariable('global-name'))->toBe($value);
    })->with([
        'false'        => [new BooleanNode(false)],
        'zero'         => [new NumberNode(0)],
        'empty string' => [new StringNode('')],
        'Sass null'    => [new NullNode()],
    ]);

    it('does not replace inherited values and creates new slots in the supplied scope', function () {
        $parent   = new Scope();
        $existing = new BooleanNode(false);

        $parent->setVariableLocal('existing', $existing);

        $child = new Scope($parent);

        GlobalVariableSlotInitializer::initialize([
            new VariableDeclarationNode('existing', new NumberNode(1), global: true),
            new VariableDeclarationNode('fresh', new NumberNode(2), global: true),
        ], $child);

        expect($child->getAstVariable('existing'))->toBe($existing)
            ->and($child->getVariables())->toHaveKeys(['fresh'])->not->toHaveKey('existing')
            ->and($child->getAstVariable('fresh'))->toBeInstanceOf(NullNode::class)
            ->and($parent->hasVariable('fresh'))->toBeFalse();
    });

    it('normalizes duplicate names and preserves the same slot across repeated scans', function () {
        $statements = [
            new VariableDeclarationNode('line_height', new NumberNode(1), global: true),
            new VariableDeclarationNode('line-height', new NumberNode(2), global: true),
        ];

        GlobalVariableSlotInitializer::initialize($statements, $this->scope);

        $first = $this->scope->getAstVariable('line-height');

        GlobalVariableSlotInitializer::initialize($statements, $this->scope);

        $other = new Scope();

        GlobalVariableSlotInitializer::initialize($statements, $other);

        expect($this->scope->getVariables())->toHaveCount(1)
            ->and($this->scope->getAstVariable('line_height'))->toBe($first)
            ->and($other->getAstVariable('line-height'))->toBeInstanceOf(NullNode::class)->not->toBe($first);
    });

    it('prepares slots inside nested statement bodies without executing them', function () {
        $value = new StringNode('$missing');

        $root = new RootNode([
            new MixinNode('unused', body: [new VariableDeclarationNode('from_mixin', $value, global: true)]),
            new FunctionDeclarationNode('unused', body: [new VariableDeclarationNode('from_function', $value, global: true)]),
            new RuleNode('.unused', [
                new ForNode('i', new NumberNode(0), new NumberNode(1), true, [
                    new VariableDeclarationNode('from_loop', $value, global: true),
                ]),
                new IncludeNode(null, 'unused', contentBlock: [
                    new VariableDeclarationNode('from_content', $value, global: true),
                ], hasContent: true),
            ]),
        ]);

        GlobalVariableSlotInitializer::initialize([$root], $this->scope);

        expect(array_keys($this->scope->getVariables()))->toBe(['from-mixin', 'from-function', 'from-loop', 'from-content']);

        foreach ($this->scope->getVariables() as $slot) {
            expect($slot)->toBeInstanceOf(NullNode::class);
        }
    });

    it('preserves body, else and else-if scan order independently of conditions', function () {
        $value = new StringNode('$missing');
        
        $node = new IfNode('$undefined', [
            new VariableDeclarationNode('body_slot', $value, global: true),
        ], [
            new ElseIfNode('$another', [
                new VariableDeclarationNode('branch_slot', $value, global: true),
                new IfNode('false', [new VariableDeclarationNode('nested_slot', $value, global: true)]),
            ]),
        ], [new VariableDeclarationNode('else_slot', $value, global: true)]);

        GlobalVariableSlotInitializer::initialize([$node], $this->scope);

        expect(array_keys($this->scope->getVariables()))->toBe(['body-slot', 'else-slot', 'branch-slot', 'nested-slot']);
    });
});
