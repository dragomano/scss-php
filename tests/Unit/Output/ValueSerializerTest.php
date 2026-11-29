<?php

declare(strict_types=1);

use Bugo\SCSS\Output\ValueSerializer;
use Bugo\SCSS\Style;
use Bugo\SCSS\Values\SassCssFunction;
use Bugo\SCSS\Values\SassList;
use Bugo\SCSS\Values\SassMap;
use Bugo\SCSS\Values\SassNull;
use Bugo\SCSS\Values\SassNumber;
use Bugo\SCSS\Values\SassSlashOperator;
use Bugo\SCSS\Values\SassString;
use Bugo\SCSS\Values\SassValue;

describe(ValueSerializer::class, function () {
    it('rejects an unknown ready value explicitly', function () {
        $value = new class implements SassValue {};

        expect(fn() => (new ValueSerializer())->serialize($value))->toThrow(
            LogicException::class,
            'Unsupported Sass value:',
        );
    });

    it('formats calculation operands without redundant calc wrappers', function () {
        $serializer = new ValueSerializer();

        expect($serializer->serializeCalculationOperand(new SassNumber(INF, 'px')))->toBe(
            'infinity * 1px',
        )
            ->and($serializer->serializeCalculationOperand(new SassNumber(NAN)))->toBe('NaN')
            ->and($serializer->serializeCalculationOperand(new SassNumber(
                0.5,
                'px',
            ), Style::COMPRESSED), )->toBe('.5px');
    });

    it(
        'keeps non-ascii hex text unchanged without locale-dependent classification',
        function () {
            expect((new ValueSerializer())->serialize(new SassString('#éé')))->toBe('#éé');
        },
    );

    it('chooses quotes while retaining the original decoded string', function () {
        $value = new SassString('say "hi"', quoted: true);

        expect((new ValueSerializer())->serialize($value))->toBe('\'say "hi"\'')
            ->and($value->value)->toBe('say "hi"');
    });

    it(
        'omits typed null and nested empty lists before composing CSS slash operands',
        function () {
            $serializer = new ValueSerializer();
            $literal    = new SassString('null');
            $items      = new SassList([
                new SassList([SassNull::instance(), new SassList(), new SassMap([])]),
                $literal,
                new SassSlashOperator(),
                new SassNumber(0.5),
            ]);
            $value      = new SassCssFunction('custom', [
                $items,
                new SassList([], bracketed: true),
                new SassString('null', true),
                SassNull::instance(),
            ]);
            $snapshot   = serialize($value);

            expect($serializer->serialize($value))->toBe('custom(null/0.5, [], "null", )')
                ->and($serializer->serialize($value, Style::COMPRESSED))->toBe(
                    'custom(null/.5, [], "null", )',
                )
                ->and($serializer->serialize(SassNull::instance()))->toBe('null')
                ->and($serializer->serialize(new SassList()))->toBe('()')
                ->and(
                    $serializer->serialize(new SassCssFunction('custom', [new SassList()])),
                )->toBe(
                    'custom(())',
                )
                ->and($serializer->serialize(new SassCssFunction('custom', [
                    new SassList([SassNull::instance()]),
                ])), )->toBe('custom()')
                ->and(serialize($value))->toBe($snapshot);
        },
    );
});
