<?php

declare(strict_types=1);

use Bugo\SCSS\Nodes\SpreadArgumentNode;
use Bugo\SCSS\Nodes\VariableReferenceNode;
use Bugo\SCSS\Runtime\Environment;
use Bugo\SCSS\Services\AstValueEvaluatorInterface;
use Bugo\SCSS\Services\CallArgumentResolver;
use Bugo\SCSS\Services\Evaluation\ValueEvaluatorInterface;
use Bugo\SCSS\Services\SlashDivisionEvaluator;
use Bugo\SCSS\Values\SassArgumentList;
use Bugo\SCSS\Values\SassList;
use Bugo\SCSS\Values\SassMap;
use Bugo\SCSS\Values\SassNumber;
use Bugo\SCSS\Values\SassString;
use Bugo\SCSS\Values\SassValue;

describe('Ready spread resolution', function () {
    it(
        'prepares slash operands without sending them back through the evaluator',
        function (bool $builtin) {
            $source   = new VariableReferenceNode('spread');
            $env      = new Environment();
            $slash    = new SassList([
                new SassNumber(1),
                new SassString('/'),
                new SassNumber(2),
            ], 'space');
            $prepared = new SassMap([['key' => new SassString('value'), 'value' => $slash]]);

            $evaluation = mock(AstValueEvaluatorInterface::class);
            $evaluation->shouldReceive('evaluate')->once()->with($source, $env)->andReturn(
                $prepared,
            );

            $recursive = mock(ValueEvaluatorInterface::class);
            $recursive->shouldNotReceive('evaluate');

            $spreadValues = new SlashDivisionEvaluator($recursive);
            $resolver     = new CallArgumentResolver($evaluation, $spreadValues);

            $arguments = $resolver->resolveCallArguments(
                [new SpreadArgumentNode($source)],
                $env,
                explicitKeywordsWin: $builtin,
            );
            $value = $arguments->named['value'];

            expect($value)->toEqual(new SassNumber(0.5, isLiteral: false));
            expect($prepared->pairs[0]['value'])->toBe($slash);
        },
    )->with([false, true]);

    it('evaluates the spread expression once and retains already computed operands', function (
        Closure $create,
        bool $hasPositional,
        bool $hasNamed,
        string $separator,
        bool $builtin,
    ) {
        $value  = new SassString('#{$not_evaluated_again}', true);
        $ready  = $create($value);
        $source = new VariableReferenceNode('spread');
        $env    = new Environment();

        $evaluation = mock(AstValueEvaluatorInterface::class);
        $evaluation->shouldReceive('evaluate')->once()->with($source, $env)->andReturn($ready);

        $recursive = mock(ValueEvaluatorInterface::class);
        $recursive->shouldNotReceive('evaluate');

        $spreadValues = new SlashDivisionEvaluator($recursive);
        $resolver     = new CallArgumentResolver($evaluation, $spreadValues);

        $resolved = $resolver->resolveCallArguments(
            [new SpreadArgumentNode($source)],
            $env,
            explicitKeywordsWin: $builtin,
        );

        expect($resolved->positional)->toBe($hasPositional ? [$value] : []);
        expect($resolved->named)->toBe($hasNamed ? ['raw_name' => $value] : []);
        expect($resolved->separator)->toBe($separator);
    })->with([
        [fn(SassValue $value): SassValue => $value, true, false, 'comma'],
        [fn(SassValue $value): SassValue => new SassList([
            $value,
        ], 'space'), true, false, 'space'],
        [fn(SassValue $value): SassValue => new SassArgumentList(
            [
                $value,
            ],
            'space',
            true,
            ['raw_name' => $value],
        ), true, true, 'space'],
        [fn(SassValue $value): SassValue => new SassMap([['key' => new SassString(
            'raw_name',
        ), 'value' => $value]]), false, true, 'comma'],
        [fn(SassValue $value): SassValue => new SassArgumentList(
            [],
            'space',
            keywords: ['raw_name' => $value],
        ), false, true, 'space'],
    ])->with([false, true]);
});
