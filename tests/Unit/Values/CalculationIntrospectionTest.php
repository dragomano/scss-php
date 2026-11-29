<?php

declare(strict_types=1);

use Bugo\SCSS\Output\ValueSerializerInterface;
use Bugo\SCSS\Style;
use Bugo\SCSS\Values\CalculationIntrospection;
use Bugo\SCSS\Values\CalculationOperator;
use Bugo\SCSS\Values\SassBoolean;
use Bugo\SCSS\Values\SassCalculation;
use Bugo\SCSS\Values\SassCalculationGroup;
use Bugo\SCSS\Values\SassCalculationOperation;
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

describe('Calculation introspection', function () {
    it(
        'returns a quoted canonical name without visiting the arguments',
        function (string $name) {
            $input  = new SassCalculation(strtoupper($name), [
                new class implements SassValue {},
            ]);
            $query  = new CalculationIntrospection();
            $result = $query->name($input);

            expect($result->value)->toBe($name)->and($result->quoted)->toBeTrue()
                ->and($input->name)->toBe(strtoupper($name));
        },
    )->with(SassCalculation::SUPPORTED_FUNCTIONS);

    it('retains numeric string and nested calculation objects and their metadata', function () {
        $number = new SassNumber(NAN, 'px/s');
        $zero   = new SassNumber(-1.0 * 0.0);
        $text   = new SassString("var(--λ)\r\n");
        $nested = new SassCalculation('min', [new SassNumber(1, 'px'), new SassNumber(2, '%')]);
        $input  = new SassCalculation('clamp', [$number, $zero, $text, $nested]);
        $before = serialize($input);
        $result = (new CalculationIntrospection())->arguments($input);

        expect($result->items)->toBe([$number, $zero, $text, $nested])
            ->and($result->separator)->toBe('comma')->and($result->bracketed)->toBeFalse()
            ->and(serialize($input))->toBe($before)
            ->and(fdiv(1.0, $zero->value))->toBe(-INF);
    });

    it('projects a math operation to a string without evaluating or mutating it', function () {
        $operation = new SassCalculationOperation(
            CalculationOperator::Add,
            new SassNumber(1),
            new SassNumber(2),
        );
        $input     = new SassCalculation('calc', [$operation]);
        $result    = (new CalculationIntrospection())->arguments($input);

        expect($result->items[0])->toBeInstanceOf(SassString::class);

        /** @var SassString $text */
        $text = $result->items[0];
        expect($text->value)->toBe('1 + 2')->and($text->quoted)->toBeFalse()
            ->and($input->arguments[0])->toBe($operation);
    });

    it('unwraps transparent mathematical groups and retains the underlying value', function () {
        $number = new SassNumber(2, 'px');
        $nested = new SassCalculation('min', [$number, new SassNumber(3, '%')]);
        $input  = new SassCalculation('min', [
            new SassCalculationGroup($number, 3),
            new SassCalculationGroup($nested),
        ]);

        expect((new CalculationIntrospection())->arguments($input)->items)->toBe(
            [$number, $nested],
        );
    });

    it(
        'returns a comma list for an empty argument collection without performing source arity validation',
        function () {
            $result = (new CalculationIntrospection())->arguments(new SassCalculation('calc'));

            expect($result->items)->toBe([])->and($result->separator)->toBe('comma')->and(
                $result->bracketed,
            )->toBeFalse();
        },
    );

    it(
        'validates the complete tree before invoking the output dependency',
        function (Closure $create) {
            $serializer = new class implements ValueSerializerInterface {
                public int $calls = 0;

                public function serialize(
                    SassValue $value,
                    Style $style = Style::EXPANDED,
                ): string {
                    $this->calls++;

                    return 'formatted';
                }

                public function serializeCalculationOperand(
                    SassNumber $number,
                    Style $style = Style::EXPANDED,
                    bool $canonicalArgument = false,
                ): string {
                    throw new LogicException('Unexpected number serialization.');
                }
            };

            $query   = new CalculationIntrospection($serializer);
            $valid   = new SassCalculationOperation(
                CalculationOperator::Add,
                new SassNumber(1),
                new SassNumber(2),
            );
            $invalid = new SassCalculation('calc', [
                $valid,
                new SassCalculation('min', [$create()]),
            ]);

            expect(fn() => $query->arguments($invalid))->toThrow(LogicException::class)
                ->and($serializer->calls)->toBe(0);

            $result = $query->arguments(new SassCalculation('calc', [$valid]));
            expect($serializer->calls)->toBe(1)->and($result->items[0])->toBeInstanceOf(
                SassString::class,
            );

            /** @var SassString $text */
            $text = $result->items[0];
            expect($text->value)->toBe('formatted')->and($text->quoted)->toBeFalse();
        },
    )->with([
        'quoted string'         => [fn() => new SassString('x', true)],
        'bool'                  => [fn() => SassBoolean::fromBool(false)],
        'null'                  => [fn() => SassNull::instance()],
        'color'                 => [fn() => new SassColor('rgb', [1.0, 2.0, 3.0])],
        'list'                  => [fn() => new SassList()],
        'map'                   => [fn() => new SassMap([])],
        'function'              => [fn() => new SassFunctionRef('calc')],
        'mixin'                 => [fn() => new SassMixin('x')],
        'module'                => [fn() => new SassModule()],
        'operator'              => [fn() => CalculationOperator::Add],
        'slash'                 => [fn() => new SassSlashOperator()],
        'grouped string'        => [fn() => new SassCalculationGroup(new SassString(
            'var(--x)',
        ))],
        'grouped bool'          => [fn() => new SassCalculationGroup(SassBoolean::fromBool(
            true,
        ))],
        'invalid right operand' => [fn() => new SassCalculationOperation(
            CalculationOperator::Add,
            new SassNumber(1),
            new SassList(),
        )],
        'unknown'               => [fn() => new class implements SassValue {}],
    ]);

    it('projects opaque sequences and ready CSS calls as Sass strings', function () {
        $number = new SassNumber(2);
        $call = new SassCssFunction('var', [new SassString('--gap')]);
        $sequence = new SassCalculationSequence([$number, $call]);
        $calc = new SassCalculation('min', [$call, $sequence]);

        expect((new CalculationIntrospection())->arguments($calc)->items)->toEqual([
            new SassString('var(--gap)'),
            new SassString('2 var(--gap)'),
        ])->and($calc->arguments)->toBe([$call, $sequence]);
    });
});
