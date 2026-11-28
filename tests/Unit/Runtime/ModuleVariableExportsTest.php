<?php

declare(strict_types=1);

use Bugo\SCSS\Runtime\Scope;
use Bugo\SCSS\Values\SassNull;
use Bugo\SCSS\Values\SassNumber;

describe('Module variable exports', function () {
    it(
        'keeps forwarded values out of lexical lookup and returns the defining entry',
        function () {
            $source  = new Scope();
            $exports = new Scope();
            $value   = SassNull::instance();

            $source->setVariableLocal(
                'some_value',
                $value,
                line: 7,
            );
            $exports->trackForwardedVariable(
                'brand_value',
                $source,
                'some-value',
            );

            expect($exports->getVariables())->toBe([])
                ->and($exports->hasVariable('brand-value'))->toBeFalse()
                ->and($exports->findVariableEntry('brand_value'))->toBeNull()
                ->and($exports->findModuleVariableAssignmentTarget('brand-value'))->toBe(
                    ['scope' => $source, 'name' => 'some-value'],
                )
                ->and($exports->findModuleVariableEntry('brand_value'))->toBe(
                    $source->findVariableEntry('some-value'),
                )
                ->and($exports->findModuleVariableEntry('brand-value')?->line)->toBe(7)
                ->and($exports->getModuleVariables())->toBe(['brand-value' => $value]);
        },
    );

    it('observes reassignment through a chain of prefixed exports', function () {
        $source  = new Scope();
        $middle  = new Scope();
        $exports = new Scope();

        $source->setVariableLocal(
            'value',
            new SassNumber(3),
            line: 2,
        );
        $middle->trackForwardedVariable(
            'ui-value',
            $source,
            'value',
        );
        $exports->trackForwardedVariable(
            'brand-ui-value',
            $middle,
            'ui-value',
        );

        $entry = $exports->findModuleVariableEntry('brand-ui-value');
        $value = new SassNumber(7);

        $source->setVariableLocal(
            'value',
            $value,
            line: 9,
        );

        expect($entry?->value)->toEqual(new SassNumber(3))
            ->and($exports->findModuleVariableEntry('brand-ui-value'))->toBe(
                $source->findVariableEntry('value'),
            )
            ->and($exports->findModuleVariableEntry('brand-ui-value')?->line)->toBe(9)
            ->and($exports->getModuleVariables())->toBe(['brand-ui-value' => $value])
            ->and($middle->getVariables())->toBe([])
            ->and($exports->getVariables())->toBe([]);
    });

    it('lets a local binding shadow an export without changing its source', function () {
        $source  = new Scope();
        $exports = new Scope();
        $initial = new SassNumber(3);
        $local   = SassNull::instance();

        $source->setVariableLocal('value', $initial);
        $exports->trackForwardedVariable(
            'value',
            $source,
            'value',
        );
        $exports->setVariableLocal(
            'value',
            $local,
            line: 9,
        );

        expect($exports->findModuleVariableAssignmentTarget('value'))->toBe(
            ['scope' => $source, 'name' => 'value'],
        )
            ->and($exports->findModuleVariableEntry('value'))->toBe(
                $exports->findVariableEntry('value'),
            )
            ->and($exports->getModuleVariables())->toBe(['value' => $local])
            ->and($source->getVariable('value'))->toBe($initial);
    });

    it(
        'excludes parent lexical bindings and unresolved forwarded names from module exports',
        function () {
            $parent  = new Scope();
            $exports = new Scope($parent);

            $parent->setVariableLocal('parent', new SassNumber(3));
            $exports->trackForwardedVariable(
                'missing',
                new Scope(),
                'absent',
            );

            expect($exports->findModuleVariableEntry('parent'))->toBeNull()
                ->and($exports->findModuleVariableAssignmentTarget('missing'))->toBeNull()
                ->and($exports->findModuleVariableEntry('missing'))->toBeNull()
                ->and($exports->getModuleVariables())->toBe([])
                ->and($exports->hasVariable('parent'))->toBeTrue();
        },
    );

    it('lists forwarded names before local names regardless of declaration order', function () {
        $source    = new Scope();
        $exports   = new Scope();
        $local     = new SassNumber(3);
        $forwarded = new SassNumber(7);

        $source->setVariableLocal('forwarded', $forwarded);
        $exports->setVariableLocal('local', $local);
        $exports->trackForwardedVariable(
            'forwarded',
            $source,
            'forwarded',
        );

        expect($exports->getModuleVariables())->toBe(
            ['forwarded' => $forwarded, 'local' => $local],
        );
    });
});
