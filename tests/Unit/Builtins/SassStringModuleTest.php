<?php

declare(strict_types=1);

use Bugo\SCSS\Builtins\SassStringModule;
use Bugo\SCSS\Exceptions\BuiltinArgumentException;
use Bugo\SCSS\Exceptions\MissingFunctionArgumentsException;
use Bugo\SCSS\Exceptions\UnknownParameterException;
use Bugo\SCSS\Exceptions\UnknownSassFunctionException;
use Bugo\SCSS\Nodes\ColorNode;
use Bugo\SCSS\Nodes\FunctionNode;
use Bugo\SCSS\Nodes\ListNode;
use Bugo\SCSS\Nodes\NamedArgumentNode;
use Bugo\SCSS\Nodes\NumberNode;
use Bugo\SCSS\Nodes\StringNode;
use Bugo\SCSS\Runtime\BuiltinCallContext;
use Bugo\SCSS\Values\SassList;
use Bugo\SCSS\Values\SassNull;
use Bugo\SCSS\Values\SassNumber;
use Bugo\SCSS\Values\SassString;

describe('SassStringModule', function () {
    beforeEach(function () {
        $this->module = new SassStringModule();
    });

    it('exposes metadata', function () {
        expect($this->module->getName())->toBe('string')
            ->and($this->module->getFunctions())->toBe([
                'index',
                'insert',
                'length',
                'quote',
                'slice',
                'split',
                'to-lower-case',
                'to-upper-case',
                'unique-id',
                'unquote',
            ])
            ->and($this->module->getGlobalAliases())->toBe([
                'quote'         => 'quote',
                'to-lower-case' => 'to-lower-case',
                'to-upper-case' => 'to-upper-case',
                'unique-id'     => 'unique-id',
                'unquote'       => 'unquote',
                'str-index'     => 'index',
                'str-insert'    => 'insert',
                'str-length'    => 'length',
                'str-slice'     => 'slice',
            ]);
    });

    it('rejects calls to unexported methods after validating named arguments', function () {
        $value = new SassString('example');

        expect(fn() => $this->module->call('describeValue', [$value], []))
            ->toThrow(
                UnknownSassFunctionException::class,
                "Unknown sass:string function 'describeValue'.",
            )
            ->and(fn() => $this->module->call('describeValue', [], ['value' => $value]))
            ->toThrow(UnknownParameterException::class, 'No parameter named $value.');
    });

    it('evaluates index', function () {
        $result = $this->module->call(
            'index',
            [new SassString('hello'), new SassString('ll')],
            [],
        );

        expect($result->value)->toBe(3);
    });

    it(
        'returns position one for an empty substring and counts unicode characters in index',
        function () {
            $empty     = $this->module->call(
                'index',
                [new SassString('abc'), new SassString('')],
                [],
            );
            $bothEmpty = $this->module->call(
                'index',
                [new SassString(''), new SassString('')],
                [],
            );
            $unicode   = $this->module->call(
                'index',
                [new SassString('aéb'), new SassString('é')],
                [],
            );
            $missing   = $this->module->call(
                'index',
                [new SassString('abc'), new SassString('z')],
                [],
            );

            expect($empty->value)->toBe(1)
                ->and($bothEmpty->value)->toBe(1)
                ->and($unicode->value)->toBe(2)
                ->and($missing)->toBeInstanceOf(SassNull::class);
        },
    );

    it('evaluates insert', function () {
        $result = $this->module->call(
            'insert',
            [new SassString('abcd'), new SassString('X'), new SassNumber(3)],
            [],
        );

        expect($result->value)->toBe('abXcd');
    });

    it('clamps insert offsets to the string boundaries', function () {
        $beforeStart = $this->module->call(
            'insert',
            [new SassString('abcd'), new SassString('X'), new SassNumber(-10)],
            [],
        );
        $afterEnd    = $this->module->call(
            'insert',
            [new SassString('abcd'), new SassString('X'), new SassNumber(99)],
            [],
        );

        expect($beforeStart->value)->toBe('Xabcd')
            ->and($afterEnd->value)->toBe('abcdX');
    });

    it('evaluates length', function () {
        $result = $this->module->call(
            'length',
            [new SassString('hello')],
            [],
        );

        expect($result->value)->toBe(5);
    });

    it('evaluates quote', function () {
        $result = $this->module->call(
            'quote',
            [new SassString('x')],
            [],
        );

        expect($result->value)->toBe('x')
            ->and($result->quoted)->toBeTrue();
    });

    it('evaluates slice', function () {
        $result = $this->module->call(
            'slice',
            [new SassString('abcdef'), new SassNumber(2), new SassNumber(4)],
            [],
        );

        expect($result->value)->toBe('bcd');
    });

    it('clamps slice bounds and returns empty strings for inverted ranges', function () {
        $startBeforeBeginning = $this->module->call(
            'slice',
            [new SassString('abcdef'), new SassNumber(-99), new SassNumber(2)],
            [],
        );
        $endBeforeBeginning   = $this->module->call(
            'slice',
            [new SassString('abcdef'), new SassNumber(2), new SassNumber(-99)],
            [],
        );
        $inverted             = $this->module->call(
            'slice',
            [new SassString('abcdef', true), new SassNumber(4), new SassNumber(2)],
            [],
        );

        expect($startBeforeBeginning->value)->toBe('ab')
            ->and($endBeforeBeginning->value)->toBe('')
            ->and($inverted->value)->toBe('')
            ->and($inverted->quoted)->toBeTrue();
    });

    it('evaluates split', function () {
        $result = $this->module->call(
            'split',
            [new SassString('a-b-c'), new SassString('-')],
            [],
        );

        expect($result)->toBeInstanceOf(SassList::class)
            ->and($result->separator)->toBe('comma')
            ->and(count($result->items))->toBe(3);
    });

    it('validates split limits and keeps empty input as an empty bracketed list', function () {
        $empty = $this->module->call(
            'split',
            [new SassString('', true), new SassString('-')],
            [],
        );

        expect(fn() => $this->module->call('split', [
            new SassString('a-b'),
            new SassString('-'),
        ], ['limit' => new SassString('two')]))
            ->toThrow(MissingFunctionArgumentsException::class, 'expects an integer argument')
            ->and(fn() => $this->module->call('split', [
                new SassString('a-b'),
                new SassString('-'),
                new SassNumber(0),
            ], []))
            ->toThrow(BuiltinArgumentException::class)
            ->and($empty)->toBeInstanceOf(SassList::class)
            ->and($empty->bracketed)->toBeTrue()
            ->and($empty->items)->toBe([]);
    });

    it('evaluates to-lower-case', function () {
        $result = $this->module->call(
            'to-lower-case',
            [new SassString('AB')],
            [],
        );

        expect($result->value)->toBe('ab');
    });

    it('evaluates to-upper-case', function () {
        $result = $this->module->call(
            'to-upper-case',
            [new SassString('ab')],
            [],
        );

        expect($result->value)->toBe('AB');
    });

    it('evaluates unique-id with a separate sequence for each module instance', function () {
        $first   = $this->module->call('unique-id', [], []);
        $second  = $this->module->call('unique-id', [], []);
        $another = (new SassStringModule())->call('unique-id', [], []);

        expect($first)->toBeInstanceOf(SassString::class)
            ->and($second)->toBeInstanceOf(SassString::class)
            ->and($first->value)->not->toBe($second->value)
            ->and($another)->toEqual($first);
    });

    it('evaluates unquote', function () {
        $result = $this->module->call(
            'unquote',
            [new SassString('"x"', true)],
            [],
        );

        expect($result->value)->toBe('"x"')
            ->and($result->quoted)->toBeFalse();
    });

    it(
        'accepts numbers where string coercion is supported and rejects other value types',
        function () {
            $length = $this->module->call(
                'length',
                [new SassNumber(12, 'px')],
                [],
            );

            expect($length->value)->toBe(4)
                ->and(fn() => $this->module->call('length', [new SassList([])], []))
                ->toThrow(
                    MissingFunctionArgumentsException::class,
                    'expects a string argument',
                );
        },
    );

    it('requires integer indexes for insert and slice', function () {
        expect(fn() => $this->module->call('insert', [
            new SassString('abcd'),
            new SassString('X'),
            new SassString('3'),
        ], []))
            ->toThrow(MissingFunctionArgumentsException::class, 'expects an integer argument')
            ->and(fn() => $this->module->call('slice', [
                new SassString('abcd'),
                new SassNumber(1.5),
            ], []))
            ->toThrow(MissingFunctionArgumentsException::class, 'expects an integer argument');
    });

    it(
        'describes list color and unsupported raw arguments in deprecated global suggestions',
        function () {
            $warnings = [];
            $context  = new BuiltinCallContext(
                logWarning: static function (string $message) use (&$warnings): void {
                    $warnings[] = $message;
                },
                builtinDisplayName: 'str-length',
                rawArguments: [
                    new ListNode([new StringNode('a'), new NumberNode(2)], 'space'),
                    new ColorNode('#112233'),
                    new FunctionNode('noop'),
                ],
            );

            $this->module->call(
                'length',
                [new SassString('hello')],
                [],
                $context,
            );

            expect($warnings)->toHaveCount(1)
                ->and($warnings[0])->toContain('string.length(a 2, #112233, )');
        },
    );

    it('describes bracketed list raw arguments in deprecated global suggestions', function () {
        $warnings = [];
        $context  = new BuiltinCallContext(
            logWarning: static function (string $message) use (&$warnings): void {
                $warnings[] = $message;
            },
            builtinDisplayName: 'str-length',
            rawArguments: [
                new ListNode(
                    [new StringNode('a'), new StringNode('b')],
                    'comma',
                    true,
                ),
            ],
        );

        $this->module->call(
            'length',
            [new SassString('hello')],
            [],
            $context,
        );

        expect($warnings)->toHaveCount(1)
            ->and($warnings[0])->toContain('string.length([a, b])');
    });

    it('ignores named raw arguments in deprecated global suggestions', function () {
        $warnings = [];
        $context  = new BuiltinCallContext(
            logWarning: static function (string $message) use (&$warnings): void {
                $warnings[] = $message;
            },
            builtinDisplayName: 'str-length',
            rawArguments: [
                new StringNode('raw'),
                new NamedArgumentNode('extra', new StringNode('ignored')),
            ],
        );

        $this->module->call(
            'length',
            [new SassString('hello')],
            [],
            $context,
        );

        expect($warnings)->toHaveCount(1)
            ->and($warnings[0])->toContain('string.length(raw)')
            ->and($warnings[0])->not->toContain('ignored');
    });

    it(
        'describes ready values in deprecation warnings before reporting an invalid argument',
        function (\Bugo\SCSS\Values\SassValue $value, string $display) {
            $warnings = [];
            $context = new \Bugo\SCSS\Runtime\BuiltinCallContext(logWarning: static function (
                string $message,
            ) use (
                &$warnings
            ): void {
                $warnings[] = $message;
            }, );

            expect(fn() => $this->module->call('length', [$value], [], $context))
                ->toThrow(\Bugo\SCSS\Exceptions\MissingFunctionArgumentsException::class)
                ->and($warnings[0])->toContain('string.length(' . $display . ')');
        },
    )->with([
        [
            new SassList(
                [new SassString('one'), new SassString('two')],
                'comma',
                true,
            ),
            '[one, two]',
        ],
        [
            new \Bugo\SCSS\Values\SassColor(
                'rgb',
                [255.0, 0.0, 0.0],
                representation: 'red',
            ),
            'red',
        ],
        [fn() => SassNull::instance(), ''],
    ]);
});
