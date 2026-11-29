<?php

declare(strict_types=1);

use Bugo\SCSS\Exceptions\InvalidCssValueException;
use Bugo\SCSS\Exceptions\UndefinedSymbolException;
use Bugo\SCSS\Nodes\ArgumentListNode;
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
use Bugo\SCSS\Services\CssArgumentEvaluator;
use Bugo\SCSS\Values\CssValueValidator;
use Bugo\SCSS\Values\SassArgumentList;
use Bugo\SCSS\Values\SassCssFunction;
use Bugo\SCSS\Values\SassList;
use Bugo\SCSS\Values\SassMap;
use Bugo\SCSS\Values\SassNumber;
use Bugo\SCSS\Values\SassSlashOperator;
use Bugo\SCSS\Values\SassString;
use Tests\Support\RuntimeFactory;

describe('CssArgumentEvaluator', function () {
    beforeEach(function () {
        $this->env = new Environment();
        $this->evaluator = RuntimeFactory::createCssArgumentEvaluator(
            RuntimeFactory::createRuntime(),
        );
    });

    it(
        'uses the configured evaluation policy for CSS fallback arguments',
        function (bool $skipConcatenation, bool $hasSpecialEvaluator) {
            $expression = new VariableReferenceNode('value');
            $value = new SassString('#{ready}', true);
            $normal = mock(AstValueEvaluatorInterface::class);
            $special = $hasSpecialEvaluator ? mock(AstValueEvaluatorInterface::class) : null;

            if ($skipConcatenation && $special !== null) {
                $normal->shouldNotReceive('evaluate');
                $special->shouldReceive('evaluate')->once()->with(
                    $expression,
                    $this->env,
                )->andReturn($value);
            } else {
                $normal->shouldReceive('evaluate')->once()->with(
                    $expression,
                    $this->env,
                )->andReturn($value);
                $special?->shouldNotReceive('evaluate');
            }

            $evaluator = new CssArgumentEvaluator($normal, $special);

            expect($evaluator->expandCssCallArguments(
                [$expression],
                $this->env,
                $skipConcatenation,
            ), )->toBe([$value]);
        },
    )->with([[false, true], [true, true], [true, false]]);

    it(
        'rejects direct and spread CSS keywords at the argument boundary',
        function (bool $spread) {
            $value = new VariableReferenceNode('spread');
            $evaluator = mock(AstValueEvaluatorInterface::class);
            if ($spread) {
                $argument = new SpreadArgumentNode($value);
                $evaluator->shouldReceive('evaluate')->once()->with($value, $this->env)
                    ->andReturn(new SassArgumentList([
                        new SassNumber(1),
                    ], keywords: ['tone' => new SassString('red')]), );
            } else {
                $argument = new NamedArgumentNode('tone', $value);
                $evaluator->shouldNotReceive('evaluate');
            }

            $css = new CssArgumentEvaluator($evaluator);

            expect($css->canReuseCallArgumentsForCss([$argument]))->toBeFalse()
                ->and(fn() => $css->expandCssCallArguments([$argument], $this->env))
                ->toThrow(
                    InvalidCssValueException::class,
                    "Plain CSS functions don't support keyword arguments.",
                );
        },
    )->with([false, true]);

    it(
        'expands CSS spread items without evaluating the ready values a second time',
        function () {
            $source = new VariableReferenceNode('spread');
            $items = [new SassString('#{$keep}', true), new SassNumber(2)];
            $evaluation = mock(AstValueEvaluatorInterface::class);
            $evaluation->shouldReceive('evaluate')->once()->with($source, $this->env)
                ->andReturn(new SassList($items, 'space'));

            $expanded = (new CssArgumentEvaluator($evaluation))->expandCssCallArguments(
                [new SpreadArgumentNode($source)],
                $this->env,
            );

            expect($expanded)->toHaveCount(1)
                ->and($expanded[0])->toBeInstanceOf(SassList::class)
                ->and($expanded[0]->items)->toBe($items)
                ->and($expanded[0]->separator)->toBe('comma');
        },
    );

    it('omits an empty spread list', function () {
        $source = new SpreadArgumentNode(new ListNode());
        expect($this->evaluator->expandCssCallArguments([$source], $this->env))->toBe([]);
    });

    it(
        'resolves leaves inside CSS lists and nested calls while preserving literal operators',
        function (bool $function) {
            $ready = new SassString('resolved');
            $this->env->getCurrentScope()->setVariable('value', $ready);
            $syntax = new VariableReferenceNode('value');
            $list = new ListNode([
                $syntax,
                new StringNode('and'),
                new StringNode('literal'),
            ], 'space');
            $argument = $function ? new FunctionNode('opaque', [$list]) : $list;

            expect($this->evaluator->canReuseCallArgumentsForCss([$argument]))->toBe($function);

            [$value] = $this->evaluator->expandCssCallArguments([$argument], $this->env);
            if ($function) {
                expect($value)->toBeInstanceOf(SassCssFunction::class)
                    ->and($value->name)->toBe('opaque');
                $value = $value->arguments[0];
            }

            expect($value)->toBeInstanceOf(SassList::class)
                ->and($value->items[0])->toBe($ready)
                ->and($value->items[1])->toEqual(new SassString('and'))
                ->and($value->items[2])->toEqual(new SassString('literal'))
                ->and($list->items[0])->toBe($syntax);
        },
    )->with([false, true]);

    it(
        'resolves CSS list leaves inside positional and keyword entries of nested argument lists',
        function () {
            $value = new SassString('resolved');
            $this->env->getCurrentScope()->setVariable('value', $value);
            $expression = new VariableReferenceNode('value');
            $leaf = new ListNode([$expression, new StringNode('or')]);
            $argument = new ArgumentListNode(
                [$leaf],
                'comma',
                true,
                ['tone' => $leaf],
            );

            expect($this->evaluator->canReuseCallArgumentsForCss([$argument]))->toBeFalse();

            [$expanded] = $this->evaluator->expandCssCallArguments([$argument], $this->env);
            $list = new SassList([$value, new SassString('or')]);

            expect($expanded)->toBeInstanceOf(SassArgumentList::class)
                ->and($expanded->items)->toEqual([$list])
                ->and($expanded->keywords)->toEqual(['tone' => $list])
                ->and($expanded->bracketed)->toBeTrue()
                ->and($argument->keywords['tone'])->toBe($leaf);
        },
    );

    it('preserves the CSS function when evaluating the nested call fails', function () {
        $left = new StringNode('a');
        $operator = new StringNode('and');
        $right = new StringNode('b');
        $function = new FunctionNode('opaque', [new ListNode([$left, $operator, $right])]);
        $evaluation = mock(AstValueEvaluatorInterface::class);
        $evaluation->shouldReceive('evaluate')->once()->with($function, $this->env)
            ->andThrow(UndefinedSymbolException::variable('missing'));
        $evaluation->shouldReceive('evaluate')->once()->with($left, $this->env)->andReturn(
            new SassString('a'),
        );
        $evaluation->shouldReceive('evaluate')->once()->with($operator, $this->env)->andReturn(
            new SassString('and'),
        );
        $evaluation->shouldReceive('evaluate')->once()->with($right, $this->env)->andReturn(
            new SassString('b'),
        );

        expect((new CssArgumentEvaluator($evaluation))->expandCssCallArguments([
            $function,
        ], $this->env), )
            ->toEqual([new SassCssFunction('opaque', [new SassList([
                new SassString('a'), new SassString('and'), new SassString('b'),
            ])])]);
    });

    it(
        'passes a computed map through to CSS validation without turning its entries into positional operands',
        function () {
            $key = new SassString('key');
            $value = new SassNumber(1);
            $this->env->getCurrentScope()->setVariable('key', $key);
            $this->env->getCurrentScope()->setVariable('value', $value);
            $syntax = new MapNode([
                new MapPair(new VariableReferenceNode('key'), new VariableReferenceNode(
                    'value',
                )),
            ]);

            $expanded = $this->evaluator->expandCssCallArguments([$syntax], $this->env);
            expect($expanded)->toEqual([new SassMap([['key' => $key, 'value' => $value]])])
                ->and(fn() => CssValueValidator::validateArguments($expanded))
                ->toThrow(InvalidCssValueException::class, 'Maps are not valid CSS values.');
        },
    );

    it('rejects keyword syntax in nested CSS function arguments', function () {
        $reference = new VariableReferenceNode('must-not-evaluate');
        $named = new NamedArgumentNode('tone', $reference);
        $argument = new FunctionNode('opaque', [$named, new ListNode([new StringNode('or')])]);

        expect(fn() => $this->evaluator->expandCssCallArguments([$argument], $this->env))
            ->toThrow(
                InvalidCssValueException::class,
                "Plain CSS functions don't support keyword arguments.",
            )
            ->and($named->value)->toBe($reference);
    });

    it(
        'preserves a literal slash or delegates parenthesized division to normal expression evaluation',
        function (int $parenthesized) {
            $node = new ListNode(
                [
                    new NumberNode(6),
                    new StringNode('/', isSlashOperator: true),
                    new NumberNode(2),
                ],
                'space',
                parenthesized: $parenthesized,
            );

            expect($this->evaluator->canReuseCallArgumentsForCss([$node]))->toBeFalse();

            [$value] = $this->evaluator->expandCssCallArguments([$node], $this->env);
            if ($parenthesized === 0) {
                expect($value)->toEqual(new SassList([
                    new SassNumber(6),
                    new SassSlashOperator(),
                    new SassNumber(2),
                ]), );
            } else {
                expect($value)->toBeInstanceOf(SassNumber::class)
                    ->and((float) $value->value)->toBe(3.0);
            }
        },
    )->with([0, 1]);

    it('does not treat comma separated triples as slash chains', function () {
        $list = new ListNode([
            new NumberNode(1, 'px'),
            new StringNode('/'),
            new NumberNode(2, 'px'),
        ], 'comma');

        expect($this->evaluator->canReuseCallArgumentsForCss([$list]))->toBeTrue()
            ->and($this->evaluator->expandCssCallArguments([$list], $this->env))
            ->toEqual([new SassList([
                new SassNumber(1, 'px'),
                new SassString('/'),
                new SassNumber(2, 'px'),
            ], 'comma')], );
    });

    it('evaluates a map with nested grouping as one value before CSS validation', function () {
        $map = new MapNode([
            new MapPair(new StringNode('token'), new ListNode([
                new NumberNode(1),
            ], parenthesized: 1)),
        ]);
        $result = new SassMap([['key' => new SassString('token'), 'value' => new SassNumber(
            1,
        )]]);
        $evaluation = mock(AstValueEvaluatorInterface::class);
        $evaluation->shouldReceive('evaluate')->once()->with($map, $this->env)->andReturn(
            $result,
        );
        $arguments = new CssArgumentEvaluator($evaluation);

        expect($arguments->canReuseCallArgumentsForCss([$map]))->toBeFalse()
            ->and($arguments->expandCssCallArguments([$map], $this->env))->toBe([$result]);
    });
});
