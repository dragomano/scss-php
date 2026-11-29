<?php

declare(strict_types=1);

use Bugo\SCSS\Builtins\FunctionRegistry;
use Bugo\SCSS\Exceptions\DuplicateArgumentException;
use Bugo\SCSS\Exceptions\SassArgumentException;
use Bugo\SCSS\Nodes\ArgumentNode;
use Bugo\SCSS\Nodes\AstNode;
use Bugo\SCSS\Runtime\BuiltinCallContext;
use Bugo\SCSS\Runtime\BuiltinMixinBinding;
use Bugo\SCSS\Runtime\Environment;
use Bugo\SCSS\Runtime\ResolvedCallArguments;
use Bugo\SCSS\Runtime\Scope;
use Bugo\SCSS\Services\CallableParameterBinder;
use Bugo\SCSS\Values\SassBoolean;
use Bugo\SCSS\Values\SassNull;
use Bugo\SCSS\Values\SassNumber;
use Bugo\SCSS\Values\SassString;
use Bugo\SCSS\Values\SassValue;

describe('Argument binding conflicts', function () {
    it(
        'rejects positional and named assignment even when the values are identical or falsy',
        function (Closure $create) {
            $value    = $create();
            $scope    = new Scope();
            $defaults = 0;
            $binder   = new CallableParameterBinder();

            expect(fn() => $binder->bind(
                [new ArgumentNode('foo_bar')],
                [$value],
                ['foo-bar' => $value],
                $scope,
                function (AstNode $default) use (&$defaults): SassValue {
                    $defaults++;

                    return SassNull::instance();
                },
            ))->toThrow(
                DuplicateArgumentException::class,
                'Argument $foo_bar was passed both by position and by name.',
            )
                ->and($defaults)->toBe(0)
                ->and($scope->hasVariable('foo-bar'))->toBeFalse();
        },
    )->with([
        'null'         => [fn(): SassValue => SassNull::instance()],
        'false'        => [fn(): SassValue => SassBoolean::fromBool(false)],
        'zero'         => [fn(): SassValue => new SassNumber(0)],
        'empty string' => [fn(): SassValue => new SassString('')],
    ]);

    it('keeps the exception in the Sass argument hierarchy', function () {
        expect(new DuplicateArgumentException('name'))->toBeInstanceOf(
            SassArgumentException::class,
        );
    });

    it(
        'rejects conflicts before invoking a builtin operation',
        function (string $module, string $name, string $parameter) {
            $registry = new FunctionRegistry();
            $registry->registerUse('sass:' . $module, $module);

            $value = new SassString('not valid for the operation');

            expect(fn() => $registry->tryCall(
                $module . '.' . $name,
                new ResolvedCallArguments([
                    $value,
                ], [$parameter => $value]),
                new BuiltinCallContext(
                    new Environment(),
                    $registry,
                ),
            ), )
                ->toThrow(
                    DuplicateArgumentException::class,
                    'Argument $' . $parameter . ' was passed both by position and by name.',
                );
        },
    )->with([
        ['math', 'round', 'number'],
        ['string', 'length', 'string'],
        ['list', 'length', 'list'],
        ['map', 'keys', 'map'],
        ['selector', 'parse', 'selector'],
        ['meta', 'inspect', 'value'],
    ]);

    it(
        'describes only fixed leading intrinsic mixin parameters',
        function (BuiltinMixinBinding $binding, array $names) {
            expect($binding->parameterNames())->toBe($names);
        },
    )->with([
        [BuiltinMixinBinding::Apply, ['mixin']],
        [BuiltinMixinBinding::Css, ['module']],
        [BuiltinMixinBinding::LoadCss, ['url', 'with']],
    ]);
});
