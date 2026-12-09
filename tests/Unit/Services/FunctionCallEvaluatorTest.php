<?php

declare(strict_types=1);

use Bugo\SCSS\Builtins\ModuleInterface;
use Bugo\SCSS\CompilerContext;
use Bugo\SCSS\Exceptions\DeferToCssFunctionException;
use Bugo\SCSS\Exceptions\InvalidCssValueException;
use Bugo\SCSS\Exceptions\MaxIterationsExceededException;
use Bugo\SCSS\Exceptions\ModuleResolutionException;
use Bugo\SCSS\Exceptions\TooManyArgumentsException;
use Bugo\SCSS\Exceptions\UndefinedSymbolException;
use Bugo\SCSS\Nodes\FunctionNode;
use Bugo\SCSS\Nodes\ReturnNode;
use Bugo\SCSS\Nodes\StringNode;
use Bugo\SCSS\Output\ValueSerializer;
use Bugo\SCSS\Output\ValueSerializerInterface;
use Bugo\SCSS\Runtime\BuiltinCallContext;
use Bugo\SCSS\Runtime\BuiltinFunctionBinding;
use Bugo\SCSS\Runtime\Environment;
use Bugo\SCSS\Runtime\ResolvedCallArguments;
use Bugo\SCSS\Runtime\Scope;
use Bugo\SCSS\Runtime\VariableEntry;
use Bugo\SCSS\Services\AstValueEvaluatorInterface;
use Bugo\SCSS\Services\CalculationEvaluator;
use Bugo\SCSS\Services\CallableParameterBinder;
use Bugo\SCSS\Services\CallArgumentResolver;
use Bugo\SCSS\Services\Condition;
use Bugo\SCSS\Services\ConditionalEvaluator;
use Bugo\SCSS\Services\CssArgumentEvaluator;
use Bugo\SCSS\Services\DiagnosticDirectiveHandlerInterface;
use Bugo\SCSS\Services\DiagnosticService;
use Bugo\SCSS\Services\EachLoopBinderInterface;
use Bugo\SCSS\Services\Evaluation\ValueEvaluatorInterface;
use Bugo\SCSS\Services\FunctionCallEvaluator;
use Bugo\SCSS\Services\LoopIterator;
use Bugo\SCSS\Services\MetaModuleConfiguration;
use Bugo\SCSS\Services\ModuleReferenceLoaderInterface;
use Bugo\SCSS\Services\SlashDivisionEvaluator;
use Bugo\SCSS\Services\UserFunctionExecutor;
use Bugo\SCSS\Services\VariableDeclarationApplierInterface;
use Bugo\SCSS\Style;
use Bugo\SCSS\Values\SassArgumentList;
use Bugo\SCSS\Values\SassBoolean;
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
use Bugo\SCSS\Values\SassValue;
use Psr\Log\NullLogger;

use function serialize;

describe('FunctionCallEvaluator', function () {
    beforeEach(function () {
        $context = new CompilerContext();

        $this->context = $context;

        $context->functionRegistry->registerUse('sass:meta', 'tools');

        $this->env = new Environment();
        $this->env->getCurrentScope()->addModule('tools', new Scope());

        $this->arguments     = mock(CallArgumentResolver::class);
        $this->cssArguments  = mock(CssArgumentEvaluator::class);
        $this->modules       = mock(ModuleReferenceLoaderInterface::class);
        $this->userFunctions = mock(UserFunctionExecutor::class);

        $values = mock(AstValueEvaluatorInterface::class);

        $this->values      = $values;
        $this->calculation = mock(CalculationEvaluator::class);

        $this->createFunctions = fn(
            Style $style = Style::EXPANDED,
            ?ValueSerializerInterface $serializer = null,
        ): FunctionCallEvaluator => new FunctionCallEvaluator(
            $context->functionRegistry,
            $style,
            $this->userFunctions,
            $this->arguments,
            $this->cssArguments,
            $this->calculation,
            mock(ConditionalEvaluator::class),
            mock(DiagnosticService::class),
            $values,
            new SlashDivisionEvaluator(mock(ValueEvaluatorInterface::class)),
            new NullLogger(),
            $this->modules,
            $serializer ?? new ValueSerializer($context->colorSerializer),
            new MetaModuleConfiguration($context->sourceMapState(...)),
        );

        $this->createUserFunctions = static function (AstValueEvaluatorInterface $results) use (
            $context
        ): UserFunctionExecutor {
            $declarations = mock(VariableDeclarationApplierInterface::class);
            $declarations->shouldReceive('apply')->andReturn(false);

            return new UserFunctionExecutor(
                $context->callableDepth(...),
                mock(Condition::class),
                new CallableParameterBinder(),
                $results,
                $declarations,
                mock(EachLoopBinderInterface::class),
                $results,
                mock(DiagnosticDirectiveHandlerInterface::class),
                new LoopIterator(),
            );
        };

        $this->functions = ($this->createFunctions)();
    });

    it(
        'validates every ready CSS operand before converting or serializing any value',
        function (Closure $create, string $message, bool $explicitCss) {
            $serializer = mock(ValueSerializerInterface::class);
            $serializer->shouldNotReceive('serialize');
            $functions = ($this->createFunctions)(Style::EXPANDED, $serializer);
            $values = [new SassString('valid'), $create()];
            $snapshot = serialize($values);
            $this->values->shouldNotReceive('evaluate');
            $this->arguments->shouldNotReceive('resolveCallArguments');

            expect(fn() => $functions->invokeFunctionReference(
                new SassFunctionRef('custom', css: $explicitCss),
                new ResolvedCallArguments($values, []),
                $this->env,
            ))->toThrow(InvalidCssValueException::class, $message);
            expect(serialize($values))->toBe($snapshot);
        },
    )->with([
        'map' => [fn() => new SassMap([]), 'Maps are not valid CSS values.'],
        'function' => [fn() => new SassFunctionRef(
            'abs',
        ), 'Callable and module values are not valid CSS values.'],
        'mixin' => [fn() => new SassMixin(
            'paint',
        ), 'Callable and module values are not valid CSS values.'],
        'module' => [fn() => new SassModule(
            builtinName: 'math',
        ), 'Callable and module values are not valid CSS values.'],
        'nested map' => [fn() => new SassList([
            new SassMap([]),
        ], bracketed: true), 'Maps are not valid CSS values.'],
        'arglist reference' => [fn() => new SassArgumentList([
            new SassFunctionRef('abs'),
        ]), 'Callable and module values are not valid CSS values.'],
        'function operand' => [fn() => new SassCssFunction('inner', [
            new SassMap([]),
        ]), 'Maps are not valid CSS values.'],
    ])->with([false, true]);

    it(
        'rejects CSS references without rest items before converting or serializing values',
        function (Style $style, bool $hasKeywords, bool $explicitCss) {
            $serializer = mock(ValueSerializerInterface::class);
            $serializer->shouldNotReceive('serialize');
            $functions = ($this->createFunctions)($style, $serializer);
            $this->arguments->shouldNotReceive('resolveCallArguments');
            $this->values->shouldNotReceive('evaluate');
            $this->userFunctions->shouldNotReceive('executeDefinition');

            expect(fn() => $functions->invokeFunctionReference(
                new SassFunctionRef('custom', css: $explicitCss),
                new ResolvedCallArguments([], $hasKeywords ? ['value' => SassBoolean::fromBool(
                    false,
                )] : []),
                $this->env,
            ))->toThrow(InvalidCssValueException::class, $hasKeywords
                ? "Plain CSS functions don't support keyword arguments."
                : "() isn't a valid CSS value.");
        },
    )->with([Style::EXPANDED, Style::COMPRESSED])->with([false, true])->with([false, true]);

    it(
        'invokes CSS references as strings before resolving Sass targets',
        function (string $name, Style $style) {
            $functions = ($this->createFunctions)($style);
            $scope = $this->env->getCurrentScope();
            $scope->defineFunction(
                $name,
                [],
                [],
            );
            $reference = new SassFunctionRef(
                $name,
                module: 'tools',
                capturedScope: $scope,
                lockedDefinition: $scope->getFunction($name),
                css: true,
                builtinBinding: $this->context->functionRegistry->resolveBuiltinFunctionBinding(
                    'abs',
                ),
            );
            $values = [
                new SassNumber(12, 'px'),
                new SassString('#{literal}', true),
                new SassString('&'),
            ];
            $snapshot = serialize($values);
            $this->arguments->shouldNotReceive('resolveCallArguments');
            $this->cssArguments->shouldNotReceive('expandCssCallArguments');
            $this->userFunctions->shouldNotReceive('executeDefinition');
            $this->calculation->shouldNotReceive('simplifyFunction');
            $this->values->shouldNotReceive('evaluate');

            $result = $functions->invokeFunctionReference(
                $reference,
                new ResolvedCallArguments($values, []),
                $this->env,
                17,
            );

            expect($result)->toBeInstanceOf(SassString::class);
            /** @var SassString $result */
            expect($result->value)->toBe($name . '(12px, "#{literal}", &)')
                ->and($result->quoted)->toBeFalse()
                ->and(serialize($values))->toBe($snapshot);
        },
    )->with(['custom', 'abs', 'calc', 'rgb', 'theme.opaque', 'scheme:css.fn'])
        ->with([Style::EXPANDED, Style::COMPRESSED]);

    it(
        'serializes ready CSS rest items without confusing null values with literal strings',
        function (Style $style) {
            $functions = ($this->createFunctions)($style);
            $values = [
                SassNull::instance(),
                new SassList(),
                new SassString(''),
                new SassString('null'),
                new SassList([
                    SassNull::instance(),
                    SassBoolean::fromBool(false),
                ], bracketed: true),
                new SassString('', true),
                new SassNumber(0),
            ];
            $snapshot = serialize($values);
            $this->arguments->shouldNotReceive('resolveCallArguments');
            $this->values->shouldNotReceive('evaluate');

            $result = $functions->invokeFunctionReference(
                new SassFunctionRef('custom', css: true),
                new ResolvedCallArguments($values, []),
                $this->env,
            );

            expect($result)->toBeInstanceOf(SassString::class);
            /** @var SassString $result */
            expect($result->value)->toBe('custom(null, [false], "", 0)')
                ->and($result->quoted)->toBeFalse()
                ->and(serialize($values))->toBe($snapshot);
        },
    )->with([Style::EXPANDED, Style::COMPRESSED]);

    it(
        'rejects ready CSS reference keywords before serializing positional values',
        function (Closure $create, string|int $key) {
            $this->arguments->shouldNotReceive('resolveCallArguments');
            $this->values->shouldNotReceive('evaluate');
            $this->userFunctions->shouldNotReceive('executeDefinition');

            expect(fn() => $this->functions->invokeFunctionReference(
                new SassFunctionRef('custom', css: true),
                new ResolvedCallArguments([
                    new SassCssFunction('unprepared'),
                ], [$key => $create()]),
                $this->env,
            ))->toThrow(
                InvalidCssValueException::class,
                "Plain CSS functions don't support keyword arguments.",
            );
        },
    )->with([
        [fn(): SassValue => SassNull::instance(), 'value'],
        [fn(): SassValue => SassBoolean::fromBool(false), 'value'],
        [fn(): SassValue => new SassNumber(0), 'value'],
        [fn(): SassValue => new SassString(''), 'value'],
        [fn(): SassValue => SassBoolean::fromBool(false), 1],
    ]);

    it('keeps saved global round on the Sass signature with ready arguments', function () {
        $binding = $this->context->functionRegistry->resolveBuiltinFunctionBinding('round');

        expect($binding)->toBeInstanceOf(BuiltinFunctionBinding::class);

        /** @var BuiltinFunctionBinding $binding */
        $first     = new SassNumber(15, 'px');
        $second    = new SassNumber(10, 'px');
        $arguments = [$first, $second];

        $this->calculation->shouldNotReceive('simplifyFunction');
        $this->values->shouldNotReceive('evaluate');

        expect(fn() => $this->functions->invokeFunctionReference(
            new SassFunctionRef('round', builtinBinding: $binding),
            new ResolvedCallArguments($arguments, []),
            $this->env,
        ))->toThrow(
            TooManyArgumentsException::class,
            'Only 1 argument allowed, but 2 were passed.',
        );
        expect($arguments)->toBe([$first, $second]);
    });

    it('returns a module color result without evaluating it as syntax', function () {
        $color = new SassColor(
            'hsl',
            [210.0, 50.0, 40.0],
            1.0,
        );
        $module = mock(ModuleInterface::class);
        $module->shouldReceive('getName')->andReturn('custom');
        $module->shouldReceive('getFunctions')->andReturn(['result']);
        $module->shouldReceive('getGlobalAliases')->andReturn([]);
        $module->shouldReceive('call')->once()->andReturn($color);

        $this->context->functionRegistry->registerModule($module);
        $this->context->functionRegistry->registerUse('sass:custom', 'custom');
        $this->arguments->shouldReceive('resolveCallArguments')->once()->with(
            [],
            $this->env,
            false,
            true,
            null,
        )
            ->andReturn(new ResolvedCallArguments([], []));
        $this->calculation->shouldNotReceive('simplifyFunction');
        $this->values->shouldNotReceive('evaluate');

        expect($this->functions->evaluate(new FunctionNode('custom.result'), $this->env))->toBe(
            $color,
        );
    });

    it(
        'keeps CSS call results from a module without evaluating their operands',
        function (Closure $makeChannel) {
            $result = new SassCssFunction('rgb', [
                $makeChannel(),
                new SassNumber(0),
                new SassNumber(0),
            ]);
            $module = mock(ModuleInterface::class);
            $module->shouldReceive('getName')->andReturn('custom');
            $module->shouldReceive('getFunctions')->andReturn(['result']);
            $module->shouldReceive('getGlobalAliases')->andReturn([]);
            $module->shouldReceive('call')->once()->andReturn($result);

            $this->context->functionRegistry->registerModule($module);
            $this->context->functionRegistry->registerUse('sass:custom', 'custom');
            $this->arguments->shouldReceive('resolveCallArguments')->once()->with(
                [],
                $this->env,
                false,
                true,
                null,
            )
                ->andReturn(new ResolvedCallArguments([], []));
            $this->values->shouldNotReceive('evaluate');

            expect(
                $this->functions->evaluate(new FunctionNode('custom.result'), $this->env),
            )->toBe(
                $result,
            );
        },
    )->with([
        [fn() => new SassString('none')],
        [fn() => new SassString('var(--red)')],
        [fn() => new SassCssFunction('var', [new SassString('--red')])],
    ]);

    it(
        'passes resolved user arguments directly without evaluating them again',
        function (bool $numeric) {
            $scope = $this->env->getCurrentScope();
            $scope->defineFunction(
                'saved',
                [],
                [],
            );

            $definition = $scope->getFunction('saved');
            $reference  = new SassFunctionRef('saved', lockedDefinition: $definition);
            $ready      = new SassCssFunction('calc', [new SassString('var(--ready)')]);
            $keyword    = new SassString('#{$unavailable}', true);
            $name       = $numeric ? 1 : 'label';
            $arguments  = new ResolvedCallArguments(
                [$ready],
                [$name => $keyword],
                'space',
            );
            $result     = new SassNumber(7);

            $this->arguments->shouldNotReceive('resolveCallArguments');
            $this->values->shouldNotReceive('evaluate');
            $this->calculation->shouldNotReceive('simplifyFunction');
            $this->userFunctions->shouldReceive('executeDefinition')->once()
                ->with(
                    'saved',
                    $definition,
                    [$ready],
                    [$name => $keyword],
                    $this->env,
                    'space',
                )
                ->andReturn($result);

            expect($this->functions->invokeFunctionReference(
                $reference,
                $arguments,
                $this->env,
                17,
            ), )->toBe($result)
                ->and($arguments->positional)->toBe([$ready])
                ->and($arguments->named)->toBe([$name => $keyword])
                ->and($this->context->callableDepth()->depth())->toBe(0);
        },
    )->with([false, true]);

    it(
        'rejects named arguments when an unbound reference follows the CSS fallback',
        function () {
            $value         = new SassNumber(2);
            $named         = new SassNumber(3);
            $this->cssArguments->shouldNotReceive('expandCssCallArguments');
            $this->values->shouldNotReceive('evaluate');
            $this->calculation->shouldNotReceive('simplifyFunction');
            $this->userFunctions->shouldNotReceive('executeDefinition');

            expect(fn() => $this->functions->invokeFunctionReference(
                new SassFunctionRef('unknown'),
                new ResolvedCallArguments([$value], ['amount' => $named]),
                $this->env,
                17,
            ))->toThrow(
                InvalidCssValueException::class,
                "Plain CSS functions don't support keyword arguments.",
            );
        },
    );

    it(
        'executes the bound implementation before considering a name-based calculation',
        function () {
            $module = mock(ModuleInterface::class);
            $module->shouldReceive('getName')->andReturn('custom');
            $module->shouldReceive('getFunctions')->andReturn(['run']);
            $module->shouldReceive('getGlobalAliases')->andReturn(['round' => 'run']);
            $result = new SassNumber(42);
            $module->shouldReceive('call')->once()->withArgs(
                static fn(string $name): bool => $name === 'run',
            )->andReturn(
                $result,
            );

            $registry = $this->context->functionRegistry;
            $registry->registerModule($module);
            $binding = $registry->resolveBuiltinFunctionBinding('round');
            expect($binding)->toBeInstanceOf(BuiltinFunctionBinding::class);
            /** @var BuiltinFunctionBinding $binding */
            $reference = new SassFunctionRef(
                'outdated',
                module: 'missing',
                builtinBinding: $binding,
            );
            $arguments = [new SassNumber(1.5)];

            $this->calculation->shouldNotReceive('simplifyFunction');
            $this->values->shouldNotReceive('evaluate');

            expect($this->functions->invokeFunctionReference(
                $reference,
                new ResolvedCallArguments(
                    $arguments,
                    [],
                ),
                $this->env,
                17,
            ), )->toBe($result);
        },
    );

    it(
        'resolves ready builtin names by exported case and preserves explicit bindings',
        function (string $name, bool $callsBuiltin, bool $bound) {
            $module = mock(ModuleInterface::class);
            $module->shouldReceive('getName')->andReturn('custom');
            $module->shouldReceive('getFunctions')->andReturn(['read']);
            $module->shouldReceive('getGlobalAliases')->andReturn(['Read-Value' => 'read']);
            $registry = $this->context->functionRegistry;
            $registry->registerModule($module);
            $value = new SassString('#{$not_evaluated}', true);
            $arguments = new ResolvedCallArguments([$value], []);
            $binding = $bound ? $registry->resolveBuiltinFunctionBinding('Read-Value') : null;

            $this->arguments->shouldNotReceive('resolveCallArguments');
            $this->values->shouldNotReceive('evaluate');

            if ($callsBuiltin) {
                $module->shouldReceive('call')->once()->withArgs(static fn(
                    string $member,
                    array $positional,
                    array $named,
                    BuiltinCallContext $context,
                ): bool => $member === 'read'
                    && $positional === [$value]
                    && $named === []
                    && $context->builtinDisplayName === 'Read-Value'
                    && $context->callLine === 17
                    && $context->rawArguments === null)->andReturn($value);
            } else {
                $module->shouldNotReceive('call');
            }

            $result = $this->functions->invokeFunctionReference(
                new SassFunctionRef($name, builtinBinding: $binding),
                $arguments,
                $this->env,
                17,
            );

            if ($callsBuiltin) {
                expect($result)->toBe($value);
            } else {
                expect($result)->toBeInstanceOf(SassString::class);
                /** @var SassString $result */
                expect($result->value)->toBe($name . '("#{$not_evaluated}")');
            }

            expect($arguments->positional)->toBe([$value]);
        },
    )->with([
        ['Read-Value', true, false],
        ['Read_Value', true, false],
        ['read-value', false, false],
        ['READ-VALUE', false, false],
        ['read-value', true, true],
        ['READ-VALUE', true, true],
    ]);

    it('builds deferred color CSS directly from ready arguments', function () {
        $module = mock(ModuleInterface::class);
        $module->shouldReceive('getName')->andReturn('color');
        $module->shouldReceive('getFunctions')->andReturn(['rgb']);
        $module->shouldReceive('getGlobalAliases')->andReturn([]);
        $module->shouldReceive('call')->once()->andThrow(
            new DeferToCssFunctionException('deferred'),
        );

        $registry = $this->context->functionRegistry;
        $registry->registerModule($module);
        $binding = $registry->resolveBuiltinFunctionBinding('rgb', 'color');

        expect($binding)->toBeInstanceOf(BuiltinFunctionBinding::class);

        /** @var BuiltinFunctionBinding $binding */
        $reference = new SassFunctionRef(
            'rgb',
            module: 'missing',
            builtinBinding: $binding,
        );
        $arguments = [new SassString('var(--channels)')];

        $this->cssArguments->shouldNotReceive('expandCssCallArguments');
        $this->values->shouldNotReceive('evaluate');
        $this->calculation->shouldNotReceive('simplifyFunction');

        $result = $this->functions->invokeFunctionReference(
            $reference,
            new ResolvedCallArguments($arguments, []),
            $this->env,
            17,
        );

        expect($result)->toBeInstanceOf(SassString::class);
        /** @var SassString $result */
        expect($result->value)->toBe('rgb(var(--channels))');
    });

    it(
        'passes ready builtin payload and results without expression processing',
        function (int|string $keyword) {
            $registry = $this->context->functionRegistry;
            $module = mock(ModuleInterface::class);
            $module->shouldReceive('getName')->andReturn('custom');
            $module->shouldReceive('getFunctions')->andReturn(['read']);
            $module->shouldReceive('getGlobalAliases')->andReturn(['read-value' => 'read']);
            $registry->registerModule($module);
            $binding = $registry->resolveBuiltinFunctionBinding('read-value');
            expect($binding)->toBeInstanceOf(BuiltinFunctionBinding::class);
            /** @var BuiltinFunctionBinding $binding */
            $value = new SassString('#{$not_evaluated}', true);
            $css = new SassCssFunction('opaque', [$value]);
            $arguments = new ResolvedCallArguments(
                [$css],
                [$keyword => $value],
                'space',
            );
            $result = new SassColor(
                'rgb',
                [3.0, 4.0, 5.0],
                1.0,
            );

            $this->arguments->shouldNotReceive('resolveCallArguments');
            $this->cssArguments->shouldNotReceive('expandCssCallArguments');
            $this->calculation->shouldNotReceive('simplifyFunction');
            $this->values->shouldNotReceive('evaluate');
            $module->shouldReceive('call')->once()->withArgs(function (
                string $name,
                array $positional,
                array $named,
                BuiltinCallContext $context,
            ) use ($arguments, $registry): bool {
                expect($name)->toBe('read')
                    ->and($positional)->toBe($arguments->positional)
                    ->and($named)->toBe($arguments->named)
                    ->and($context->environment)->toBe($this->env)
                    ->and($context->registry)->toBe($registry)
                    ->and($context->functionInvoker)->toBe($this->functions)
                    ->and($context->callLine)->toBe(17)
                    ->and($context->rawArguments)->toBeNull()
                    ->and($context->builtinDisplayName)->toBe('read-value');

                return true;
            })->andReturn($result);

            expect($this->functions->invokeFunctionReference(
                new SassFunctionRef(
                    'outdated',
                    'unavailable',
                    builtinBinding: $binding,
                ),
                $arguments,
                $this->env,
                17,
            ))->toBe($result)
                ->and($arguments->named[$keyword])->toBe($value)
                ->and($result->channels)->toBe([3.0, 4.0, 5.0]);
        },
    )->with(['raw_name', 'raw-name', 1, '01']);

    it(
        'builds CSS fallback from ready payload from reference metadata',
        function (string $name, string $cssName, ?string $module, Style $style) {
            $functions = ($this->createFunctions)($style);
            $value = new SassString('#{$not_evaluated}', true);
            $arguments = new ResolvedCallArguments([$value], []);

            $this->arguments->shouldNotReceive('resolveCallArguments');
            $this->cssArguments->shouldNotReceive('expandCssCallArguments');
            $this->calculation->shouldNotReceive('simplifyFunction');
            $this->values->shouldNotReceive('evaluate');

            $result = $functions->invokeFunctionReference(
                new SassFunctionRef($name, $module),
                $arguments,
                $this->env,
                17,
            );

            expect($result)->toBeInstanceOf(SassString::class);
            /** @var SassString $result */
            expect($result->value)->toBe($cssName . '("#{$not_evaluated}")')
                ->and($arguments->positional)->toBe([$value])
                ->and($result->quoted)->toBeFalse();
        },
    )->with([
        ['opaque', 'opaque', null],
        ['theme.opaque', 'theme.opaque', null],
        ['theme.part.opaque', 'theme.part.opaque', null],
        ['THEME.OPAQUE_name', 'THEME.OPAQUE_name', null],
        ['opaque', 'opaque', 'theme'],
        ['scheme:theme.opaque', 'scheme:theme.opaque', null],
        ['opaque(inner.name)', 'opaque(inner.name)', null],
    ])->with([Style::EXPANDED, Style::COMPRESSED]);

    it('serializes a deferred ready reference as CSS text', function () {
        $functions = ($this->createFunctions)(Style::COMPRESSED);
        $module = mock(ModuleInterface::class);
        $module->shouldReceive('getName')->andReturn('color');
        $module->shouldReceive('getFunctions')->andReturn(['rgb']);
        $module->shouldReceive('getGlobalAliases')->andReturn([]);
        $module->shouldReceive('call')->once()->andThrow(
            new DeferToCssFunctionException('deferred'),
        );
        $registry = $this->context->functionRegistry;
        $registry->registerModule($module);
        $binding = $registry->resolveBuiltinFunctionBinding('rgb', 'color');
        expect($binding)->toBeInstanceOf(BuiltinFunctionBinding::class);
        /** @var BuiltinFunctionBinding $binding */
        $arguments = [new SassNumber(255, ''), new SassNumber(0, ''), new SassNumber(0, '')];
        $this->cssArguments->shouldNotReceive('expandCssCallArguments');
        $this->values->shouldNotReceive('evaluate');

        $result = $functions->invokeFunctionReference(
            new SassFunctionRef('rgb', builtinBinding: $binding),
            new ResolvedCallArguments($arguments, []),
            $this->env,
        );

        expect($result)->toBeInstanceOf(SassString::class);
        /** @var SassString $result */
        expect($result->value)->toBe('rgb(255, 0, 0)')
            ->and($result->quoted)->toBeFalse();
    });

    it(
        'resolves current user definitions directly for an unbound ready reference',
        function (bool $namespaced) {
            $scope = $namespaced ? new Scope() : $this->env->getCurrentScope();
            $scope->defineFunction(
                'read',
                [],
                [],
            );
            $definition = $scope->getFunction('read');
            $value = new SassString('#{$not_evaluated}', true);
            $arguments = new ResolvedCallArguments([$value], []);

            if ($namespaced) {
                $this->env->getCurrentScope()->addModule('tools', $scope);
            }

            $this->arguments->shouldNotReceive('resolveCallArguments');
            $this->values->shouldNotReceive('evaluate');
            $this->userFunctions->shouldReceive('executeDefinition')->once()
                ->with(
                    'read',
                    $definition,
                    [$value],
                    [],
                    $this->env,
                    'comma',
                )->andReturn($value);

            expect($this->functions->invokeFunctionReference(
                new SassFunctionRef('read', module: $namespaced ? 'tools' : null),
                $arguments,
                $this->env,
            ))->toBe($value);
        },
    )->with([false, true]);

    it(
        'treats a dotted reference name as literal text without module metadata',
        function (Style $style) {
            $functions = ($this->createFunctions)($style);
            $scope = new Scope();
            $scope->defineFunction(
                'read',
                [],
                [],
            );
            $this->env->getCurrentScope()->addModule('user', $scope);
            $value = new SassString('#{$not_evaluated}', true);
            $arguments = new ResolvedCallArguments([$value], []);

            $this->arguments->shouldNotReceive('resolveCallArguments');
            $this->values->shouldNotReceive('evaluate');
            $this->userFunctions->shouldNotReceive('executeDefinition');

            $result = $functions->invokeFunctionReference(
                new SassFunctionRef('user.read'),
                $arguments,
                $this->env,
            );

            expect($result)->toBeInstanceOf(SassString::class);
            /** @var SassString $result */
            expect($result->value)->toBe('user.read("#{$not_evaluated}")')
                ->and($arguments->positional)->toBe([$value]);
        },
    )->with([Style::EXPANDED, Style::COMPRESSED]);

    it('resolves a literal dotted local name before falling back to CSS', function () {
        $scope = new Scope();
        $scope->defineFunction(
            'read',
            [],
            [],
        );
        $this->env->getCurrentScope()->addModule('user', $scope);
        $this->env->getCurrentScope()->defineFunction(
            'user.read',
            [],
            [],
        );
        $definition = $this->env->getCurrentScope()->getFunction('user.read');
        $value = new SassString('#{$not_evaluated}', true);
        $arguments = new ResolvedCallArguments([$value], []);

        $this->arguments->shouldNotReceive('resolveCallArguments');
        $this->values->shouldNotReceive('evaluate');
        $this->userFunctions->shouldReceive('executeDefinition')->once()
            ->with(
                'user.read',
                $definition,
                [$value],
                [],
                $this->env,
                'comma',
            )->andReturn($value);

        expect($this->functions->invokeFunctionReference(
            new SassFunctionRef('user.read'),
            $arguments,
            $this->env,
        ))->toBe($value);
    });

    it(
        'rejects missing and private user module references before CSS fallback',
        function (string $name) {
            $scope = new Scope();
            $scope->defineFunction(
                '_private',
                [],
                [],
            );
            $this->env->getCurrentScope()->addModule('user', $scope);
            $this->values->shouldNotReceive('evaluate');

            expect(fn() => $this->functions->invokeFunctionReference(
                new SassFunctionRef($name, module: 'user'),
                new ResolvedCallArguments([], []),
                $this->env,
            ))->toThrow(UndefinedSymbolException::class);
        },
    )->with(['missing', '_private']);

    it(
        'loads a configured module through the narrow contract with a custom meta alias',
        function () {
            $node          = new FunctionNode('tools.load', [new StringNode('theme')]);
            $size          = new SassNumber(12, 'px');
            $configuration = new SassMap([['key' => new SassString('size'), 'value' => $size]]);
            $reference     = new SassModule(scope: new Scope());

            $this->arguments->shouldReceive('resolveCallArguments')->once()->with(
                $node->arguments,
                $this->env,
                false,
                false,
                $node,
            )
                ->andReturn(new ResolvedCallArguments([
                    new SassString('theme'),
                ], ['with' => $configuration]), );
            $this->modules->shouldReceive('loadModuleReference')->once()->with(
                'theme',
                ['size' => new VariableEntry($size)],
                null,
            )
                ->andReturn($reference);

            expect($this->functions->evaluate($node, $this->env))->toBe($reference);
        },
    );

    it('returns builtin references without loading a file', function () {
        $node  = new FunctionNode('tools.load', [new StringNode('sass:math')]);
        $scope = new Scope();

        $this->env->getCurrentScope()->addModule('math', $scope);
        $this->arguments->shouldReceive('resolveCallArguments')->once()->with(
            $node->arguments,
            $this->env,
            false,
            false,
            $node,
        )
            ->andReturn(new ResolvedCallArguments([new SassString('sass:math')], []));
        $this->modules->shouldNotReceive('loadModuleReference');

        $result = $this->functions->evaluate($node, $this->env);

        expect($result)->toBeInstanceOf(SassModule::class);
        /** @var SassModule $result */
        expect($result->scope)->toBe($scope)->and($result->builtinName)->toBe('math');
    });

    it('propagates module resolution failures from the loader', function () {
        $node = new FunctionNode('tools.load', [new StringNode('missing')]);

        $this->arguments->shouldReceive('resolveCallArguments')->once()->with(
            $node->arguments,
            $this->env,
            false,
            false,
            $node,
        )
            ->andReturn(new ResolvedCallArguments([new SassString('missing')], []));
        $this->modules->shouldReceive('loadModuleReference')->once()->with(
            'missing',
            [],
            null,
        )
            ->andThrow(ModuleResolutionException::importNotFound('missing'));

        expect(fn() => $this->functions->evaluate($node, $this->env))
            ->toThrow(
                ModuleResolutionException::class,
                'File to import not found or unreadable: missing',
            );
    });

    it(
        'keeps function depth on the active session through nested execution and failures',
        function (bool $viaReference, bool $innerFails) {
            $context = $this->context;
            $results = mock(AstValueEvaluatorInterface::class);
            $this->userFunctions = ($this->createUserFunctions)($results);
            $functions = ($this->createFunctions)();

            $env = new Environment();
            $env->getCurrentScope()->defineFunction(
                'work',
                [],
                [new ReturnNode(new StringNode('result'))],
            );

            $invoke = static function (Environment $env) use (
                $functions,
                $viaReference
            ): SassValue {
                if ($viaReference) {
                    $reference = new SassFunctionRef(
                        'work',
                        lockedDefinition: $env->getCurrentScope()->getFunction('work'),
                    );

                    return $functions->invokeFunctionReference(
                        $reference,
                        new ResolvedCallArguments([], []),
                        $env,
                    );
                }

                return $functions->evaluate(new FunctionNode('work'), $env);
            };

            $events = [];

            if ($viaReference) {
                $this->arguments->shouldNotReceive('resolveCallArguments');
            } else {
                $this->arguments->shouldReceive('resolveCallArguments')->times(3)
                    ->andReturn(new ResolvedCallArguments([], []));
            }

            $results->shouldReceive('evaluate')->times(3)
                ->andReturnUsing(static function () use (
                    $context,
                    $invoke,
                    $innerFails,
                    &$events
                ): SassNumber {
                    $state    = $context->callableDepth();
                    $source   = $context->currentSourceFile();
                    $events[] = [$source, $state->depth()];

                    if ($source === 'outer.scss') {
                        $previous   = $context->enterCompilation('inner.scss');
                        $innerState = $context->callableDepth();

                        $innerEnv = new Environment();
                        $innerEnv->getCurrentScope()->defineFunction(
                            'work',
                            [],
                            [new ReturnNode(new StringNode('result'))],
                        );

                        try {
                            if ($innerFails) {
                                expect(fn() => $invoke($innerEnv))->toThrow(
                                    RuntimeException::class,
                                    'inner failed',
                                );
                            } else {
                                expect($invoke($innerEnv))->toEqual(new SassNumber(1));
                            }
                        } finally {
                            $context->leaveCompilation($previous);
                        }

                        expect($context->callableDepth())->toBe($state)
                            ->and($state->depth())->toBe(100)
                            ->and($innerState->depth())->toBe(0);
                    } elseif ($source === 'inner.scss' && $innerFails) {
                        throw new RuntimeException('inner failed');
                    }

                    return new SassNumber($state->depth());
                });

            for ($level = 0; $level < 23; $level++) {
                $context->callableDepth()->enter('@function');
            }

            $idle = $context->enterCompilation('outer.scss');

            $outerState = $context->callableDepth();

            for ($level = 0; $level < 99; $level++) {
                $outerState->enter('@function');
            }

            expect($invoke($env))->toEqual(new SassNumber(100))
                ->and($outerState->depth())->toBe(99);

            $previous = $context->enterCompilation('next.scss');

            expect($invoke($env))->toEqual(new SassNumber(1))
                ->and($context->callableDepth()->depth())->toBe(0)
                ->and($outerState->depth())->toBe(99)
                ->and($events)->toBe(
                    [['outer.scss', 100], ['inner.scss', 1], ['next.scss', 1]],
                );

            $context->leaveCompilation($previous);
            $context->leaveCompilation($idle);

            expect($context->callableDepth()->depth())->toBe(23);
        },
    )->with([false, true])->with([false, true]);

    it(
        'rolls back the recursion limit before executing and uses a fresh counter in the next session',
        function () {
            $context = $this->context;
            $results = mock(AstValueEvaluatorInterface::class);
            $this->userFunctions = ($this->createUserFunctions)($results);
            $this->functions = ($this->createFunctions)();

            $env = new Environment();
            $env->getCurrentScope()->defineFunction(
                'work',
                [],
                [new ReturnNode(new StringNode('result'))],
            );

            $node = new FunctionNode('work');

            $this->arguments->shouldReceive('resolveCallArguments')->twice()->with(
                [],
                $env,
                false,
                false,
                $node,
            )
                ->andReturn(new ResolvedCallArguments([], []));
            $results->shouldReceive('evaluate')->once()
                ->andReturnUsing(static function () use ($context): SassNumber {
                    expect($context->callableDepth()->depth())->toBe(1);

                    return new SassNumber(1);
                });

            $context->enterCompilation('limited.scss');

            $limited = $context->callableDepth();

            for ($level = 0; $level < 100; $level++) {
                $limited->enter('@function');
            }

            expect(fn() => $this->functions->evaluate($node, $env))
                ->toThrow(
                    MaxIterationsExceededException::class,
                    '@function exceeded maximum iteration limit.',
                );
            expect($limited->depth())->toBe(100);

            $context->enterCompilation('next.scss');

            expect($this->functions->evaluate($node, $env))->toEqual(new SassNumber(1))
                ->and($context->callableDepth()->depth())->toBe(0)
                ->and($limited->depth())->toBe(100);
        },
    );
});
