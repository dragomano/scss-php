<?php

declare(strict_types=1);

use Bugo\SCSS\Nodes\ArgumentListNode;
use Bugo\SCSS\Nodes\ListNode;
use Bugo\SCSS\Nodes\NamedArgumentNode;
use Bugo\SCSS\Nodes\NumberNode;
use Bugo\SCSS\Nodes\SpreadArgumentNode;
use Bugo\SCSS\Nodes\StringNode;
use Bugo\SCSS\Nodes\VariableReferenceNode;
use Bugo\SCSS\Runtime\Environment;
use Bugo\SCSS\Services\AstValueEvaluatorInterface;
use Bugo\SCSS\Services\CallArgumentResolver;
use Bugo\SCSS\Services\Evaluation\ValueEvaluatorInterface;
use Bugo\SCSS\Services\SlashDivisionEvaluator;
use Bugo\SCSS\Values\SassArgumentList;
use Bugo\SCSS\Values\SassBoolean;
use Bugo\SCSS\Values\SassNumber;
use Bugo\SCSS\Values\SassString;
use Tests\Support\RuntimeFactory;

describe('CallArgumentResolver', function () {
    beforeEach(function () {
        $runtime = RuntimeFactory::createRuntime();

        $this->env      = new Environment();
        $this->resolver = RuntimeFactory::createCallArgumentResolver($runtime);
    });

    it('resolves spread and named call arguments', function () {
        $arguments = $this->resolver->resolveCallArguments([
            new SpreadArgumentNode(new ListNode([
                new StringNode('a'),
                new StringNode('b'),
            ], 'comma')),
            new NamedArgumentNode('width', new NumberNode(10, 'px')),
        ], $this->env);

        expect($arguments->positional)->toHaveCount(2)
            ->and($arguments->named['width'])->toBeInstanceOf(SassNumber::class);
    });

    it('expands builtin spread payload and retains named values', function () {
        $arguments = $this->resolver->resolveCallArguments(
            [
                new SpreadArgumentNode(new ListNode([
                    new NumberNode(1),
                    new NumberNode(2),
                ], 'comma')),
                new NamedArgumentNode('tone', new StringNode('red')),
            ],
            $this->env,
            explicitKeywordsWin: true,
        );

        expect($arguments->positional)->toEqual([new SassNumber(1), new SassNumber(2)])
            ->and($arguments->named)->toEqual(['tone' => new SassString('red')]);
    });

    it('collects named values from expanded spread call arguments', function () {
        $resolved = $this->resolver->resolveCallArguments([
            new SpreadArgumentNode(new ArgumentListNode(
                [new NumberNode(1)],
                keywords: ['color' => new StringNode('red')],
            )),
        ], $this->env);

        $positional = $resolved->positional;
        $named      = $resolved->named;

        expect($positional)->toHaveCount(1)
            ->and($positional[0])->toBeInstanceOf(SassNumber::class)
            ->and($positional[0]->value)->toBe(1)
            ->and($named)->toHaveKey('color')
            ->and($named['color'])->toBeInstanceOf(SassString::class)
            ->and($named['color']->value)->toBe('red');
    });

    it(
        'evaluates builtin syntax in source order and retains explicit keyword priority',
        function () {
            $namedExpression      = new VariableReferenceNode('named');
            $spreadExpression     = new VariableReferenceNode('spread');
            $positionalExpression = new VariableReferenceNode('positional');
            $namedValue           = SassBoolean::fromBool(false);
            $spreadItem           = new SassString('#{kept}', true);
            $spreadKeyword        = new SassString('spread');
            $numericKeyword       = new SassNumber(0);
            $positionalValue      = new SassString('positional');

            $spreadValue = new SassArgumentList([$spreadItem], keywords: [
                'tone' => $spreadKeyword,
                1      => $numericKeyword,
            ]);

            $evaluation = mock(AstValueEvaluatorInterface::class);
            $evaluation->shouldReceive('evaluate')->once()->with(
                $namedExpression,
                $this->env,
            )->ordered()->andReturn($namedValue);
            $evaluation->shouldReceive('evaluate')->once()->with(
                $spreadExpression,
                $this->env,
            )->ordered()->andReturn($spreadValue);
            $evaluation->shouldReceive('evaluate')->once()->with(
                $positionalExpression,
                $this->env,
            )->ordered()->andReturn($positionalValue);

            $recursive = mock(ValueEvaluatorInterface::class);
            $recursive->shouldNotReceive('evaluate');

            $resolver = new CallArgumentResolver(
                $evaluation,
                new SlashDivisionEvaluator($recursive),
            );

            $raw = [
                new NamedArgumentNode('tone', $namedExpression),
                new SpreadArgumentNode($spreadExpression),
                $positionalExpression,
            ];

            $resolved = $resolver->resolveCallArguments(
                $raw,
                $this->env,
                explicitKeywordsWin: true,
            );

            expect($resolved->positional)->toBe([$positionalValue, $spreadItem])
                ->and($resolved->named)->toBe(['tone' => $namedValue, 1 => $numericKeyword])
                ->and($raw[0]->value)->toBe($namedExpression)
                ->and($raw[1]->value)->toBe($spreadExpression)
                ->and($spreadValue->keywords['tone'])->toBe($spreadKeyword);
        },
    );

    it(
        'selects the builtin evaluation policy without evaluating ready operands again',
        function (bool $skipConcatenation, bool $hasSpecialEvaluator) {
            $expression = new VariableReferenceNode('value');
            $value      = new SassString('#{ready}', true);
            $normal     = mock(AstValueEvaluatorInterface::class);
            $special    = $hasSpecialEvaluator ? mock(AstValueEvaluatorInterface::class) : null;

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

            $recursive = mock(ValueEvaluatorInterface::class);
            $recursive->shouldNotReceive('evaluate');

            $resolver = new CallArgumentResolver(
                $normal,
                new SlashDivisionEvaluator($recursive),
                $special,
            );

            expect($resolver->resolveCallArguments(
                [$expression],
                $this->env,
                $skipConcatenation,
            )->positional, )->toBe([$value]);
        },
    )->with([
        'ordinary policy'           => [false, true],
        'skip concatenation policy' => [true, true],
        'missing special policy'    => [true, false],
    ]);
});
