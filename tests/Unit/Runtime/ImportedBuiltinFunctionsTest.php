<?php

declare(strict_types=1);

use Bugo\SCSS\Builtins\FunctionRegistry;
use Bugo\SCSS\Runtime\BuiltinFunctionBinding;
use Bugo\SCSS\Runtime\ForwardedBuiltinModule;
use Bugo\SCSS\Runtime\ModuleForwardRule;
use Bugo\SCSS\Runtime\Scope;
use Bugo\SCSS\Services\ModuleExportMerger;

describe('Imported builtin functions', function () {
    it('stores a lexical binding without adding an exported or user definition', function () {
        $scope   = new Scope();
        $binding = new BuiltinFunctionBinding('math', 'abs');

        $scope->importBuiltinFunction('m_abs', $binding);

        expect($scope->findImportedBuiltinFunction('m-abs'))->toBe($binding)
            ->and($scope->findImportedBuiltinFunction('m_abs'))->toBe($binding)
            ->and($scope->hasFunction('m-abs'))->toBeFalse()
            ->and($scope->findFunction('m-abs'))->toBeNull()
            ->and($scope->findModuleFunction('m-abs'))->toBeNull()
            ->and($scope->getModuleFunctions())->toBe([])
            ->and($scope->getForwardedBuiltins())->toBe([]);
    });

    it('inherits live lexical bindings and keeps independent scopes isolated', function () {
        $root        = new Scope();
        $child       = new Scope($root);
        $local       = new Scope($child);
        $first       = new BuiltinFunctionBinding('math', 'abs');
        $replacement = new BuiltinFunctionBinding('math', 'round');

        $root->importBuiltinFunction('m-value', $first);

        expect($local->findImportedBuiltinFunction('m_value'))->toBe($first)
            ->and((new Scope())->findImportedBuiltinFunction('m-value'))->toBeNull();

        $root->importBuiltinFunction('m-value', $replacement);
        $child->importBuiltinFunction('local', $first);

        expect($local->findImportedBuiltinFunction('m-value'))->toBe($replacement)
            ->and($local->findImportedBuiltinFunction('local'))->toBe($first)
            ->and($local->findImportedBuiltinFunction('missing'))->toBeNull();

        $child->importBuiltinFunction('m-value', $first);

        expect($local->findImportedBuiltinFunction('m-value'))->toBe($first)
            ->and($root->findImportedBuiltinFunction('m-value'))->toBe($replacement);

        $captured = $local->captureCallableImports(new Scope());

        expect($captured->findImportedBuiltinFunction('m-value'))->toBe($first)
            ->and($captured->findImportedBuiltinFunction('local'))->toBe($first);
    });

    it('preserves user definitions and saved handles when an import is replaced', function () {
        $scope  = new Scope();
        $first  = new BuiltinFunctionBinding('math', 'abs');
        $second = new BuiltinFunctionBinding('math', 'round');

        $scope->importBuiltinFunction('value', $first);

        $saved = $scope->findImportedBuiltinFunction('value');

        $scope->defineFunction(
            'value',
            [],
            [],
            line: 9,
        );

        $definition = $scope->getFunction('value');

        $scope->importBuiltinFunction('value', $second);

        expect($scope->findFunction('value')?->definition)->toBe($definition)
            ->and($scope->findModuleFunction('value'))->toBe($definition)
            ->and($scope->findImportedBuiltinFunction('value'))->toBe($second)
            ->and($saved)->toBe($first)
            ->and($saved?->name)->toBe('abs');
    });

    it('enumerates only the selected new forwards during an inline import', function () {
        $scope = new Scope();
        $old   = new ForwardedBuiltinModule('math', [
            new ModuleForwardRule(
                'm-',
                'show',
                ['m-abs'],
            ),
        ]);
        $new   = new ForwardedBuiltinModule('string', [
            new ModuleForwardRule(
                's-',
                'show',
                ['s-to-upper-case'],
            ),
        ]);

        $scope->addForwardedBuiltin($old);
        $scope->addForwardedBuiltin($new);

        $registry = new FunctionRegistry();

        expect($registry->forwardedFunctionBindings($scope, []))->toBe([])
            ->and($registry->forwardedFunctionBindings($scope, [$new]))->toBe([
                's-to-upper-case' => $registry->resolveForwardedBuiltinFunctionBinding(
                    'string',
                    'to-upper-case',
                ),
            ])
            ->and($registry->forwardedFunctionBindings($scope))->toHaveCount(2);
    });

    it('keeps non-exported builtin imports in a rebased callable closure', function () {
        $source  = new Scope();
        $binding = new BuiltinFunctionBinding('math', 'abs');

        $source->importBuiltinFunction('m-abs', $binding);
        $source->defineFunction(
            'value',
            [],
            [],
            line: 9,
        );
        $source->defineMixin(
            'value',
            [],
            [],
            line: 11,
        );

        $target = new Scope();
        (new ModuleExportMerger())->merge(
            $source,
            $target,
            trackImportedVariables: true,
            rebaseClosures: true,
        );

        $function = $target->getFunction('value');
        $mixin    = $target->getMixin('value');

        expect($target->findImportedBuiltinFunction('m-abs'))->toBeNull()
            ->and($function->closureScope->getParent())->toBe($target)
            ->and($function->closureScope->findImportedBuiltinFunction('m-abs'))->toBe($binding)
            ->and($mixin->closureScope->findImportedBuiltinFunction('m-abs'))->toBe($binding)
            ->and($function->line)->toBe(9)
            ->and($mixin->line)->toBe(11)
            ->and($source->getFunction('value')->closureScope)->toBe($source);
    });
});
