<?php

declare(strict_types=1);

use Bugo\SCSS\Builtins\FunctionRegistry;
use Bugo\SCSS\Builtins\ModuleInterface;
use Bugo\SCSS\CompilerContext;
use Bugo\SCSS\CompilerOptions;
use Bugo\SCSS\Exceptions\DeferToCssFunctionException;
use Bugo\SCSS\Exceptions\MaxIterationsExceededException;
use Bugo\SCSS\Exceptions\ModuleResolutionException;
use Bugo\SCSS\Nodes\ArgumentListNode;
use Bugo\SCSS\Nodes\AstNode;
use Bugo\SCSS\Nodes\ColorNode;
use Bugo\SCSS\Nodes\DeclarationNode;
use Bugo\SCSS\Nodes\FunctionNode;
use Bugo\SCSS\Nodes\ListNode;
use Bugo\SCSS\Nodes\MapNode;
use Bugo\SCSS\Nodes\MapPair;
use Bugo\SCSS\Nodes\NamedArgumentNode;
use Bugo\SCSS\Nodes\NumberNode;
use Bugo\SCSS\Nodes\ReturnNode;
use Bugo\SCSS\Nodes\RuleNode;
use Bugo\SCSS\Nodes\StringNode;
use Bugo\SCSS\Nodes\VariableReferenceNode;
use Bugo\SCSS\Output\CustomOutputProfile;
use Bugo\SCSS\Output\OutputProfiles;
use Bugo\SCSS\Parser;
use Bugo\SCSS\Runtime\BuiltinCallContext;
use Bugo\SCSS\Runtime\CallableDefinition;
use Bugo\SCSS\Runtime\Environment;
use Bugo\SCSS\Style;
use Bugo\SCSS\Values\SassArgumentList;
use Bugo\SCSS\Values\SassBoolean;
use Bugo\SCSS\Values\SassColor;
use Bugo\SCSS\Values\SassCssFunction;
use Bugo\SCSS\Values\SassList;
use Bugo\SCSS\Values\SassMap;
use Bugo\SCSS\Values\SassNumber;
use Bugo\SCSS\Values\SassString;
use Bugo\SCSS\Values\SassValue;
use Tests\Support\RuntimeFactory;

it('evaluates variable references', function () {
    $runtime = RuntimeFactory::createRuntime();

    $env = new Environment();
    $env->getCurrentScope()->setVariable('value', new SassNumber(5, 'px'));

    $resolved = $runtime->evaluation()->evaluate(new VariableReferenceNode('value'), $env);

    expect($resolved)->toBeInstanceOf(SassNumber::class);

    if (! $resolved instanceof SassNumber) {
        throw new RuntimeException('Expected resolved value to be SassNumber.');
    }

    expect($resolved->value)->toBe(5);
});

it('concatenates strings', function () {
    $runtime = RuntimeFactory::createRuntime();

    $concatenated = $runtime->evaluation()->evaluate(
        new ListNode([
            new StringNode('foo'),
            new StringNode('+'),
            new StringNode('bar'),
        ], 'space'),
        new Environment(),
    );

    expect($concatenated)->toBeInstanceOf(SassString::class);

    if (! $concatenated instanceof SassString) {
        throw new RuntimeException('Expected concatenated value to be SassString.');
    }

    expect($concatenated->value)->toBe('foobar');
});

it('evaluates logical operators in list expressions', function () {
    $runtime = RuntimeFactory::createRuntime();
    $env     = new Environment();
    $parser  = new Parser();

    $ast = $parser->parse(<<<'SCSS'
    .test {
      a: true and true;
      b: true and false;
      c: true or false;
      d: false or false;
      e: not true;
      f: not false;
      g: false or 1px;
      h: true and 1px;
    }
    SCSS)->ast;

    $rule = $ast->children[0];

    expect($rule)->toBeInstanceOf(RuleNode::class);

    if (! $rule instanceof RuleNode) {
        throw new RuntimeException('Expected parsed node to be RuleNode.');
    }

    foreach ($rule->children as $child) {
        expect($child)->toBeInstanceOf(DeclarationNode::class);
    }

    /** @var array<int, DeclarationNode> $declarations */
    $declarations = $rule->children;

    $a = $runtime->evaluation()->evaluate($declarations[0]->value, $env);
    $b = $runtime->evaluation()->evaluate($declarations[1]->value, $env);
    $c = $runtime->evaluation()->evaluate($declarations[2]->value, $env);
    $d = $runtime->evaluation()->evaluate($declarations[3]->value, $env);
    $e = $runtime->evaluation()->evaluate($declarations[4]->value, $env);
    $f = $runtime->evaluation()->evaluate($declarations[5]->value, $env);
    $g = $runtime->evaluation()->evaluate($declarations[6]->value, $env);
    $h = $runtime->evaluation()->evaluate($declarations[7]->value, $env);

    expect($runtime->render()->formatValue($a))->toBe('true')
        ->and($runtime->render()->formatValue($b))->toBe('false')
        ->and($runtime->render()->formatValue($c))->toBe('true')
        ->and($runtime->render()->formatValue($d))->toBe('false')
        ->and($runtime->render()->formatValue($e))->toBe('false')
        ->and($runtime->render()->formatValue($f))->toBe('true')
        ->and($runtime->render()->formatValue($g))->toBe('1px')
        ->and($runtime->render()->formatValue($h))->toBe('1px');
});

it('evaluates comparison operators with correct precedence', function () {
    $runtime = RuntimeFactory::createRuntime();
    $env     = new Environment();
    $parser  = new Parser();

    $ast = $parser->parse(<<<'SCSS'
    .test {
      a: 1 + 2 * 3 == 7;
      b: 1 + 2 * 3 == 1 + (2 * 3);
      c: 2 * 3 == 6;
      d: 10 - 5 > 3;
      e: 10 / 2 <= 5;
      f: 1 + 1 != 3;
      g: 5 * 2 >= 10;
      h: 8 - 3 < 10;
    }
    SCSS)->ast;

    $rule = $ast->children[0];

    expect($rule)->toBeInstanceOf(RuleNode::class);

    if (! $rule instanceof RuleNode) {
        throw new RuntimeException('Expected parsed node to be RuleNode.');
    }

    foreach ($rule->children as $child) {
        expect($child)->toBeInstanceOf(DeclarationNode::class);
    }

    /** @var array<int, DeclarationNode> $declarations */
    $declarations = $rule->children;

    $a = $runtime->evaluation()->evaluate($declarations[0]->value, $env);
    $b = $runtime->evaluation()->evaluate($declarations[1]->value, $env);
    $c = $runtime->evaluation()->evaluate($declarations[2]->value, $env);
    $d = $runtime->evaluation()->evaluate($declarations[3]->value, $env);
    $e = $runtime->evaluation()->evaluate($declarations[4]->value, $env);
    $f = $runtime->evaluation()->evaluate($declarations[5]->value, $env);
    $g = $runtime->evaluation()->evaluate($declarations[6]->value, $env);
    $h = $runtime->evaluation()->evaluate($declarations[7]->value, $env);

    expect($runtime->render()->formatValue($a))->toBe('true')
        ->and($runtime->render()->formatValue($b))->toBe('true')
        ->and($runtime->render()->formatValue($c))->toBe('true')
        ->and($runtime->render()->formatValue($d))->toBe('true')
        ->and($runtime->render()->formatValue($e))->toBe('true')
        ->and($runtime->render()->formatValue($f))->toBe('true')
        ->and($runtime->render()->formatValue($g))->toBe('true')
        ->and($runtime->render()->formatValue($h))->toBe('true');
});

it('preserves literal slash sublists while still evaluating changed list items', function () {
    $runtime = RuntimeFactory::createRuntime();

    $env = new Environment();
    $env->getCurrentScope()->setVariable('value', new SassString('resolved'));

    $slashList = new ListNode([
        new NumberNode(
            1.0,
            null,
            true,
        ),
        new StringNode('/'),
        new NumberNode(
            2.0,
            null,
            true,
        ),
    ], 'space');

    $result = $runtime->evaluation()->evaluate(new ListNode([
        new VariableReferenceNode('value'),
        $slashList,
    ], 'comma'), $env);

    expect($result)->toBeInstanceOf(SassList::class);

    if (! $result instanceof SassList) {
        throw new RuntimeException('Expected result to be SassList.');
    }

    expect($result->items[0])->toBeInstanceOf(SassString::class)
        ->and($result->items[1])->toBeInstanceOf(SassList::class)
        ->and($runtime->render()->formatValue($result->items[1]))->toBe('1 / 2');

    /** @var SassString $firstItem */
    $firstItem = $result->items[0];

    expect($firstItem->value)->toBe('resolved');
});

it('returns comparison results directly from list evaluation', function () {
    $runtime = RuntimeFactory::createRuntime();
    $env     = new Environment();

    $result = $runtime->evaluation()->evaluate(new ListNode([
        new NumberNode(1.0),
        new StringNode('<'),
        new NumberNode(2.0),
    ], 'space'), $env);

    expect($result)->toBeInstanceOf(SassBoolean::class);

    if (! $result instanceof SassBoolean) {
        throw new RuntimeException('Expected result to be SassBoolean.');
    }

    expect($runtime->render()->formatValue($result))->toBe('true');
});

it('evaluates argument list items and keywords lazily', function () {
    $runtime = RuntimeFactory::createRuntime();

    $env = new Environment();
    $env->getCurrentScope()->setVariable('first', new SassString('resolved-item'));
    $env->getCurrentScope()->setVariable('named', new SassString('resolved-keyword'));

    $result = $runtime->evaluation()->evaluate(new ArgumentListNode(
        [new VariableReferenceNode('first'), new StringNode('tail')],
        'comma',
        false,
        [
            'primary'   => new VariableReferenceNode('named'),
            'secondary' => new StringNode('kept'),
        ],
    ), $env);

    expect($result)->toBeInstanceOf(SassArgumentList::class);

    if (! $result instanceof SassArgumentList) {
        throw new RuntimeException('Expected result to be SassArgumentList.');
    }

    expect($result->items[0])->toBeInstanceOf(SassString::class)
        ->and($result->items[1])->toBeInstanceOf(SassString::class)
        ->and($result->keywords['primary'])->toBeInstanceOf(SassString::class)
        ->and($result->keywords['secondary'])->toBeInstanceOf(SassString::class)
        ->and(count($result->items))->toBe(2);

    /** @var SassString $firstItem */
    $firstItem = $result->items[0];
    /** @var SassString $secondItem */
    $secondItem = $result->items[1];
    /** @var SassString $primaryKeyword */
    $primaryKeyword = $result->keywords['primary'];
    /** @var SassString $secondaryKeyword */
    $secondaryKeyword = $result->keywords['secondary'];

    expect($firstItem->value)->toBe('resolved-item')
        ->and($secondItem->value)->toBe('tail')
        ->and($primaryKeyword->value)->toBe('resolved-keyword')
        ->and($secondaryKeyword->value)->toBe('kept');
});

it('evaluates map keys and values lazily', function () {
    $runtime = RuntimeFactory::createRuntime();

    $env = new Environment();
    $env->getCurrentScope()->setVariable('key', new SassString('resolved-key'));
    $env->getCurrentScope()->setVariable('value', new SassString('resolved-value'));

    $unchangedKey   = new StringNode('kept-key');
    $unchangedValue = new StringNode('kept-value');

    $map = new MapNode([
        new MapPair(new VariableReferenceNode('key'), new VariableReferenceNode('value')),
        new MapPair($unchangedKey, $unchangedValue),
    ]);

    $result = $runtime->evaluation()->evaluate($map, $env);

    expect($result)->toBeInstanceOf(SassMap::class)
        ->and($result)->not->toBe($map);

    if (! $result instanceof SassMap) {
        throw new RuntimeException('Expected result to be SassMap.');
    }

    expect($result->pairs[0]['key'])->toBeInstanceOf(SassString::class)
        ->and($result->pairs[0]['value'])->toBeInstanceOf(SassString::class)
        ->and($result->pairs[1]['key'])->toEqual(new SassString('kept-key'))
        ->and($result->pairs[1]['value'])->toEqual(new SassString('kept-value'));

    /** @var SassString $firstKey */
    $firstKey = $result->pairs[0]['key'];
    /** @var SassString $firstValue */
    $firstValue = $result->pairs[0]['value'];

    expect($firstKey->value)->toBe('resolved-key')
        ->and($firstValue->value)->toBe('resolved-value');
});

it(
    'rejects argument syntax at value boundaries without evaluating its payload',
    function (Closure $wrap) {
        $runtime  = RuntimeFactory::createRuntime();
        $env      = new Environment();
        $argument = new NamedArgumentNode('tone', new VariableReferenceNode('missing'));

        expect(fn() => $runtime->evaluation()->evaluate($wrap($argument), $env))
            ->toThrow(
                LogicException::class,
                'No evaluation strategy registered for ' . NamedArgumentNode::class . '.',
            );

        $value = new NumberNode(3);

        expect($runtime->evaluation()->evaluate($value, $env))->toEqual(new SassNumber(3))
            ->and($argument->value)->toBeInstanceOf(VariableReferenceNode::class)
            ->and($env->getCurrentScope()->hasVariable('tone'))->toBeFalse();
    },
)->with([
    'standalone'       => [fn(AstNode $node): AstNode => $node],
    'list item'        => [fn(AstNode $node): AstNode => new ListNode([$node])],
    'arglist item'     => [fn(AstNode $node): AstNode => new ArgumentListNode([$node])],
    'arglist keyword'  => [fn(AstNode $node): AstNode => new ArgumentListNode(
        [],
        keywords: ['tone' => $node],
    )],
    'map key'          => [fn(AstNode $node): AstNode => new MapNode([
        new MapPair($node, new NumberNode(1)),
    ])],
    'map value'        => [fn(AstNode $node): AstNode => new MapNode([
        new MapPair(new StringNode('tone'), $node),
    ])],
]);

it('throws when user function recursion exceeds the evaluator limit', function () {
    $ctx = new CompilerContext();
    for ($level = 0; $level < 100; $level++) {
        $ctx->callableDepth()->enter('@function');
    }

    $runtime = RuntimeFactory::createRuntime(context: $ctx);

    $env = new Environment();
    $env->getCurrentScope()->setFunction('loop', new CallableDefinition([], [
        new ReturnNode(new StringNode('done')),
    ], $env->getCurrentScope(), 1));

    expect(fn() => $runtime->evaluation()->evaluate(new FunctionNode('loop'), $env))
        ->toThrow(MaxIterationsExceededException::class);
});

it('returns simplified max() calls when builtins defer to css', function () {
    $runtime = RuntimeFactory::createRuntime(
        context: new CompilerContext(functionRegistry: new FunctionRegistry([
            new class implements ModuleInterface {
                public function getName(): string
                {
                    return 'test-max';
                }

                public function getFunctions(): array
                {
                    return ['defer-max'];
                }

                public function getVariables(): array
                {
                    return [];
                }

                public function getGlobalAliases(): array
                {
                    return ['max' => 'defer-max'];
                }

                public function call(
                    string $name,
                    array $positional,
                    array $named,
                    ?BuiltinCallContext $context,
                ): SassValue {
                    throw new DeferToCssFunctionException();
                }
            },
        ])),
    );

    $env = new Environment();

    $result = $runtime->evaluation()->evaluate(new FunctionNode('max', [
        new NumberNode(1),
        new NumberNode(2),
    ]), $env);

    expect($result)->toBeInstanceOf(SassNumber::class);

    if (! $result instanceof SassNumber) {
        throw new RuntimeException('Expected result to be SassNumber.');
    }

    expect($result->value)->toBe(2.0);
});

it('compresses fallback hsl() functions to hex colors in compressed mode', function () {
    $ctx = new CompilerContext(functionRegistry: new FunctionRegistry([
        new class implements ModuleInterface {
            public function getName(): string
            {
                return 'test-hsl';
            }

            public function getFunctions(): array
            {
                return ['defer-hsl'];
            }

            public function getVariables(): array
            {
                return [];
            }

            public function getGlobalAliases(): array
            {
                return ['hsl' => 'defer-hsl'];
            }

            public function call(
                string $name,
                array $positional,
                array $named,
                ?BuiltinCallContext $context,
            ): SassValue {
                throw new DeferToCssFunctionException();
            }
        },
    ]));

    $runtime = RuntimeFactory::createRuntime(
        options: new CompilerOptions(style: Style::COMPRESSED, profiles: new OutputProfiles(
            compressed: new CustomOutputProfile(),
        )),
        context: $ctx,
    );

    $env = new Environment();

    $result = $runtime->evaluation()->evaluate(new FunctionNode('hsl', [
        new NumberNode(0, 'deg'),
        new NumberNode(100, '%'),
        new NumberNode(50, '%'),
    ]), $env);

    expect($result)->toBeInstanceOf(SassCssFunction::class)
        ->and($runtime->render()->formatValue($result))->toBe('#f00');
});

it('projects color literals into native channel values', function () {
    $runtime = RuntimeFactory::createRuntime();
    $env     = new Environment();
    $node    = new ColorNode('#abc');

    $value = $runtime->evaluation()->evaluate($node, $env);

    expect($value)->toBeInstanceOf(SassColor::class)
        ->and($value->channels)->toBe([170.0, 187.0, 204.0])
        ->and($runtime->render()->formatValue($value))->toBe('#abc');
});

it(
    'rejects nodes without an evaluation strategy and can evaluate after the error',
    function () {
        $runtime = RuntimeFactory::createRuntime();
        $env     = new Environment();
        $node    = new class extends AstNode {};

        expect(fn() => $runtime->evaluation()->evaluate($node, $env))
            ->toThrow(
                LogicException::class,
                'No evaluation strategy registered for ' . $node::class . '.',
            );
        $number = new NumberNode(1);
        expect($runtime->evaluation()->evaluate($number, $env))->toEqual(new SassNumber(1));
    },
);

it('throws when resolving malformed or missing namespaced variables', function () {
    $runtime  = RuntimeFactory::createRuntime();
    $env      = new Environment();

    expect(fn() => $runtime->evaluation()->evaluate(
        new VariableReferenceNode('theme.color'),
        $env,
    ), )
        ->toThrow(ModuleResolutionException::class)
        ->and(
            fn() => $runtime->evaluation()->evaluate(new VariableReferenceNode('theme.'), $env),
        )
        ->toThrow(
            LogicException::class,
            'Qualified variable reference must include a member name.',
        );
});

it('preserves ready hwb calls with a single argument in formatting', function () {
    $runtime = RuntimeFactory::createRuntime();
    $value   = new SassCssFunction('hwb', [new SassString('red')]);

    expect($runtime->render()->formatValue($value))->toBe('hwb(red)');
});
