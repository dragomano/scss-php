<?php

declare(strict_types=1);

use Bugo\SCSS\Exceptions\ModuleResolutionException;
use Bugo\SCSS\Nodes\StringNode;
use Bugo\SCSS\Runtime\ImportedVariable;
use Bugo\SCSS\Runtime\RawVariableBinding;
use Bugo\SCSS\Runtime\Scope;
use Bugo\SCSS\Values\SassString;

describe('ImportedVariable', function () {
    it('compares defining bindings without reading or caching raw values', function () {
        $origin = new Scope();
        $raw    = new StringNode('unresolved($missing)');

        $origin->setVariableExpression('value', $raw);

        $left  = new Scope();
        $right = new Scope();

        $left->trackForwardedVariable(
            'alias',
            $origin,
            'value',
        );
        $right->trackForwardedVariable(
            'alias',
            $origin,
            'value',
        );

        $import = new ImportedVariable(
            $left,
            'alias',
            true,
        );

        expect($import->withStarUse($right, 'alias'))->toBe($import)
            ->and($import->resolve('exported'))->toBe($import);

        $binding = $origin->findVariableBinding('value');

        expect($binding)->toBeInstanceOf(RawVariableBinding::class);
        /** @var RawVariableBinding $binding */
        expect($binding->expression)->toBe($raw);

        $origin->setVariableExpression('value', new StringNode('replacement'));
        expect($import->withStarUse($right, 'alias'))->toBe($import);
    });

    it('retains ambiguity for equal values belonging to distinct owners', function () {
        $first  = new Scope();
        $second = new Scope();
        $value  = new SassString('same');

        $first->setVariableLocal('value', $value);
        $second->setVariableLocal('value', $value);

        $import    = new ImportedVariable(
            $first,
            'value',
            true,
        );
        $ambiguous = $import->withStarUse($second, 'value');

        expect($import->isAmbiguous)->toBeFalse()
            ->and($ambiguous->isAmbiguous)->toBeTrue()
            ->and($ambiguous->withStarUse($first, 'value'))->toBe($ambiguous);
        expect(fn() => $ambiguous->resolve('some-value'))
            ->toThrow(
                ModuleResolutionException::class,
                "Variable 'some-value' is available from multiple global modules.",
            );
    });

    it('keeps legacy origins and compares unresolved metadata by scope and name', function () {
        $scope  = new Scope();
        $legacy = new ImportedVariable(
            $scope,
            'missing',
            false,
        );
        $star   = new ImportedVariable(
            $scope,
            'missing',
            true,
        );

        expect($legacy->withStarUse(new Scope(), 'missing'))->toBe($legacy)
            ->and($star->withStarUse($scope, 'missing'))->toBe($star)
            ->and($star->withStarUse($scope, 'other')->isAmbiguous)->toBeTrue();
    });
});
