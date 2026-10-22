<?php

declare(strict_types=1);

use Bugo\SCSS\Exceptions\SassErrorException;
use Bugo\SCSS\Nodes\ArgumentListNode;
use Bugo\SCSS\Nodes\AstNode;
use Bugo\SCSS\Nodes\FunctionNode;
use Bugo\SCSS\Nodes\ListNode;
use Bugo\SCSS\Nodes\MapNode;
use Bugo\SCSS\Nodes\MapPair;
use Bugo\SCSS\Nodes\NamedArgumentNode;
use Bugo\SCSS\Nodes\NumberNode;
use Bugo\SCSS\Nodes\SpreadArgumentNode;
use Bugo\SCSS\Nodes\StringNode;
use Bugo\SCSS\Nodes\VariableReferenceNode;
use Bugo\SCSS\Runtime\Environment;
use Bugo\SCSS\Services\AstValueEvaluatorInterface;
use Bugo\SCSS\Services\CalculationArgumentNormalizerInterface;
use Bugo\SCSS\Services\CssArgumentEvaluator;

describe('CssArgumentEvaluator', function () {
    beforeEach(function () {
        $this->evaluator = new CssArgumentEvaluator(
            new class implements AstValueEvaluatorInterface {
                public function evaluate(AstNode $node, Environment $env): AstNode
                {
                    if ($node instanceof VariableReferenceNode) {
                        return $env->getCurrentScope()->getVariable($node->name);
                    }

                    return $node;
                }
            },
            new class implements CalculationArgumentNormalizerInterface {
                public function normalize(string $name, array $arguments): array
                {
                    return $arguments;
                }
            },
        );
    });

    it('expands css spread arguments and evaluates fallback positional and named values', function () {
        $env = new Environment();
        $env->getCurrentScope()->setVariable('left', new StringNode('resolved-left'));
        $env->getCurrentScope()->setVariable('tone', new StringNode('resolved-tone'));

        $result = $this->evaluator->expandCssCallArguments([
            new SpreadArgumentNode(new ArgumentListNode(
                [
                    new ListNode([
                        new VariableReferenceNode('left'),
                        new StringNode('and'),
                        new StringNode('literal'),
                    ], 'space'),
                ],
                'comma',
                false,
                [
                    'color' => new ListNode([
                        new VariableReferenceNode('tone'),
                        new StringNode('or'),
                        new StringNode('fallback'),
                    ], 'space'),
                ],
            )),
        ], $env);

        expect($result)->toHaveCount(1)
            ->and($result[0])->toBeInstanceOf(ListNode::class);

        /** @var ListNode $group */
        $group = $result[0];
        expect($group->separator)->toBe('comma')
            ->and($group->items)->toHaveCount(2)
            ->and($group->items[0])->toBeInstanceOf(ListNode::class)
            ->and($group->items[1])->toBeInstanceOf(NamedArgumentNode::class);
        $result = $group->items;

        /** @var ListNode $spreadList */
        $spreadList = $result[0];
        expect($spreadList->items[0])->toBeInstanceOf(StringNode::class)
            ->and($spreadList->items[1])->toBeInstanceOf(StringNode::class);

        /** @var StringNode $firstSpreadItem */
        $firstSpreadItem = $spreadList->items[0];

        /** @var StringNode $secondSpreadItem */
        $secondSpreadItem = $spreadList->items[1];

        expect($firstSpreadItem->value)->toBe('resolved-left')
            ->and($secondSpreadItem->value)->toBe('and');

        /** @var NamedArgumentNode $named */
        $named = $result[1];
        expect($named->name)->toBe('color')
            ->and($named->value)->toBeInstanceOf(ListNode::class);

        /** @var ListNode $namedValue */
        $namedValue = $named->value;
        expect($namedValue->items[0])->toBeInstanceOf(StringNode::class)
            ->and($namedValue->items[1])->toBeInstanceOf(StringNode::class);

        /** @var StringNode $firstNamedValueItem */
        $firstNamedValueItem = $namedValue->items[0];

        /** @var StringNode $secondNamedValueItem */
        $secondNamedValueItem = $namedValue->items[1];

        expect($firstNamedValueItem->value)->toBe('resolved-tone')
            ->and($secondNamedValueItem->value)->toBe('or');
    });

    it('expands named css arguments through fallback evaluation', function () {
        $env = new Environment();
        $env->getCurrentScope()->setVariable('value', new StringNode('resolved-value'));

        $result = $this->evaluator->expandCssCallArguments([
            new NamedArgumentNode('size', new ListNode([
                new VariableReferenceNode('value'),
                new StringNode('and'),
                new StringNode('kept'),
            ], 'space')),
        ], $env);

        expect($result)->toHaveCount(1)
            ->and($result[0])->toBeInstanceOf(NamedArgumentNode::class);

        /** @var NamedArgumentNode $named */
        $named = $result[0];

        expect($named->name)->toBe('size')
            ->and($named->value)->toBeInstanceOf(ListNode::class);

        /** @var ListNode $namedValue */
        $namedValue = $named->value;

        expect($namedValue->items[0])->toBeInstanceOf(StringNode::class);

        /** @var StringNode $firstNamedValueItem */
        $firstNamedValueItem = $namedValue->items[0];

        expect($firstNamedValueItem->value)->toBe('resolved-value');
    });

    it('expands argument lists into positional items followed by named arguments', function () {
        $expanded = $this->evaluator->expandSpreadValue(new ArgumentListNode(
            [new StringNode('alpha'), new StringNode('beta')],
            'comma',
            false,
            ['tone' => new StringNode('red')],
        ));

        expect($expanded)->toHaveCount(3)
            ->and($expanded[0])->toBeInstanceOf(StringNode::class)
            ->and($expanded[0]->value)->toBe('alpha')
            ->and($expanded[1])->toBeInstanceOf(StringNode::class)
            ->and($expanded[1]->value)->toBe('beta')
            ->and($expanded[2])->toBeInstanceOf(NamedArgumentNode::class);

        /** @var NamedArgumentNode $named */
        $named = $expanded[2];

        expect($named->name)->toBe('tone')
            ->and($named->value)->toBeInstanceOf(StringNode::class);

        /** @var StringNode $namedValue */
        $namedValue = $named->value;

        expect($namedValue->value)->toBe('red');
    });

    it('expands spread maps into named arguments and rejects non-string keys', function () {
        $expanded = $this->evaluator->expandSpreadValue(new MapNode([
            new MapPair(new StringNode('width'), new NumberNode(10)),
        ]));

        expect($expanded)->toHaveCount(1)
            ->and($expanded[0])->toBeInstanceOf(NamedArgumentNode::class);

        /** @var NamedArgumentNode $named */
        $named = $expanded[0];

        expect($named->name)->toBe('width')
            ->and($named->value)->toBeInstanceOf(NumberNode::class);

        /** @var NumberNode $namedValue */
        $namedValue = $named->value;

        expect($namedValue->value)->toBe(10)
            ->and(fn() => $this->evaluator->expandSpreadValue(new MapNode([
                new MapPair(new NumberNode(1), new StringNode('bad')),
            ])))->toThrow(SassErrorException::class);
    });

    it('returns non-list spread values unchanged as a single argument', function () {
        $spread = new StringNode('single');

        expect($this->evaluator->expandSpreadValue($spread))
            ->toBe([$spread]);
    });

    it('evaluates fallback css arguments across argument lists maps functions and variable references', function () {
        $env = new Environment();
        $env->getCurrentScope()->setVariable('fallback', new StringNode('resolved'));

        $argumentList = new ArgumentListNode(
            [new ListNode([
                new VariableReferenceNode('fallback'),
                new StringNode('and'),
                new StringNode('literal'),
            ], 'space')],
            'comma',
            true,
            ['tone' => new ListNode([
                new VariableReferenceNode('fallback'),
                new StringNode('or'),
                new StringNode('literal'),
            ], 'space')],
        );

        $map = new MapNode([
            new MapPair(
                new ListNode([
                    new VariableReferenceNode('fallback'),
                    new StringNode('and'),
                    new StringNode('literal'),
                ], 'space'),
                new ListNode([
                    new VariableReferenceNode('fallback'),
                    new StringNode('or'),
                    new StringNode('literal'),
                ], 'space'),
            ),
        ]);

        $named = new NamedArgumentNode('accent', new ListNode([
            new VariableReferenceNode('fallback'),
            new StringNode('and'),
            new StringNode('literal'),
        ], 'space'));

        $function = new FunctionNode('calc', [
            new ListNode([
                new VariableReferenceNode('fallback'),
                new StringNode('and'),
                new StringNode('literal'),
            ], 'space'),
        ]);

        $reference = new VariableReferenceNode('fallback');
        $plain     = new NumberNode(3);

        $expanded = $this->evaluator->expandCssCallArguments([
            $argumentList,
            $map,
            $named,
            $function,
            $reference,
            $plain,
        ], $env);

        [$evaluatedArgumentList, $evaluatedMap, $evaluatedNamed, $evaluatedFunction, $evaluatedReference, $evaluatedPlain] = $expanded;

        expect($evaluatedArgumentList)->toBeInstanceOf(ArgumentListNode::class)
            ->and($evaluatedArgumentList->items[0])->toBeInstanceOf(ListNode::class)
            ->and($evaluatedArgumentList->items[0]->items[0])->toBeInstanceOf(StringNode::class)
            ->and($evaluatedArgumentList->items[0]->items[0]->value)->toBe('resolved')
            ->and($evaluatedArgumentList->keywords['tone'])->toBeInstanceOf(ListNode::class)
            ->and($evaluatedArgumentList->keywords['tone']->items[0])->toBeInstanceOf(StringNode::class)
            ->and($evaluatedArgumentList->keywords['tone']->items[0]->value)->toBe('resolved')
            ->and($evaluatedMap)->toBeInstanceOf(MapNode::class)
            ->and($evaluatedMap->pairs[0]->key)->toBeInstanceOf(ListNode::class)
            ->and($evaluatedMap->pairs[0]->key->items[0])->toBeInstanceOf(StringNode::class)
            ->and($evaluatedMap->pairs[0]->key->items[0]->value)->toBe('resolved')
            ->and($evaluatedMap->pairs[0]->value)->toBeInstanceOf(ListNode::class)
            ->and($evaluatedMap->pairs[0]->value->items[0])->toBeInstanceOf(StringNode::class)
            ->and($evaluatedMap->pairs[0]->value->items[0]->value)->toBe('resolved')
            ->and($evaluatedNamed)->toBeInstanceOf(NamedArgumentNode::class)
            ->and($evaluatedNamed->value)->toBeInstanceOf(ListNode::class)
            ->and($evaluatedNamed->value->items[0])->toBeInstanceOf(StringNode::class)
            ->and($evaluatedNamed->value->items[0]->value)->toBe('resolved')
            ->and($evaluatedFunction)->toBeInstanceOf(FunctionNode::class)
            ->and($evaluatedFunction->arguments[0])->toBeInstanceOf(ListNode::class)
            ->and($evaluatedFunction->arguments[0]->items[0])->toBeInstanceOf(StringNode::class)
            ->and($evaluatedFunction->arguments[0]->items[0]->value)->toBe('resolved')
            ->and($evaluatedReference)->toBeInstanceOf(StringNode::class)
            ->and($evaluatedReference->value)->toBe('resolved')
            ->and($evaluatedPlain)->toBe($plain);
    });

    it('keeps fallback css arguments unchanged when nested values do not change', function () {
        $env = new Environment();

        $argumentList = new ArgumentListNode(
            [new StringNode('alpha')],
            'comma',
            false,
            ['tone' => new StringNode('beta')],
        );

        $map = new MapNode([
            new MapPair(new StringNode('alpha'), new StringNode('beta')),
        ]);

        $named = new NamedArgumentNode('accent', new ListNode([new StringNode('or')], 'space'));

        $expanded = $this->evaluator->expandCssCallArguments([$argumentList, $map, $named], $env);

        expect($expanded[0])->toBe($argumentList)
            ->and($expanded[1])->toBe($map)
            ->and($expanded[2])->toBeInstanceOf(NamedArgumentNode::class)
            ->and($expanded[2])->not->toBe($named)
            ->and($expanded[2]->name)->toBe('accent')
            ->and($expanded[2]->value)->toBe($named->value);
    });

    it('preserves nested named arguments when fallback css values do not change', function () {
        $env         = new Environment();
        $nestedNamed = new NamedArgumentNode('accent', new ListNode([new StringNode('or')], 'space'));
        $map         = new MapNode([
            new MapPair(new StringNode('alpha'), $nestedNamed),
        ]);

        $expanded = $this->evaluator->expandCssCallArguments([$map], $env);

        expect($expanded[0])->toBe($map)
            ->and($expanded[0]->pairs[0]->value)->toBe($nestedNamed);
    });

    it('preserves css fallback evaluation recursively across nested node types', function () {
        $env = new Environment();
        $env->getCurrentScope()->setVariable('left', new StringNode('resolved-left'));
        $env->getCurrentScope()->setVariable('tone', new StringNode('resolved-tone'));
        $env->getCurrentScope()->setVariable('accent', new StringNode('resolved-accent'));
        $env->getCurrentScope()->setVariable('key', new StringNode('resolved-key'));
        $env->getCurrentScope()->setVariable('value', new StringNode('resolved-value'));

        $list = new ListNode([
            new ListNode([
                new VariableReferenceNode('left'),
                new StringNode('and'),
                new StringNode('right'),
            ], 'space'),
        ], 'comma');

        $function = new FunctionNode('calc', [
            new ListNode([
                new VariableReferenceNode('accent'),
                new StringNode('or'),
                new StringNode('fallback'),
            ], 'space'),
        ]);

        $argumentList = new ArgumentListNode(
            [new StringNode('plain')],
            'comma',
            false,
            ['tone' => new ListNode([new VariableReferenceNode('tone'), new StringNode('and')], 'space')],
        );

        $named = new NamedArgumentNode('accent', new ListNode([
            new VariableReferenceNode('accent'),
            new StringNode('or'),
            new StringNode('fallback'),
        ], 'space'));

        $map = new MapNode([
            new MapPair(
                new ListNode([new VariableReferenceNode('key'), new StringNode('and')], 'space'),
                new ListNode([new VariableReferenceNode('value'), new StringNode('or')], 'space'),
            ),
        ]);

        $expanded = $this->evaluator->expandCssCallArguments([$list, $function, $argumentList, $named, $map], $env);

        expect($expanded[0])->toBeInstanceOf(ListNode::class)
            ->and($expanded[0]->items[0])->toBeInstanceOf(ListNode::class)
            ->and($expanded[0]->items[0]->items[0])->toBeInstanceOf(StringNode::class)
            ->and($expanded[0]->items[0]->items[0]->value)->toBe('resolved-left')
            ->and($expanded[1])->toBeInstanceOf(FunctionNode::class)
            ->and($expanded[1]->arguments[0])->toBeInstanceOf(ListNode::class)
            ->and($expanded[1]->arguments[0]->items[0])->toBeInstanceOf(StringNode::class)
            ->and($expanded[1]->arguments[0]->items[0]->value)->toBe('resolved-accent')
            ->and($expanded[2])->toBeInstanceOf(ArgumentListNode::class)
            ->and($expanded[2]->keywords['tone'])->toBeInstanceOf(ListNode::class)
            ->and($expanded[2]->keywords['tone']->items[0])->toBeInstanceOf(StringNode::class)
            ->and($expanded[2]->keywords['tone']->items[0]->value)->toBe('resolved-tone')
            ->and($expanded[3])->toBeInstanceOf(NamedArgumentNode::class)
            ->and($expanded[3]->value)->toBeInstanceOf(ListNode::class)
            ->and($expanded[3]->value->items[0])->toBeInstanceOf(StringNode::class)
            ->and($expanded[3]->value->items[0]->value)->toBe('resolved-accent')
            ->and($expanded[4])->toBeInstanceOf(MapNode::class)
            ->and($expanded[4]->pairs[0]->key)->toBeInstanceOf(ListNode::class)
            ->and($expanded[4]->pairs[0]->key->items[0])->toBeInstanceOf(StringNode::class)
            ->and($expanded[4]->pairs[0]->key->items[0]->value)->toBe('resolved-key')
            ->and($expanded[4]->pairs[0]->value)->toBeInstanceOf(ListNode::class)
            ->and($expanded[4]->pairs[0]->value->items[0])->toBeInstanceOf(StringNode::class)
            ->and($expanded[4]->pairs[0]->value->items[0]->value)->toBe('resolved-value');
    });

    it('rebuilds nested named arguments when their fallback css values change', function () {
        $env = new Environment();
        $env->getCurrentScope()->setVariable('accent', new StringNode('resolved-accent'));

        $nestedNamed = new NamedArgumentNode('accent', new ListNode([
            new VariableReferenceNode('accent'),
            new StringNode('or'),
            new StringNode('fallback'),
        ], 'space'));

        $list = new ListNode([$nestedNamed], 'comma');

        $map = new MapNode([
            new MapPair(new StringNode('alpha'), $nestedNamed),
        ]);

        $expanded = $this->evaluator->expandCssCallArguments([$list, $map], $env);

        expect($expanded[0])->toBeInstanceOf(ListNode::class)
            ->and($expanded[0]->items[0])->toBeInstanceOf(NamedArgumentNode::class)
            ->and($expanded[0]->items[0])->not->toBe($nestedNamed)
            ->and($expanded[0]->items[0]->name)->toBe('accent')
            ->and($expanded[0]->items[0]->value)->toBeInstanceOf(ListNode::class)
            ->and($expanded[0]->items[0]->value->items[0])->toBeInstanceOf(StringNode::class)
            ->and($expanded[0]->items[0]->value->items[0]->value)->toBe('resolved-accent')
            ->and($expanded[1])->toBeInstanceOf(MapNode::class)
            ->and($expanded[1]->pairs[0]->value)->toBeInstanceOf(NamedArgumentNode::class)
            ->and($expanded[1]->pairs[0]->value)->not->toBe($nestedNamed)
            ->and($expanded[1]->pairs[0]->value->value)->toBeInstanceOf(ListNode::class)
            ->and($expanded[1]->pairs[0]->value->value->items[0])->toBeInstanceOf(StringNode::class)
            ->and($expanded[1]->pairs[0]->value->value->items[0]->value)->toBe('resolved-accent');
    });

    it('does not treat comma separated triples as slash chains', function () {
        $env = new Environment();
        $env->getCurrentScope()->setVariable('x', new StringNode('resolved'));

        $list   = new ListNode([new NumberNode(1, 'px'), new StringNode('/'), new NumberNode(2, 'px')], 'comma');
        $result = $this->evaluator->expandCssCallArguments([$list], $env);

        expect($result[0])->toBeInstanceOf(ListNode::class)
            ->and($result[0]->separator)->toBe('comma');
    });
});
