<?php

declare(strict_types=1);

use Bugo\SCSS\Exceptions\UndefinedSymbolException;
use Bugo\SCSS\Runtime\CallableDefinition;
use Bugo\SCSS\Runtime\Scope;
use Bugo\SCSS\Runtime\VariableEntry;
use Bugo\SCSS\Values\SassNull;
use Bugo\SCSS\Values\SassString;

describe('Scope', function () {
    it(
        'checks global defaults against the root entry while preserving a local shadow',
        function () {
            $root   = new Scope();
            $child  = new Scope($root);
            $global = new SassString('global');
            $local  = new SassString('local');

            $root->setVariable(
                'value',
                $global,
                line: 2,
            );
            $child->setVariableLocal(
                'value',
                $local,
                line: 3,
            );

            $entry = $root->findVariableEntry('value');

            $child->setVariable(
                'value',
                new SassString('default'),
                global: true,
                default: true,
                line: 9,
            );

            expect($root->findVariableEntry('value'))->toBe($entry)
                ->and($root->getVariable('value'))->toBe($global)
                ->and($child->getVariable('value'))->toBe($local);

            $root->setVariable('value', SassNull::instance());

            $configured = new SassString('configured');

            $root->setConfiguredVariables(['value' => new VariableEntry($configured)]);
            $child->setVariable(
                'value',
                new SassString('default'),
                global: true,
                default: true,
                line: 9,
            );

            expect($root->getVariable('value'))->toBe($configured)
                ->and($root->findVariableEntry('value')?->line)->toBe(9)
                ->and($child->getVariable('value'))->toBe($local);
        },
    );

    it(
        'applies the same write-through rules to every Sass variable name',
        function (string $name) {
            $root  = new Scope();
            $flow  = new Scope($root);
            $value = new SassString('updated');

            $root->setVariableLocal($name, new SassString('initial'));
            $flow->markAsFlowControlScope();
            $flow->setVariableLocal($name, $value);

            expect($root->getVariable($name))->toBe($value)
                ->and($flow->getVariables())->toBe([]);

            $call = new Scope($root);
            $call->markAsCallableBody();
            $call->setVariableLocal($name, new SassString('local'));

            expect($root->getVariable($name))->toBe($value)
                ->and($call->getVariable($name))->toEqual(new SassString('local'));
        },
    )->with(['count', '_count', '__count', '--count']);

    it('inherits the module global target independently of Sass variables', function () {
        $root   = new Scope();
        $child  = new Scope($root);
        $target = new Scope();

        expect($child->moduleGlobalTarget())->toBeNull();

        $root->setModuleGlobalTarget($target);
        $child->setVariableLocal('__module_global_target', new SassString('user-value'));

        expect($child->moduleGlobalTarget())->toBe($target)
            ->and($root->getVariables())->toBe([])
            ->and((new Scope())->moduleGlobalTarget())->toBeNull();

        $localTarget = new Scope();

        $child->setModuleGlobalTarget($localTarget);

        expect((new Scope($child))->moduleGlobalTarget())->toBe($localTarget)
            ->and($root->moduleGlobalTarget())->toBe($target);
    });

    it('sets and gets a variable', function () {
        $scope = new Scope();
        $node  = new SassString('red');

        $scope->setVariable('color', $node);

        expect($scope->getVariable('color'))->toBe($node);
    });

    it('normalizes underscores to hyphens in variable names', function () {
        $scope = new Scope();
        $node  = new SassString('value');

        $scope->setVariable('my_var', $node);

        expect($scope->getVariable('my-var'))->toBe($node);
    });

    it('hasVariable() returns true for defined variable', function () {
        $scope = new Scope();
        $scope->setVariable('x', new SassString('1'));

        expect($scope->hasVariable('x'))->toBeTrue()
            ->and($scope->hasVariable('y'))->toBeFalse();
    });

    it('getVariable() throws for undefined variable', function () {
        $scope = new Scope();

        expect(fn() => $scope->getVariable('missing'))
            ->toThrow(UndefinedSymbolException::class);
    });

    it('child scope inherits parent variables', function () {
        $parent = new Scope();
        $parent->setVariable('inherited', new SassString('yes'));

        $child = new Scope($parent);

        expect($child->getVariable('inherited'))->toBeInstanceOf(SassString::class);
    });

    it('getParent() returns null for root scope', function () {
        $scope = new Scope();

        expect($scope->getParent())->toBeNull();
    });

    it('getParent() returns parent scope', function () {
        $parent = new Scope();
        $child  = new Scope($parent);

        expect($child->getParent())->toBe($parent);
    });

    it('getGlobalScope() returns root scope', function () {
        $root = new Scope();
        $mid  = new Scope($root);
        $leaf = new Scope($mid);

        expect($leaf->getGlobalScope())->toBe($root);
    });

    it('global flag sets variable in root scope', function () {
        $root  = new Scope();
        $child = new Scope($root);
        $node  = new SassString('global-value');

        $child->setVariable(
            'gvar',
            $node,
            global: true,
        );

        expect($root->getVariable('gvar'))->toBe($node);
    });

    it('local assignment does not leak to parent', function () {
        $parent = new Scope();
        $child  = new Scope($parent);

        $child->setVariable('local', new SassString('child-only'));

        expect($parent->hasVariable('local'))->toBeFalse();
    });

    it('default flag skips assignment when variable already exists', function () {
        $scope    = new Scope();
        $original = new SassString('original');

        $scope->setVariable('x', $original);
        $scope->setVariable(
            'x',
            new SassString('new'),
            default: true,
        );

        expect($scope->getVariable('x'))->toBe($original);
    });

    it('setVariableLocal stores in current scope', function () {
        $scope = new Scope();
        $node  = new SassString('local');

        $scope->setVariableLocal('v', $node);

        expect($scope->getVariable('v'))->toBe($node);
    });

    it('setVariableLocal with default skips overriding non-null local values', function () {
        $scope    = new Scope();
        $original = new SassString('value');

        $scope->setVariableLocal('v', $original);
        $scope->setVariableLocal(
            'v',
            new SassString('new-value'),
            default: true,
        );

        expect($scope->getVariable('v'))->toBe($original);
    });

    it('setVariableLocal with default replaces null local values', function () {
        $scope = new Scope();
        $scope->setVariableLocal('v', SassNull::instance());
        $scope->setVariableLocal(
            'v',
            new SassString('new-value'),
            default: true,
        );

        expect($scope->getVariable('v'))->toEqual(new SassString('new-value'));
    });

    it('getVariables() returns only variables in current scope', function () {
        $scope = new Scope();
        $scope->setVariable('a', new SassString('1'));
        $scope->setVariable('b', new SassString('2'));

        $vars = $scope->getVariables();
        expect($vars)->toHaveKey('a')
            ->and($vars)->toHaveKey('b');
    });

    it(
        'findVariableEntry() distinguishes missing variables from Sass null values',
        function () {
            $scope = new Scope();
            $null  = SassNull::instance();
            $scope->setVariableLocal('empty', $null);

            expect($scope->findVariableEntry('missing'))->toBeNull()
                ->and($scope->findVariableEntry('empty'))->toBeInstanceOf(VariableEntry::class)
                ->and($scope->findVariableEntry('empty')?->value)->toBe($null)
                ->and($scope->hasVariable('empty'))->toBeTrue();
        },
    );

    it(
        'returns the owning lexical entry with its declaration line and canonical name',
        function () {
            $root = new Scope();
            $child = new Scope($root);
            $value = new SassString('root');

            $root->setVariableLocal(
                'line_height',
                $value,
                line: 12,
            );

            $entry = $root->findVariableEntry('line-height');

            expect($child->findVariableEntry('line_height'))->toBe($entry)
                ->and($entry?->value)->toBe($value)
                ->and($entry?->line)->toBe(12)
                ->and($child->findVariableDefinition('line-height')?->scope)->toBe($root)
                ->and($child->findVariableDefinition('line-height')?->line)->toBe(12)
                ->and($child->getVariables())->toBe([]);

            $null = SassNull::instance();

            $child->setVariableLocal(
                'line-height',
                $null,
                line: 20,
            );

            expect($child->findVariableEntry('line_height'))->not->toBe($entry)
                ->and($child->findVariableEntry('line-height')?->value)->toBe($null)
                ->and($child->findVariableEntry('line-height')?->line)->toBe(20)
                ->and($root->findVariableEntry('line_height'))->toBe($entry)
                ->and($child->findVariableDefinition('line_height')?->scope)->toBe($child)
                ->and($child->findVariableDefinition('line_height')?->line)->toBe(20)
                ->and($child->getVariables())->toBe(['line-height' => $null]);
        },
    );

    it(
        'replaces the entry in its flow control owner without changing previous lookups',
        function () {
            $root = new Scope();

            $flow = new Scope($root);
            $flow->markAsFlowControlScope();

            $first = new SassString('first');

            $root->setVariableLocal(
                'value',
                $first,
                line: 2,
            );

            $entry  = $flow->findVariableEntry('value');
            $second = new SassString('second');

            $flow->setVariableLocal(
                'value',
                $second,
                line: 8,
            );

            expect($entry?->value)->toBe($first)
                ->and($entry?->line)->toBe(2)
                ->and($flow->findVariableEntry('value'))->toBe(
                    $root->findVariableEntry('value'),
                )
                ->and($flow->findVariableEntry('value')?->value)->toBe($second)
                ->and($flow->findVariableEntry('value')?->line)->toBe(8)
                ->and($flow->getVariables())->toBe([]);
        },
    );

    it('setMixin and getMixin work', function () {
        $scope = new Scope();
        $scope->defineMixin(
            'my-mixin',
            [],
            [],
        );

        expect($scope->hasMixin('my-mixin'))->toBeTrue();

        $data = $scope->getMixin('my-mixin');

        expect($data->arguments)->toBe([])
            ->and($data->body)->toBe([]);
    });

    it('getMixin() throws for undefined mixin', function () {
        $scope = new Scope();

        expect(fn() => $scope->getMixin('missing'))
            ->toThrow(UndefinedSymbolException::class);
    });

    it('setMixin with global flag stores mixin in the root scope', function () {
        $root       = new Scope();
        $child      = new Scope($root);
        $definition = new CallableDefinition(
            [],
            [],
            $child,
            3,
        );

        $child->setMixin(
            'global-mixin',
            $definition,
            global: true,
        );

        expect($root->hasMixin('global-mixin'))->toBeTrue()
            ->and($root->getMixin('global-mixin'))->toBe($definition);
    });

    it('setFunction and getFunction work', function () {
        $scope = new Scope();
        $scope->defineFunction(
            'my-fn',
            [],
            [],
        );

        expect($scope->hasFunction('my-fn'))->toBeTrue();

        $data = $scope->getFunction('my-fn');

        expect($data->arguments)->toBe([]);
    });

    it('getFunction() resolves definitions from parent scopes', function () {
        $parent = new Scope();
        $parent->defineFunction(
            'shared-fn',
            [],
            [],
        );

        $child = new Scope($parent);

        expect($child->getFunction('shared-fn'))->toBe($parent->getFunction('shared-fn'));
    });

    it('setFunction with global flag stores function in the root scope', function () {
        $root       = new Scope();
        $child      = new Scope($root);
        $definition = new CallableDefinition(
            [],
            [],
            $child,
            4,
        );

        $child->setFunction(
            'global-fn',
            $definition,
            global: true,
        );

        expect($root->hasFunction('global-fn'))->toBeTrue()
            ->and($root->getFunction('global-fn'))->toBe($definition);
    });

    it('getFunction() throws for undefined function', function () {
        $scope = new Scope();

        expect(fn() => $scope->getFunction('missing'))
            ->toThrow(UndefinedSymbolException::class);
    });

    it('addModule and getModule work', function () {
        $scope       = new Scope();
        $moduleScope = new Scope();

        $scope->addModule('math', $moduleScope);

        expect($scope->getModule('math'))->toBe($moduleScope);
    });

    it('getModule() returns null for missing module', function () {
        $scope = new Scope();

        expect($scope->getModule('nonexistent'))->toBeNull();
    });

    it('hasModuleLocal() returns true for locally added module', function () {
        $scope = new Scope();
        $scope->addModule('color', new Scope());

        expect($scope->hasModuleLocal('color'))->toBeTrue()
            ->and($scope->hasModuleLocal('other'))->toBeFalse();
    });

    it('global default assignment keeps existing non-null root variables', function () {
        $root     = new Scope();
        $child    = new Scope($root);
        $original = new SassString('root');

        $root->setVariable('v', $original);

        $child->setVariable(
            'v',
            new SassString('new'),
            global: true,
            default: true,
        );

        expect($root->getVariable('v'))->toBe($original);
    });

    it(
        'default flag applies the configured value when the variable is not defined yet',
        function () {
            $scope      = new Scope();
            $configured = new SassString('configured');

            $scope->setConfiguredVariables(['x' => new VariableEntry($configured)]);
            $scope->setVariable(
                'x',
                new SassString('new'),
                default: true,
            );

            expect($scope->getVariable('x'))->toBe($configured);
        },
    );
});
