<?php

declare(strict_types=1);

use Bugo\SCSS\Builtins\SassListModule;
use Bugo\SCSS\Exceptions\BuiltinArgumentException;
use Bugo\SCSS\Exceptions\InvalidArgumentTypeException;
use Bugo\SCSS\Exceptions\MissingArgumentException;
use Bugo\SCSS\Exceptions\UnknownListSeparatorException;
use Bugo\SCSS\Exceptions\UnknownSassFunctionException;
use Bugo\SCSS\Runtime\BuiltinCallContext;
use Bugo\SCSS\Values\SassArgumentList;
use Bugo\SCSS\Values\SassBoolean;
use Bugo\SCSS\Values\SassList;
use Bugo\SCSS\Values\SassMap;
use Bugo\SCSS\Values\SassNull;
use Bugo\SCSS\Values\SassNumber;
use Bugo\SCSS\Values\SassString;

describe('SassListModule', function () {
    beforeEach(function () {
        $this->module = new SassListModule();
        $this->list   = new SassList([
            new SassString('a'),
            new SassString('b'),
            new SassString('c'),
        ]);
    });

    it('exposes metadata', function () {
        expect($this->module->getName())->toBe('list')
            ->and($this->module->getFunctions())->toBe([
                'append',
                'index',
                'is-bracketed',
                'join',
                'length',
                'nth',
                'separator',
                'set-nth',
                'slash',
                'zip',
            ])
            ->and($this->module->getGlobalAliases())->toBe([
                'append'         => 'append',
                'index'          => 'index',
                'is-bracketed'   => 'is-bracketed',
                'join'           => 'join',
                'length'         => 'length',
                'nth'            => 'nth',
                'set-nth'        => 'set-nth',
                'zip'            => 'zip',
                'list-separator' => 'separator',
                'list-slash'     => 'slash',
            ]);
    });

    it('evaluates append', function () {
        $result = $this->module->call(
            'append',
            [$this->list, new SassString('d'), new SassString('comma')],
            [],
        );

        expect($result)->toBeInstanceOf(SassList::class)
            ->and($result->separator)->toBe('comma')
            ->and(count($result->items))->toBe(4);
    });

    it('keeps appended list nested', function () {
        $result = $this->module->call(
            'append',
            [
                new SassList([new SassNumber(10, 'px'), new SassNumber(20, 'px')], 'space'),
                new SassList([new SassNumber(30, 'px'), new SassNumber(40, 'px')], 'space'),
            ],
            [],
        );

        expect($result)->toBeInstanceOf(SassList::class)
            ->and(count($result->items))->toBe(3)
            ->and($result->items[2])->toBeInstanceOf(SassList::class)
            ->and($result->items[2]->items[0]->value)->toBe(30)
            ->and($result->items[2]->items[1]->value)->toBe(40);
    });

    it('evaluates index', function () {
        $result = $this->module->call(
            'index',
            [$this->list, new SassString('b')],
            [],
        );

        expect($result->value)->toBe(2);
    });

    it('matches index values across compatible units', function () {
        $result = $this->module->call(
            'index',
            [new SassList(
                [new SassNumber(1, 'cm'), new SassNumber(9, 'px')],
                'space',
            ), new SassNumber(10, 'mm')],
            [],
        );

        expect($result->value)->toBe(1);
    });

    it('returns null when index needle has no unit', function () {
        $result = $this->module->call(
            'index',
            [
                new SassList([new SassNumber(1)], 'space'),
                new SassNumber(1, 'px'),
            ],
            [],
        );

        expect($result)->toBeInstanceOf(SassNull::class);
    });

    it('returns null when index units are incompatible', function () {
        $result = $this->module->call(
            'index',
            [
                new SassList([new SassNumber(1, 'px')], 'space'),
                new SassNumber(1, 'em'),
            ],
            [],
        );

        expect($result)->toBeInstanceOf(SassNull::class);
    });

    it('evaluates is-bracketed', function () {
        $result = $this->module->call(
            'is-bracketed',
            [new SassList(
                [new SassNumber(1)],
                'space',
                true,
            )],
            [],
        );

        expect($result)->toBeInstanceOf(SassBoolean::class)
            ->and($result->value)->toBeTrue();
    });

    it('evaluates join', function () {
        $first  = new SassList(
            [new SassNumber(1), new SassNumber(2)],
            'space',
            true,
        );
        $second = new SassList([new SassNumber(3)], 'comma');

        $result = $this->module->call(
            'join',
            [$first, $second, new SassString('slash'), new SassString('auto')],
            [],
        );

        expect($result)->toBeInstanceOf(SassList::class)
            ->and($result->separator)->toBe('slash')
            ->and($result->bracketed)->toBeTrue();
    });

    it('evaluates length', function () {
        $result = $this->module->call(
            'length',
            [$this->list],
            [],
        );

        expect($result->value)->toBe(3);
    });

    it('counts map pairs for length', function () {
        $result = $this->module->call(
            'length',
            [
                new SassMap([
                    ['key' => new SassString('width'), 'value' => new SassNumber(10, 'px')],
                    ['key' => new SassString('height'), 'value' => new SassNumber(20, 'px')],
                ]),
            ],
            [],
        );

        expect($result->value)->toBe(2);
    });

    it('evaluates nth', function () {
        $result = $this->module->call(
            'nth',
            [$this->list, new SassNumber(2)],
            [],
        );

        expect($result->value)->toBe('b');
    });

    it('accepts near-integer index for nth', function () {
        $result = $this->module->call(
            'nth',
            [$this->list, new SassNumber(2.000000000004)],
            [],
        );

        expect($result->value)->toBe('b');
    });

    it('evaluates separator', function () {
        $result = $this->module->call(
            'separator',
            [new SassList([new SassNumber(1), new SassNumber(2)], 'slash')],
            [],
        );

        expect($result->value)->toBe('slash');
    });

    it('returns actual separator for empty list', function () {
        $result = $this->module->call(
            'separator',
            [new SassList([], 'comma')],
            [],
        );

        expect($result->value)->toBe('comma');
    });

    it('evaluates set-nth', function () {
        $result = $this->module->call(
            'set-nth',
            [$this->list, new SassNumber(2), new SassString('x')],
            [],
        );

        expect($result)->toBeInstanceOf(SassList::class)
            ->and($result->items[1]->value)->toBe('x');
    });

    it('evaluates slash', function () {
        $result = $this->module->call(
            'slash',
            [new SassNumber(10, 'px'), new SassNumber(12, 'px')],
            [],
        );

        expect($result)->toBeInstanceOf(SassList::class)
            ->and($result->separator)->toBe('slash')
            ->and(count($result->items))->toBe(2);
    });

    it('evaluates zip', function () {
        $first  = new SassList([new SassNumber(1), new SassNumber(2)]);
        $second = new SassList([new SassNumber(10), new SassNumber(20)]);

        $result = $this->module->call(
            'zip',
            [$first, $second],
            [],
        );
        expect($result)->toBeInstanceOf(SassList::class)
            ->and($result->separator)->toBe('comma')
            ->and(count($result->items))->toBe(2);
    });

    it('throws for unknown functions and missing required arguments', function () {
        expect(fn() => $this->module->call('unknown', [], []))
            ->toThrow(UnknownSassFunctionException::class)
            ->and(fn() => $this->module->call('append', [new SassString('a')], []))
            ->toThrow(MissingArgumentException::class)
            ->and(fn() => $this->module->call('index', [new SassString('a')], []))
            ->toThrow(MissingArgumentException::class)
            ->and(fn() => $this->module->call('is-bracketed', [], []))
            ->toThrow(MissingArgumentException::class)
            ->and(fn() => $this->module->call('join', [new SassString('a')], []))
            ->toThrow(MissingArgumentException::class)
            ->and(fn() => $this->module->call('length', [], []))
            ->toThrow(MissingArgumentException::class)
            ->and(fn() => $this->module->call('separator', [], []))
            ->toThrow(MissingArgumentException::class)
            ->and(fn() => $this->module->call('set-nth', [$this->list, new SassNumber(1)], []))
            ->toThrow(MissingArgumentException::class)
            ->and(fn() => $this->module->call('slash', [], []))
            ->toThrow(BuiltinArgumentException::class);
    });

    it(
        'returns null for missing index lookups and empty comma list for zip without arguments',
        function () {
            $index = $this->module->call(
                'index',
                [$this->list, new SassString('missing')],
                [],
            );
            $zip   = $this->module->call(
                'zip',
                [],
                [],
            );

            expect($index)->toBeInstanceOf(SassNull::class)
                ->and($zip)->toBeInstanceOf(SassList::class)
                ->and($zip->separator)->toBe('comma')
                ->and($zip->items)->toBe([]);
        },
    );

    it('accepts argument lists as list values', function () {
        $argumentList = new SassArgumentList(
            [
                new SassNumber(1),
                new SassNumber(2),
            ],
            'slash',
            true,
        );

        $result = $this->module->call(
            'separator',
            [$argumentList],
            [],
        );

        expect($result->value)->toBe('slash');
    });

    it('throws for invalid nth and set-nth indexes', function () {
        expect(fn() => $this->module->call('nth', [$this->list, new SassString('oops')], []))
            ->toThrow(InvalidArgumentTypeException::class)
            ->and(fn() => $this->module->call('nth', [$this->list, new SassNumber(2.5)], []))
            ->toThrow(InvalidArgumentTypeException::class)
            ->and(fn() => $this->module->call('nth', [new SassList([]), new SassNumber(1)], []))
            ->toThrow(BuiltinArgumentException::class)
            ->and(fn() => $this->module->call('nth', [$this->list, new SassNumber(0)], []))
            ->toThrow(BuiltinArgumentException::class)
            ->and(fn() => $this->module->call(
                'set-nth',
                [
                    $this->list,
                    new SassNumber(10),
                    new SassString('x'),
                ],
                [],
            ), )
            ->toThrow(BuiltinArgumentException::class);
    });

    it('throws for invalid join and append separator arguments', function () {
        expect(fn() => $this->module->call(
            'append',
            [
                $this->list,
                new SassString('d'),
            ],
            ['separator' => new SassNumber(1)],
        ), )
            ->toThrow(InvalidArgumentTypeException::class)
            ->and(fn() => $this->module->call(
                'join',
                [
                    $this->list,
                    $this->list,
                ],
                ['separator' => new SassString('weird')],
            ), )
            ->toThrow(UnknownListSeparatorException::class);
    });

    it('treats non-boolean non-auto bracketed values as true when joining lists', function () {
        $result = $this->module->call(
            'join',
            [$this->list, new SassList([new SassString('d')])],
            [
                'bracketed' => new SassNumber(1),
            ],
        );

        expect($result)->toBeInstanceOf(SassList::class)
            ->and($result->bracketed)->toBeTrue();
    });

    it('includes named bracketed arguments in deprecated global join suggestions', function () {
        $warnings = [];
        $context  = new BuiltinCallContext(
            logWarning: static function (string $message) use (&$warnings): void {
                $warnings[] = $message;
            },
            builtinDisplayName: 'join',
            rawArguments: [$this->list, new SassList([new SassString('x')])],
        );

        $this->module->call(
            'join',
            [$this->list, new SassList([new SassString('x')])],
            [
                'bracketed' => SassBoolean::fromBool(true),
            ],
            $context,
        );

        expect($warnings)->toHaveCount(1)
            ->and($warnings[0])->toContain('join() is deprecated')
            ->and($warnings[0])->toContain('$bracketed: ')
            ->and($warnings[0])->toContain('list.join(a b c, x, $bracketed: )');
    });
});
