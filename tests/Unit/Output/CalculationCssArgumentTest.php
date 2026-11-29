<?php

declare(strict_types=1);

use Bugo\SCSS\Exceptions\InvalidCssValueException;
use Bugo\SCSS\Output\CssFunctionResultBuilder;
use Bugo\SCSS\Output\ValueSerializer;
use Bugo\SCSS\Output\ValueSerializerInterface;
use Bugo\SCSS\Style;
use Bugo\SCSS\Values\CalculationOperator;
use Bugo\SCSS\Values\SassArgumentList;
use Bugo\SCSS\Values\SassBoolean;
use Bugo\SCSS\Values\SassCalculation;
use Bugo\SCSS\Values\SassCalculationSequence;
use Bugo\SCSS\Values\SassColor;
use Bugo\SCSS\Values\SassCssFunction;
use Bugo\SCSS\Values\SassFunctionRef;
use Bugo\SCSS\Values\SassList;
use Bugo\SCSS\Values\SassMap;
use Bugo\SCSS\Values\SassMixin;
use Bugo\SCSS\Values\SassModule;
use Bugo\SCSS\Values\SassNull;
use Bugo\SCSS\Values\SassNumber;
use Bugo\SCSS\Values\SassSlashOperator;
use Bugo\SCSS\Values\SassString;
use Bugo\SCSS\Values\SassValue;

describe('Canonical calculation arguments', function () {
    it(
        'formats prepared calls without changing their data',
        function (SassCalculation $value, string $expected) {
            $snapshot = serialize($value);
            $result   = (new CssFunctionResultBuilder())->build('outer', [$value]);

            expect($result->value)->toBe($expected)
                ->and($result->quoted)->toBeFalse()
                ->and(serialize($value))->toBe($snapshot);
        },
    )->with([
        'opaque argument' => [fn() => new SassCalculation('calc', [
            new SassString('var(--x)'),
        ]), 'outer(calc(var(--x)))'],
        'name case' => [fn() => new SassCalculation('MIN', [
            new SassNumber(1, 'px'),
            new SassNumber(2, '%'),
        ]), 'outer(min(1px, 2%))'],
        'infinity' => [fn() => new SassCalculation('min', [
            new SassNumber(INF, 'px'),
            new SassNumber(2, '%'),
        ]), 'outer(min(infinity * 1px, 2%))'],
        'negative infinity' => [fn() => new SassCalculation('max', [
            new SassNumber(-INF, 'px'),
            new SassNumber(2, '%'),
        ]), 'outer(max(-infinity * 1px, 2%))'],
        'NaN' => [fn() => new SassCalculation('hypot', [
            new SassNumber(NAN, 'px'),
            new SassNumber(2, '%'),
        ]), 'outer(hypot(NaN * 1px, 2%))'],
        'nested calculation' => [fn() => new SassCalculation('MAX', [
            new SassCalculation('MIN', [new SassNumber(1, 'px'), new SassNumber(2, '%')]),
            new SassString('var(--x)'),
        ]), 'outer(max(min(1px, 2%), var(--x)))'],
        'CSS fallback' => [fn() => new SassCalculation('calc', [
            new SassCssFunction('var', [new SassString('--x'), new SassString('quoted', true)]),
        ]), 'outer(calc(var(--x, "quoted")))'],
        'opaque CSS name' => [fn() => new SassCalculation('abs', [
            new SassCssFunction('CALC', [new SassString('var(--x)')]),
        ]), 'outer(abs(CALC(var(--x))))'],
        'round strategy' => [fn() => new SassCalculation('ROUND', [
            new SassString('up'),
            new SassString('var(--x)'),
            new SassNumber(0.5, 'px'),
        ]), 'outer(round(up, var(--x), 0.5px))'],
        'decoded newline' => [fn() => new SassCalculation('calc', [
            new SassString("var(--x)\n+ 1px"),
        ]), 'outer(calc(var(--x) + 1px))'],
    ]);

    it(
        'preserves opaque calculation text without rewriting operators or quoted content',
        function (string $text) {
            $value    = new SassCalculation('calc', [new SassString($text)]);
            $snapshot = serialize($value);

            expect((new CssFunctionResultBuilder())->build('outer', [$value])->value)->toBe(
                'outer(calc(' . $text . '))',
            )
                ->and(serialize($value))->toBe($snapshot);
        },
    )->with([
        'var(--x) + -2px',
        'var(--x) - -2px',
        'var(--x, " + -")',
        'var(--x, " - -")',
        'A + - B',
    ], );

    it('keeps prepared calculations in nested CSS calls and lists', function () {
        $value     = new SassCalculation('MIN', [
            new SassNumber(0.5, 'px'),
            new SassNumber(1, '%'),
        ]);
        $arguments = [
            new SassList(
                [
                    new SassCssFunction('middle', [$value]),
                    SassNull::instance(),
                    new SassString('null'),
                ],
                'comma',
                true,
            ),
        ];

        expect((new CssFunctionResultBuilder())->build('outer', $arguments)->value)
            ->toBe('outer([middle(min(0.5px, 1%)), null])');
    });

    it('leaves simplification to the calculation owner', function () {
        $value    = new SassCalculation('min', [
            new SassNumber(1, 'px'),
            new SassNumber(2, 'px'),
        ]);
        $snapshot = serialize($value);

        expect((new CssFunctionResultBuilder())->build('outer', [$value])->value)->toBe(
            'outer(min(1px, 2px))',
        )
            ->and(serialize($value))->toBe($snapshot);
    });

    it('keeps display serialization and explicit CSS call semantics separate', function () {
        $arguments  = [new SassNumber(INF, 'px'), new SassNumber(0.5, '%')];
        $value      = new SassCalculation('MIN', $arguments);
        $serializer = new ValueSerializer();
        $builder    = new CssFunctionResultBuilder($serializer);

        expect($serializer->serialize($value, Style::COMPRESSED))->toBe(
            'MIN(calc(infinity * 1px), .5%)',
        )
            ->and($builder->build('outer', [$value])->value)->toBe(
                'outer(min(infinity * 1px, 0.5%))',
            )
            ->and(
                $builder->build('outer', [new SassCssFunction('MIN', $arguments)])->value,
            )->toBe(
                'outer(MIN(calc(infinity * 1px), 0.5%))',
            );
    });

    it(
        'rejects invalid direct calculation operands before output',
        function (SassValue $invalid) {
            expect(fn() => (new CssFunctionResultBuilder())->build('outer', [
                new SassCalculation('calc', [$invalid]),
            ]), )
                ->toThrow(InvalidCssValueException::class, 'Unsupported calculation operand:');
        },
    )->with([
        'quoted string' => [fn() => new SassString('var(--x)', true)],
        'boolean'       => [fn() => SassBoolean::fromBool(true)],
        'null'          => [fn() => SassNull::instance()],
        'color'         => [fn() => new SassColor('rgb', [1.0, 2.0, 3.0])],
        'list'          => [fn() => new SassList([new SassNumber(1)])],
        'argument list' => [fn() => new SassArgumentList([new SassNumber(1)])],
        'map'           => [fn() => new SassMap([])],
        'function'      => [fn() => new SassFunctionRef('a')],
        'mixin'         => [fn() => new SassMixin('a')],
        'module'        => [fn() => new SassModule(builtinName: 'math')],
    ]);

    it('retains readiness guards for structural operands', function (SassValue $unprepared) {
        expect(fn() => (new CssFunctionResultBuilder())->build('outer', [
            new SassCalculation('calc', [$unprepared]),
        ]), )
            ->toThrow(LogicException::class, 'Canonical CSS argument is not prepared:');
    })->with([
        'sequence' => [fn() => new SassCalculationSequence([CalculationOperator::Add])],
        'slash'    => [fn() => new SassSlashOperator()],
        'operator' => [fn() => CalculationOperator::Divide],
        'unknown'  => [fn() => new class implements SassValue {}],
    ]);

    it('validates all arguments before using the calculation operand port', function () {
        $serializer = new class implements ValueSerializerInterface {
            public array $calls = [];

            public function serialize(SassValue $value, Style $style = Style::EXPANDED): string
            {
                $this->calls[] = ['value', $value, $style];

                return $value instanceof SassString ? $value->value : 'atom';
            }

            public function serializeCalculationOperand(
                SassNumber $number,
                Style $style = Style::EXPANDED,
                bool $canonicalArgument = false,
            ): string {
                $this->calls[] = ['operand', $number, $style, $canonicalArgument];

                return 'operand';
            }
        };

        $builder  = new CssFunctionResultBuilder($serializer);
        $number   = new SassNumber(INF, 'px');
        $name     = new SassString('--x');
        $fallback = new SassNumber(0.5, 'px');
        $valid    = new SassCalculation('MIN', [
            $number,
            new SassCssFunction('var', [$name, $fallback]),
        ]);
        $invalid  = new SassCalculation('calc', [new SassString('quoted', true)]);

        expect(fn() => $builder->build('outer', [
            $valid,
            new SassCssFunction('middle', [$invalid]),
        ]), )
            ->toThrow(InvalidCssValueException::class)
            ->and($serializer->calls)->toBe([])
            ->and($builder->build('outer', [$valid])->value)->toBe(
                'outer(min(operand, var(--x, atom)))',
            )
            ->and($serializer->calls)->toEqual([
                ['value', $name, Style::EXPANDED],
                ['value', $fallback, Style::EXPANDED],
                ['operand', $number, Style::EXPANDED, true],
                ['value', new SassString('var(--x, atom)'), Style::EXPANDED],
            ])
            ->and($serializer->calls[2][1])->toBe($number);
    });
});
