<?php

declare(strict_types=1);

use Bugo\SCSS\Builtins\FunctionRegistry;
use Bugo\SCSS\Nodes\ArgumentNode;
use Bugo\SCSS\Nodes\ModuleVarDeclarationNode;
use Bugo\SCSS\Nodes\NumberNode;
use Bugo\SCSS\Nodes\ReturnNode;
use Bugo\SCSS\Runtime\CallableDefinition;
use Bugo\SCSS\Runtime\Environment;
use Bugo\SCSS\Runtime\ModuleMemberKind;
use Bugo\SCSS\Runtime\Scope;
use Bugo\SCSS\Services\AstValueEvaluatorInterface;
use Bugo\SCSS\Services\ModuleExportMerger;
use Bugo\SCSS\Services\ModuleVariableAssigner;
use Bugo\SCSS\Values\SassBoolean;
use Bugo\SCSS\Values\SassNull;
use Bugo\SCSS\Values\SassNumber;
use Bugo\SCSS\Values\SassString;

describe('Module exports', function () {
    beforeEach(function () {
        $this->exports = new ModuleExportMerger();
    });

    it(
        'retains owned private helpers only for legacy imports while excluding star imports',
        function () {
            $from = new Scope();

            foreach (['_helper', 'borrowed'] as $name) {
                $from->setVariableLocal($name, new SassNumber(3));
                $from->defineFunction(
                    $name,
                    [],
                    [],
                );
                $from->defineMixin(
                    $name,
                    [],
                    [],
                );
            }

            foreach (ModuleMemberKind::cases() as $kind) {
                $from->markImportedMember('borrowed', $kind);
            }

            $import = new Scope();
            $this->exports->merge(
                $from,
                $import,
                trackImportedVariables: true,
                rebaseClosures: true,
            );

            expect($import->getVariable('_helper'))->toBe($from->getVariable('_helper'))
                ->and($import->getFunction('_helper')->closureScope)->toBe($import)
                ->and($import->getMixin('_helper')->closureScope)->toBe($import)
                ->and($import->hasVariable('borrowed'))->toBeFalse()
                ->and($import->hasFunction('borrowed'))->toBeFalse()
                ->and($import->hasMixin('borrowed'))->toBeFalse()
                ->and($import->findModuleVariableEntry('_helper'))->toBeNull()
                ->and($import->findModuleFunction('_helper'))->toBeNull()
                ->and($import->findModuleMixin('_helper'))->toBeNull();

            $forward = new Scope();
            $this->exports->merge($from, $forward);

            expect($forward->hasVariable('_helper'))->toBeFalse()
                ->and($forward->hasFunction('_helper'))->toBeFalse()
                ->and($forward->hasMixin('_helper'))->toBeFalse();
        },
    );

    it('skips functions that are not included by show visibility', function () {
        $from = new Scope();
        $to   = new Scope();

        $from->defineFunction(
            'keep-me',
            [],
            [],
        );
        $from->defineFunction(
            'skip-me',
            [],
            [],
        );

        $this->exports->merge(
            $from,
            $to,
            visibility: 'show',
            members: ['keep-me'],
        );

        expect($to->findModuleFunction('keep-me') !== null)->toBeTrue()
            ->and($to->findModuleFunction('skip-me') !== null)->toBeFalse();
    });

    it('skips already imported variables and mixins', function () {
        $from = new Scope();
        $to   = new Scope();

        $from->setVariableLocal('imported-var', new SassString('red'));
        $from->markImportedMember('imported-var', ModuleMemberKind::Variable);
        $from->defineMixin(
            'imported-mixin',
            [],
            [],
        );
        $from->markImportedMember('imported-mixin', ModuleMemberKind::Mixin);
        $from->defineMixin(
            'own-mixin',
            [],
            [],
        );

        $this->exports->merge($from, $to);

        expect($to->hasVariable('imported-var'))->toBeFalse()
            ->and($to->findModuleMixin('imported-mixin') !== null)->toBeFalse()
            ->and($to->findModuleMixin('own-mixin') !== null)->toBeTrue();
    });

    it('ignores empty forward members while exporting listed names', function () {
        $from = new Scope();
        $to   = new Scope();

        $from->defineFunction(
            'keep-me',
            [],
            [],
        );

        $this->exports->merge(
            $from,
            $to,
            visibility: 'show',
            members: ['', 'keep-me'],
        );

        expect($to->findModuleFunction('keep-me') !== null)->toBeTrue();
    });

    it(
        'keeps ready values and exports only local members without a prefix',
        function (?string $prefix) {
            $parent = new Scope();
            $parent->setVariableLocal('parent-value', new SassString('parent'));
            $parent->defineMixin(
                'parent-mixin',
                [],
                [],
            );
            $parent->defineFunction(
                'parent-function',
                [],
                [],
            );

            $from   = new Scope($parent);
            $to     = new Scope();
            $values = ['null' => SassNull::instance(), 'false' => SassBoolean::fromBool(
                false,
            ), 'zero' => new SassNumber(
                0,
            )];

            foreach ($values as $name => $value) {
                $from->setVariableLocal($name, $value);
            }

            $from->defineMixin(
                'local-mixin',
                [],
                [],
            );
            $from->defineFunction(
                'local-function',
                [],
                [],
            );

            $this->exports->merge(
                $from,
                $to,
                $prefix,
            );

            expect($to->getModuleVariables())->toBe($values)
                ->and($from->getVariables())->toBe($values)
                ->and($to->findModuleMixin('local-mixin'))->toBe($from->getMixin('local-mixin'))
                ->and($to->findModuleFunction('local-function'))->toBe(
                    $from->getFunction('local-function'),
                )
                ->and($to->findModuleMixin('parent-mixin') !== null)->toBeFalse()
                ->and($to->findModuleFunction('parent-function') !== null)->toBeFalse();
        },
    )->with([null, '']);

    it('uses the normalized imported-member marker for every member kind', function () {
        $from = new Scope();
        $to   = new Scope();

        $from->setVariableLocal('shared-name', new SassNumber(1));
        $from->defineMixin(
            'shared-name',
            [],
            [],
        );
        $from->defineFunction(
            'shared-name',
            [],
            [],
        );
        foreach (ModuleMemberKind::cases() as $kind) {
            $from->markImportedMember('shared_name', $kind);
        }

        $this->exports->merge(
            $from,
            $to,
            'brand-',
        );

        expect($to->getModuleVariables())->toBe([])
            ->and($to->findModuleMixin('brand-shared-name') !== null)->toBeFalse()
            ->and($to->findModuleFunction('brand-shared-name') !== null)->toBeFalse();
    });

    it(
        'tracks immediate forwarded and optional imported origins without flattening them',
        function (bool $trackImported) {
            $origin = new Scope();
            $from   = new Scope();
            $to     = new Scope();
            $value  = new SassNumber(4);

            $from->setVariableLocal('size_value', $value);
            $from->trackForwardedVariable(
                'size-value',
                $origin,
                'original',
            );
            $from->trackImportedVariable(
                'size-value',
                $origin,
                'imported',
            );

            $this->exports->merge(
                $from,
                $to,
                'brand_',
                trackImportedVariables: $trackImported,
            );

            $expected = ['scope' => $from, 'name' => 'size-value'];

            expect($to->findModuleVariableEntry('brand-size-value')?->value)->toBe($value)
                ->and($to->findForwardedVariableOrigin('brand_size_value'))->toBe($expected)
                ->and($to->findLegacyImportedVariableOrigin('brand-size-value'))->toBe(
                    $trackImported ? $expected : null,
                )
                ->and(
                    $to->isImportedMember('brand-size-value', ModuleMemberKind::Variable),
                )->toBeFalse()
                ->and($from->findForwardedVariableOrigin('size-value'))->toBe(
                    ['scope' => $origin, 'name' => 'original'],
                );
        },
    )->with([false, true]);

    it(
        'preserves namespace assignment through forwarded chains and imported local copies',
        function (bool $trackImported) {
            $origin      = new Scope();
            $from        = new Scope();
            $to          = new Scope();
            $initial     = new SassNumber(4);
            $replacement = new NumberNode(9);
            $evaluated = new SassNumber(9);

            $origin->setVariableLocal('size', $initial);
            $from->trackForwardedVariable(
                'size',
                $origin,
                'size',
            );

            $this->exports->merge(
                $from,
                $to,
                'brand-',
                trackImportedVariables: $trackImported,
            );

            $env = new Environment();
            $env->getCurrentScope()->addModule('theme', $to);

            $evaluation = mock(AstValueEvaluatorInterface::class);
            $evaluation->shouldReceive('evaluate')->once()->with($replacement, $env)->andReturn(
                $evaluated,
            );

            $assigner = new ModuleVariableAssigner(new FunctionRegistry(), $evaluation);
            $assigner->assign(
                new ModuleVarDeclarationNode(
                    'theme',
                    'brand-size',
                    $replacement,
                ),
                $env,
            );

            expect($to->findModuleVariableEntry('brand-size')?->value)->toBe($evaluated)
                ->and($from->findModuleVariableEntry('size')?->value)->toBe(
                    $trackImported ? $initial : $evaluated,
                )
                ->and($origin->getVariable('size'))->toBe(
                    $trackImported ? $initial : $evaluated,
                );
        },
    )->with([false, true]);

    it(
        'separates variable and callable visibility using normalized exported names',
        function (
            ?string $prefix,
            string $visibility,
            string $member,
            bool $variable,
            bool $callable,
        ) {
            $from = new Scope();
            $to   = new Scope();

            $from->setVariableLocal('shared_name', new SassNumber(1));
            $from->defineMixin(
                'shared_name',
                [],
                [],
            );
            $from->defineFunction(
                'shared_name',
                [],
                [],
            );

            $this->exports->merge(
                $from,
                $to,
                $prefix,
                $visibility,
                ['', $member, $member],
            );

            $name = $prefix === null ? 'shared-name' : 'brand-shared-name';

            expect($to->findModuleVariableEntry($name) !== null)->toBe($variable)
                ->and($to->findModuleMixin($name) !== null)->toBe($callable)
                ->and($to->findModuleFunction($name) !== null)->toBe($callable);
        },
    )->with([
        [null, 'show', '$shared_name', true, false],
        [null, 'hide', '$shared_name', false, true],
        [null, 'show', 'shared_name', false, true],
        [null, 'hide', 'shared_name', true, false],
        ['brand_', 'show', '$brand_shared_name', true, false],
        ['brand_', 'hide', '$brand_shared_name', false, true],
        ['brand_', 'show', 'brand_shared_name', false, true],
        ['brand_', 'hide', 'brand_shared_name', true, false],
    ]);

    it(
        'preserves empty member lists and the existing visibility fallback',
        function (string $visibility, bool $included) {
            $from = new Scope();
            $to   = new Scope();

            $from->setVariableLocal('value', new SassNumber(1));
            $from->defineMixin(
                'value',
                [],
                [],
            );
            $from->defineFunction(
                'value',
                [],
                [],
            );

            $this->exports->merge(
                $from,
                $to,
                visibility: $visibility,
            );

            expect($to->findModuleVariableEntry('value') !== null)->toBe($included)
                ->and($to->findModuleMixin('value') !== null)->toBe($included)
                ->and($to->findModuleFunction('value') !== null)->toBe($included);
        },
    )->with([['show', false], ['hide', true], ['other', true]]);

    it(
        'changes only callable closure scopes when rebasing is requested',
        function (bool $rebase) {
            $from            = new Scope();
            $to              = new Scope();
            $definitionScope = new Scope();
            $arguments       = [new ArgumentNode(
                'amount',
                new NumberNode(3),
                true,
            )];
            $body            = [new ReturnNode(new NumberNode(7))];
            $definition      = new CallableDefinition(
                $arguments,
                $body,
                $definitionScope,
                42,
            );

            $from->setMixin('shared', $definition);
            $from->setFunction('shared', $definition);

            $this->exports->merge(
                $from,
                $to,
                'brand-',
                rebaseClosures: $rebase,
            );

            foreach ([
                $to->findModuleMixin('brand-shared'),
                $to->findModuleFunction('brand-shared'),
            ] as $exported) {
                expect($exported === $definition)->toBe(! $rebase)
                    ->and($exported->arguments)->toBe($arguments)
                    ->and($exported->body)->toBe($body)
                    ->and($exported->closureScope)->toBe($rebase ? $to : $definitionScope)
                    ->and($exported->line)->toBe(42);
            }

            expect($from->getMixin('shared'))->toBe($definition)
                ->and($from->getFunction('shared'))->toBe($definition)
                ->and($definition->closureScope)->toBe($definitionScope);
        },
    )->with([false, true]);

    it('keeps forwarded exports separate from flow-control writes', function () {
        $from   = new Scope();
        $parent = new Scope();
        $value  = new SassNumber(8);

        $from->setVariableLocal('size', $value);
        $parent->setVariableLocal('size', new SassNumber(1));

        $to = new Scope($parent);
        $to->markAsFlowControlScope();

        $this->exports->merge($from, $to);

        expect($parent->getVariable('size'))->toEqual(new SassNumber(1))
            ->and($to->getVariables())->toBe([])
            ->and($to->findModuleVariableEntry('size')?->value)->toBe($value)
            ->and($to->findForwardedVariableOrigin('size'))->toBe(
                ['scope' => $from, 'name' => 'size'],
            );
    });
});
