<?php

declare(strict_types=1);

use Bugo\SCSS\Nodes\FunctionNode;
use Bugo\SCSS\Nodes\ListNode;
use Bugo\SCSS\Nodes\NumberNode;
use Bugo\SCSS\Output\FunctionSerializer;
use Bugo\SCSS\Output\ValueSerializer;
use Bugo\SCSS\Values\SassCalculation;
use Bugo\SCSS\Values\SassCssFunction;
use Bugo\SCSS\Values\SassList;
use Bugo\SCSS\Values\SassNull;
use Bugo\SCSS\Values\SassNumber;
use Bugo\SCSS\Values\SassSlashOperator;
use Bugo\SCSS\Values\SassString;
use Bugo\SCSS\Values\ValueFactory;

describe(SassCssFunction::class, function () {
    it('distinguishes calculations and ready css calls with the same name', function () {
        $factory = new ValueFactory();
        $syntax  = $factory->fromAst(new FunctionNode('MIN', [new NumberNode(1, 'px')]));
        $ready   = new SassCssFunction('min', [new SassNumber(1, 'px')]);

        expect($syntax)->toBeInstanceOf(SassCalculation::class)
            ->and($ready)->toBeInstanceOf(SassCssFunction::class);

        /** @var SassCalculation $syntax */
        /** @var SassCssFunction $ready */
        expect($syntax->name)->toBe('min')
            ->and($ready->name)->toBe('min')
            ->and((new ValueSerializer())->serialize($syntax))->toBe('min(1px)')
            ->and((new ValueSerializer())->serialize($ready))->toBe('min(1px)');
    });

    it('converts ordinary functions into typed css call data', function () {
        $number = new NumberNode(1.1234567890123, 'px');
        $list   = new ListNode(
            [$number],
            'comma',
            true,
        );
        $source = new FunctionNode('Custom', [$list]);
        $value  = (new ValueFactory())->fromAst($source);

        expect($value)->toBeInstanceOf(SassCssFunction::class);

        /** @var SassCssFunction $value */
        $argument = $value->arguments[0];
        expect($argument)->toBeInstanceOf(SassList::class);

        /** @var SassList $argument */
        $item = $argument->items[0];
        expect($item)->toBeInstanceOf(SassNumber::class);

        /** @var SassNumber $item */
        $number->value     = 99;
        $list->items       = [];
        $source->name      = 'changed';
        $source->arguments = [];

        expect($value->name)->toBe('Custom')
            ->and($argument->separator)->toBe('comma')
            ->and($argument->bracketed)->toBeTrue()
            ->and($item->value)->toBe(1.1234567890123)
            ->and($item->unit)->toBe('px')
            ->and((new ValueSerializer())->serialize($value))->toBe('Custom([1.123456789px])');
    });

    it('preserves nested call and calculation types', function () {
        $value = new SassCssFunction('custom', [
            new SassCalculation('calc', [new SassCssFunction('var')]),
            new SassCssFunction('calc', [new SassNumber(2)]),
        ]);

        expect($value)->toBeInstanceOf(SassCssFunction::class);

        /** @var SassCssFunction $value */
        $calculation = $value->arguments[0];
        expect($calculation)->toBeInstanceOf(SassCalculation::class)
            ->and($value->arguments[1])->toBeInstanceOf(SassCssFunction::class);

        /** @var SassCalculation $calculation */
        expect($calculation->arguments[0])->toBeInstanceOf(SassCssFunction::class)
            ->and((new ValueSerializer())->serialize($value))->toBe(
                'custom(calc(var()), calc(2))',
            );
    });

    it(
        'keeps the legacy modern color layout in the output owner',
        function (string $name, array $arguments, string $expected) {
            $value = new SassCssFunction($name, array_map(
                static fn(string $argument): SassString => new SassString($argument),
                $arguments,
            ));

            expect((new ValueSerializer())->serialize($value))->toBe($expected);
        },
    )->with([
        ['hwb', ['1', '2', '3', '0.5'], 'hwb(1 2 3 / 0.5)'],
        ['color', ['red', 'green', 'blue', 'alpha', '1'], 'color(red green blue alpha / 1)'],
        ['LAB', ['1', '2', '3'], 'LAB(1 2 3)'],
        ['color', [], 'color()'],
    ]);

    it('preserves null quoted and slash arguments without flattening their data', function () {
        $list = new SassList([
            new SassNumber(1, 'px'),
            new SassSlashOperator(),
            new SassNumber(2, 'px'),
        ]);
        $call = new SassCssFunction('custom', [
            SassNull::instance(),
            new SassString('null', true),
            $list,
        ]);

        expect((new ValueSerializer())->serialize($call))->toBe('custom(, "null", 1px/2px)')
            ->and(
                (new ValueSerializer())->serialize(new SassCssFunction('calc', [$list])),
            )->toBe(
                'calc(1px / 2px)',
            )
            ->and($call->arguments[0])->toBeInstanceOf(SassNull::class)
            ->and($call->arguments[1])->toBeInstanceOf(SassString::class)
            ->and($call->arguments[2])->toBe($list);
    });

    it(
        'assembles already formatted calculation fragments without storing css in values',
        function () {
            expect(FunctionSerializer::serialize('calc', ['(var(--x) + -2px)']))->toBe(
                'calc((var(--x) - 2px))',
            )
                ->and(FunctionSerializer::serialize('calc', ['1px - -2px']))->toBe(
                    'calc(1px + 2px)',
                )
                ->and(FunctionSerializer::serialize('custom', ["a\nb", '']))->toBe(
                    "custom(a\nb, )",
                );
        },
    );
});
