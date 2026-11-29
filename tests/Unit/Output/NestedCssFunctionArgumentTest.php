<?php

declare(strict_types=1);

use Bugo\SCSS\Exceptions\InvalidCssValueException;
use Bugo\SCSS\Output\CssFunctionResultBuilder;
use Bugo\SCSS\Output\ValueSerializer;
use Bugo\SCSS\Output\ValueSerializerInterface;
use Bugo\SCSS\Style;
use Bugo\SCSS\Values\CalculationOperator;
use Bugo\SCSS\Values\SassArgumentList;
use Bugo\SCSS\Values\SassCalculation;
use Bugo\SCSS\Values\SassCalculationSequence;
use Bugo\SCSS\Values\SassColor;
use Bugo\SCSS\Values\SassCssFunction;
use Bugo\SCSS\Values\SassFunctionRef;
use Bugo\SCSS\Values\SassList;
use Bugo\SCSS\Values\SassMap;
use Bugo\SCSS\Values\SassNull;
use Bugo\SCSS\Values\SassNumber;
use Bugo\SCSS\Values\SassString;
use Bugo\SCSS\Values\SassValue;

describe('Nested canonical CSS function arguments', function () {
    it(
        'prepares nested calls without mutating their arguments',
        function (SassCssFunction $call, string $expected) {
            $snapshot = serialize($call);
            $result   = (new CssFunctionResultBuilder())->build('outer', [$call]);

            expect($result->value)->toBe($expected)
                ->and($result->quoted)->toBeFalse()
                ->and(serialize($call))->toBe($snapshot);
        },
    )->with([
        'empty call'        => [fn() => new SassCssFunction('bar'), 'outer(bar())'],
        'case'              => [fn() => new SassCssFunction('VAR', [
            new SassString('--x'),
            new SassNumber(0.5, 'px'),
        ]), 'outer(VAR(--x, 0.5px))'],
        'nested calls'      => [fn() => new SassCssFunction('middle', [
            new SassCssFunction('inner', [new SassNumber(2)]),
        ]), 'outer(middle(inner(2)))'],
        'null slots'        => [fn() => new SassCssFunction('bar', [
            SassNull::instance(),
            new SassNumber(2),
            SassNull::instance(),
        ]), 'outer(bar(, 2, ))'],
        'null only'         => [fn() => new SassCssFunction('bar', [
            SassNull::instance(),
        ]), 'outer(bar())'],
        'null text'         => [fn() => new SassCssFunction('bar', [
            new SassString('null'),
        ]), 'outer(bar(null))'],
        'quoted text'       => [fn() => new SassCssFunction('bar', [
            new SassString('var(--x)', true),
        ]), 'outer(bar("var(--x)"))'],
        'nested lists'      => [fn() => new SassCssFunction('bar', [
            new SassList(
                [
                    new SassCssFunction('inner'),
                    SassNull::instance(),
                    new SassNumber(2),
                ],
                'comma',
                true,
            ),
        ]), 'outer(bar([inner(), 2]))'],
        'bracketed empty'   => [fn() => new SassCssFunction('bar', [
            new SassList([], bracketed: true),
        ]), 'outer(bar([]))'],
        'slash list'        => [fn() => new SassCssFunction('bar', [
            new SassList([new SassNumber(1), new SassNumber(2)], 'slash'),
        ]), 'outer(bar(1 / 2))'],
        'compound number'   => [fn() => new SassCssFunction('bar', [
            new SassNumber(1, 'px*s'),
        ]), 'outer(bar(calc(1px * 1s)))'],
        'canonical color'   => [fn() => new SassCssFunction('bar', [
            new SassColor('oklab', [0.5, 0.1, 0.2]),
        ]), 'outer(bar(oklab(50% 0.1 0.2)))'],
        'opaque color hint' => [fn() => new SassCssFunction('bar', [
            new SassColor(
                'lab',
                [50.0, 1.0, 2.0],
                representation: new SassCssFunction('hint', [
                    new SassFunctionRef('never-execute'),
                ]),
            ),
        ]), 'outer(bar(lab(50% 1 2)))'],
    ]);

    it('keeps CSS call semantics regardless of the function name', function (string $name) {
        $value = new SassCssFunction($name, [
            new SassString('1px + -2px'),
            new SassNumber(0.5),
        ]);

        expect((new CssFunctionResultBuilder())->build('outer', [$value])->value)
            ->toBe("outer($name(1px + -2px, 0.5))");
    })->with(['calc', 'CALC', 'min', 'lab', 'color', 'rgb']);

    it('keeps canonical nested text separate from display formatting', function () {
        $call       = new SassCssFunction('lab', [
            new SassNumber(0.5),
            new SassNumber(1),
            new SassNumber(2),
        ]);
        $serializer = new ValueSerializer();

        expect($serializer->serialize($call, Style::COMPRESSED))->toBe('lab(.5 1 2)')
            ->and(
                (new CssFunctionResultBuilder($serializer))->build('outer', [$call])->value,
            )->toBe(
                'outer(lab(0.5, 1, 2))',
            );
    });

    it('rejects invalid values within nested calls', function (SassValue $invalid) {
        $call = new SassCssFunction('middle', [
            new SassList([new SassCssFunction('inner', [$invalid])]),
        ]);

        expect(fn() => (new CssFunctionResultBuilder())->build('outer', [$call]))
            ->toThrow(InvalidCssValueException::class);
    })->with([
        'map'                => [fn() => new SassMap([['key' => new SassString(
            'a',
        ), 'value' => new SassNumber(
            1,
        )]])],
        'empty list'         => [fn() => new SassList()],
        'empty map'          => [fn() => new SassMap([])],
        'function reference' => [fn() => new SassFunctionRef('a')],
    ]);

    it('retains readiness guards within nested calls', function (SassValue $unprepared) {
        expect(fn() => (new CssFunctionResultBuilder())->build('outer', [
            new SassCssFunction('inner', [$unprepared]),
        ]), )
            ->toThrow(LogicException::class, 'Canonical CSS argument is not prepared:');
    })->with([
        'calculation sequence' => [fn() => new SassCalculation('calc', [
            new SassCalculationSequence([CalculationOperator::Add]),
        ])],
        'argument list'        => [fn() => new SassArgumentList([new SassNumber(1)])],
        'raw operator'         => [fn() => CalculationOperator::Divide],
    ]);

    it('validates the entire nested tree before serializing atoms', function () {
        $serializer = new class implements ValueSerializerInterface {
            public array $calls = [];

            public function serialize(SassValue $value, Style $style = Style::EXPANDED): string
            {
                $this->calls[] = [$value, $style];

                return 'atom';
            }

            public function serializeCalculationOperand(
                SassNumber $number,
                Style $style = Style::EXPANDED,
                bool $canonicalArgument = false,
            ): string {
                throw new LogicException('Unexpected calculation operand.');
            }
        };

        $builder = new CssFunctionResultBuilder($serializer);
        $number  = new SassNumber(0.5);
        $invalid = new SassCssFunction('inner', [new SassMap([])]);

        expect(fn() => $builder->build('outer', [
            $number,
            new SassCssFunction('middle', [$number, $invalid]),
        ]), )
            ->toThrow(InvalidCssValueException::class)
            ->and($serializer->calls)->toBe([])
            ->and($builder->build(
                'outer',
                [new SassCssFunction('middle', [new SassCssFunction('inner', [$number])])],
            )->value, )
            ->toBe('outer(middle(inner(atom)))')
            ->and($serializer->calls)->toBe([[$number, Style::EXPANDED]]);
    });
});
