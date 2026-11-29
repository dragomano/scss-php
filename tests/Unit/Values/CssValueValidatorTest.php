<?php

declare(strict_types=1);

use Bugo\SCSS\Exceptions\InvalidCssValueException;
use Bugo\SCSS\Exceptions\SassArgumentException;
use Bugo\SCSS\Values\CssValueValidator;
use Bugo\SCSS\Values\SassArgumentList;
use Bugo\SCSS\Values\SassCssFunction;
use Bugo\SCSS\Values\SassFunctionRef;
use Bugo\SCSS\Values\SassList;
use Bugo\SCSS\Values\SassMap;
use Bugo\SCSS\Values\SassMixin;
use Bugo\SCSS\Values\SassModule;
use Bugo\SCSS\Values\SassNull;
use Bugo\SCSS\Values\SassNumber;
use Bugo\SCSS\Values\SassString;

describe('CssValueValidator', function () {
    it('allows omittable rest-list items without modifying their values', function () {
        $input = [new SassList(), new SassList(), new SassArgumentList(), SassNull::instance()];
        $snapshot = serialize($input);

        CssValueValidator::validateRestArguments($input);

        expect(serialize($input))->toBe($snapshot);
    });

    it('keeps function and slash operands strict inside rest-list arguments', function () {
        $empty = new SassList();

        foreach ([
            new SassCssFunction('inner', [$empty]),
            new SassList([new SassNumber(1), new SassString('/'), $empty]),
        ] as $value) {
            expect(fn() => CssValueValidator::validateRestArguments([$value]))
                ->toThrow(SassArgumentException::class, "() isn't a valid CSS value.");
        }

        expect(fn() => CssValueValidator::validateRestArguments([new SassMap([])]))
            ->toThrow(SassArgumentException::class, 'Maps are not valid CSS values.');
    });

    it('rejects absent rest items while allowing an empty syntax argument list', function () {
        expect(fn() => CssValueValidator::validateRestArguments([]))
            ->toThrow(InvalidCssValueException::class, "() isn't a valid CSS value.")
            ->and(fn() => CssValueValidator::validateArguments([]))->not->toThrow(
                Throwable::class,
            );
    });

    it('rejects empty unbracketed lists and maps at the CSS argument boundary', function () {
        foreach ([new SassList(), new SassList([], 'space')] as $input) {
            expect(fn() => CssValueValidator::validateArguments([$input]))
                ->toThrow(SassArgumentException::class, "() isn't a valid CSS value.");
        }

        expect(fn() => CssValueValidator::validateArguments([new SassMap([])]))
            ->toThrow(SassArgumentException::class, 'Maps are not valid CSS values.');
    });

    it('rejects executable values at the CSS argument boundary', function () {
        $reference = new SassFunctionRef('rgb');

        foreach ([
            $reference,
            new SassMixin('x'),
            new SassModule(builtinName: 'meta'),
        ] as $input) {
            expect(fn() => CssValueValidator::validateArguments([$input]))
                ->toThrow(
                    SassArgumentException::class,
                    'Callable and module values are not valid CSS values.',
                );
        }
    });

    it('allows null bracketed empty lists and ordinary operands in CSS arguments', function () {
        $input = [
            SassNull::instance(),
            new SassList(
                [],
                'space',
                true,
            ),
            new SassNumber(1),
            new SassString('none'),
        ];

        $snapshot = serialize($input);

        CssValueValidator::validateArguments($input);

        expect(serialize($input))->toBe($snapshot);
    });

    it(
        'allows omitted empty-list aliases within CSS lists without allowing standalone empty operands',
        function () {
            $empty    = new SassList();
            $input    = new SassList([
                new SassString('var(--x)'),
                new SassList([$empty, SassNull::instance()]),
            ]);
            $snapshot = serialize($input);

            CssValueValidator::validateArguments([$input]);

            expect(serialize($input))->toBe($snapshot);
            expect(fn() => CssValueValidator::validateArguments([$empty]))
                ->toThrow(
                    \Bugo\SCSS\Exceptions\InvalidCssValueException::class,
                    "() isn't a valid CSS value.",
                );
            expect(
                fn() => CssValueValidator::validateArguments([new SassList([new SassMap([])])]),
            )
                ->toThrow(
                    \Bugo\SCSS\Exceptions\InvalidCssValueException::class,
                    'Maps are not valid CSS values.',
                );
        },
    );

    it('validates argument-list items without changing their identities', function () {
        $number    = new SassNumber(1);
        $arguments = new SassArgumentList([$number, new SassList()]);
        $snapshot  = serialize($arguments);

        CssValueValidator::validateArguments([$arguments]);

        expect(serialize($arguments))->toBe($snapshot)
            ->and($arguments->items[0])->toBe($number)
            ->and(fn() => CssValueValidator::validateArguments([
                new SassArgumentList([new SassMap([])]),
            ]), )
            ->toThrow(SassArgumentException::class);
    });

    it(
        'rejects standalone empty argument lists and invalid nested function operands',
        function () {
            expect(fn() => CssValueValidator::validateArguments([new SassArgumentList()]))
                ->toThrow(SassArgumentException::class, "() isn't a valid CSS value.")
                ->and(fn() => CssValueValidator::validateArguments([
                    new SassCssFunction('inner', [new SassMap([])]),
                ]), )
                ->toThrow(SassArgumentException::class, 'Maps are not valid CSS values.');
        },
    );
});
