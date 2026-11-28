<?php

declare(strict_types=1);

use Bugo\SCSS\Runtime\BuiltinMixinBinding;
use Bugo\SCSS\Runtime\ForwardedBuiltinModule;
use Bugo\SCSS\Runtime\ModuleForwardRule;
use Bugo\SCSS\Runtime\Scope;
use Bugo\SCSS\Services\BuiltinMixinResolver;

describe('Builtin mixin resolution', function () {
    it('resolves canonical meta members without depending on namespace aliases', function () {
        expect(BuiltinMixinResolver::resolve(null, 'load_css', 'meta'))->toBe(
            BuiltinMixinBinding::LoadCss,
        )
            ->and(BuiltinMixinResolver::resolve(null, 'apply', 'math'))->toBeNull()
            ->and(BuiltinMixinResolver::resolve(null, 'missing', 'meta'))->toBeNull()
            ->and(BuiltinMixinResolver::exports(null))->toBe([])
            ->and(BuiltinMixinResolver::exports(null, 'meta'))->toBe([
                'apply' => BuiltinMixinBinding::Apply,
                'css' => BuiltinMixinBinding::Css,
                'load-css' => BuiltinMixinBinding::LoadCss,
            ]);
    });

    it('uses the same immutable binding through composed export rules', function () {
        $scope = new Scope();
        $scope->addForwardedBuiltin(new ForwardedBuiltinModule('math'));
        $scope->addForwardedBuiltin(new ForwardedBuiltinModule('meta', [
            new ModuleForwardRule(
                'm_',
                'show',
                ['m-apply', 'm-load-css'],
            ),
            new ModuleForwardRule(
                'outer-',
                'hide',
                ['outer-m-load-css'],
            ),
        ]));
        $scope->addForwardedBuiltin(
            new ForwardedBuiltinModule('meta', [new ModuleForwardRule('_private-')]),
        );

        expect(BuiltinMixinResolver::resolve($scope, 'outer_m_apply'))->toBe(
            BuiltinMixinBinding::Apply,
        )
            ->and(BuiltinMixinResolver::resolve($scope, 'outer-m-load-css'))->toBeNull()
            ->and(BuiltinMixinResolver::resolve($scope, 'outer-m-missing'))->toBeNull()
            ->and(BuiltinMixinResolver::resolve($scope, '_private-apply'))->toBeNull()
            ->and(BuiltinMixinResolver::exports($scope))->toBe(
                ['outer-m-apply' => BuiltinMixinBinding::Apply],
            );
    });

    it('keeps owned overrides out of builtin lookup and listing', function () {
        $scope = new Scope();
        $scope->addForwardedBuiltin(
            new ForwardedBuiltinModule('meta', [new ModuleForwardRule('', 'show', ['apply'])]),
        );
        $scope->defineMixin(
            'apply',
            [],
            [],
        );

        expect(BuiltinMixinResolver::resolve($scope, 'apply', 'meta'))->toBeNull()
            ->and(BuiltinMixinResolver::exports($scope))->toBe([])
            ->and($scope->getModuleMixins())->toHaveKey('apply');
    });

    it(
        'skips unknown forwarded members before finding a later matching descriptor',
        function () {
            $scope = new Scope();
            $scope->addForwardedBuiltin(
                new ForwardedBuiltinModule('meta', [new ModuleForwardRule('m-')]),
            );
            $scope->addForwardedBuiltin(new ForwardedBuiltinModule('meta'));

            expect(BuiltinMixinResolver::resolve($scope, 'apply'))->toBe(
                BuiltinMixinBinding::Apply,
            )
                ->and(BuiltinMixinResolver::resolve($scope, 'm-missing'))->toBeNull()
                ->and(BuiltinMixinResolver::exports($scope, 'meta'))->toHaveCount(6);
        },
    );

    it(
        'lists only the explicitly selected forward descriptors for inline imports',
        function () {
            $scope = new Scope();
            $first = new ForwardedBuiltinModule('meta', [
                new ModuleForwardRule(
                    'first-',
                    'show',
                    ['first-apply'],
                ),
            ]);
            $second = new ForwardedBuiltinModule('meta', [
                new ModuleForwardRule(
                    'second-',
                    'show',
                    ['second-load-css'],
                ),
            ]);
            $scope->addForwardedBuiltin($first);
            $scope->addForwardedBuiltin($second);

            expect(BuiltinMixinResolver::exports($scope, forwards: [$second]))
                ->toBe(['second-load-css' => BuiltinMixinBinding::LoadCss])
                ->and(BuiltinMixinResolver::exports($scope, forwards: []))->toBe([])
                ->and(BuiltinMixinResolver::exports($scope))->toHaveCount(2);
        },
    );
});
