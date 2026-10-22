<?php

declare(strict_types=1);

use Bugo\SCSS\Builtins\FunctionRegistry;
use Bugo\SCSS\Builtins\ModuleInterface;
use Bugo\SCSS\Exceptions\MissingFunctionArgumentsException;
use Bugo\SCSS\Exceptions\UnsupportedColorSpaceException;
use Bugo\SCSS\Nodes\AstNode;
use Bugo\SCSS\Nodes\BooleanNode;
use Bugo\SCSS\Nodes\ColorNode;
use Bugo\SCSS\Nodes\FunctionNode;
use Bugo\SCSS\Nodes\ListNode;
use Bugo\SCSS\Nodes\MapNode;
use Bugo\SCSS\Nodes\MapPair;
use Bugo\SCSS\Nodes\NamedArgumentNode;
use Bugo\SCSS\Nodes\NumberNode;
use Bugo\SCSS\Nodes\StringNode;
use Bugo\SCSS\Runtime\BuiltinCallContext;
use Bugo\SCSS\Runtime\BuiltinFunctionBinding;
use Bugo\SCSS\Runtime\ColorFunctionValue;
use Bugo\SCSS\States\BuiltinModuleBindings;

describe('BuiltinFunctionRegistry', function () {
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

            public function call(string $name, array $positional, array $named, ?BuiltinCallContext $context = null): AstNode
            {
                if ($name === 'echo') {
                    return $positional[0] ?? new StringNode('empty');
                }

                if ($name === 'named') {
                    return $named['value'] ?? new StringNode('missing');
                }

                return new StringNode('unknown');
            }
        };
    });

    it('resolves global aliases from default list module', function () {
        $registry = new FunctionRegistry();

        $result = $registry->tryCall('length', [new ListNode([new NumberNode(1), new NumberNode(2)])]);

        /** @var NumberNode $result */
        expect($result)->toBeInstanceOf(NumberNode::class)
            ->and($result->value)->toBe(2);
    });

    it('uses namespaced display name in list module argument errors', function () {
        $registry = new FunctionRegistry();
        $registry->registerUse('sass:list', null);

        expect(fn() => $registry->tryCall('list.nth', [new ListNode([new NumberNode(1)])]))
            ->toThrow(MissingFunctionArgumentsException::class, 'list.nth() expects list and index arguments.');
    });

    it('resolves namespaced calls after @use registration', function () {
        $registry = new FunctionRegistry([$this->testModule]);
        $registry->registerUse('sass:test', null);

        $result = $registry->tryCall('test.echo', [new StringNode('ok')]);

        /** @var StringNode $result */
        expect($result)->toBeInstanceOf(StringNode::class)
            ->and($result->value)->toBe('ok');
    });

    it('supports custom global aliases via registered modules', function () {
        $registry = new FunctionRegistry([$this->testModule]);

        $result = $registry->tryCall('echo-test', [new StringNode('value')]);

        /** @var StringNode $result */
        expect($result)->toBeInstanceOf(StringNode::class)
            ->and($result->value)->toBe('value');
    });

    it('splits named arguments for module calls', function () {
        $registry = new FunctionRegistry([$this->testModule]);
        $registry->registerUse('sass:test', null);

        $result = $registry->tryCall('test.named', [new NamedArgumentNode('value', new StringNode('named-value'))]);

        /** @var StringNode $result */
        expect($result)->toBeInstanceOf(StringNode::class)
            ->and($result->value)->toBe('named-value');
    });

    it('resolves namespaced calls for default sass:map module', function () {
        $registry = new FunctionRegistry();
        $registry->registerUse('sass:map', null);

        $map = new MapNode([
            new MapPair(new StringNode('nested'), new MapNode([
                new MapPair(new StringNode('k'), new NumberNode(10)),
            ])),
        ]);

        $result = $registry->tryCall('map.get', [$map, new StringNode('nested'), new StringNode('k')]);

        /** @var NumberNode $result */
        expect($result)->toBeInstanceOf(NumberNode::class)
            ->and($result->value)->toBe(10);
    });

    it('uses global display name with map module suffix in argument errors', function () {
        $registry = new FunctionRegistry();

        expect(fn() => $registry->tryCall('map-get', [new MapNode([])]))
            ->toThrow(MissingFunctionArgumentsException::class, 'map-get() (map module) expects map and key arguments.');
    });

    it('resolves global aliases for default sass:string module', function () {
        $registry = new FunctionRegistry();

        $result = $registry->tryCall('str-length', [new StringNode('hello')]);

        /** @var NumberNode $result */
        expect($result)->toBeInstanceOf(NumberNode::class)
            ->and($result->value)->toBe(5);
    });

    it('uses global display name with string module suffix in argument errors', function () {
        $registry = new FunctionRegistry();

        expect(fn() => $registry->tryCall('str-insert', [new StringNode('abc')]))
            ->toThrow(MissingFunctionArgumentsException::class, 'str-insert() (string module) expects required argument.');
    });

    it('resolves namespaced calls for default sass:selector module', function () {
        $registry = new FunctionRegistry();
        $registry->registerUse('sass:selector', null);

        $result = $registry->tryCall('selector.append', [new StringNode('.button'), new StringNode('.primary')]);

        /** @var ListNode $result */
        expect($result)->toBeInstanceOf(ListNode::class)
            ->and($result->separator)->toBe('comma')
            ->and($result->items)->toHaveCount(1)
            ->and($result->items[0])->toBeInstanceOf(ListNode::class)
            ->and($result->items[0]->items[0]->value)->toBe('.button.primary');
    });

    it('uses global display name with selector module suffix in argument errors', function () {
        $registry = new FunctionRegistry();

        expect(fn() => $registry->tryCall('selector-parse', []))
            ->toThrow(MissingFunctionArgumentsException::class, 'selector-parse() (selector module) expects a string selector argument.');
    });

    it('resolves global aliases for default sass:meta module', function () {
        $registry = new FunctionRegistry();

        $result = $registry->tryCall('type-of', [new MapNode([])]);

        /** @var StringNode $result */
        expect($result)->toBeInstanceOf(StringNode::class)
            ->and($result->value)->toBe('map');
    });

    it('uses global display name with meta module suffix in argument errors', function () {
        $registry = new FunctionRegistry();

        expect(fn() => $registry->tryCall('inspect', []))
            ->toThrow(MissingFunctionArgumentsException::class, 'inspect() (meta module) expects a value argument.');
    });

    it('resolves namespaced calls for default sass:math module', function () {
        $registry = new FunctionRegistry();
        $registry->registerUse('sass:math', null);

        $result = $registry->tryCall('math.pow', [new NumberNode(2), new NumberNode(3)]);

        /** @var NumberNode $result */
        expect($result)->toBeInstanceOf(NumberNode::class)
            ->and($result->value)->toBe(8.0);
    });

    it('uses global display name with math module suffix in argument errors', function () {
        $registry = new FunctionRegistry();

        expect(fn() => $registry->tryCall('percentage', [new NumberNode(10, 'px')]))
            ->toThrow(MissingFunctionArgumentsException::class, 'percentage() (math module) expects a unitless number.');
    });

    it('falls back to css function for global min with incompatible units', function () {
        $registry = new FunctionRegistry();

        $result = $registry->tryCall('min', [new NumberNode(10, 'px'), new NumberNode(2, 'vw')]);

        expect($result)->toBeNull();
    });

    it('keeps namespaced math.min strict for incompatible units', function () {
        $registry = new FunctionRegistry();
        $registry->registerUse('sass:math', null);

        expect(fn() => $registry->tryCall('math.min', [new NumberNode(10, 'px'), new NumberNode(2, 'vw')]))
            ->toThrow(RuntimeException::class);
    });

    it('resolves namespaced calls for default sass:color module', function () {
        $registry = new FunctionRegistry();
        $registry->registerUse('sass:color', null);

        $result = $registry->tryCall('color.mix', [new ColorNode('#000000'), new ColorNode('#ffffff'), new NumberNode(50, '%')]);

        /** @var FunctionNode $result */
        expect($result)->toBeInstanceOf(FunctionNode::class)
            ->and($result->name)->toBe('rgb')
            ->and($result->arguments[0]->value)->toBe(50.0)
            ->and($result->arguments[0]->unit)->toBe('%');
    });

    it('uses namespaced display name in color module argument errors', function () {
        $registry = new FunctionRegistry();
        $registry->registerUse('sass:color', null);

        expect(fn() => $registry->tryCall('color.mix', [new ColorNode('#000000')]))
            ->toThrow(MissingFunctionArgumentsException::class, "color.mix() expects required argument 'color'.");
    });

    it('resolves global aliases for default sass:color module', function () {
        $registry = new FunctionRegistry();

        $result = $registry->tryCall('lighten', [new ColorNode('#000000'), new NumberNode(20, '%')]);

        expect($result)->toBeInstanceOf(ColorFunctionValue::class);
        /** @var ColorFunctionValue $result */
        expect($result->originColorSpace)->toBe('rgb')
            ->and($result->originChannels)->toBe([51.0, 51.0, 51.0])
            ->and($result->literalRepresentation)->toBe('#333333');
    });

    it('uses global display name with color module suffix in argument errors', function () {
        $registry = new FunctionRegistry();

        expect(fn() => $registry->tryCall('mix', [new ColorNode('#000000')]))
            ->toThrow(MissingFunctionArgumentsException::class, "mix() (color module) expects required argument 'color'.");
    });

    it('uses namespaced display name in unsupported color space errors', function () {
        $registry = new FunctionRegistry();
        $registry->registerUse('sass:color', null);

        expect(fn() => $registry->tryCall('color.to-space', [new ColorNode('#336699'), new StringNode('foo')]))
            ->toThrow(UnsupportedColorSpaceException::class, "Unsupported color space 'foo' in color.to-space().");
    });

    it('uses global display name with color module suffix in unsupported color space errors', function () {
        $registry = new FunctionRegistry();

        expect(fn() => $registry->tryCall('color', [new ListNode([
            new StringNode('foo'),
            new NumberNode(0),
            new NumberNode(0),
            new NumberNode(0),
        ], 'space')]))->toThrow(UnsupportedColorSpaceException::class, "Unsupported color space 'foo' in color() (color module).");
    });

    it('handles non-finite alpha by emitting a css function', function () {
        $registry = new FunctionRegistry();

        $result = $registry->tryCall('rgba', [new ColorNode('#ff0000'), new NumberNode(NAN)]);

        expect($result)->toBeInstanceOf(AstNode::class);
    });

    it('does not resolve deprecated namespaced sass:color legacy functions', function () {
        $registry = new FunctionRegistry();
        $registry->registerUse('sass:color', null);

        $result = $registry->tryCall('color.saturate', [new ColorNode('#336699'), new NumberNode(20, '%')]);

        expect($result)->toBeNull();
    });

    it('falls back to css function for global saturate filter-like call', function () {
        $registry = new FunctionRegistry();

        $result = $registry->tryCall('saturate', [new NumberNode(119, '%')]);

        expect($result)->toBeNull();
    });

    it('returns null for unknown modules or functions', function () {
        $registry = new FunctionRegistry();

        expect($registry->tryCall('unknown.fn', []))->toBeNull()
            ->and($registry->tryCall('unknown-global', []))->toBeNull();
    });

    it('ignores non-sass and unknown sass @use registrations', function () {
        $registry = new FunctionRegistry([$this->testModule]);

        $registry->registerUse('test', 'test');
        $registry->registerUse('sass:unknown', 'unknown');

        expect($registry->isBuiltinAlias('test'))->toBeFalse()
            ->and($registry->resolveModuleAlias('test'))->toBeNull()
            ->and($registry->isBuiltinAlias('unknown'))->toBeFalse()
            ->and($registry->resolveModuleAlias('unknown'))->toBeNull()
            ->and($registry->tryCall('test.echo', [new StringNode('ok')]))->toBeNull()
            ->and($registry->tryCall('unknown.echo', [new StringNode('ok')]))->toBeNull();
    });

    it('returns false for missing functions in a resolved module alias', function () {
        $registry = new FunctionRegistry();
        $registry->registerUse('sass:math', null);

        expect($registry->hasFunction('missing-fn', 'math'))->toBeFalse();
    });

    it('isolates registered aliases when binding another compilation', function () {
        $registry = new FunctionRegistry([$this->testModule]);
        $registry->registerUse('sass:test', null);

        expect($registry->tryCall('test.echo', [new StringNode('ok')]))->toBeInstanceOf(StringNode::class);

        $registry->bindModules(new BuiltinModuleBindings());

        expect($registry->tryCall('test.echo', [new StringNode('ok')]))->toBeNull();
    });

    it('preserves registered modules while switching alias and star bindings', function () {
        $outer = new BuiltinModuleBindings();

        $registry = new FunctionRegistry([$this->testModule], $outer);
        $registry->registerUse('sass:test', 'custom');
        $registry->registerUse('sass:test', '*');

        $inner = new BuiltinModuleBindings();

        $registry->bindModules($inner);

        expect($registry->tryCall('custom.echo', [new StringNode('outer')]))->toBeNull()
            ->and($registry->tryCall('named', []))->toBeNull()
            ->and($registry->tryCall('echo-test', [new StringNode('global')]))->toEqual(new StringNode('global'));

        $registry->registerUse('sass:test', 'inner');

        expect($registry->tryCall('inner.echo', [new StringNode('inner')]))->toEqual(new StringNode('inner'));

        $registry->bindModules($outer);

        expect($registry->tryCall('custom.echo', [new StringNode('restored')]))->toEqual(new StringNode('restored'))
            ->and($registry->tryCall('named', []))->toEqual(new StringNode('missing'))
            ->and($registry->tryCall('inner.echo', []))->toBeNull();
    });

    it('returns null when forwarding to an unknown module or function', function () {
        $registry = new FunctionRegistry();

        expect($registry->tryCallForwardedBuiltin('unknown', 'abs', []))->toBeNull()
            ->and($registry->tryCallForwardedBuiltin('math', 'unknown', []))->toBeNull();
    });

    it('resolves forwarded builtin calls with normalized function names', function () {
        $registry = new FunctionRegistry();

        $result = $registry->tryCallForwardedBuiltin('math', 'is_unitless', [new NumberNode(3)]);

        /** @var BooleanNode $result */
        expect($result)->toBeInstanceOf(BooleanNode::class)
            ->and($result->value)->toBeTrue();
    });

    it('returns null when a forwarded builtin defers to a css function', function () {
        $registry = new FunctionRegistry();

        expect($registry->tryCallForwardedBuiltin('math', 'abs', [new StringNode('pi', true)]))->toBeNull();
    });

    it('resolves star-registered module functions that are not global aliases', function () {
        $registry = new FunctionRegistry();
        $registry->registerUse('sass:math', '*');

        $result = $registry->tryCall('div', [new NumberNode(10), new NumberNode(2)]);

        /** @var NumberNode $result */
        expect($result)->toBeInstanceOf(NumberNode::class)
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
            ->and($binding)->toBe($registry->resolveBuiltinFunctionBinding('is-unitless', 'math'))
            ->and($binding->module)->toBe('math')
            ->and($binding->name)->toBe('is-unitless')
            ->and($binding->globalName)->toBeNull();
    });

    it('separates global callable names from module functions and other global aliases', function () {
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
            ->and($fade->globalName)->toBe('fade-in');
    });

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

    it('retires only bindings of a replaced module and preserves the same module instance', function () {
        $registry = new FunctionRegistry([$this->testModule]);
        $original = $registry->resolveBuiltinFunctionBinding('echo', 'test');
        $other    = $registry->resolveBuiltinFunctionBinding('round', 'math');

        $registry->registerModule($this->testModule);

        expect($registry->resolveBuiltinFunctionBinding('echo', 'test'))->toBe($original);

        $registry->registerModule(clone $this->testModule);

        expect($registry->resolveBuiltinFunctionBinding('echo', 'test'))->not->toBe($original)
            ->and($registry->resolveBuiltinFunctionBinding('round', 'math'))->toBe($other);
    });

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

    it('selects the imported callable without global deprecation and restores its global binding', function () {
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

        $value = $registry->tryCall('round', [new NumberNode(1.2)], $context);

        expect($value)->toEqual(new NumberNode(1.0))
            ->and($warnings)->toBe([])
            ->and($registry->resolveBuiltinFunctionBinding('round'))->toBe($registry->resolveBuiltinFunctionBinding('round', 'math'))
            ->and($registry->resolveBuiltinFunctionBinding('round'))->not->toBe($global);

        $registry->bindModules(new BuiltinModuleBindings());

        expect($registry->resolveBuiltinFunctionBinding('round'))->toBe($global);
    });
});
