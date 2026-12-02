<?php

declare(strict_types=1);

use Bugo\SCSS\Builtins\FunctionRegistry;
use Bugo\SCSS\Builtins\SassMetaModule;
use Bugo\SCSS\Exceptions\InvalidArgumentTypeException;
use Bugo\SCSS\Exceptions\MissingArgumentException;
use Bugo\SCSS\Exceptions\MissingFunctionArgumentsException;
use Bugo\SCSS\Exceptions\ModuleResolutionException;
use Bugo\SCSS\Nodes\ContentNode;
use Bugo\SCSS\Nodes\DirectiveNode;
use Bugo\SCSS\Nodes\ElseIfNode;
use Bugo\SCSS\Nodes\IfNode;
use Bugo\SCSS\Nodes\RuleNode;
use Bugo\SCSS\Output\ValueInspector;
use Bugo\SCSS\Runtime\BuiltinCallContext;
use Bugo\SCSS\Runtime\ContentBlock;
use Bugo\SCSS\Runtime\Environment;
use Bugo\SCSS\Runtime\FunctionInvokerInterface;
use Bugo\SCSS\Runtime\ResolvedCallArguments;
use Bugo\SCSS\Runtime\Scope;
use Bugo\SCSS\Values\CalculationOperator;
use Bugo\SCSS\Values\SassArgumentList;
use Bugo\SCSS\Values\SassBoolean;
use Bugo\SCSS\Values\SassCalculation;
use Bugo\SCSS\Values\SassCalculationOperation;
use Bugo\SCSS\Values\SassColor;
use Bugo\SCSS\Values\SassCssFunction;
use Bugo\SCSS\Values\SassFunctionRef;
use Bugo\SCSS\Values\SassList;
use Bugo\SCSS\Values\SassMap;
use Bugo\SCSS\Values\SassMixin;
use Bugo\SCSS\Values\SassModule;
use Bugo\SCSS\Values\SassNull;
use Bugo\SCSS\Values\SassNumber;
use Bugo\SCSS\Values\SassString;

describe('SassMetaModule', function () {
    beforeEach(function () {
        $this->module   = new SassMetaModule();
        $this->env      = new Environment();
        $this->registry = new FunctionRegistry();
        $this->context  = new BuiltinCallContext($this->env, $this->registry);
    });

    it('exposes metadata', function () {
        expect($this->module->getName())->toBe('meta')
            ->and($this->module->getFunctions())->toBe([
                'accepts-content',
                'calc-args',
                'calc-name',
                'call',
                'content-exists',
                'feature-exists',
                'function-exists',
                'get-function',
                'get-mixin',
                'get-module',
                'global-variable-exists',
                'inspect',
                'keywords',
                'mixin-exists',
                'module-functions',
                'module-mixins',
                'module-variables',
                'type-of',
                'variable-exists',
            ])
            ->and($this->module->getGlobalAliases())->toBe([
                'accepts-content'        => 'accepts-content',
                'call'                   => 'call',
                'content-exists'         => 'content-exists',
                'feature-exists'         => 'feature-exists',
                'function-exists'        => 'function-exists',
                'get-function'           => 'get-function',
                'get-mixin'              => 'get-mixin',
                'global-variable-exists' => 'global-variable-exists',
                'inspect'                => 'inspect',
                'keywords'               => 'keywords',
                'mixin-exists'           => 'mixin-exists',
                'module-functions'       => 'module-functions',
                'module-mixins'          => 'module-mixins',
                'module-variables'       => 'module-variables',
                'type-of'                => 'type-of',
                'variable-exists'        => 'variable-exists',
            ]);
    });

    it(
        'does not expose apply, load-css, calc-args or calc-name as global aliases',
        function () {
            expect($this->module->getGlobalAliases())->not->toHaveKey('apply')
                ->and($this->module->getGlobalAliases())->not->toHaveKey('load-css')
                ->and($this->module->getGlobalAliases())->not->toHaveKey('calc-args')
                ->and($this->module->getGlobalAliases())->not->toHaveKey('calc-name');
        },
    );

    it('evaluates accepts-content false without a mixin reference', function () {
        $acceptsContent = $this->module->call(
            'accepts-content',
            [new SassString('any')],
            [],
            $this->context,
        );

        expect($acceptsContent->value)->toBeFalse();
    });

    it(
        'rejects missing accepts-content input and returns false for unresolved mixins',
        function () {
            expect(fn() => $this->module->call('accepts-content', [], [], $this->context))
                ->toThrow(MissingArgumentException::class, 'Missing argument $mixin.');

            $missingMixin     = $this->module->call(
                'accepts-content',
                [new SassMixin('missing')],
                [],
                $this->context,
            );
            $invalidReference = $this->module->call(
                'accepts-content',
                [new SassNumber(1)],
                [],
                $this->context,
            );

            expect($missingMixin->value)->toBeFalse()
                ->and($invalidReference->value)->toBeFalse();
        },
    );

    it('evaluates accepts-content true for mixin with @content directive', function () {
        $this->env->getCurrentScope()->defineMixin(
            'wrap',
            [],
            [new ContentNode()],
        );

        $acceptsContent = $this->module->call(
            'accepts-content',
            [new SassString('wrap')],
            [],
            $this->context,
        );

        expect($acceptsContent->value)->toBeTrue();
    });

    it('evaluates accepts-content for mixin references returned by get-mixin', function () {
        $this->env->getCurrentScope()->defineMixin(
            'wrap',
            [],
            [new ContentNode()],
        );

        $acceptsContent = $this->module->call(
            'accepts-content',
            [new SassMixin('wrap')],
            [],
            $this->context,
        );

        expect($acceptsContent->value)->toBeTrue();
    });

    it('evaluates calc-args', function () {
        $calc = new SassCalculation('calc', [
            new SassCalculationOperation(
                CalculationOperator::Subtract,
                new SassNumber(
                    100,
                    '%',
                ),
                new SassNumber(10, 'px'),
            ),
        ]);
        $args = $this->module->call(
            'calc-args',
            [$calc],
            [],
        );

        expect($args)->toBeInstanceOf(SassList::class)
            ->and($args->separator)->toBe('comma')
            ->and($args->items)->toEqual([new SassString('100% - 10px')]);
    });

    it('requires a calculation function for calc-args and calc-name', function () {
        expect(fn() => $this->module->call('calc-args', [], []))
            ->toThrow(MissingArgumentException::class)
            ->and(fn() => $this->module->call('calc-name', [new SassString('calc')], []))
            ->toThrow(MissingFunctionArgumentsException::class);
    });

    it('evaluates calc-name', function () {
        $calc = new SassCalculation('calc', [
            new SassCalculationOperation(
                CalculationOperator::Subtract,
                new SassNumber(
                    100,
                    '%',
                ),
                new SassNumber(10, 'px'),
            ),
        ]);
        $name = $this->module->call(
            'calc-name',
            [$calc],
            [],
        );

        expect($name->value)->toBe('calc');
    });

    it('invokes a builtin reference through the invocation port', function () {
        $this->registry->registerUse('sass:list', null);

        $fn       = $this->module->call(
            'get-function',
            [new SassString('length')],
            ['module' => new SassString('list')],
            $this->context,
        );
        $argument = new SassList([new SassString('a'), new SassString('b')], 'space');
        $result   = new SassNumber(2);

        $invoker  = mock(FunctionInvokerInterface::class);
        $invoker->shouldReceive('invokeFunctionReference')->once()->withArgs(function (
            SassFunctionRef $reference,
            ResolvedCallArguments $arguments,
            Environment $environment,
            int $line,
        ) use ($fn, $argument): bool {
            return $reference === $fn && $arguments->positional === [$argument]
                && $arguments->named === [] && $environment === $this->env && $line === 0;
        })->andReturn($result);

        $context = new BuiltinCallContext(
            $this->env,
            $this->registry,
            functionInvoker: $invoker,
        );

        expect($this->module->call('call', [$fn, $argument], [], $context))->toBe($result);
    });

    it(
        'executes a captured reference through the invocation port and validates input',
        function () {
            $capturedScope = new Scope();
            $function      = new SassFunctionRef('user-fn', capturedScope: $capturedScope);
            $argument      = new SassNumber(2);
            $value         = new SassNumber(7);

            $invoker = mock(FunctionInvokerInterface::class);
            $invoker->shouldReceive('invokeFunctionReference')->once()->withArgs(function (
                SassFunctionRef $reference,
                ResolvedCallArguments $arguments,
                Environment $environment,
                int $line,
            ) use ($function, $argument): bool {
                expect($reference)->toBe($function)
                    ->and($arguments->positional)->toBe([$argument])
                    ->and($arguments->named)->toBe([])
                    ->and($environment)->toBe($this->env)
                    ->and($line)->toBe(14);

                return true;
            })->andReturn($value);

            $context = new BuiltinCallContext(
                $this->env,
                $this->registry,
                callLine: 14,
                functionInvoker: $invoker,
            );

            expect($this->module->call('call', [$function, $argument], [], $context))->toBe(
                $value,
            )
                ->and(fn() => $this->module->call('call', [], [], $this->context))
                ->toThrow(MissingArgumentException::class)
                ->and(fn() => $this->module->call(
                    'call',
                    [new SassNumber(1)],
                    [],
                    $this->context,
                ), )
                ->toThrow(InvalidArgumentTypeException::class)
                ->and(fn() => $this->module->call(
                    'call',
                    [
                        new SassCssFunction('user-fn'),
                    ],
                    [],
                    $this->context,
                ), )
                ->toThrow(InvalidArgumentTypeException::class);
        },
    );

    it(
        'requires an execution context instead of returning a deferred value',
        function (bool $withEnvironment, bool $builtin) {
            $invoker = mock(FunctionInvokerInterface::class);
            $invoker->shouldNotReceive('invokeFunctionReference');

            $context = new BuiltinCallContext(
                $withEnvironment ? $this->env : null,
                $this->registry,
                functionInvoker: $withEnvironment ? null : $invoker,
            );

            $reference = $builtin
                ? new SassFunctionRef(
                    'length',
                    builtinBinding: $this->registry->resolveBuiltinFunctionBinding('length'),
                )
                : new SassFunctionRef('user-fn');

            expect(fn() => $this->module->call('call', [$reference], [], $context))
                ->toThrow(
                    LogicException::class,
                    'meta.call requires a function invocation context.',
                );
        },
    )->with([false, true])->with([false, true]);

    it('evaluates content-exists false outside include-content context', function () {
        $contentExists = $this->module->call(
            'content-exists',
            [],
            [],
            $this->context,
        );

        expect($contentExists->value)->toBeFalse();
    });

    it('evaluates content-exists true in include-content context', function () {
        $scope = $this->env->getCurrentScope();
        $scope->setContentBlock(new ContentBlock(true, [], [], $scope));

        $contentExists = $this->module->call(
            'content-exists',
            [],
            [],
            $this->context,
        );

        expect($contentExists->value)->toBeTrue();
    });

    it('evaluates feature-exists', function () {
        $supported = $this->module->call(
            'feature-exists',
            [new SassString('global-variable-shadowing')],
            [],
        );
        $unknown   = $this->module->call(
            'feature-exists',
            [new SassString('any-feature')],
            [],
        );

        expect($supported->value)->toBeTrue()
            ->and($unknown->value)->toBeFalse();
    });

    it('requires a string feature name', function () {
        expect(fn() => $this->module->call('feature-exists', [], []))
            ->toThrow(MissingArgumentException::class);
    });

    it('evaluates function-exists for builtins', function () {
        $exists = $this->module->call(
            'function-exists',
            [new SassString('length')],
            [],
            $this->context,
        );

        expect($exists->value)->toBeTrue();
    });

    it('evaluates function-exists for module', function () {
        $this->registry->registerUse('sass:list', null);

        $exists = $this->module->call(
            'function-exists',
            [new SassString('length')],
            ['module' => new SassString('list')],
            $this->context,
        );

        expect($exists->value)->toBeTrue();
    });

    it(
        'evaluates function-exists for user modules and throws for unknown namespaces',
        function () {
            $moduleScope = new Scope();
            $moduleScope->defineFunction(
                'custom-fn',
                [],
                [],
            );

            $this->env->getCurrentScope()->addModule('helpers', $moduleScope);

            $exists  = $this->module->call(
                'function-exists',
                [new SassString('custom-fn')],
                ['module' => new SassString('helpers')],
                $this->context,
            );
            $missing = $this->module->call(
                'function-exists',
                [new SassString('missing-fn')],
                ['module' => new SassString('helpers')],
                $this->context,
            );

            expect($exists->value)->toBeTrue()
                ->and($missing->value)->toBeFalse()
                ->and(fn() => $this->module->call(
                    'function-exists',
                    [
                        new SassString('custom-fn'),
                    ],
                    ['module' => new SassString('unknown')],
                    $this->context,
                ), )
                ->toThrow(ModuleResolutionException::class);
        },
    );

    it('treats captured functions as visible before the current call line', function () {
        $outerScope   = new Scope();
        $currentScope = $this->env->getCurrentScope();
        $currentScope->defineFunction(
            'captured-fn',
            [],
            [],
            false,
            $outerScope,
            20,
        );

        $context = new BuiltinCallContext(
            $this->env,
            $this->registry,
            callLine: 10,
        );
        $result  = $this->module->call(
            'function-exists',
            [new SassString('captured-fn')],
            [],
            $context,
        );

        expect($result->value)->toBeTrue();
    });

    it('evaluates get-function', function () {
        $this->registry->registerUse('sass:list', null);

        $fn = $this->module->call(
            'get-function',
            [new SassString('length')],
            ['module' => new SassString('list')],
            $this->context,
        );

        expect($fn)->toBeInstanceOf(SassFunctionRef::class)
            ->and($fn->module)->toBe('list')
            ->and($fn->name)->toBe('length');
    });

    it('evaluates get-function for user functions and throws when missing', function () {
        $this->env->getCurrentScope()->defineFunction(
            'custom-fn',
            [],
            [],
        );

        $userFunction = $this->module->call(
            'get-function',
            [new SassString('custom-fn')],
            [],
            $this->context,
        );

        expect($userFunction)->toBeInstanceOf(SassFunctionRef::class)
            ->and($userFunction->name)->toBe('custom-fn')
            ->and(fn() => $this->module->call(
                'get-function',
                [
                    new SassString('missing-fn'),
                ],
                [],
                $this->context,
            ), )
            ->toThrow(ModuleResolutionException::class)
            ->and(fn() => $this->module->call(
                'get-function',
                [
                    new SassString('missing-fn'),
                ],
                ['module' => new SassString('helpers')],
                $this->context,
            ), )
            ->toThrow(ModuleResolutionException::class);
    });

    it('evaluates get-mixin', function () {
        $moduleScope = new Scope();
        $moduleScope->defineMixin(
            'highlight',
            [],
            [],
        );

        $this->env->getCurrentScope()->addModule('functions', $moduleScope);

        $mixin = $this->module->call(
            'get-mixin',
            [new SassString('highlight')],
            ['module' => new SassString('functions')],
            $this->context,
        );

        expect($mixin->name)->toBe('functions.highlight');
    });

    it('throws when get-mixin target is missing', function () {
        expect(fn() => $this->module->call(
            'get-mixin',
            [
                new SassString('missing'),
            ],
            [],
            $this->context,
        ), )
            ->toThrow(ModuleResolutionException::class)
            ->and(fn() => $this->module->call(
                'get-mixin',
                [
                    new SassString('missing'),
                ],
                ['module' => new SassString('functions')],
                $this->context,
            ), )
            ->toThrow(ModuleResolutionException::class);
    });

    it('evaluates global-variable-exists', function () {
        $this->env->getCurrentScope()->setVariable('x', new SassNumber(1));

        $global = $this->module->call(
            'global-variable-exists',
            [new SassString('x')],
            [],
            $this->context,
        );

        expect($global->value)->toBeTrue();
    });

    it('evaluates global-variable-exists for module variables', function () {
        $moduleScope = new Scope();
        $moduleScope->setVariable(
            'primary-color',
            new SassColor(
                'rgb',
                [17.0, 34.0, 51.0],
                representation: '#112233',
            ),
        );

        $this->env->getCurrentScope()->addModule('theme', $moduleScope);

        $global = $this->module->call(
            'global-variable-exists',
            [new SassString('primary-color')],
            ['module' => new SassString('theme')],
            $this->context,
        );

        expect($global->value)->toBeTrue();
    });

    it('evaluates inspect', function () {
        $value = new SassMap([
            ['key' => new SassString('a'), 'value' => new SassNumber(1)],
            ['key' => new SassString('b'), 'value' => new SassList([
                new SassString('x'),
                new SassString('y'),
            ], 'comma')],
        ]);

        $result = $this->module->call(
            'inspect',
            [$value],
            [],
        );

        expect($result->value)->toBe('(a: 1, b: (x, y))');
    });

    it('uses the inspector supplied to the module constructor', function () {
        $argument = new SassString('input');
        $inspector = mock(ValueInspector::class);
        $inspector->shouldReceive('inspect')->once()->with($argument)->andReturn('custom');

        $module = new SassMetaModule(inspector: $inspector);

        expect($module->call('inspect', [$argument], []))->toEqual(new SassString('custom'));
    });

    it('evaluates inspect for scalar values', function () {
        $result = $this->module->call(
            'inspect',
            [new SassNumber(12, 'px')],
            [],
        );

        expect($result->value)->toBe('12px');
    });

    it('rejects maps and ordinary lists as keyword argument lists', function () {
        $map = new SassMap([['key' => new SassString('a'), 'value' => new SassNumber(1)]]);

        expect(fn() => $this->module->call('keywords', [$map], []))
            ->toThrow(InvalidArgumentTypeException::class);
        expect(fn() => $this->module->call('keywords', [new SassList([])], []))
            ->toThrow(InvalidArgumentTypeException::class);
    });

    it('evaluates keywords for argument lists', function () {
        $argumentList = new SassArgumentList(
            [],
            'comma',
            false,
            [
                'alpha' => new SassNumber(1),
                'beta'  => new SassString('two'),
            ],
        );

        $result = $this->module->call(
            'keywords',
            [$argumentList],
            [],
        );

        expect($result)->toBeInstanceOf(SassMap::class)
            ->and(count($result->pairs))->toBe(2)
            ->and($result->pairs[0]['key']->value)->toBe('alpha')
            ->and($result->pairs[1]['key']->value)->toBe('beta');
    });

    it('requires arguments for keywords and type-of', function () {
        expect(fn() => $this->module->call('keywords', [], []))
            ->toThrow(MissingArgumentException::class)
            ->and(fn() => $this->module->call('type-of', [], []))
            ->toThrow(MissingArgumentException::class);
    });

    it('evaluates mixin-exists', function () {
        $moduleScope = new Scope();
        $moduleScope->defineMixin(
            'highlight',
            [],
            [],
        );

        $this->env->getCurrentScope()->addModule('functions', $moduleScope);

        $exists = $this->module->call(
            'mixin-exists',
            [new SassString('highlight')],
            ['module' => new SassString('functions')],
            $this->context,
        );

        expect($exists->value)->toBeTrue();
    });

    it('evaluates module-functions for builtins', function () {
        $this->registry->registerUse('sass:list', null);

        $result = $this->module->call(
            'module-functions',
            [new SassString('list')],
            [],
            $this->context,
        );

        expect($result)->toBeInstanceOf(SassMap::class)
            ->and($result->pairs[0]['key']->value)->toBe('append')
            ->and($result->pairs[0]['value'])->toBeInstanceOf(SassFunctionRef::class);
    });

    it('throws for unknown namespaces in module export helpers', function () {
        expect(fn() => $this->module->call(
            'module-functions',
            [
                new SassString('unknown'),
            ],
            [],
            $this->context,
        ), )
            ->toThrow(ModuleResolutionException::class)
            ->and(fn() => $this->module->call(
                'module-mixins',
                [
                    new SassString('unknown'),
                ],
                [],
                $this->context,
            ), )
            ->toThrow(ModuleResolutionException::class)
            ->and(fn() => $this->module->call(
                'module-variables',
                [
                    new SassString('unknown'),
                ],
                [],
                $this->context,
            ), )
            ->toThrow(ModuleResolutionException::class);
    });

    it('evaluates module-mixins', function () {
        $moduleScope = new Scope();
        $moduleScope->defineMixin(
            'highlight',
            [],
            [],
        );

        $this->env->getCurrentScope()->addModule('functions', $moduleScope);

        $mixins = $this->module->call(
            'module-mixins',
            [new SassString('functions')],
            [],
            $this->context,
        );

        expect($mixins)->toBeInstanceOf(SassMap::class)
            ->and($mixins->pairs[0]['key']->value)->toBe('highlight');
    });

    it('evaluates module-variables', function () {
        $moduleScope = new Scope();
        $moduleScope->setVariable(
            'primary-color',
            new SassColor(
                'rgb',
                [17.0, 34.0, 51.0],
                representation: '#112233',
            ),
        );

        $this->env->getCurrentScope()->addModule('theme', $moduleScope);

        $result = $this->module->call(
            'module-variables',
            [new SassString('theme')],
            [],
            $this->context,
        );

        expect($result)->toBeInstanceOf(SassMap::class)
            ->and(count($result->pairs))->toBe(1)
            ->and($result->pairs[0]['key']->value)->toBe('primary-color');
    });

    it('evaluates type-of variants', function () {
        expect($this->module->call('type-of', [new SassNumber(1, 'px')], [])->value)->toBe(
            'number',
        )
            ->and($this->module->call(
                'type-of',
                [new SassColor(
                    'rgb',
                    [17.0, 34.0, 51.0],
                    representation: '#112233',
                )],
                [],
            )->value, )->toBe('color')
            ->and($this->module->call('type-of', [new SassArgumentList()], [])->value)->toBe(
                'arglist',
            )
            ->and($this->module->call(
                'type-of',
                [new SassList([new SassString('a')])],
                [],
            )->value, )->toBe('list')
            ->and($this->module->call('type-of', [new SassMap([])], [])->value)->toBe('map')
            ->and($this->module->call(
                'type-of',
                [new SassCalculation('calc')],
                [],
            )->value, )->toBe('calculation')
            ->and($this->module->call('type-of', [new SassCssFunction('fn')], [])->value)->toBe(
                'function',
            )
            ->and($this->module->call('type-of', [new SassMixin('wrap')], [])->value)->toBe(
                'mixin',
            )
            ->and($this->module->call(
                'type-of',
                [SassBoolean::fromBool(true)],
                [],
            )->value, )->toBe('bool')
            ->and($this->module->call('type-of', [SassNull::instance()], [])->value)->toBe(
                'null',
            )
            ->and($this->module->call('type-of', [new SassString('abc')], [])->value)->toBe(
                'string',
            );
    });

    it('evaluates variable-exists', function () {
        $this->env->getCurrentScope()->setVariable('x', new SassNumber(1));

        $local = $this->module->call(
            'variable-exists',
            [new SassString('x')],
            [],
            $this->context,
        );

        expect($local->value)->toBeTrue();
    });

    it('evaluates user-defined module exports', function () {
        $moduleScope = new Scope();
        $moduleScope->defineFunction(
            'custom-fn',
            [],
            [],
        );
        $moduleScope->defineMixin(
            'custom-mixin',
            [],
            [],
        );
        $moduleScope->setVariable('answer', new SassNumber(42));

        $this->env->getCurrentScope()->addModule('helpers', $moduleScope);

        $functions = $this->module->call(
            'module-functions',
            [new SassString('helpers')],
            [],
            $this->context,
        );
        $mixins    = $this->module->call(
            'module-mixins',
            [new SassString('helpers')],
            [],
            $this->context,
        );
        $variables = $this->module->call(
            'module-variables',
            [new SassString('helpers')],
            [],
            $this->context,
        );
        $exists    = $this->module->call(
            'variable-exists',
            [new SassString('answer')],
            ['module' => new SassString('helpers')],
            $this->context,
        );

        expect($functions)->toBeInstanceOf(SassMap::class)
            ->and($functions->pairs[0]['key']->value)->toBe('custom-fn')
            ->and($functions->pairs[0]['value'])->toBeInstanceOf(SassFunctionRef::class)
            ->and($mixins)->toBeInstanceOf(SassMap::class)
            ->and($mixins->pairs[0]['key']->value)->toBe('custom-mixin')
            ->and($variables)->toBeInstanceOf(SassMap::class)
            ->and($variables->pairs[0]['key']->value)->toBe('answer')
            ->and($exists->value)->toBeTrue();
    });

    it(
        'evaluates accepts-content for namespaced mixin references and missing namespaced mixins',
        function () {
            $moduleScope = new Scope();
            $moduleScope->defineMixin(
                'wrap',
                [],
                [new ContentNode()],
            );

            $this->env->getCurrentScope()->addModule('helpers', $moduleScope);

            $existing = $this->module->call(
                'accepts-content',
                [new SassString('helpers.wrap')],
                [],
                $this->context,
            );
            $missing  = $this->module->call(
                'accepts-content',
                [new SassString('helpers.missing')],
                [],
                $this->context,
            );

            expect($existing->value)->toBeTrue()
                ->and($missing->value)->toBeFalse();
        },
    );

    it('detects nested content directives in directive if-elseif and rule nodes', function () {
        $this->env->getCurrentScope()->defineMixin(
            'directive-wrap',
            [],
            [
                new DirectiveNode(
                    'media',
                    'screen',
                    [new ContentNode()],
                    true,
                ),
            ],
        );
        $this->env->getCurrentScope()->defineMixin(
            'if-wrap',
            [],
            [
                new IfNode(
                    'false',
                    [],
                    [new ElseIfNode('true', [new ContentNode()])],
                ),
            ],
        );
        $this->env->getCurrentScope()->defineMixin(
            'rule-wrap',
            [],
            [
                new RuleNode('.child', [new ContentNode()]),
            ],
        );

        $directive = $this->module->call(
            'accepts-content',
            [new SassString('directive-wrap')],
            [],
            $this->context,
        );
        $ifElseIf  = $this->module->call(
            'accepts-content',
            [new SassString('if-wrap')],
            [],
            $this->context,
        );
        $rule      = $this->module->call(
            'accepts-content',
            [new SassString('rule-wrap')],
            [],
            $this->context,
        );

        expect($directive->value)->toBeTrue()
            ->and($ifElseIf->value)->toBeTrue()
            ->and($rule->value)->toBeTrue();
    });

    it('validates string and module helper arguments', function () {
        expect(fn() => $this->module->call(
            'get-mixin',
            [new SassNumber(1)],
            [],
            $this->context,
        ), )
            ->toThrow(MissingFunctionArgumentsException::class)
            ->and(fn() => $this->module->call(
                'get-function',
                [
                    new SassString('length'),
                ],
                ['module' => new SassNumber(1)],
                $this->context,
            ), )
            ->toThrow(InvalidArgumentTypeException::class);
    });

    it('formats non-string deprecated meta arguments using their css value', function () {
        $warnings = [];
        $context  = new BuiltinCallContext(
            $this->env,
            $this->registry,
            static function (string $message) use (&$warnings): void {
                $warnings[] = $message;
            },
            'variable-exists',
        );

        expect(fn() => $this->module->call(
            'variable-exists',
            [
                new SassNumber(12, 'px'),
            ],
            [],
            $context,
        ), )
            ->toThrow(MissingFunctionArgumentsException::class)
            ->and($warnings)->toHaveCount(1)
            ->and($warnings[0])->toContain('meta.variable-exists(12px)');
    });

    it('requires compiler context for scope-dependent meta functions', function () {
        expect(fn() => $this->module->call('content-exists', [], [], null))
            ->toThrow(LogicException::class);
    });

    it(
        'returns an unpinned reference when a module function name matches a builtin',
        function () {
            $this->registry->registerUse('sass:math', null);

            $moduleScope = new Scope();
            $moduleScope->defineFunction(
                'div',
                [],
                [],
            );

            $this->env->getCurrentScope()->addModule('math', $moduleScope);

            $reference = $this->module->call(
                'get-function',
                [new SassString('div')],
                ['module' => new SassString('math')],
                $this->context,
            );

            expect($reference)->toBeInstanceOf(SassFunctionRef::class)
                ->and($reference->name)->toBe('div')
                ->and($reference->module)->toBe('math')
                ->and($reference->lockedDefinition)->toBeNull();
        },
    );

    it('evaluates get-module for builtin modules', function () {
        $this->registry->registerUse('sass:meta', null);

        $module = $this->module->call(
            'get-module',
            [new SassString('meta')],
            [],
            $this->context,
        );

        expect($module)->toBeInstanceOf(SassModule::class)
            ->and($module->builtinName)->toBe('meta')
            ->and($module->scope)->toBeNull();
    });

    it('evaluates get-module for user modules', function () {
        $moduleScope = new Scope();

        $this->env->getCurrentScope()->addModule('helpers', $moduleScope);

        $module = $this->module->call(
            'get-module',
            [new SassString('helpers')],
            [],
            $this->context,
        );

        expect($module)->toBeInstanceOf(SassModule::class)
            ->and($module->scope)->toBe($moduleScope)
            ->and($module->builtinName)->toBeNull();
    });

    it('throws when get-module target is an unknown namespace', function () {
        expect(fn() => $this->module->call(
            'get-module',
            [
                new SassString('missing'),
            ],
            [],
            $this->context,
        ), )
            ->toThrow(ModuleResolutionException::class);
    });

    it('requires a string argument for get-module', function () {
        expect(fn() => $this->module->call(
            'get-module',
            [new SassNumber(1)],
            [],
            $this->context,
        ), )
            ->toThrow(MissingFunctionArgumentsException::class);
    });

    it('consumes the named function argument of call instead of forwarding it', function () {
        $this->registry->registerUse('sass:list', null);

        $fn = $this->module->call(
            'get-function',
            [new SassString('length')],
            ['module' => new SassString('list')],
            $this->context,
        );

        $list   = new SassList([new SassString('a'), new SassString('b')], 'space');
        $result = new SassNumber(2);

        $invoker = mock(FunctionInvokerInterface::class);
        $invoker->shouldReceive('invokeFunctionReference')->once()->withArgs(function (
            SassFunctionRef $reference,
            ResolvedCallArguments $arguments,
            Environment $environment,
        ) use ($fn, $list): bool {
            return $reference === $fn && $arguments->positional === []
                && $arguments->named === ['list' => $list] && $environment === $this->env;
        })->andReturn($result);

        $context = new BuiltinCallContext(
            $this->env,
            $this->registry,
            functionInvoker: $invoker,
        );

        expect($this->module->call('call', [], [
            'function' => $fn,
            'list'     => $list,
        ], $context))->toBe($result);
    });
});
