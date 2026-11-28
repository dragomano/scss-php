<?php

declare(strict_types=1);

use Bugo\SCSS\Output\ValueInspector;
use Bugo\SCSS\Output\ValueSerializerInterface;
use Bugo\SCSS\Runtime\ArgumentListKeywordAccess;
use Bugo\SCSS\Style;
use Bugo\SCSS\Values\CalculationOperator;
use Bugo\SCSS\Values\SassArgumentList;
use Bugo\SCSS\Values\SassCalculation;
use Bugo\SCSS\Values\SassCalculationGroup;
use Bugo\SCSS\Values\SassCalculationOperation;
use Bugo\SCSS\Values\SassCalculationSequence;
use Bugo\SCSS\Values\SassList;
use Bugo\SCSS\Values\SassMap;
use Bugo\SCSS\Values\SassNull;
use Bugo\SCSS\Values\SassNumber;
use Bugo\SCSS\Values\SassSlashOperator;
use Bugo\SCSS\Values\SassString;
use Bugo\SCSS\Values\SassValue;

describe('ValueInspector', function () {
    it('uses the supplied scalar writer with the expanded inspection policy', function () {
        $number = new SassNumber(1, 'px');
        $writer = mock(ValueSerializerInterface::class);
        $writer->shouldReceive('serialize')->once()->with($number, Style::EXPANDED)->andReturn(
            'precise',
        );

        expect((new ValueInspector($writer))->inspect($number))->toBe('precise');
    });

    it(
        'keeps nulls literal null strings and nested grouping without CSS omission',
        function () {
            $null    = SassNull::instance();
            $literal = new SassString('null');
            $quoted  = new SassString('null', true);
            $list    = new SassList([$null, $literal, $quoted], 'comma');
            $map     = new SassMap([['key' => new SassString('key'), 'value' => $list]]);

            expect((new ValueInspector())->inspect($map))->toBe('(key: (null, null, "null"))')
                ->and($list->items)->toBe([$null, $literal, $quoted]);
        },
    );

    it('shows an evaluated list with its slash delimiter', function () {
        $list = new SassList([new SassNumber(1), new SassSlashOperator(), new SassNumber(2)]);

        expect((new ValueInspector())->inspect($list))->toBe('1 / 2');
    });

    it('does not consume keyword arguments or rewrite their metadata', function () {
        $number = new SassNumber(1);
        $args   = new SassArgumentList(
            [
                $number,
            ],
            'comma',
            false,
            ['raw_name' => SassNull::instance()],
        );
        $access = new ArgumentListKeywordAccess();

        expect((new ValueInspector())->inspect($args))->toBe('(1,)')
            ->and($args->items[0])->toBe($number)
            ->and($args->keywords)->toBe(['raw_name' => SassNull::instance()])
            ->and($access->wereAccessed($args))->toBeFalse();
    });

    it(
        'rejects raw structures and unknown kinds before scalar output',
        function (Closure $create) {
            $value  = $create();
            $writer = mock(ValueSerializerInterface::class);
            $writer->shouldNotReceive('serialize');

            expect(fn() => (new ValueInspector($writer))->inspect($value))->toThrow(
                LogicException::class,
            );
        },
    )->with([
        'operation'              => [fn() => new SassCalculationOperation(
            CalculationOperator::Add,
            new SassNumber(1),
            new SassNumber(2),
        )],
        'group'                  => [fn() => new SassCalculationGroup(new SassNumber(1))],
        'sequence'               => [fn() => new SassCalculationSequence([
            new SassString('var(--x)'),
        ])],
        'operator'               => [fn() => CalculationOperator::Add],
        'slash'                  => [fn() => new SassSlashOperator()],
        'unknown'                => [fn() => new class implements SassValue {}],
        'unprepared calculation' => [fn() => new SassCalculation('calc', [new SassMap([])])],
    ]);
});
