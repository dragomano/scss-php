<?php

declare(strict_types=1);

use Bugo\SCSS\Builtins\AbstractModule;
use Bugo\SCSS\Nodes\AstNode;
use Bugo\SCSS\Nodes\StringNode;
use Bugo\SCSS\Runtime\BuiltinCallContext;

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

            public function call(string $name, array $positional, array $named, ?BuiltinCallContext $context = null): AstNode
            {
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
                                new BuiltinCallContext(builtinDisplayName: 'inner.probe', rawArguments: [new StringNode('inner')]),
                            );
                        } catch (RuntimeException) {
                        }
                    }

                    $argument = $this->activeBuiltinContext?->rawArguments[0] ?? null;

                    return new StringNode($this->builtinCallReference($name) . ':' . ($argument instanceof StringNode ? $argument->value : 'none'));
                } finally {
                    $this->endBuiltinCall($previous);
                }
            }
        };
    });

    it('restores the complete outer context after nested calls', function (string $name) {
        $context = new BuiltinCallContext(builtinDisplayName: 'OUTER.probe', rawArguments: [new StringNode('outer')]);

        expect($this->module->call($name, [], [], $context))->toEqual(new StringNode('outer.probe():outer'))
            ->and($this->module->call('inspect', [], []))->toEqual(new StringNode('inspect() (probe module):none'));
    })->with(['outer', 'outer-failure']);

    it('clears a failing outer call and supplies a missing display name', function () {
        expect(fn() => $this->module->call('throw', [], [], new BuiltinCallContext(builtinDisplayName: 'failed.probe')))
            ->toThrow(RuntimeException::class, 'nested builtin failure');

        expect($this->module->call('inspect', [], [], new BuiltinCallContext(rawArguments: [new StringNode('next')])))
            ->toEqual(new StringNode('inspect() (probe module):next'));
    });
});
