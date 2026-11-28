<?php

declare(strict_types=1);

use Bugo\SCSS\Values\CssFunctionResult;
use Bugo\SCSS\Values\EqualityProfile;
use Bugo\SCSS\Values\SassCalculation;
use Bugo\SCSS\Values\SassCssFunction;
use Bugo\SCSS\Values\SassList;
use Bugo\SCSS\Values\SassMap;
use Bugo\SCSS\Values\SassNumber;
use Bugo\SCSS\Values\SassString;
use Bugo\SCSS\Values\ValueEquality;

describe(CssFunctionResult::class, function () {
    it(
        'creates an unquoted string from prepared argument text',
        function (string $name, array $arguments, string $expected) {
            $value = CssFunctionResult::fromArgumentTexts($name, $arguments);

            expect($value->value)->toBe($expected)
                ->and($value->quoted)->toBeFalse();
        },
    )->with([
        'empty call'          => ['foo', [], 'foo()'],
        'omitted argument'    => ['foo', [''], 'foo()'],
        'omitted first'       => ['foo', ['', '2'], 'foo(, 2)'],
        'omitted last'        => ['foo', ['2', ''], 'foo(2, )'],
        'quoted argument'     => ['foo', ['"a"'], 'foo("a")'],
        'unquoted argument'   => ['foo', ['a'], 'foo(a)'],
        'internal whitespace' => ['foo', ['a  b'], 'foo(a  b)'],
        'argument whitespace' => ['foo', [' a '], 'foo( a )'],
        'nested commas'       => ['foo', ['[a, b]', 'bar(x, y)'], 'foo([a, b], bar(x, y))'],
        'slash list'          => ['foo', ['1 / 2'], 'foo(1 / 2)'],
        'raw slash'           => ['foo', ['1/2'], 'foo(1/2)'],
        'signed zero'         => ['foo', ['-0'], 'foo(-0)'],
        'non-finite argument' => ['foo', ['calc(infinity)'], 'foo(calc(infinity))'],
        'preserved name'      => ['Foo', ['1px'], 'Foo(1px)'],
        'unicode'             => ['foo', ['"😀é"'], 'foo("😀é")'],
        'literal null text'   => ['foo', ['null'], 'foo(null)'],
        'literal calculation' => ['calc', ['1px + -2px'], 'calc(1px + -2px)'],
        'literal color call'  => ['hwb', ['1', '2', '3'], 'hwb(1, 2, 3)'],
        'literal url'         => ['url', ['"a b"'], 'url("a b")'],
    ]);

    it(
        'uses string equality for ready call results in every profile',
        function (array $leftArguments, array $rightArguments, bool $expected) {
            $left  = CssFunctionResult::fromArgumentTexts('foo', $leftArguments);
            $right = CssFunctionResult::fromArgumentTexts('foo', $rightArguments);

            foreach (EqualityProfile::cases() as $profile) {
                expect(ValueEquality::equals($left, $right, $profile))->toBe($expected);
            }
        },
    )->with([
        'same text'            => [['a'], ['a'], true],
        'converted units'      => [['1in'], ['96px'], false],
        'quoting within value' => [['"a"'], ['a'], false],
        'case within value'    => [['A'], ['a'], false],
        'spaces within value'  => [['a  b'], ['a b'], false],
        'signed zero text'     => [['-0'], ['0'], false],
        'empty substitution'   => [[], [''], true],
        'opaque comma text'    => [['a, b'], ['a', 'b'], true],
        'slash spacing'        => [['1 / 2'], ['1/2'], false],
    ]);

    it(
        'preserves ready string identity through collections and immutable string operations',
        function () {
            $arguments    = ['"a"', 'var(--x)'];
            $value        = CssFunctionResult::fromArgumentTexts('foo', $arguments);
            $key          = new SassString('foo("a", var(--x))', true);
            $map          = new SassMap([['key' => $value, 'value' => new SassNumber(1)]]);
            $updated      = $map->withValue($key, new SassNumber(2));
            $list         = new SassList([$value]);
            $arguments[0] = 'changed';

            expect($value->value)->toBe('foo("a", var(--x))')
                ->and($map->hasKey($key))->toBeTrue()
                ->and($map->get($key))->toEqual(new SassNumber(1))
                ->and($updated->pairs[0]['key'])->toBe($value)
                ->and($updated->get($value))->toEqual(new SassNumber(2))
                ->and($list->indexOf($key))->toBe(1)
                ->and($value->withQuotes(true)->value)->toBe($value->value)
                ->and($value->slice(1, 3)->value)->toBe('foo');
        },
    );

    it('keeps literal calculation names distinct from calculation values', function () {
        $result      = CssFunctionResult::fromArgumentTexts('calc', ['var(--x)']);
        $calculation = new SassCalculation('calc', [new SassString('var(--x)')]);

        foreach (EqualityProfile::cases() as $profile) {
            expect(ValueEquality::equals($result, $calculation, $profile))->toBeFalse()
                ->and(ValueEquality::equals(
                    $result,
                    new SassString(
                        'calc(var(--x))',
                        true,
                    ),
                    $profile,
                ), )->toBeTrue();
        }
    });

    it(
        'compares a structural call with its serialized result according to the equality profile',
        function () {
            $call   = new SassCssFunction('foo', [new SassNumber(1)]);
            $result = CssFunctionResult::fromArgumentTexts('foo', ['1']);

            expect(ValueEquality::equals(
                $call,
                $result,
                EqualityProfile::Comparison,
            ), )->toBeFalse()
                ->and(ValueEquality::equals(
                    $call,
                    $result,
                    EqualityProfile::MapKey,
                ), )->toBeTrue()
                ->and(ValueEquality::equals(
                    $result,
                    $call,
                    EqualityProfile::ListIndex,
                ), )->toBeTrue();
        },
    );
});
