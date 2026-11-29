<?php

declare(strict_types=1);

use Bugo\SCSS\Exceptions\MaxIterationsExceededException;
use Bugo\SCSS\Nodes\AstNode;
use Bugo\SCSS\Nodes\EachNode;
use Bugo\SCSS\Nodes\ElseIfNode;
use Bugo\SCSS\Nodes\ErrorNode;
use Bugo\SCSS\Nodes\ForNode;
use Bugo\SCSS\Nodes\IfNode;
use Bugo\SCSS\Nodes\ListNode;
use Bugo\SCSS\Nodes\NumberNode;
use Bugo\SCSS\Nodes\ReturnNode;
use Bugo\SCSS\Nodes\StringNode;
use Bugo\SCSS\Nodes\VariableReferenceNode;
use Bugo\SCSS\Nodes\WarnNode;
use Bugo\SCSS\Nodes\WhileNode;
use Bugo\SCSS\Runtime\CallableDefinition;
use Bugo\SCSS\Runtime\Environment;
use Bugo\SCSS\Services\AstValueEvaluatorInterface;
use Bugo\SCSS\Services\CallableParameterBinder;
use Bugo\SCSS\Services\DiagnosticDirectiveHandlerInterface;
use Bugo\SCSS\Services\DiagnosticType;
use Bugo\SCSS\Services\EachLoopBinderInterface;
use Bugo\SCSS\Services\LoopIterator;
use Bugo\SCSS\Services\UserFunctionExecutor;
use Bugo\SCSS\Services\VariableDeclarationApplierInterface;
use Bugo\SCSS\States\CallableDepth;
use Bugo\SCSS\Values\SassList;
use Bugo\SCSS\Values\SassNumber;
use Bugo\SCSS\Values\SassString;
use Bugo\SCSS\Values\SassValue;
use Tests\Support\RuntimeFactory;

describe('UserFunctionExecutor', function () {
    beforeEach(function () {
        $this->diagnostics = [];

        $evaluateValue = function (AstNode $node, Environment $env): SassValue {
            if ($node instanceof VariableReferenceNode) {
                $resolved = $env->getCurrentScope()->findVariableEntry($node->name)?->value;

                return $resolved ?? new SassString('');
            }

            return (new \Bugo\SCSS\Values\ValueFactory())->fromAst($node);
        };

        $callDepth = new CallableDepth();

        $this->executor = new UserFunctionExecutor(
            static fn(): CallableDepth => $callDepth,
            RuntimeFactory::createRuntime()->condition(),
            new CallableParameterBinder(),
            new class ($evaluateValue) implements AstValueEvaluatorInterface {
                public function __construct(private readonly Closure $evaluateValue) {}

                public function evaluate(AstNode $node, Environment $env): SassValue
                {
                    return ($this->evaluateValue)($node, $env);
                }
            },
            new class implements VariableDeclarationApplierInterface {
                public function apply(AstNode $node, Environment $env): bool
                {
                    return false;
                }
            },
            new class implements EachLoopBinderInterface {
                public function items(SassValue $iterableValue): array
                {
                    return $iterableValue instanceof SassList ? $iterableValue->items : [
                        $iterableValue,
                    ];
                }

                public function assign(
                    array $variables,
                    SassValue $item,
                    Environment $env,
                ): void {
                    $env->getCurrentScope()->setVariable($variables[0] ?? 'item', $item);
                }
            },
            new class ($evaluateValue) implements AstValueEvaluatorInterface {
                public function __construct(private readonly Closure $evaluateValue) {}

                public function evaluate(AstNode $node, Environment $env): SassValue
                {
                    return ($this->evaluateValue)($node, $env);
                }
            },
            new class ($this) implements DiagnosticDirectiveHandlerInterface {
                public function __construct(private readonly object $testCase) {}

                public function handle(
                    DiagnosticType $type,
                    AstNode $message,
                    Environment $env,
                    ?AstNode $statement = null,
                ): void {
                    $this->testCase->diagnostics[] = $type->directive();
                }
            },
            new LoopIterator(),
        );
    });

    it('returns from each loops when the body yields a result', function () {
        $env = new Environment();
        $function = new CallableDefinition(
            [],
            [
                new EachNode(
                    ['item'],
                    new ListNode([new StringNode('a')]),
                    [
                        new ReturnNode(new StringNode('done')),
                    ],
                ),
            ],
            $env->getCurrentScope(),
            1,
        );

        $result = $this->executor->executeDefinition(
            'each-fn',
            $function,
            [],
            [],
            $env,
        );

        expect($result)->toBeInstanceOf(SassString::class);

        if (! $result instanceof SassString) {
            throw new RuntimeException('Expected result to be SassString.');
        }

        expect($result->value)->toBe('done');
    });

    it(
        'adjusts exclusive for-loop upper bounds and throws after too many iterations',
        function () {
            $env = new Environment();
            $function = new CallableDefinition(
                [],
                [
                    new ForNode(
                        'i',
                        new NumberNode(1),
                        new NumberNode(10002),
                        false,
                        [],
                    ),
                ],
                $env->getCurrentScope(),
                1,
            );

            expect(fn() => $this->executor->executeDefinition(
                'for-fn',
                $function,
                [],
                [],
                $env,
            ), )
                ->toThrow(MaxIterationsExceededException::class);
        },
    );

    it('returns from for loops when the body yields a result', function () {
        $env = new Environment();
        $function = new CallableDefinition(
            [],
            [
                new ForNode(
                    'i',
                    new NumberNode(1),
                    new NumberNode(2),
                    true,
                    [
                        new ReturnNode(new StringNode('loop-result')),
                    ],
                ),
            ],
            $env->getCurrentScope(),
            1,
        );

        $result = $this->executor->executeDefinition(
            'for-return',
            $function,
            [],
            [],
            $env,
        );

        expect($result)->toBeInstanceOf(SassString::class);

        if (! $result instanceof SassString) {
            throw new RuntimeException('Expected result to be SassString.');
        }

        expect($result->value)->toBe('loop-result');
    });

    it('preserves units in for-loop variable', function () {
        $env = new Environment();
        $function = new CallableDefinition(
            [],
            [
                new ForNode(
                    'i',
                    new NumberNode(1, 'px'),
                    new NumberNode(3, 'px'),
                    true,
                    [
                        new ReturnNode(new VariableReferenceNode('i')),
                    ],
                ),
            ],
            $env->getCurrentScope(),
            1,
        );

        $result = $this->executor->executeDefinition(
            'for-units',
            $function,
            [],
            [],
            $env,
        );

        expect($result)->toBeInstanceOf(SassNumber::class);

        if (! $result instanceof SassNumber) {
            throw new RuntimeException('Expected result to be SassNumber.');
        }

        expect($result->value)->toBe(1)
            ->and($result->unit)->toBe('px');
    });

    it('throws after too many while-loop iterations', function () {
        $env = new Environment();
        $function = new CallableDefinition(
            [],
            [
                new WhileNode('true', []),
            ],
            $env->getCurrentScope(),
            1,
        );

        expect(fn() => $this->executor->executeDefinition('while-fn', $function, [], [], $env))
            ->toThrow(MaxIterationsExceededException::class);
    });

    it('returns from while loops when the body yields a result', function () {
        $env = new Environment();
        $function = new CallableDefinition(
            [],
            [
                new WhileNode('true', [new ReturnNode(new StringNode('while-result'))]),
            ],
            $env->getCurrentScope(),
            1,
        );

        $result = $this->executor->executeDefinition(
            'while-return',
            $function,
            [],
            [],
            $env,
        );

        expect($result)->toBeInstanceOf(SassString::class);

        if (! $result instanceof SassString) {
            throw new RuntimeException('Expected result to be SassString.');
        }

        expect($result->value)->toBe('while-result');
    });

    it('handles warn and error diagnostics inside user function bodies', function () {
        $env = new Environment();
        $function = new CallableDefinition(
            [],
            [
                new WarnNode(new StringNode('careful')),
                new ErrorNode(new StringNode('fatal')),
                new ReturnNode(new StringNode('done')),
            ],
            $env->getCurrentScope(),
            1,
        );

        $result = $this->executor->executeDefinition(
            'diag-fn',
            $function,
            [],
            [],
            $env,
        );

        expect($result)->toBeInstanceOf(SassString::class);

        if (! $result instanceof SassString) {
            throw new RuntimeException('Expected result to be SassString.');
        }

        expect($this->diagnostics)->toBe(['warn', 'error']);
    });

    it('returns from executed else-if branches', function () {
        $env = new Environment();
        $function = new CallableDefinition(
            [],
            [
                new IfNode(
                    'false',
                    [],
                    [
                        new ElseIfNode('true', [
                            new ReturnNode(new StringNode('elseif-result')),
                        ]),
                    ],
                ),
            ],
            $env->getCurrentScope(),
            1,
        );

        $result = $this->executor->executeDefinition(
            'if-fn',
            $function,
            [],
            [],
            $env,
        );

        expect($result)->toBeInstanceOf(SassString::class);

        if (! $result instanceof SassString) {
            throw new RuntimeException('Expected result to be SassString.');
        }

        expect($result->value)->toBe('elseif-result');
    });

    it('skips else body after executing a non-returning else-if branch', function () {
        $env = new Environment();
        $function = new CallableDefinition(
            [],
            [
                new IfNode(
                    'false',
                    [],
                    [
                        new ElseIfNode('true', [new WarnNode(new StringNode('elseif-warn'))]),
                    ],
                    [new ReturnNode(new StringNode('else-result'))],
                ),
                new ReturnNode(new StringNode('after-if')),
            ],
            $env->getCurrentScope(),
            1,
        );

        $result = $this->executor->executeDefinition(
            'if-elseif-continue',
            $function,
            [],
            [],
            $env,
        );

        expect($result)->toBeInstanceOf(SassString::class);

        if (! $result instanceof SassString) {
            throw new RuntimeException('Expected result to be SassString.');
        }

        expect($result->value)->toBe('after-if')
            ->and($this->diagnostics)->toBe(['warn']);
    });

    it('uses zero as loop boundary when evaluated bounds are not numbers', function () {
        $env = new Environment();
        $function = new CallableDefinition(
            [],
            [
                new ForNode(
                    'i',
                    new StringNode('oops'),
                    new NumberNode(0),
                    true,
                    [
                        new ReturnNode(new VariableReferenceNode('i')),
                    ],
                ),
            ],
            $env->getCurrentScope(),
            1,
        );

        $result = $this->executor->executeDefinition(
            'fallback-boundary',
            $function,
            [],
            [],
            $env,
        );

        expect($result)->toBeInstanceOf(SassNumber::class);

        if (! $result instanceof SassNumber) {
            throw new RuntimeException('Expected result to be SassNumber.');
        }

        expect($result->value)->toBe(0);
    });
});
