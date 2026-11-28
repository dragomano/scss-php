<?php

declare(strict_types=1);

use Bugo\SCSS\Builtins\Color\Conversion\ColorValueConverter;
use Bugo\SCSS\Nodes\ListNode;
use Bugo\SCSS\Nodes\NumberNode;
use Bugo\SCSS\Nodes\StringNode;
use Bugo\SCSS\Output\ValueSerializer;
use Bugo\SCSS\Runtime\Environment;
use Bugo\SCSS\Services\ArithmeticEvaluator;
use Bugo\SCSS\Services\ArithmeticListEvaluator;
use Bugo\SCSS\Services\ArithmeticListEvaluatorInterface;
use Bugo\SCSS\Services\DiagnosticMessageEvaluator;
use Bugo\SCSS\Services\Evaluation\EvaluationOptions;
use Bugo\SCSS\Services\Evaluation\ValueEvaluatorInterface;
use Bugo\SCSS\Style;
use Bugo\SCSS\Values\NamedColorCompressor;
use Bugo\SCSS\Values\SassList;
use Bugo\SCSS\Values\SassNumber;
use Bugo\SCSS\Values\SassString;
use Bugo\SCSS\Values\SassValue;
use Tests\Support\RuntimeFactory;

describe('DiagnosticMessageEvaluator', function () {
    beforeEach(function () {
        $this->values     = mock(ValueEvaluatorInterface::class);
        $this->arithmetic = mock(ArithmeticListEvaluatorInterface::class);
        $this->evaluator  = new DiagnosticMessageEvaluator(
            $this->values,
            $this->arithmetic,
            new NamedColorCompressor(),
        );
        $this->env        = new Environment();
    });

    it('requests slash preservation without applying arithmetic a second time', function () {
        $value = new ListNode([
            new StringNode('ratio'),
            new NumberNode(10),
            new StringNode('/'),
            new NumberNode(2),
        ]);
        $ready = new SassList([
            new SassString('ratio'),
            new SassNumber(10),
            new SassString('/'),
            new SassNumber(2),
        ]);

        $this->values->shouldReceive('evaluate')->once()
            ->with(
                $value,
                $this->env,
                EvaluationOptions::default()->withSkipSlashArithmetic(),
            )->andReturn($ready);

        $this->arithmetic->shouldNotReceive('evaluate');

        expect($this->evaluator->evaluate($value, $this->env))->toBe($ready);
    });

    it('evaluates scalar messages using the default options', function () {
        $message = new StringNode('hello');
        $ready = new SassString('hello');

        $this->values->shouldReceive('evaluate')->once()
            ->with($message, $this->env, EvaluationOptions::default())->andReturn($ready);
        $this->arithmetic->shouldNotReceive('evaluate');

        expect($this->evaluator->evaluate($message, $this->env))->toBe($ready);
    });

    it(
        'uses non-strict arithmetic or preserves the evaluated list',
        function (?SassValue $arithmeticResult) {
            $message   = new StringNode('value');
            $evaluated = new SassList([
                new SassNumber(1),
                new SassString('+'),
                new SassNumber(2),
            ]);

            $this->values->shouldReceive('evaluate')->once()
                ->with(
                    $message,
                    $this->env,
                    EvaluationOptions::default(),
                )->andReturn($evaluated);
            $this->arithmetic->shouldReceive('evaluate')->once()
                ->with($evaluated, false, $this->env)->andReturn($arithmeticResult);

            expect($this->evaluator->evaluate($message, $this->env))->toBe(
                $arithmeticResult ?? $evaluated,
            );
        },
    )->with([
        'arithmetic result' => [fn() => new SassNumber(3)],
        'list fallback'     => [null],
    ]);

    it('compresses the evaluated value only when requested', function (bool $compressColors) {
        $message   = new StringNode('variable');
        $evaluated = new SassString('red');

        $this->values->shouldReceive('evaluate')->once()
            ->with($message, $this->env, EvaluationOptions::default())->andReturn($evaluated);

        expect($this->evaluator->evaluate($message, $this->env, $compressColors))
            ->toEqual(
                $compressColors ? (new ColorValueConverter())->fromLiteral('#f00') : $evaluated,
            );
    })->with([true, false]);

    it('preserves slash-separated diagnostic messages', function () {
        $runtime = RuntimeFactory::createRuntime();
        $env     = new Environment();
        $list    = new ListNode([
            new NumberNode(10),
            new StringNode('/'),
            new NumberNode(2),
        ], 'space');

        $evaluator = new DiagnosticMessageEvaluator(
            $runtime->evaluation(),
            new ArithmeticListEvaluator(
                new ArithmeticEvaluator(),
                new ValueSerializer(),
                Style::EXPANDED,
            ),
            new NamedColorCompressor(),
        );

        $result = $evaluator->evaluate($list, $env);

        expect($result)->toBeInstanceOf(SassList::class)
            ->and($runtime->render()->formatValue($result))->toContain('/');
    });

    it(
        'uses non-strict arithmetic results when evaluating computed diagnostic lists',
        function () {
            $env  = new Environment();
            $list = new ListNode(
                [
                    new NumberNode(1),
                    new StringNode('+'),
                    new NumberNode(2),
                ],
                'space',
                isComputed: true,
            );

            $evaluator = new DiagnosticMessageEvaluator(
                RuntimeFactory::createRuntime()->evaluation(),
                new ArithmeticListEvaluator(
                    new ArithmeticEvaluator(),
                    new ValueSerializer(),
                    Style::EXPANDED,
                ),
                new NamedColorCompressor(),
            );

            expect($evaluator->evaluate($list, $env))->toEqual(
                new SassNumber(3, isLiteral: false),
            );
        },
    );
});
