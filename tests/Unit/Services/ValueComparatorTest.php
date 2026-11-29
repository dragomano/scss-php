<?php

declare(strict_types=1);

use Bugo\SCSS\Builtins\Color\Conversion\ColorValueConverter;
use Bugo\SCSS\Exceptions\IncompatibleUnitsException;
use Bugo\SCSS\Output\ValueSerializerInterface;
use Bugo\SCSS\Runtime\CallableDefinition;
use Bugo\SCSS\Runtime\Scope;
use Bugo\SCSS\Services\ValueComparator;
use Bugo\SCSS\Style;
use Bugo\SCSS\Values\CalculationOperator;
use Bugo\SCSS\Values\SassBoolean;
use Bugo\SCSS\Values\SassCalculation;
use Bugo\SCSS\Values\SassCalculationGroup;
use Bugo\SCSS\Values\SassCalculationOperation;
use Bugo\SCSS\Values\SassCalculationSequence;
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

describe('ValueComparator', function () {
    beforeEach(function () {
        $this->colors = new ColorValueConverter();
        $this->comparator = new ValueComparator();
    });

    it('compares booleans colors lists maps and function identities for equality', function () {
        $trueNode       = SassBoolean::fromBool(true);
        $falseNode      = SassBoolean::fromBool(false);
        $sharedFunction = $this->colors->fromFunction(new SassCssFunction('rgb', [
            new SassNumber(255),
            new SassNumber(0),
            new SassNumber(0),
        ]), );

        expect($this->comparator->compare($trueNode, '==', $trueNode))->toBeTrue()
            ->and($this->comparator->compare($trueNode, '==', $falseNode))->toBeFalse()
            ->and($this->comparator->compare(
                $this->colors->fromLiteral('#ABC'),
                '==',
                $this->colors->fromLiteral('#abc'),
            ), )->toBeTrue()
            ->and($this->comparator->compare(
                new SassList([new SassString('a'), new SassNumber(1)], 'space'),
                '==',
                new SassList([new SassString('a'), new SassNumber(1)], 'space'),
            ))->toBeTrue()
            ->and($this->comparator->compare(
                new SassList(
                    [new SassString('a')],
                    'space',
                    true,
                ),
                '==',
                new SassList(
                    [new SassString('a')],
                    'space',
                    false,
                ),
            ))->toBeFalse()
            ->and($this->comparator->compare(
                new SassMap([['key' => new SassString('a'), 'value' => new SassNumber(1)]]),
                '==',
                new SassMap([['key' => new SassString('a'), 'value' => new SassNumber(1)]]),
            ))->toBeTrue()
            ->and($this->comparator->compare(
                new SassMap([['key' => new SassString('a'), 'value' => new SassNumber(1)]]),
                '==',
                new SassMap([['key' => new SassString('a'), 'value' => new SassNumber(2)]]),
            ))->toBeFalse()
            ->and($this->comparator->compare(
                $sharedFunction,
                '==',
                $sharedFunction,
            ), )->toBeTrue()
            ->and($this->comparator->compare(
                $this->colors->fromFunction(new SassCssFunction('rgb', [
                    new SassNumber(255),
                    new SassNumber(0),
                    new SassNumber(0),
                ]), ),
                '==',
                $this->colors->fromFunction(new SassCssFunction('rgb', [
                    new SassNumber(255),
                    new SassNumber(0),
                    new SassNumber(0),
                ]), ),
            ))->toBeTrue()
            ->and($this->comparator->compare(
                $this->colors->fromFunction(new SassCssFunction('rgb', [
                    new SassNumber(255),
                    new SassNumber(0),
                    new SassNumber(0),
                ]), ),
                '==',
                $this->colors->fromFunction(new SassCssFunction('rgb', [
                    new SassNumber(0),
                    new SassNumber(0),
                    new SassNumber(255),
                ]), ),
            ))->toBeFalse();
    });

    it('compares numbers with unit guards and conversions', function () {
        expect($this->comparator->compare(
            new SassNumber(1, 'px'),
            '==',
            new SassNumber(1),
        ), )->toBeFalse()
            ->and($this->comparator->compare(
                new SassNumber(1, 'px'),
                '==',
                new SassNumber(
                    1,
                    'deg',
                ),
            ), )->toBeFalse()
            ->and($this->comparator->compare(
                new SassNumber(2),
                '>',
                new SassNumber(1),
            ), )->toBeTrue()
            ->and($this->comparator->compare(
                new SassNumber(10, 'mm'),
                '==',
                new SassNumber(
                    1,
                    'cm',
                ),
            ), )->toBeTrue()
            ->and(fn() => $this->comparator->compare(
                new SassNumber(1, 'px'),
                '>',
                new SassNumber(
                    1,
                    'deg',
                ),
            ), )
            ->toThrow(IncompatibleUnitsException::class);
    });

    it('compares scalar values and normalizes numeric precision', function () {
        expect($this->comparator->compare(
            new SassString('b'),
            '>',
            new SassString('a'),
        ), )->toBeTrue()
            ->and($this->comparator->compare(
                new SassString('a'),
                '<',
                new SassString('b'),
            ), )->toBeTrue()
            ->and($this->comparator->compare(
                new SassString('same'),
                '==',
                new SassString('same'),
            ), )->toBeTrue()
            ->and($this->comparator->compare(
                new SassString('same'),
                '!=',
                new SassString('same'),
            ), )->toBeFalse()
            // Numbers within 1e-11 fuzzy-equal range (differ by 4e-12 < 5e-12): equal
            ->and($this->comparator->compare(
                new SassNumber(1.000000000004),
                '==',
                new SassNumber(1.0),
            ), )->toBeTrue()
            // Numbers outside 1e-11 range (differ by 4e-11): not equal per spec
            ->and($this->comparator->compare(
                new SassNumber(1.12345678906),
                '==',
                new SassNumber(1.1234567891),
            ), )->toBeFalse();
    });

    it('returns false for list and map mismatches at each comparison guard', function () {
        expect($this->comparator->compare(
            new SassList([new SassString('a')], 'space'),
            '==',
            new SassList([new SassString('a')], 'comma'),
        ))->toBeFalse()
            ->and($this->comparator->compare(
                new SassList([new SassString('a')], 'space'),
                '==',
                new SassList([new SassString('a'), new SassString('b')], 'space'),
            ))->toBeFalse()
            ->and($this->comparator->compare(
                new SassList([new SassString('a')], 'space'),
                '==',
                new SassList([new SassString('b')], 'space'),
            ))->toBeFalse()
            ->and($this->comparator->compare(
                new SassMap([['key' => new SassString('a'), 'value' => new SassNumber(1)]]),
                '==',
                new SassMap([
                    ['key' => new SassString('a'), 'value' => new SassNumber(1)],
                    ['key' => new SassString('b'), 'value' => new SassNumber(2)],
                ]),
            ))->toBeFalse()
            ->and($this->comparator->compare(
                new SassMap([['key' => new SassString('a'), 'value' => new SassNumber(1)]]),
                '==',
                new SassMap([['key' => new SassString('b'), 'value' => new SassNumber(1)]]),
            ))->toBeFalse();
    });

    it(
        'handles numeric inequality branches for incompatible and compatible values',
        function () {
            expect($this->comparator->compare(
                new SassNumber(1, 'px'),
                '!=',
                new SassNumber(1, 'deg'),
            ), )->toBeTrue()
                ->and($this->comparator->compare(
                    new SassNumber(2),
                    '==',
                    new SassNumber(2),
                ), )->toBeTrue()
                ->and($this->comparator->compare(
                    new SassNumber(2),
                    '!=',
                    new SassNumber(2),
                ), )->toBeFalse();
        },
    );

    it('compares css functions independently of the color comparison path', function () {
        $first = new SassCssFunction('custom', [new SassNumber(1, 'px')]);

        expect($this->comparator->compare($first, '==', $first))->toBeTrue()
            ->and($this->comparator->compare(
                $first,
                '==',
                new SassCssFunction('custom', [
                    new SassNumber(2, 'px'),
                ]),
            ), )->toBeFalse()
            ->and($this->comparator->compare(
                $first,
                '==',
                new SassCssFunction('custom', []),
            ), )->toBeFalse()
            ->and($this->comparator->compare(
                $first,
                '==',
                new SassCssFunction('custom', [
                    new SassNumber(1, 'px'),
                ]),
            ), )->toBeTrue();
    });

    it('compares text values for unrecognized color spellings', function () {
        expect($this->comparator->compare(
            new SassString('not-a-color'),
            '==',
            new SassString('not-a-color'),
        ))->toBeTrue()
            ->and($this->comparator->compare(
                new SassString('not-a-color'),
                '==',
                new SassString('different'),
            ))->toBeFalse();
    });

    it('returns false when CSS calls have different names', function () {
        expect($this->comparator->compare(
            new SassCssFunction('rgb', [new SassNumber(1)]),
            '==',
            new SassCssFunction('hsl', [new SassNumber(1)]),
        ))->toBeFalse();
    });

    it('distinguishes a missing color channel from zero', function () {
        expect($this->comparator->compare(
            $this->colors->fromFunction(new SassCssFunction('rgb', [
                new SassNumber(1),
                new SassString('none'),
                new SassNumber(3),
            ]), ),
            '==',
            $this->colors->fromFunction(new SassCssFunction('rgb', [
                new SassNumber(1),
                new SassNumber(0),
                new SassNumber(3),
            ]), ),
        ))->toBeFalse();
    });

    it(
        'treats powerless missing channels as insignificant during cross type equality',
        function () {
            $hueNone = ($this->colors->fromFunction(new SassCssFunction('hsl', [new SassList([
                new SassNumber(120),
                new SassString('none'),
                new SassNumber(0),
            ], 'space')])) ?? new SassString('hsl'));

            $lightnessNone = ($this->colors->fromFunction(
                new SassCssFunction('hsl', [new SassList([
                    new SassNumber(120),
                    new SassNumber(0),
                    new SassString('none'),
                ], 'space')]),
            ) ?? new SassString('hsl'));

            $nonChannelNone = ($this->colors->fromFunction(
                new SassCssFunction('hsl', [new SassList([
                    new SassNumber(120),
                    new SassNumber(0),
                    new SassNumber(0),
                    new SassString('none'),
                ], 'space')]),
            ) ?? new SassString('hsl'));

            expect($this->comparator->compare(
                $hueNone,
                '==',
                $this->colors->fromLiteral('red'),
            ), )->toBeFalse()
                ->and($this->comparator->compare(
                    $lightnessNone,
                    '==',
                    $this->colors->fromLiteral('red'),
                ), )->toBeFalse()
                ->and($this->comparator->compare(
                    $nonChannelNone,
                    '==',
                    $this->colors->fromLiteral('red'),
                ), )->toBeFalse()
                ->and($this->comparator->compare(
                    ($this->colors->fromFunction(new SassCssFunction('hwb', [new SassList([
                        new SassString('none'),
                        new SassNumber(60),
                        new SassNumber(40),
                    ], 'space')]), ) ?? new SassString('hwb')),
                    '==',
                    $this->colors->fromLiteral('red'),
                ), )->toBeFalse()
                ->and($this->comparator->compare(
                    ($this->colors->fromFunction(new SassCssFunction('hwb', [new SassList([
                        new SassString('none'),
                        new SassNumber(60),
                        new SassNumber(40),
                        new SassString('none'),
                    ], 'space')]), ) ?? new SassString('hwb')),
                    '==',
                    $this->colors->fromLiteral('red'),
                ), )->toBeFalse();
        },
    );

    it('handles null channel values during missing channel checks', function () {
        $hueNone = ($this->colors->fromFunction(new SassCssFunction('hsl', [new SassList([
            new SassString('none'),
            new SassString('sat'),
            new SassNumber(50),
        ], 'comma')])) ?? new SassString('hsl'));

        expect($this->comparator->compare(
            $hueNone,
            '==',
            $this->colors->fromLiteral('red'),
        ), )->toBeFalse();
    });

    it('returns false when function or mixin references differ by lock state', function () {
        $definition = new CallableDefinition(
            [],
            [],
            new Scope(),
            1,
        );

        expect($this->comparator->compare(
            new SassFunctionRef('a', lockedDefinition: $definition),
            '==',
            new SassFunctionRef('a'),
        ))->toBeFalse()
            ->and($this->comparator->compare(
                new SassMixin('a', $definition),
                '==',
                new SassMixin('a'),
            ))->toBeFalse();
    });

    it('compares non numeric values with inclusive operators', function () {
        expect($this->comparator->compare(
            new SassString('a'),
            '<=',
            new SassString('b'),
        ), )->toBeTrue();
    });
    it('compares ready containers without formatting and ignores map pair order', function () {
        $comparator = new ValueComparator(mock(ValueSerializerInterface::class));
        $left = new SassMap([
            ['key' => new SassString('size'), 'value' => new SassList([
                new SassNumber(1, 'in'),
                SassNull::instance(),
            ], 'comma')],
            ['key' => new SassString('enabled'), 'value' => SassBoolean::fromBool(false)],
        ]);
        $right = new SassMap([
            ['key' => new SassString('enabled'), 'value' => SassBoolean::fromBool(false)],
            ['key' => new SassString('size'), 'value' => new SassList([
                new SassNumber(96, 'px'),
                SassNull::instance(),
            ], 'comma')],
        ]);

        expect($comparator->compare($left, '==', $right))->toBeTrue()
            ->and($comparator->compare($left, '!=', $right))->toBeFalse()
            ->and($comparator->compare(
                new SassString(' A ', true),
                '==',
                new SassString('a'),
            ), )->toBeFalse()
            ->and($comparator->compare(
                SassBoolean::fromBool(false),
                '==',
                SassNull::instance(),
            ), )->toBeFalse();
    });

    it('preserves reference identity independently of names and captured scopes', function () {
        $scope      = new Scope();
        $definition = new CallableDefinition(
            [],
            [],
            $scope,
            1,
        );
        $other      = new CallableDefinition(
            [],
            [],
            $scope,
            1,
        );

        expect($this->comparator->compare(
            new SassFunctionRef('original', lockedDefinition: $definition),
            '==',
            new SassFunctionRef(
                'alias',
                capturedScope: new Scope(),
                lockedDefinition: $definition,
            ),
        ))->toBeTrue()
            ->and($this->comparator->compare(
                new SassFunctionRef('same', lockedDefinition: $definition),
                '==',
                new SassFunctionRef('same', lockedDefinition: $other),
            ))->toBeFalse()
            ->and($this->comparator->compare(
                new SassFunctionRef(
                    'f',
                    'one',
                ),
                '==',
                new SassFunctionRef('f', 'two'),
            ), )->toBeFalse()
            ->and($this->comparator->compare(
                new SassMixin('a', $definition),
                '==',
                new SassMixin(
                    'b',
                    $definition,
                ),
            ), )->toBeTrue()
            ->and($this->comparator->compare(
                new SassMixin('a', $definition),
                '==',
                new SassMixin(
                    'a',
                    $other,
                ),
            ), )->toBeFalse()
            ->and($this->comparator->compare(
                new SassModule($scope),
                '==',
                new SassModule($scope),
            ), )->toBeTrue()
            ->and($this->comparator->compare(
                new SassModule($scope),
                '==',
                new SassModule(new Scope()),
            ), )->toBeFalse()
            ->and($this->comparator->compare(
                new SassModule(),
                '==',
                new SassModule(),
            ), )->toBeFalse()
            ->and($this->comparator->compare(
                new SassModule(builtinName: 'sass:math'),
                '==',
                new SassModule(builtinName: 'sass:math'),
            ), )->toBeTrue()
            ->and($this->comparator->compare(
                new SassModule($scope),
                '==',
                new SassModule(builtinName: 'sass:math'),
            ), )->toBeFalse();
    });

    it('orders nonnumeric values with the configured serializer and style', function () {
        $left  = new SassString('left');
        $right = new SassString('right');
        $serializer = mock(ValueSerializerInterface::class);
        $serializer->shouldReceive('serialize')->with(
            $left,
            Style::COMPRESSED,
        )->once()->andReturn('a');
        $serializer->shouldReceive('serialize')->with(
            $right,
            Style::COMPRESSED,
        )->once()->andReturn('b');

        expect((new ValueComparator($serializer, Style::COMPRESSED))->compare(
            $left,
            '<',
            $right,
        ), )->toBeTrue();
    });

    it('compares calculation groups and operator tokens as evaluated operands', function () {
        $left = new SassCalculation('calc', [
            new SassCalculationGroup(new SassCalculationSequence([
                new SassNumber(1, 'in'),
                new SassSlashOperator(),
            ])),
        ]);
        $right = new SassCalculation('calc', [
            new SassCalculationGroup(new SassCalculationSequence([
                new SassNumber(96, 'px'),
                CalculationOperator::Divide,
            ])),
        ]);

        expect($this->comparator->compare($left, '==', $right))->toBeTrue()
            ->and($this->comparator->compare($right, '==', $left))->toBeTrue();
    });

    it(
        'compares calculation operations by operator and recursively converted units',
        function () {
            $variable = new SassString('var(--size)');
            $left = new SassCalculation('calc', [
                new SassCalculationOperation(
                    CalculationOperator::Add,
                    $variable,
                    new SassNumber(1, 'in'),
                ),
            ]);
            $right = new SassCalculation('calc', [
                new SassCalculationOperation(
                    CalculationOperator::Add,
                    $variable,
                    new SassNumber(96, 'px'),
                ),
            ]);
            $difference = new SassCalculation('calc', [
                new SassCalculationOperation(
                    CalculationOperator::Subtract,
                    $variable,
                    new SassNumber(96, 'px'),
                ),
            ]);

            expect($this->comparator->compare($left, '==', $right))->toBeTrue()
                ->and($this->comparator->compare($left, '==', $difference))->toBeFalse();
        },
    );

    it(
        'distinguishes a bracketed empty list from an empty map in either operand order',
        function () {
            $list = new SassList(bracketed: true);
            $map  = new SassMap([]);

            expect($this->comparator->compare($list, '==', $map))->toBeFalse()
                ->and($this->comparator->compare($map, '==', $list))->toBeFalse();
        },
    );
});
