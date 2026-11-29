<?php

declare(strict_types=1);

use Bugo\SCSS\Runtime\BuiltinFunctionBinding;
use Bugo\SCSS\Runtime\BuiltinMixinBinding;
use Bugo\SCSS\Runtime\ForwardedBuiltinModule;
use Bugo\SCSS\Runtime\ModuleForwardRule;
use Bugo\SCSS\Runtime\Scope;
use Tests\Support\MemoryLoader;
use Tests\Support\RuntimeFactory;

describe('Imported builtin mixins', function () {
    it(
        'normalizes lexical names without exporting builtin bindings as user definitions',
        function () {
            $scope = new Scope();
            $scope->importBuiltinMixin('m_apply', BuiltinMixinBinding::Apply);

            expect($scope->findImportedBuiltinMixin('m-apply'))->toBe(
                BuiltinMixinBinding::Apply,
            )
                ->and($scope->findImportedBuiltinMixin('missing'))->toBeNull()
                ->and($scope->hasMixin('m-apply'))->toBeFalse()
                ->and($scope->findMixin('m-apply'))->toBeNull()
                ->and($scope->getModuleMixins())->toBe([])
                ->and($scope->getMixins())->toHaveCount(0);
        },
    );

    it('inherits bindings and keeps local replacement isolated from other scopes', function () {
        $parent = new Scope();
        $parent->importBuiltinMixin('value', BuiltinMixinBinding::Apply);

        $child = new Scope($parent);

        expect($child->findImportedBuiltinMixin('value'))->toBe(BuiltinMixinBinding::Apply);

        $child->importBuiltinMixin('value', BuiltinMixinBinding::LoadCss);

        expect($child->findImportedBuiltinMixin('value'))->toBe(BuiltinMixinBinding::LoadCss)
            ->and($parent->findImportedBuiltinMixin('value'))->toBe(BuiltinMixinBinding::Apply)
            ->and((new Scope())->findImportedBuiltinMixin('value'))->toBeNull();
    });

    it('captures builtin functions and mixins in a single child of the target', function () {
        $parent = new Scope();
        $parent->importBuiltinMixin('load', BuiltinMixinBinding::LoadCss);

        $source = new Scope($parent);
        $source->importBuiltinMixin('load', BuiltinMixinBinding::Apply);

        $function = new BuiltinFunctionBinding('math', 'abs');

        $source->importBuiltinFunction('abs', $function);

        $target   = new Scope();
        $captured = $source->captureCallableImports($target);

        $source->importBuiltinMixin('load', BuiltinMixinBinding::Css);

        expect($captured->getParent())->toBe($target)
            ->and($captured->findImportedBuiltinMixin('load'))->toBe(BuiltinMixinBinding::Apply)
            ->and($captured->findImportedBuiltinFunction('abs'))->toBe($function)
            ->and($target->findImportedBuiltinMixin('load'))->toBeNull()
            ->and((new Scope())->captureCallableImports($target))->toBe($target);
    });

    it('creates a capture when only builtin mixins are imported', function () {
        $source = new Scope();
        $source->importBuiltinMixin('apply', BuiltinMixinBinding::Apply);

        $target   = new Scope();
        $captured = $source->captureCallableImports($target);

        expect($captured)->not->toBe($target)
            ->and($captured->getParent())->toBe($target)
            ->and($captured->findImportedBuiltinMixin('apply'))->toBe(
                BuiltinMixinBinding::Apply,
            );
    });

    it('imports only new forward descriptors after compiling an inline import', function () {
        $scope = new Scope();
        $scope->addForwardedBuiltin(new ForwardedBuiltinModule('meta', [
            new ModuleForwardRule(
                'old-',
                'show',
                ['old-apply'],
            ),
        ]), );

        $module = RuntimeFactory::createRuntime(
            loader: new MemoryLoader(['/inline.scss' => ''], '/'),
        )->module();

        $css = $module->inlineImportedFile(
            'inline',
            $scope,
            function (array $children) use (
                $scope,
                $module
            ): string {
                expect($children)->toBe([])
                    ->and($module->importEvaluationDepth())->toBe(1);
                $scope->addForwardedBuiltin(new ForwardedBuiltinModule('meta', [
                    new ModuleForwardRule(
                        'new-',
                        'show',
                        ['new-load-css'],
                    ),
                ]), );

                return 'inline-css';
            },
        );

        expect($css?->content())->toBe('inline-css')
            ->and($scope->findImportedBuiltinMixin('new-load-css'))->toBe(
                BuiltinMixinBinding::LoadCss,
            )
            ->and($scope->findImportedBuiltinMixin('old-apply'))->toBeNull()
            ->and($module->importEvaluationDepth())->toBe(0);
    });
});
