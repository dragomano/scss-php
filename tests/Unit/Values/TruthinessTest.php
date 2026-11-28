<?php

declare(strict_types=1);

use Bugo\SCSS\Values\CalculationOperator;
use Bugo\SCSS\Values\SassArgumentList;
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
use Bugo\SCSS\Values\Truthiness;

describe('Sass truthiness', function () {
    it('treats only false and null as false', function (SassValue $value, bool $expected) {
        expect(Truthiness::isTruthy($value))->toBe($expected);
    })->with([
        'false'                 => [fn() => SassBoolean::fromBool(false), false],
        'null'                  => [fn() => SassNull::instance(), false],
        'true'                  => [fn() => SassBoolean::fromBool(true), true],
        'zero'                  => [new SassNumber(0), true],
        'negative zero'         => [new SassNumber(fdiv(0.0, -1.0)), true],
        'negative number'       => [new SassNumber(-1), true],
        'infinity'              => [new SassNumber(INF), true],
        'nan'                   => [new SassNumber(NAN), true],
        'empty unquoted string' => [new SassString(''), true],
        'empty quoted string'   => [new SassString('', true), true],
        'string false'          => [new SassString('false'), true],
        'string null'           => [new SassString('null', true), true],
        'color'                 => [new SassColor(
            'rgb',
            [0.0, 0.0, 0.0],
            0.0,
        ), true],
        'missing color'         => [new SassColor(
            'oklch',
            [null, null, null],
            null,
        ), true],
        'empty list'            => [new SassList(), true],
        'list of false values'  => [fn() => new SassList([
            SassBoolean::fromBool(false),
            SassNull::instance(),
        ]), true],
        'empty argument list'   => [new SassArgumentList(), true],
        'keyword arguments'     => [fn() => new SassArgumentList(
            keywords: ['key' => SassNull::instance()],
        ), true],
        'empty map'             => [new SassMap([]), true],
        'map containing false'  => [fn() => new SassMap([['key' => new SassString(
            'key',
        ), 'value' => SassBoolean::fromBool(
            false,
        )]]), true],
        'calculation'           => [new SassCalculation('calc', [new SassNumber(0)]), true],
        'calculation group'     => [fn() => new SassCalculationGroup(
            SassNull::instance(),
        ), true],
        'calculation operation' => [
            new SassCalculationOperation(
                CalculationOperator::Add,
                new SassNumber(0),
                new SassNumber(0),
            ),
            true,
        ],
        'calculation sequence'  => [new SassCalculationSequence(), true],
        'calculation operator'  => [CalculationOperator::Add, true],
        'ready css call'        => [fn() => new SassCssFunction('calc', [
            SassBoolean::fromBool(false),
        ]), true],
        'slash marker'          => [new SassSlashOperator(), true],
        'function reference'    => [new SassFunctionRef('sample'), true],
        'css reference'         => [new SassFunctionRef('sample', css: true), true],
        'mixin reference'       => [new SassMixin('sample'), true],
        'module reference'      => [new SassModule(), true],
    ]);
});
