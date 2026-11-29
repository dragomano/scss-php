<?php

declare(strict_types=1);

use Bugo\SCSS\Exceptions\CannotModifyBuiltInVariableException;
use Bugo\SCSS\Exceptions\ModuleResolutionException;
use Bugo\SCSS\Exceptions\UndefinedSymbolException;
use Bugo\SCSS\Nodes\NullNode;
use Bugo\SCSS\Runtime\ModuleMemberKind;
use Bugo\SCSS\Runtime\Scope;
use Bugo\SCSS\Services\ModuleExportMerger;
use Bugo\SCSS\Values\SassNull;
use Bugo\SCSS\Values\SassString;

describe('Variable imports', function () {
    beforeEach(function () {
        $this->source = new Scope();
        $this->value = new SassString('initial');
        $this->source->setVariableLocal(
            'some-value',
            $this->value,
            line: 3,
        );
        $this->target = new Scope();
        $this->target->importModuleVariable(
            'some_name',
            $this->source,
            'some_value',
        );
    });

    it('reads the live module binding without exporting or cloning it', function () {
        expect($this->target->getVariable('some-name'))->toBe($this->value)
            ->and($this->target->findVariableEntry('some_name'))->toBe(
                $this->source->findVariableEntry('some-value'),
            )
            ->and($this->target->findVariableBinding('some-name'))->toBe(
                $this->source->findVariableEntry('some-value'),
            )
            ->and($this->target->findVariableDefinition('some-name')?->scope)->toBe(
                $this->target,
            )
            ->and($this->target->hasVariable('some-name'))->toBeTrue()
            ->and($this->target->hasVariableSlot('some-name'))->toBeTrue()
            ->and(
                $this->target->isImportedMember('some-name', ModuleMemberKind::Variable),
            )->toBeTrue()
            ->and($this->target->findLegacyImportedVariableOrigin('some-name'))->toBeNull()
            ->and($this->target->getModuleVariables())->toBe([])
            ->and($this->target->getModuleVariableOrigins())->toBe([]);

        $replacement = new SassString('replacement');
        $this->source->setVariableLocal(
            'some-value',
            $replacement,
            line: 6,
        );

        expect($this->target->getVariable('some-name'))->toBe($replacement)
            ->and($this->target->getVariables())->toBe(['some-name' => $replacement]);
    });

    it(
        'follows later local shadows and replacements without caching the read owner',
        function () {
            $exports = new Scope();
            $exports->trackForwardedVariable(
                'export',
                $this->source,
                'some_value',
            );
            $target = new Scope();
            $target->importModuleVariable(
                'alias',
                $exports,
                'export',
            );
            expect($target->getVariable('alias'))->toBe($this->value);

            $shadow = new SassString('shadow');
            $exports->setVariableLocal('export', $shadow);
            expect($target->getVariable('alias'))->toBe($shadow)
                ->and($target->getVariables())->toBe(['alias' => $shadow]);

            $replacement = new SassString('replacement');
            $exports->setVariableLocal('export', $replacement);
            expect($target->findVariableEntry('alias'))->toBe(
                $exports->findVariableEntry('export'),
            )
                ->and($target->getVariable('alias'))->toBe($replacement);
        },
    );

    it('normalizes public lookups while retaining raw forwarded origin metadata', function () {
        $exports = new Scope();
        $exports->trackForwardedVariable(
            'export_name',
            $this->source,
            'some_value',
        );

        expect($exports->findForwardedVariableOrigin('export-name'))->toBe(
            ['scope' => $this->source, 'name' => 'some_value'],
        )
            ->and($exports->findModuleVariableEntry('export_name'))->toBe(
                $this->source->findVariableEntry('some-value'),
            )
            ->and($exports->getModuleVariables())->toBe(['export-name' => $this->value])
            ->and(
                $this->target->isImportedMember('some_name', ModuleMemberKind::Variable),
            )->toBeTrue();
    });

    it('retains unresolved ambiguity until a value or presence query', function () {
        $other = new Scope();
        $other->setVariableLocal('some-value', $this->value);
        $this->target->importModuleVariable(
            'some-name',
            $other,
            'some-value',
        );

        expect($this->target->getVariables())->toBe([])
            ->and($this->target->getModuleVariables())->toBe([])
            ->and($this->target->hasVariableSlot('some-name'))->toBeTrue();

        foreach ([
            fn() => $this->target->getVariable('some-name'),
            fn() => $this->target->findVariableEntry('some-name'),
            fn() => $this->target->findVariableBinding('some-name'),
            fn() => $this->target->hasVariable('some-name'),
            fn() => $this->target->findVariableDefinition('some-name'),
        ] as $read) {
            expect($read)->toThrow(ModuleResolutionException::class);
        }
    });

    it('deduplicates a forward path independently of value replacements', function () {
        $exports = new Scope();
        $exports->trackForwardedVariable(
            'export',
            $this->source,
            'some-value',
        );
        $this->source->setVariableLocal('some-value', new SassString('replacement'));
        $this->target->importModuleVariable(
            'some-name',
            $exports,
            'export',
        );

        expect($this->target->getVariable('some-name'))->toBe(
            $this->source->getVariable('some-value'),
        );
    });

    it(
        'rejects an owned declaration but discards an unexecuted global slot',
        function (bool $raw) {
            $owned = new Scope();

            if ($raw) {
                $owned->setVariableExpression('some-name', new NullNode());
            } else {
                $owned->setVariableLocal('some-name', SassNull::instance());
            }

            expect(fn() => $owned->importModuleVariable(
                'some-name',
                $this->source,
                'some-value',
            ), )
                ->toThrow(
                    ModuleResolutionException::class,
                    'This module and the new module both define a variable named "$some-name".',
                );

            $slot = new Scope();
            $slot->initializeGlobalVariableSlot('some_name');
            expect($slot->findVariableEntry('some-name')?->isGlobalSlot)->toBeTrue();
            $slot->importModuleVariable(
                'some-name',
                $this->source,
                'some-value',
            );

            expect($slot->findVariableEntry('some-name'))->toBe(
                $this->source->findVariableEntry('some-value'),
            )
                ->and($slot->findVariableEntry('some-name')?->isGlobalSlot)->toBeFalse();
        },
    )->with([false, true]);

    it(
        'writes root aliases through each existing setter',
        function (string $operation) {
            $replacement = new SassString('replacement');

            match ($operation) {
                'local' => $this->target->setVariableLocal('some-name', $replacement),
                'regular' => $this->target->setVariable('some-name', $replacement),
                'global' => (new Scope($this->target))->setVariable(
                    'some-name',
                    $replacement,
                    global: true,
                ),
            };

            expect($this->source->getVariable('some-value'))->toBe($replacement)
                ->and($this->target->getVariable('some-name'))->toBe($replacement)
                ->and($this->target->getModuleVariables())->toBe([]);
        },
    )->with(['local', 'regular', 'global']);

    it(
        'preserves nested lexical and flow shadows without resolving a parent ambiguity',
        function (bool $flow) {
            $other = new Scope();
            $other->setVariableLocal('some-value', new SassString('other'));
            $this->target->importModuleVariable(
                'some-name',
                $other,
                'some-value',
            );
            $child = new Scope($this->target);

            if ($flow) {
                $child->markAsFlowControlScope();
            }

            $local = new SassString('local');
            $child->setVariableLocal('some-name', $local);

            expect($child->getVariable('some-name'))->toBe($local)
                ->and($this->source->getVariable('some-value'))->toBe($this->value);
            expect(fn() => $this->target->getVariable('some-name'))->toThrow(
                ModuleResolutionException::class,
            );
        },
    )->with([false, true]);

    it('initializes a null imported default and preserves a supplied value', function () {
        $this->source->setVariableLocal('some-value', SassNull::instance());
        $this->target->setVariableLocal(
            'some-name',
            $this->value,
            default: true,
        );
        $this->target->setVariable(
            'some-name',
            new SassString('unused'),
            default: true,
        );
        (new Scope($this->target))->setVariableLocal(
            'some-name',
            new SassString('unused'),
            default: true,
        );

        expect($this->source->getVariable('some-value'))->toBe($this->value);
    });

    it(
        'protects builtin origins while allowing a nested local shadow',
        function (string $operation) {
            $this->source->markAsBuiltinModuleScope();
            $replacement = new SassString('replacement');
            $write = match ($operation) {
                'local' => fn() => $this->target->setVariableLocal('some-name', $replacement),
                'regular' => fn() => $this->target->setVariable('some-name', $replacement),
                'global' => fn() => (new Scope($this->target))->setVariable(
                    'some-name',
                    $replacement,
                    global: true,
                ),
            };

            expect($write)->toThrow(CannotModifyBuiltInVariableException::class);
            $this->target->setVariableLocal(
                'some-name',
                $replacement,
                default: true,
            );
            $child = new Scope($this->target);
            $child->setVariableLocal('some-name', $replacement);

            expect($child->getVariable('some-name'))->toBe($replacement)
                ->and($this->source->getVariable('some-value'))->toBe($this->value);
        },
    )->with(['local', 'regular', 'global']);

    it('updates the star origin before retaining a legacy copied binding', function () {
        $legacy = new Scope();
        $replacement = new SassString('legacy');
        $legacy->setVariableLocal('some-name', $replacement);
        (new ModuleExportMerger())->merge(
            $legacy,
            $this->target,
            trackImportedVariables: true,
        );

        expect($this->source->getVariable('some-value'))->toBe($replacement)
            ->and($this->target->getVariable('some-name'))->toBe($replacement)
            ->and($this->target->findLegacyImportedVariableOrigin('some-name'))
            ->toBe(['scope' => $legacy, 'name' => 'some-name']);
    });

    it('does not use a parent legacy origin for a closer star binding', function () {
        $parent = new Scope();
        $parent->trackImportedVariable(
            'some-name',
            new Scope(),
            'legacy',
        );
        $child = new Scope($parent);
        $child->importModuleVariable(
            'some-name',
            $this->source,
            'some-value',
        );

        expect($child->findLegacyImportedVariableOrigin('some-name'))->toBeNull();
    });

    it('initializes a missing imported target without creating a local copy', function () {
        $source = new Scope();
        $target = new Scope();
        $target->importModuleVariable(
            'alias',
            $source,
            'missing',
        );
        $value = new SassString('initialized');
        $target->setVariableLocal('alias', $value);

        expect($source->getVariable('missing'))->toBe($value)
            ->and($target->getVariable('alias'))->toBe($value)
            ->and($target->findVariableEntry('alias'))->toBe(
                $source->findVariableEntry('missing'),
            )
            ->and($target->getModuleVariables())->toBe([]);
    });

    it('keeps missing imported targets absent without creating values', function () {
        $missing = new Scope();
        $missing->importModuleVariable(
            'missing',
            new Scope(),
            'missing',
        );

        expect($missing->findVariableBinding('missing'))->toBeNull()
            ->and($missing->findVariableEntry('missing'))->toBeNull()
            ->and($missing->findVariableDefinition('missing'))->toBeNull()
            ->and($missing->getVariables())->toBe([]);
        expect(fn() => $missing->getVariable('missing'))->toThrow(
            UndefinedSymbolException::class,
        );
    });
});
