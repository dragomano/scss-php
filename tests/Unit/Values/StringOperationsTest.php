<?php

declare(strict_types=1);

use Bugo\SCSS\Exceptions\BuiltinArgumentException;
use Bugo\SCSS\Nodes\StringNode;
use Bugo\SCSS\Output\ValueSerializer;
use Bugo\SCSS\Values\SassBoolean;
use Bugo\SCSS\Values\SassList;
use Bugo\SCSS\Values\SassNull;
use Bugo\SCSS\Values\SassNumber;
use Bugo\SCSS\Values\SassString;
use Bugo\SCSS\Values\StringConcatenation;
use Bugo\SCSS\Values\ValueFactory;

use function array_map;

describe('ready string operations', function () {
    it(
        'indexes unicode code points without trimming or interpreting decoded contents',
        function () {
            $text = new SassString("аé🙂\n\"", true);

            expect($text->length())->toBe(5)
                ->and($text->indexOf(new SassString('🙂')))->toBe(3)
                ->and($text->indexOf(new SassString('')))->toBe(1)
                ->and($text->indexOf(new SassString('missing')))->toBeNull()
                ->and((new SassString(''))->length())->toBe(0);
        },
    );

    it('changes quoting without deleting literal quote characters', function () {
        $text   = new SassString('"literal"');
        $quoted = $text->withQuotes(true);

        expect($quoted->value)->toBe($text->value)
            ->and($quoted->quoted)->toBeTrue()
            ->and($quoted->withQuotes(true))->toBe($quoted)
            ->and($quoted->withQuotes(false))->toEqual($text)
            ->and($text->withQuotes(false))->toBe($text)
            ->and((new ValueSerializer())->serialize($quoted))->toBe("'\"literal\"'");
    });

    it(
        'inserts at clamped code-point indices preserving the original quoting',
        function (int $index, string $expected) {
            $text     = new SassString('аé🙂');
            $inserted = $text->insert(new SassString('X', true), $index);

            expect($inserted)->toEqual(new SassString($expected))
                ->and($text->value)->toBe('аé🙂')
                ->and(
                    $text->withQuotes(true)->insert(new SassString('X'), $index)->quoted,
                )->toBeTrue();
        },
    )->with([
        [1, 'Xаé🙂'], [0, 'Xаé🙂'], [2, 'аXé🙂'], [-1, 'аé🙂X'], [
            -2,
            'аéX🙂',
        ],
        [-20, 'Xаé🙂'], [20, 'аé🙂X'],
    ]);

    it(
        'slices inclusive positive or negative code-point indices without mutation',
        function (int $start, int $end, string $expected) {
            $text = new SassString('аé🙂', true);

            expect($text->slice($start, $end))->toEqual(new SassString($expected, true))
                ->and($text->value)->toBe('аé🙂');
        },
    )->with([
        [1, -1, 'аé🙂'], [2, 2, 'é'], [-2, -1, 'é🙂'], [0, 2, 'аé'],
        [-20, 20, 'аé🙂'], [3, 1, ''], [1, -20, ''], [20, -1, ''],
    ]);

    it(
        'splits into a bracketed comma list preserving quoted contents and trailing empty strings',
        function (string $value, string $separator, ?int $limit, array $expected) {
            $text  = new SassString($value, true);
            $parts = $text->split(new SassString($separator), $limit);

            expect($parts)->toEqual(new SassList(
                array_map(
                    fn(string $part) => new SassString($part, true),
                    $expected,
                ),
                'comma',
                true,
            ), )
                ->and($text->value)->toBe($value);
        },
    )->with([
        ['', ',', null, []], ['a,', ',', null, ['a', '']], [',', ',', null, ['', '']],
        ['a,,b', ',', null, ['a', '', 'b']], ['a,b,c', ',', 1, ['a', 'b,c']],
        ['аé🙂', '', null, ['а', 'é', '🙂']], ['аé🙂', '', 1, ['а', 'é', '🙂']],
        ['abc', ',', null, ['abc']], ['ab🙂cd🙂', '🙂', null, ['ab', 'cd', '']],
    ]);

    it('rejects invalid split limits and retains the input', function () {
        $text = new SassString('a,b');

        expect(fn() => $text->split(new SassString(','), 0))
            ->toThrow(
                BuiltinArgumentException::class,
                'string.split limit must be a positive integer.',
            )
            ->and($text->value)->toBe('a,b');
    });

    it('changes ascii case while preserving unicode bytes and quoting', function () {
        $text = new SassString('AéаZ', true);

        expect($text->toLowerCase())->toEqual(new SassString('aéаz', true))
            ->and($text->toUpperCase())->toEqual(new SassString('AéаZ', true))
            ->and($text->value)->toBe('AéаZ');
    });

    it('uses converted decoded data without resolving the original ast again', function () {
        $node = new StringNode('аé🙂', true);
        $text = (new ValueFactory())->fromAst($node);

        expect($text)->toBeInstanceOf(SassString::class);

        /** @var SassString $text */
        $node->value = 'changed';

        expect($text->slice(2))->toEqual(new SassString('é🙂', true))
            ->and($text->split(new SassString('é'))->items)->toEqual(
                [new SassString('а', true), new SassString('🙂', true)],
            );
    });
});

describe(StringConcatenation::class, function () {
    it(
        'preserves left string quoting or the right string quoting for a non-string left operand',
        function () {
            $operation = new StringConcatenation();
            $quoted    = new SassString('a', true);
            $plain     = new SassString('b');

            expect($operation->apply($quoted, '+', $plain))->toEqual(new SassString('ab', true))
                ->and($operation->apply($plain, '+', $quoted))->toEqual(new SassString('ba'))
                ->and($operation->apply(new SassNumber(1), '+', $quoted))->toEqual(
                    new SassString('1a', true),
                )
                ->and($operation->apply($quoted, '+', SassNull::instance()))->toEqual($quoted)
                ->and($operation->apply(SassNull::instance(), '+', $quoted))->toEqual($quoted)
                ->and($operation->apply($plain, '+', SassBoolean::fromBool(false)))->toEqual(
                    new SassString('bfalse'),
                )
                ->and($operation->apply(
                    SassBoolean::fromBool(true),
                    '+',
                    new SassNumber(1),
                ), )->toEqual(new SassString('true1'))
                ->and($quoted->value)->toBe('a')
                ->and($plain->quoted)->toBeFalse();
        },
    );

    it('keeps subtraction quotes as text and returns an unquoted string', function () {
        $operation = new StringConcatenation();

        expect($operation->apply(new SassString('a', true), '-', new SassString('b', true)))
            ->toEqual(new SassString('"a"-"b"'))
            ->and($operation->apply(new SassString('a'), '-', new SassString('b')))->toEqual(
                new SassString('a-b'),
            )
            ->and(fn() => $operation->apply(new SassString('a'), '*', new SassString('b')))
            ->toThrow(LogicException::class, 'Unsupported string operator: *');
    });
});
