<?php

declare(strict_types=1);

use Bugo\SCSS\Builtins\Color\Conversion\ColorValueConverter;
use Bugo\SCSS\Builtins\FunctionRegistry;
use Bugo\SCSS\Builtins\ModuleInterface;
use Bugo\SCSS\Exceptions\MissingArgumentException;
use Bugo\SCSS\Exceptions\MissingFunctionArgumentsException;
use Bugo\SCSS\Exceptions\UnsupportedColorSpaceException;
use Bugo\SCSS\Runtime\BuiltinCallContext;
use Bugo\SCSS\Runtime\BuiltinFunctionBinding;
use Bugo\SCSS\Runtime\ResolvedCallArguments;
use Bugo\SCSS\States\BuiltinModuleBindings;
use Bugo\SCSS\Values\SassBoolean;
use Bugo\SCSS\Values\SassColor;
use Bugo\SCSS\Values\SassList;
use Bugo\SCSS\Values\SassMap;
use Bugo\SCSS\Values\SassNumber;
use Bugo\SCSS\Values\SassString;
use Bugo\SCSS\Values\SassValue;

describe('BuiltinFunctionRegistry', function () {
    it(
        'queries variable values by canonical module name without resolving aliases or copying values',
        function () {
            $value = new SassNumber(7);

            $module = mock(ModuleInterface::class);
            $module->shouldReceive('getName')->once()->andReturn('test');
            $module->shouldReceive('getGlobalAliases')->once()->andReturn([]);
            $module->shouldReceive('getVariables')->once()->andReturn(['constant' => $value]);

            $registry = new FunctionRegistry([$module]);
            $registry->registerUse('sass:test', 'alias');

            expect($registry->moduleVariables('test'))->toBe(['constant' => $value])
                ->and($registry->moduleVariables('alias'))->toBe([])
                ->and($registry->moduleVariables('missing'))->toBe([]);
        },
    );

    beforeEach(function () {
        $this->testModule = new class implements ModuleInterface {
            public function getName(): string
            {
                return 'test';
            }

            public function getFunctions(): array
            {
                return ['echo', 'named'];
            }

            public function getVariables(): array
            {
                return [];
            }

            public function getGlobalAliases(): array
            {
                return ['echo-test' => 'echo'];
            }

            public function call(
                string $name,
                array $positional,
                array $named,
                ?BuiltinCallContext $context = null,
            ): SassValue {
                if ($name === 'echo') {
                    return $positional[0] ?? new SassString('empty');
                }

                if ($name === 'named') {
                    return $named['value'] ?? new SassString('missing');
                }

                return new SassString('unknown');
            }
        };
    });

    it('resolves global aliases from default list module', function () {
        $registry = new FunctionRegistry();

        $result = $registry->tryCall(
            'length',
            new ResolvedCallArguments([
                new SassList([new SassNumber(1), new SassNumber(2)]),
            ], []),
        );

        /** @var SassNumber $result */
        expect($result)->toBeInstanceOf(SassNumber::class)
            ->and($result->value)->toBe(2);
    });

    it('reports the missing list parameter through a namespaced call', function () {
        $registry = new FunctionRegistry();
        $registry->registerUse('sass:list', null);

        expect(fn() => $registry->tryCall('list.nth', new ResolvedCallArguments([
            new SassList([new SassNumber(1)]),
        ], [])), )
            ->toThrow(MissingArgumentException::class, 'Missing argument $n.');
    });

    it('resolves namespaced calls after @use registration', function () {
        $registry = new FunctionRegistry([$this->testModule]);
        $registry->registerUse('sass:test', null);

        $result = $registry->tryCall(
            'test.echo',
            new ResolvedCallArguments([new SassString('ok')], []),
        );

        /** @var SassString $result */
        expect($result)->toBeInstanceOf(SassString::class)
            ->and($result->value)->toBe('ok');
    });

    it('supports custom global aliases via registered modules', function () {
        $registry = new FunctionRegistry([$this->testModule]);

        $result = $registry->tryCall(
            'echo-test',
            new ResolvedCallArguments([new SassString('value')], []),
        );

        /** @var SassString $result */
        expect($result)->toBeInstanceOf(SassString::class)
            ->and($result->value)->toBe('value');
    });

    it('passes resolved named arguments to module calls', function () {
        $registry = new FunctionRegistry([$this->testModule]);
        $registry->registerUse('sass:test', null);

        $result = $registry->tryCall(
            'test.named',
            new ResolvedCallArguments([], ['value' => new SassString('named-value')]),
        );

        /** @var SassString $result */
        expect($result)->toBeInstanceOf(SassString::class)
            ->and($result->value)->toBe('named-value');
    });

    it(
        'preserves literal keyword names and ready payload identities at registry boundaries',
        function (bool $bound) {
            $value = new SassString('#{$not_evaluated}', true);
            $other = new SassNumber(0);

            $arguments = new ResolvedCallArguments(
                [$other],
                [
                    'raw_name' => $value,
                    'raw-name' => $other,
                    1		  => $value,
                    '01'	   => $other,
                ],
                'space',
            );

            $module = mock(ModuleInterface::class);
            $module->shouldReceive('getName')->andReturn('test');
            $module->shouldReceive('getFunctions')->andReturn(['read']);
            $module->shouldReceive('getGlobalAliases')->andReturn([]);
            $module->shouldReceive('call')->once()->withArgs(function (
                string $name,
                array $positional,
                array $named,
            ) use ($arguments): bool {
                expect($name)->toBe('read')
                    ->and($positional)->toBe($arguments->positional)
                    ->and($named)->toBe($arguments->named);

                return true;
            })->andReturn($value);

            $registry = new FunctionRegistry([$module]);
            $registry->registerUse('sass:test', 'alias');

            $binding = $registry->resolveBuiltinFunctionBinding('read', 'alias');

            expect($binding)->toBeInstanceOf(BuiltinFunctionBinding::class);

            /** @var BuiltinFunctionBinding $binding */
            $result = $bound
                ? $registry->tryCallBinding($binding, $arguments)
                : $registry->tryCall('alias.read', $arguments);

            expect($result)->toBe($value)
                ->and($arguments->separator)->toBe('space')
                ->and($arguments->named['raw_name'])->toBe($value)
                ->and($arguments->named['raw-name'])->toBe($other);
        },
    )->with([false, true]);

    it('resolves namespaced calls for default sass:map module', function () {
        $registry = new FunctionRegistry();
        $registry->registerUse('sass:map', null);

        $map = new SassMap([
            ['key' => new SassString('nested'), 'value' => new SassMap([
                ['key' => new SassString('k'), 'value' => new SassNumber(10)],
            ])],
        ]);

        $result = $registry->tryCall(
            'map.get',
            new ResolvedCallArguments([
                $map,
                new SassString('nested'),
                new SassString('k'),
            ], []),
        );

        /** @var SassNumber $result */
        expect($result)->toBeInstanceOf(SassNumber::class)
            ->and($result->value)->toBe(10);
    });

    it('reports the missing map parameter through a global call', function () {
        $registry = new FunctionRegistry();

        expect(fn() => $registry->tryCall('map-get', new ResolvedCallArguments([
            new SassMap([]),
        ], [])), )
            ->toThrow(MissingArgumentException::class, 'Missing argument $key.');
    });

    it('resolves global aliases for default sass:string module', function () {
        $registry = new FunctionRegistry();

        $result = $registry->tryCall(
            'str-length',
            new ResolvedCallArguments([new SassString('hello')], []),
        );

        /** @var SassNumber $result */
        expect($result)->toBeInstanceOf(SassNumber::class)
            ->and($result->value)->toBe(5);
    });

    it('reports the missing string parameter through a global call', function () {
        $registry = new FunctionRegistry();

        expect(fn() => $registry->tryCall('str-insert', new ResolvedCallArguments([
            new SassString('abc'),
        ], [])), )
            ->toThrow(MissingArgumentException::class, 'Missing argument $insert.');
    });

    it('resolves namespaced calls for default sass:selector module', function () {
        $registry = new FunctionRegistry();
        $registry->registerUse('sass:selector', null);

        $result = $registry->tryCall(
            'selector.append',
            new ResolvedCallArguments([
                new SassString('.button'),
                new SassString('.primary'),
            ], []),
        );

        /** @var SassList $result */
        expect($result)->toBeInstanceOf(SassList::class)
            ->and($result->separator)->toBe('comma')
            ->and($result->items)->toHaveCount(1)
            ->and($result->items[0])->toBeInstanceOf(SassList::class)
            ->and($result->items[0]->items[0]->value)->toBe('.button.primary');
    });

    it('reports the missing selector parameter through a global call', function () {
        $registry = new FunctionRegistry();

        expect(fn() => $registry->tryCall('selector-parse', new ResolvedCallArguments([], [])))
            ->toThrow(MissingArgumentException::class, 'Missing argument $selector.');
    });

    it('resolves global aliases for default sass:meta module', function () {
        $registry = new FunctionRegistry();

        $result = $registry->tryCall(
            'type-of',
            new ResolvedCallArguments([new SassMap([])], []),
        );

        /** @var SassString $result */
        expect($result)->toBeInstanceOf(SassString::class)
            ->and($result->value)->toBe('map');
    });

    it('reports the missing meta parameter through a global call', function () {
        $registry = new FunctionRegistry();

        expect(fn() => $registry->tryCall('inspect', new ResolvedCallArguments([], [])))
            ->toThrow(MissingArgumentException::class, 'Missing argument $value.');
    });

    it('resolves namespaced calls for default sass:math module', function () {
        $registry = new FunctionRegistry();
        $registry->registerUse('sass:math', null);

        $result = $registry->tryCall(
            'math.pow',
            new ResolvedCallArguments([new SassNumber(2), new SassNumber(3)], []),
        );

        /** @var SassNumber $result */
        expect($result)->toBeInstanceOf(SassNumber::class)
            ->and($result->value)->toBe(8.0);
    });

    it('uses global display name with math module suffix in argument errors', function () {
        $registry = new FunctionRegistry();

        expect(fn() => $registry->tryCall('percentage', new ResolvedCallArguments([
            new SassNumber(10, 'px'),
        ], [])), )
            ->toThrow(
                MissingFunctionArgumentsException::class,
                'percentage() (math module) expects a unitless number.',
            );
    });

    it('falls back to css function for global min with incompatible units', function () {
        $registry = new FunctionRegistry();

        $result = $registry->tryCall(
            'min',
            new ResolvedCallArguments([new SassNumber(10, 'px'), new SassNumber(2, 'vw')], []),
        );

        expect($result)->toBeNull();
    });

    it('keeps namespaced math.min strict for incompatible units', function () {
        $registry = new FunctionRegistry();
        $registry->registerUse('sass:math', null);

        expect(fn() => $registry->tryCall('math.min', new ResolvedCallArguments([
            new SassNumber(10, 'px'),
            new SassNumber(2, 'vw'),
        ], [])), )
            ->toThrow(RuntimeException::class);
    });

    it('resolves namespaced calls for default sass:color module', function () {
        $registry = new FunctionRegistry();
        $registry->registerUse('sass:color', null);

        $result = $registry->tryCall(
            'color.mix',
            new ResolvedCallArguments([
                (new ColorValueConverter())->fromLiteral('#000000'),
                (new ColorValueConverter())->fromLiteral('#ffffff'),
                new SassNumber(50, '%'),
            ], []),
        );

        expect($result)->toBeInstanceOf(SassColor::class)
            ->and($result->space)->toBe('rgb')
            ->and($result->channels)->toBe([127.5, 127.5, 127.5]);
    });

    it('uses namespaced display name in color module argument errors', function () {
        $registry = new FunctionRegistry();
        $registry->registerUse('sass:color', null);

        expect(fn() => $registry->tryCall('color.mix', new ResolvedCallArguments([
            (new ColorValueConverter())->fromLiteral('#000000'),
        ], [])), )
            ->toThrow(
                MissingFunctionArgumentsException::class,
                "color.mix() expects required argument 'color'.",
            );
    });

    it('resolves global aliases for default sass:color module', function () {
        $registry = new FunctionRegistry();

        $result = $registry->tryCall(
            'lighten',
            new ResolvedCallArguments([
                (new ColorValueConverter())->fromLiteral('#000000'),
                new SassNumber(20, '%'),
            ], []),
        );

        expect($result)->toBeInstanceOf(SassColor::class);
        /** @var SassColor $result */
        expect($result->space)->toBe('rgb')
            ->and($result->channels)->toBe([51.0, 51.0, 51.0])
            ->and((new \Bugo\SCSS\Output\ValueSerializer())->serialize($result))->toBe(
                '#333333',
            );
    });

    it('uses global display name with color module suffix in argument errors', function () {
        $registry = new FunctionRegistry();

        expect(fn() => $registry->tryCall('mix', new ResolvedCallArguments([
            (new ColorValueConverter())->fromLiteral('#000000'),
        ], [])), )
            ->toThrow(
                MissingFunctionArgumentsException::class,
                "mix() (color module) expects required argument 'color'.",
            );
    });

    it('uses namespaced display name in unsupported color space errors', function () {
        $registry = new FunctionRegistry();
        $registry->registerUse('sass:color', null);

        expect(fn() => $registry->tryCall('color.to-space', new ResolvedCallArguments([
            (new ColorValueConverter())->fromLiteral('#336699'),
            new SassString('foo'),
        ], [])), )
            ->toThrow(
                UnsupportedColorSpaceException::class,
                "Unsupported color space 'foo' in color.to-space().",
            );
    });

    it(
        'uses global display name with color module suffix in unsupported color space errors',
        function () {
            $registry = new FunctionRegistry();

            expect(fn() => $registry->tryCall('color', new ResolvedCallArguments([new SassList([
                new SassString('foo'),
                new SassNumber(0),
                new SassNumber(0),
                new SassNumber(0),
            ], 'space')], [])))->toThrow(
                UnsupportedColorSpaceException::class,
                "Unsupported color space 'foo' in color() (color module).",
            );
        },
    );

    it('handles non-finite alpha by emitting a css function', function () {
        $registry = new FunctionRegistry();

        $result = $registry->tryCall(
            'rgba',
            new ResolvedCallArguments([
                (new ColorValueConverter())->fromLiteral('#ff0000'),
                new SassNumber(NAN),
            ], []),
        );

        expect($result)->toBeInstanceOf(SassValue::class);
    });

    it('does not resolve deprecated namespaced sass:color legacy functions', function () {
        $registry = new FunctionRegistry();
        $registry->registerUse('sass:color', null);

        $result = $registry->tryCall(
            'color.saturate',
            new ResolvedCallArguments([
                (new ColorValueConverter())->fromLiteral('#336699'),
                new SassNumber(20, '%'),
            ], []),
        );

        expect($result)->toBeNull();
    });

    it('falls back to css function for global saturate filter-like call', function () {
        $registry = new FunctionRegistry();

        $result = $registry->tryCall(
            'saturate',
            new ResolvedCallArguments([new SassNumber(119, '%')], []),
        );

        expect($result)->toBeNull();
    });

    it('returns null for unknown modules or functions', function () {
        $registry = new FunctionRegistry();

        expect($registry->tryCall('unknown.fn', new ResolvedCallArguments([], [])))->toBeNull()
            ->and(
                $registry->tryCall('unknown-global', new ResolvedCallArguments([], [])),
            )->toBeNull();
    });

    it('ignores non-sass and unknown sass @use registrations', function () {
        $registry = new FunctionRegistry([$this->testModule]);

        $registry->registerUse('test', 'test');
        $registry->registerUse('sass:unknown', 'unknown');

        expect($registry->isBuiltinAlias('test'))->toBeFalse()
            ->and($registry->resolveModuleAlias('test'))->toBeNull()
            ->and($registry->isBuiltinAlias('unknown'))->toBeFalse()
            ->and($registry->resolveModuleAlias('unknown'))->toBeNull()
            ->and($registry->tryCall('test.echo', new ResolvedCallArguments([
                new SassString('ok'),
            ], [])), )->toBeNull()
            ->and($registry->tryCall('unknown.echo', new ResolvedCallArguments([
                new SassString('ok'),
            ], [])), )->toBeNull();
    });

    it('returns false for missing functions in a resolved module alias', function () {
        $registry = new FunctionRegistry();
        $registry->registerUse('sass:math', null);

        expect($registry->hasFunction('missing-fn', 'math'))->toBeFalse();
    });

    it('isolates registered aliases when binding another compilation', function () {
        $registry = new FunctionRegistry([$this->testModule]);
        $registry->registerUse('sass:test', null);

        expect($registry->tryCall('test.echo', new ResolvedCallArguments([
            new SassString('ok'),
        ], [])), )->toBeInstanceOf(SassString::class);

        $registry->bindModules(new BuiltinModuleBindings());

        expect($registry->tryCall('test.echo', new ResolvedCallArguments([
            new SassString('ok'),
        ], [])), )->toBeNull();
    });

    it('preserves registered modules while switching alias and star bindings', function () {
        $outer = new BuiltinModuleBindings();

        $registry = new FunctionRegistry([$this->testModule], $outer);
        $registry->registerUse('sass:test', 'custom');
        $registry->registerUse('sass:test', '*');

        $inner = new BuiltinModuleBindings();

        $registry->bindModules($inner);

        expect($registry->tryCall('custom.echo', new ResolvedCallArguments([
            new SassString('outer'),
        ], [])), )->toBeNull()
            ->and($registry->tryCall('named', new ResolvedCallArguments([], [])))->toBeNull()
            ->and($registry->tryCall('echo-test', new ResolvedCallArguments([
                new SassString('global'),
            ], [])), )->toEqual(new SassString('global'));

        $registry->registerUse('sass:test', 'inner');

        expect($registry->tryCall('inner.echo', new ResolvedCallArguments([
            new SassString('inner'),
        ], [])), )->toEqual(new SassString('inner'));

        $registry->bindModules($outer);

        expect($registry->tryCall('custom.echo', new ResolvedCallArguments([
            new SassString('restored'),
        ], [])), )->toEqual(new SassString('restored'))
            ->and($registry->tryCall('named', new ResolvedCallArguments([], [])))->toEqual(
                new SassString('missing'),
            )
            ->and(
                $registry->tryCall('inner.echo', new ResolvedCallArguments([], [])),
            )->toBeNull();
    });

    it(
        'returns null when resolving an unknown forwarded builtin module or function',
        function () {
            $registry = new FunctionRegistry();

            expect(
                $registry->resolveForwardedBuiltinFunctionBinding('unknown', 'abs'),
            )->toBeNull()
                ->and(
                    $registry->resolveForwardedBuiltinFunctionBinding('math', 'unknown'),
                )->toBeNull();
        },
    );

    it('shares canonical forwarded bindings without changing compilation aliases', function () {
        $registry = new FunctionRegistry();
        $registry->registerUse('sass:string', 'math');
        $registry->registerUse('sass:math', 'numbers');
        $binding = $registry->resolveForwardedBuiltinFunctionBinding('math', 'is_unitless');

        expect($binding)->toBeInstanceOf(BuiltinFunctionBinding::class);
        /** @var BuiltinFunctionBinding $binding */
        expect($binding)->toBe(
            $registry->resolveBuiltinFunctionBinding('is-unitless', 'numbers'),
        )
            ->and($registry->resolveModuleAlias('math'))->toBe('string')
            ->and($binding->globalName)->toBeNull();

        $result = $registry->tryCallBinding(
            $binding,
            new ResolvedCallArguments([new SassNumber(3)], []),
        );

        expect($result)->toBeInstanceOf(SassBoolean::class);
        /** @var SassBoolean $result */
        expect($result->value)->toBeTrue();
    });

    it('keeps the selected forwarded implementation when its module is replaced', function () {
        $registry = new FunctionRegistry([$this->testModule]);
        $binding = $registry->resolveForwardedBuiltinFunctionBinding('test', 'echo');
        expect($binding)->toBeInstanceOf(BuiltinFunctionBinding::class);
        /** @var BuiltinFunctionBinding $binding */

        $registry->registerModule(new class implements ModuleInterface {
            public function getName(): string
            {
                return 'test';
            }
            public function getFunctions(): array
            {
                return ['echo'];
            }
            public function getVariables(): array
            {
                return [];
            }
            public function getGlobalAliases(): array
            {
                return [];
            }
            public function call(
                string $name,
                array $positional,
                array $named,
                ?BuiltinCallContext $context = null,
            ): SassValue {
                return new SassString('replacement');
            }
        });

        expect($registry->tryCallBinding($binding, new ResolvedCallArguments([
            new SassString('original'),
        ], [])), )->toEqual(new SassString('original'))
            ->and($registry->resolveForwardedBuiltinFunctionBinding('test', 'echo'))->not->toBe(
                $binding,
            );
    });

    it('resolves star-registered module functions that are not global aliases', function () {
        $registry = new FunctionRegistry();
        $registry->registerUse('sass:math', '*');

        $result = $registry->tryCall(
            'div',
            new ResolvedCallArguments([new SassNumber(10), new SassNumber(2)], []),
        );

        /** @var SassNumber $result */
        expect($result)->toBeInstanceOf(SassNumber::class)
            ->and($result->value)->toBe(5.0);
    });

    it('shares canonical function bindings across aliases and normalized names', function () {
        $registry = new FunctionRegistry();
        $registry->registerUse('sass:math', 'one');
        $registry->registerUse('sass:math', 'two');

        $binding = $registry->resolveBuiltinFunctionBinding('is_unitless', 'one');

        expect($binding)->toBeInstanceOf(BuiltinFunctionBinding::class);

        /** @var BuiltinFunctionBinding $binding */
        expect($binding)->toBe($registry->resolveBuiltinFunctionBinding('is-unitless', 'two'))
            ->and($binding)->toBe(
                $registry->resolveBuiltinFunctionBinding('is-unitless', 'math'),
            )
            ->and($binding->module)->toBe('math')
            ->and($binding->name)->toBe('is-unitless')
            ->and($binding->globalName)->toBeNull();
    });

    it('uses the export spelling of a custom replacement for a default module', function () {
        $registry = new FunctionRegistry();
        $registry->registerUse('sass:math', null);
        expect($registry->resolveBuiltinFunctionBinding('is-unitless', 'math')?->name)
            ->toBe('is-unitless');

        $replacement = mock(ModuleInterface::class);
        $replacement->shouldReceive('getName')->andReturn('math');
        $replacement->shouldReceive('getGlobalAliases')->once()->andReturn([]);
        $replacement->shouldReceive('getFunctions')->andReturn(['is_unitless']);
        $replacement->shouldReceive('call')->once()
            ->with('is_unitless', [], [], Mockery::type(BuiltinCallContext::class))
            ->andReturn(new SassString('replacement'));
        $registry->registerModule($replacement);

        expect($registry->resolveBuiltinFunctionBinding('is-unitless', 'math')?->name)
            ->toBe('is_unitless')
            ->and($registry->resolveBuiltinFunctionBinding('div', 'math'))->toBeNull()
            ->and($registry->tryCall('math.is-unitless', new ResolvedCallArguments([], [])))
            ->toEqual(new SassString('replacement'));
    });

    it(
        'separates global callable names from module functions and other global aliases',
        function () {
            $registry = new FunctionRegistry();
            $global   = $registry->resolveBuiltinFunctionBinding('round');
            $module   = $registry->resolveBuiltinFunctionBinding('round', 'math');
            $fade     = $registry->resolveBuiltinFunctionBinding('fade_in');

            expect($global)->toBeInstanceOf(BuiltinFunctionBinding::class)
                ->and($module)->toBeInstanceOf(BuiltinFunctionBinding::class)
                ->and($fade)->toBeInstanceOf(BuiltinFunctionBinding::class);

            /** @var BuiltinFunctionBinding $global */
            /** @var BuiltinFunctionBinding $module */
            /** @var BuiltinFunctionBinding $fade */
            expect($global)->not->toBe($module)
                ->and($global->globalName)->toBe('round')
                ->and($module->globalName)->toBeNull()
                ->and($global->name)->toBe($module->name)
                ->and($fade)->toBe($registry->resolveBuiltinFunctionBinding('fade-in'))
                ->and($fade)->not->toBe($registry->resolveBuiltinFunctionBinding('opacify'))
                ->and($registry->resolveBuiltinFunctionBinding('fade_in', 'color'))->toBeNull()
                ->and($fade->globalName)->toBe('fade-in');
        },
    );

    it('keeps canonical bindings when compilation aliases change', function () {
        $outer = new BuiltinModuleBindings();
        $outer->aliases['tools'] = 'string';

        $registry = new FunctionRegistry(moduleBindings: $outer);
        $original = $registry->resolveBuiltinFunctionBinding('index', 'tools');

        $inner = new BuiltinModuleBindings();
        $inner->aliases['tools'] = 'list';

        $registry->bindModules($inner);

        $replacement = $registry->resolveBuiltinFunctionBinding('index', 'tools');

        expect($original)->toBeInstanceOf(BuiltinFunctionBinding::class)
            ->and($replacement)->toBeInstanceOf(BuiltinFunctionBinding::class)
            ->and($original)->not->toBe($replacement)
            ->and($original)->toBe($registry->resolveBuiltinFunctionBinding('index', 'string'));

        $registry->bindModules($outer);

        expect($registry->resolveBuiltinFunctionBinding('index', 'tools'))->toBe($original);
    });

    it(
        'retires only bindings of a replaced module and preserves the same module instance',
        function () {
            $registry = new FunctionRegistry([$this->testModule]);
            $original = $registry->resolveBuiltinFunctionBinding('echo', 'test');
            $other    = $registry->resolveBuiltinFunctionBinding('round', 'math');

            $registry->registerModule($this->testModule);

            expect($registry->resolveBuiltinFunctionBinding('echo', 'test'))->toBe($original);

            $registry->registerModule(clone $this->testModule);

            expect($registry->resolveBuiltinFunctionBinding('echo', 'test'))->not->toBe(
                $original,
            )
                ->and($registry->resolveBuiltinFunctionBinding('round', 'math'))->toBe($other);
        },
    );

    it('resolves star bindings and rejects missing functions or modules', function () {
        $registry = new FunctionRegistry();
        $registry->registerUse('sass:math', '*');

        $star = $registry->resolveBuiltinFunctionBinding('div');

        expect($star)->toBeInstanceOf(BuiltinFunctionBinding::class)
            ->and($star)->toBe($registry->resolveBuiltinFunctionBinding('div', 'math'))
            ->and($registry->hasFunction('div'))->toBeTrue()
            ->and($registry->resolveBuiltinFunctionBinding('unknown', 'math'))->toBeNull()
            ->and($registry->resolveBuiltinFunctionBinding('round', 'unknown'))->toBeNull()
            ->and($registry->resolveBuiltinFunctionBinding('unknown'))->toBeNull()
            ->and($registry->hasFunction('unknown'))->toBeFalse();
    });

    it(
        'selects the imported callable without global deprecation and restores its global binding',
        function () {
            $registry = new FunctionRegistry();
            $global   = $registry->resolveBuiltinFunctionBinding('round');

            $registry->registerUse('sass:math', '*');

            $warnings = [];

            $context = new BuiltinCallContext(
                registry: $registry,
                logWarning: function (string $message) use (&$warnings): void {
                    $warnings[] = $message;
                },
            );

            $value = $registry->tryCall(
                'round',
                new ResolvedCallArguments([new SassNumber(1.2)], []),
                $context,
            );

            expect($value)->toEqual(new SassNumber(1.0))
                ->and($warnings)->toBe([])
                ->and($registry->resolveBuiltinFunctionBinding('round'))->toBe(
                    $registry->resolveBuiltinFunctionBinding('round', 'math'),
                )
                ->and($registry->resolveBuiltinFunctionBinding('round'))->not->toBe($global);

            $registry->bindModules(new BuiltinModuleBindings());

            expect($registry->resolveBuiltinFunctionBinding('round'))->toBe($global);
        },
    );
});
