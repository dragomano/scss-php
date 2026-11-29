<?php

declare(strict_types=1);

use Bugo\SCSS\Builtins\AbstractModule;
use Bugo\SCSS\Nodes\BooleanNode;
use Bugo\SCSS\Nodes\FunctionNode;
use Bugo\SCSS\Nodes\NamedArgumentNode;
use Bugo\SCSS\Nodes\NullNode;
use Bugo\SCSS\Nodes\NumberNode;
use Bugo\SCSS\Nodes\StringNode;
use Bugo\SCSS\Nodes\VariableReferenceNode;
use Bugo\SCSS\Runtime\BuiltinCallContext;
use Bugo\SCSS\Values\SassString;
use Bugo\SCSS\Values\SassValue;

describe('Builtin call isolation', function () {
    beforeEach(function () {
        $this->module = new class extends AbstractModule {
            public function getName(): string
            {
                return 'probe';
            }

            public function getFunctions(): array
            {
                return ['outer', 'outer-failure', 'inner', 'throw', 'inspect'];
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
                $previous = $this->beginBuiltinCall($name, $context);

                try {
                    if ($name === 'throw') {
                        throw new RuntimeException('nested builtin failure');
                    }

                    if ($name === 'outer' || $name === 'outer-failure') {
                        try {
                            $this->call(
                                $name === 'outer' ? 'inner' : 'throw',
                                [],
                                [],
                                new BuiltinCallContext(
                                    builtinDisplayName: 'inner.probe',
                                    rawArguments: [new StringNode('inner')],
                                ),
                            );
                        } catch (RuntimeException) {
                        }
                    }

                    $argument = $this->activeBuiltinContext?->rawArguments[0] ?? null;

                    return new SassString($this->builtinCallReference($name)
                        . ':'
                        . ($argument instanceof StringNode ? $argument->value : 'none'));
                } finally {
                    $this->endBuiltinCall($previous);
                }
            }
        };
    });

    it('restores the complete outer context after nested calls', function (string $name) {
        $context = new BuiltinCallContext(builtinDisplayName: 'OUTER.probe', rawArguments: [
            new StringNode('outer'),
        ]);

        expect($this->module->call($name, [], [], $context))->toEqual(
            new SassString('outer.probe():outer'),
        )
            ->and($this->module->call('inspect', [], []))->toEqual(
                new SassString('inspect() (probe module):none'),
            );
    })->with(['outer', 'outer-failure']);

    it('clears a failing outer call and supplies a missing display name', function () {
        expect(fn() => $this->module->call(
            'throw',
            [],
            [],
            new BuiltinCallContext(builtinDisplayName: 'failed.probe'),
        ), )
            ->toThrow(RuntimeException::class, 'nested builtin failure');

        expect($this->module->call(
            'inspect',
            [],
            [],
            new BuiltinCallContext(rawArguments: [
                new StringNode('next'),
            ]),
        ), )
            ->toEqual(new SassString('inspect() (probe module):next'));
    });
});

describe('Builtin raw diagnostic arguments', function () {
    it('distinguishes unavailable arguments from an explicitly empty call', function () {
        expect((new BuiltinCallContext())->rawPositionalArguments())->toBeNull()
            ->and((new BuiltinCallContext(rawArguments: []))->rawPositionalArguments())->toBe(
                [],
            );
    });

    it(
        'preserves positional syntax identity and order without changing the raw input',
        function () {
            $first = new FunctionNode('opaque', [new VariableReferenceNode('unresolved')]);
            $last  = new NullNode();
            $false = new BooleanNode(false);
            $zero  = new NumberNode(0);

            $arguments = [
                8  => $first,
                2  => new NamedArgumentNode('keyword', new StringNode('payload')),
                41 => $last,
                4  => $false,
                9  => $zero,
            ];

            $context  = new BuiltinCallContext(rawArguments: $arguments);
            $expected = [$first, $last, $false, $zero];

            expect($context->rawPositionalArguments())->toBe($expected)
                ->and($context->rawArguments)->toBe($arguments)
                ->and(
                    $context->withBuiltinDisplayName('map.get')->rawPositionalArguments(),
                )->toBe(
                    $expected,
                );
        },
    );

    it(
        'keeps a keyword-only raw call explicitly empty after changing its display name',
        function () {
            $context = new BuiltinCallContext(rawArguments: [
                new NamedArgumentNode('keyword', new FunctionNode('unresolved')),
            ]);

            expect($context->rawPositionalArguments())->toBe([])
                ->and(
                    $context->withBuiltinDisplayName(
                        'selector.append',
                    )->rawPositionalArguments(),
                )->toBe(
                    [],
                );
        },
    );
});

describe('Builtin call classification', function () {
    it('classifies display names without changing the original context', function () {
        $global = new BuiltinCallContext(builtinDisplayName: 'ABS');
        $qualified = $global->withBuiltinDisplayName('math.abs');

        expect($global->isGlobalBuiltinCall())->toBeTrue()
            ->and($qualified->isGlobalBuiltinCall())->toBeFalse()
            ->and($global->builtinDisplayName)->toBe('ABS')
            ->and((new BuiltinCallContext())->isGlobalBuiltinCall())->toBeTrue()
            ->and(
                (new BuiltinCallContext(builtinDisplayName: ''))->isGlobalBuiltinCall(),
            )->toBeTrue();
    });
});

describe('Builtin deprecation warnings', function () {
    it('formats the supplied name and suggestion policy through the copied callback', function (
        bool $multipleSuggestions,
        string $label,
    ) {
        $messages = [];
        $context = new BuiltinCallContext(logWarning: function (string $message) use (
            &$messages
        ): void {
            $messages[] = $message;
        });

        $context->withBuiltinDisplayName('other.function')->warnAboutDeprecatedBuiltinFunction(
            'Str-InDex',
            'string.index($string, $substring)',
            $multipleSuggestions,
        );

        expect($messages)->toBe([
            'str-index() is deprecated. ' . $label . ': string.index($string, $substring)',
        ]);
    })->with([
        'single suggestion' => [false, 'Suggestion'],
        'multiple suggestions' => [true, 'Suggestions'],
    ]);

    it('allows warnings without a callback', function () {
        $context = new BuiltinCallContext();

        expect(fn() => $context->warnAboutDeprecatedBuiltinFunction('index', 'string.index()'))
            ->not->toThrow(Throwable::class);
    });

    it('propagates callback failures and remains usable afterward', function () {
        $fail = true;
        $messages = [];
        $context = new BuiltinCallContext(logWarning: function (string $message) use (
            &$fail,
            &$messages
        ): void {
            if ($fail) {
                throw new RuntimeException('warning callback failed');
            }

            $messages[] = $message;
        });

        expect(fn() => $context->warnAboutDeprecatedBuiltinFunction('index', 'string.index()'))
            ->toThrow(RuntimeException::class, 'warning callback failed');

        $fail = false;
        $context->warnAboutDeprecatedBuiltinFunction('index', 'string.index()');

        expect($messages)->toBe(['index() is deprecated. Suggestion: string.index()']);
    });
});
