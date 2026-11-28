<?php

declare(strict_types=1);

use Bugo\SCSS\Builtins\SassMetaModule;
use Bugo\SCSS\Nodes\ArgumentNode;
use Bugo\SCSS\Nodes\ContentNode;
use Bugo\SCSS\Nodes\IncludeNode;
use Bugo\SCSS\Nodes\VariableReferenceNode;
use Bugo\SCSS\Runtime\BuiltinCallContext;
use Bugo\SCSS\Runtime\Environment;
use Bugo\SCSS\Runtime\Scope;
use Bugo\SCSS\Values\SassBoolean;
use Bugo\SCSS\Values\SassMixin;
use Bugo\SCSS\Values\SassString;

describe('Mixin content binding', function () {
    it(
        'queries the saved definition after replacing a mixin',
        function (bool $acceptsContent, bool $namespaced) {
            $module  = new SassMetaModule();
            $env     = new Environment();
            $scope   = $namespaced ? new Scope() : $env->getCurrentScope();
            $context = new BuiltinCallContext($env);

            if ($namespaced) {
                $env->getCurrentScope()->addModule('helpers', $scope);
            }

            $scope->defineMixin(
                'wrap',
                [],
                $acceptsContent ? [new ContentNode()] : [],
            );

            $named = $namespaced ? ['module' => new SassString('helpers')] : [];
            $saved = $module->call(
                'get-mixin',
                [new SassString('wrap')],
                $named,
                $context,
            );

            expect($saved)->toBeInstanceOf(SassMixin::class);
            /** @var SassMixin $saved */
            $definition = $saved->lockedDefinition;

            $scope->defineMixin(
                'wrap',
                [],
                $acceptsContent ? [] : [new ContentNode()],
            );

            $current   = $module->call(
                'get-mixin',
                [new SassString('wrap')],
                $named,
                $context,
            );
            $oldResult = $module->call(
                'accepts-content',
                [$saved],
                [],
                $context,
            );
            $newResult = $module->call(
                'accepts-content',
                [$current],
                [],
                $context,
            );

            expect($oldResult)->toBeInstanceOf(SassBoolean::class);
            expect($newResult)->toBeInstanceOf(SassBoolean::class);
            /** @var SassBoolean $oldResult */
            /** @var SassBoolean $newResult */
            expect($oldResult->value)->toBe($acceptsContent)
                ->and($newResult->value)->toBe(! $acceptsContent)
                ->and($saved->lockedDefinition)->toBe($definition);
        },
    )->with([true, false])->with([true, false]);

    it(
        'does not resolve a locked body through its display name or caller context',
        function (bool $acceptsContent, string $name) {
            $module = new SassMetaModule();

            $scope = new Scope();
            $scope->defineMixin(
                'source',
                [],
                $acceptsContent ? [new ContentNode()] : [],
            );

            $reference = new SassMixin($name, $scope->getMixin('source'));

            foreach ([
                null,
                new BuiltinCallContext(),
                new BuiltinCallContext(new Environment()),
            ] as $context) {
                $result = $module->call(
                    'accepts-content',
                    [],
                    ['mixin' => $reference],
                    $context,
                );

                expect($result)->toBeInstanceOf(SassBoolean::class);
                /** @var SassBoolean $result */
                expect($result->value)->toBe($acceptsContent);
            }
        },
    )->with([true, false])->with(['missing', 'missing.wrap', 'meta.apply']);

    it(
        'keeps lexical lookup for references without a saved definition',
        function (bool $acceptsContent, bool $stringReference) {
            $module = new SassMetaModule();

            $env = new Environment();
            $env->getCurrentScope()->defineMixin(
                'wrap',
                [],
                $acceptsContent ? [new ContentNode()] : [],
            );
            $env->enterScope();

            $reference = $stringReference ? new SassString('wrap') : new SassMixin('wrap');
            $result    = $module->call(
                'accepts-content',
                [$reference],
                [],
                new BuiltinCallContext($env),
            );

            expect($result)->toBeInstanceOf(SassBoolean::class);
            /** @var SassBoolean $result */
            expect($result->value)->toBe($acceptsContent);
        },
    )->with([true, false])->with([true, false]);

    it(
        'checks include content bodies without executing arguments defaults or called mixins',
        function (bool $acceptsContent) {
            $module = new SassMetaModule();
            $scope  = new Scope();

            $include = new IncludeNode(
                'missing',
                'receiver',
                [new VariableReferenceNode('unresolved')],
                $acceptsContent ? [new ContentNode()] : [],
                [new ArgumentNode('x', new VariableReferenceNode('unresolved-default'))],
                true,
            );

            $scope->defineMixin(
                'wrap',
                [],
                [$include],
            );

            $reference = new SassMixin('wrap', $scope->getMixin('wrap'));
            $before    = serialize($reference);
            $result    = $module->call(
                'accepts-content',
                [$reference],
                [],
            );

            expect($result)->toBeInstanceOf(SassBoolean::class);
            /** @var SassBoolean $result */
            expect($result->value)->toBe($acceptsContent)
                ->and(serialize($reference))->toBe($before);
        },
    )->with([true, false]);
});
