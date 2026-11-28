<?php

declare(strict_types=1);

use Bugo\SCSS\Output\CssArgumentSerializer;
use Bugo\SCSS\Output\ValueSerializer;
use Bugo\SCSS\Output\ValueSerializerInterface;
use Bugo\SCSS\Style;
use Bugo\SCSS\Values\SassArgumentList;
use Bugo\SCSS\Values\SassBoolean;
use Bugo\SCSS\Values\SassList;
use Bugo\SCSS\Values\SassMap;
use Bugo\SCSS\Values\SassNull;
use Bugo\SCSS\Values\SassNumber;
use Bugo\SCSS\Values\SassString;

use function serialize;

describe('CSS rest argument serialization', function () {
    it(
        'omits empty fragments while preserving literal values and list grouping',
        function (Closure $create, array $expected) {
            $arguments = $create();
            $snapshot  = serialize($arguments);

            expect(CssArgumentSerializer::serializeRestArguments(
                $arguments,
                new ValueSerializer(),
            ), )->toBe($expected)
                ->and(serialize($arguments))->toBe($snapshot);
        },
    )->with([
        'no arguments' => [fn() => [], []],
        'null' => [fn() => [SassNull::instance()], []],
        'null middle' => [fn() => [
            new SassNumber(1),
            SassNull::instance(),
            new SassNumber(2),
        ], ['1', '2']],
        'false and zero' => [fn() => [SassBoolean::fromBool(false), new SassNumber(0)], [
            'false',
            '0',
        ]],
        'empty lists' => [fn() => [
            new SassList(),
            new SassArgumentList(),
            new SassMap([]),
        ], []],
        'null list' => [fn() => [new SassList([SassNull::instance()])], []],
        'empty bracketed list' => [fn() => [new SassList([], bracketed: true)], ['[]']],
        'bracketed nulls' => [fn() => [
            new SassList(
                [SassNull::instance(), new SassList()],
                'comma',
                true,
            ),
        ], ['[]']],
        'empty strings' => [fn() => [new SassString(''), new SassString('', true)], ['""']],
        'literal null' => [fn() => [new SassString('null'), new SassString('null', true)], [
            'null',
            '"null"',
        ]],
        'literal containers' => [fn() => [new SassString('()'), new SassString('[]')], [
            '()',
            '[]',
        ]],
        'comma list literal null' => [fn() => [
            new SassList([new SassString('null'), SassBoolean::fromBool(false)], 'comma'),
        ], ['null, false']],
        'space list literal null' => [fn() => [
            new SassList([
                new SassString('null'),
                SassNull::instance(),
                new SassString('tail'),
            ]),
        ], ['null tail']],
        'arglist keywords' => [fn() => [new SassArgumentList([
            SassNull::instance(),
            new SassNumber(2),
        ], keywords: ['hidden' => new SassString('unused')])], ['2']],
    ]);

    it(
        'delegates ordinary values in canonical style without serializing omitted items',
        function () {
            $value = new SassNumber(4, 'px');

            $serializer = mock(ValueSerializerInterface::class);
            $serializer->shouldReceive('serialize')->once()->with(
                $value,
                Style::EXPANDED,
            )->andReturn('4px');
            $serializer->shouldNotReceive('serializeCalculationOperand');

            expect(CssArgumentSerializer::serializeRestArguments([
                SassNull::instance(),
                new SassList(),
                $value,
            ], $serializer))->toBe(['4px']);
        },
    );
});
