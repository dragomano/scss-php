<?php

declare(strict_types=1);

use Bugo\SCSS\Exceptions\InvalidArgumentTypeException;
use Bugo\SCSS\Runtime\ArgumentListKeywordAccess;
use Bugo\SCSS\Values\EqualityProfile;
use Bugo\SCSS\Values\SassArgumentList;
use Bugo\SCSS\Values\SassBoolean;
use Bugo\SCSS\Values\SassCalculation;
use Bugo\SCSS\Values\SassCalculationGroup;
use Bugo\SCSS\Values\SassColor;
use Bugo\SCSS\Values\SassCssFunction;
use Bugo\SCSS\Values\SassFunctionRef;
use Bugo\SCSS\Values\SassList;
use Bugo\SCSS\Values\SassMap;
use Bugo\SCSS\Values\SassMixin;
use Bugo\SCSS\Values\SassModule;
use Bugo\SCSS\Values\SassNull;
use Bugo\SCSS\Values\SassNumber;
use Bugo\SCSS\Values\SassString;
use Bugo\SCSS\Values\SassValue;
use Bugo\SCSS\Values\SassValueType;
use Bugo\SCSS\Values\ValueEquality;

describe('Argument list keyword access', function () {
    it(
        'returns the keyword map while retaining order types identity and positional data',
        function () {
            $access     = new ArgumentListKeywordAccess();
            $positional = new SassNumber(3, 'px');
            $nothing    = SassNull::instance();
            $literal    = new SassString('null', true);
            $number     = new SassNumber(NAN, 'px/s');
            $args       = new SassArgumentList(
                [
                    $positional,
                ],
                'space',
                true,
                ['raw_name' => $nothing, 'Case-Name' => $literal, 'number' => $number],
            );
            $snapshot   = serialize($args);

            expect($access->wereAccessed($args))->toBeFalse()
                ->and($access->unusedKeywordNames($args))->toBe(
                    ['raw_name', 'Case-Name', 'number'],
                );

            $map = $access->keywords($args);

            expect($map->keys()->items)->toEqual([
                new SassString('raw_name'),
                new SassString('Case-Name'),
                new SassString('number'),
            ], )
                ->and($map->get(new SassString('raw_name')))->toBe($nothing)
                ->and($map->get(new SassString('Case-Name')))->toBe($literal)
                ->and($map->get(new SassString('number')))->toBe($number)
                ->and($args->items)->toBe([$positional])->and($args->separator)->toBe(
                    'space',
                )->and(
                    $args->bracketed,
                )->toBeTrue()
                ->and($access->wereAccessed($args))->toBeTrue()->and(
                    $access->unusedKeywordNames($args),
                )->toBe(
                    [],
                )
                ->and(serialize($args))->toBe($snapshot);
        },
    );

    it(
        'shares access through an alias while isolating equal arglists and independent executions',
        function () {
            $access         = new ArgumentListKeywordAccess();
            $otherExecution = new ArgumentListKeywordAccess();
            $first          = new SassArgumentList(keywords: ['a' => new SassNumber(1)]);
            $equal          = new SassArgumentList(keywords: ['b' => new SassNumber(2)]);
            $alias          = $first;

            expect(ValueEquality::equals(
                $first,
                $equal,
                EqualityProfile::Comparison,
            ), )->toBeTrue();
            $access->keywords($alias);

            expect($access->wereAccessed($first))->toBeTrue()
                ->and($access->wereAccessed($equal))->toBeFalse()
                ->and($otherExecution->wereAccessed($first))->toBeFalse()
                ->and($access->unusedKeywordNames($equal))->toBe(['b']);
        },
    );

    it(
        'does not consume keywords through pure value queries or ordinary list operations',
        function () {
            $access   = new ArgumentListKeywordAccess();
            $args     = new SassArgumentList([
                new SassNumber(1),
            ], keywords: ['a' => SassNull::instance()]);
            $snapshot = serialize($args);
            $map      = $args->keywordMap();
            $list     = SassList::fromValue($args);

            expect(SassValueType::fromValue($args))->toBe(SassValueType::ArgList)
                ->and(ValueEquality::equals(
                    $args,
                    $list,
                    EqualityProfile::Comparison,
                ), )->toBeTrue()
                ->and($map->hasKey(new SassString('a')))->toBeTrue()
                ->and($args->append(new SassNumber(2))::class)->toBe(SassList::class)
                ->and($access->wereAccessed($args))->toBeFalse()
                ->and($access->unusedKeywordNames($args))->toBe(['a'])
                ->and(serialize($args))->toBe($snapshot);
        },
    );

    it(
        'marks keyword forwarding explicitly without constructing a map or consuming a fresh rest list',
        function () {
            $access = new ArgumentListKeywordAccess();
            $item   = new SassNumber(1);
            $outer  = new SassArgumentList(
                [$item],
                'space',
                keywords: ['raw_name' => $item],
            );
            $inner  = new SassArgumentList(keywords: $outer->keywords);

            $forwarded = $access->forwardSpreadValue($outer);

            expect($forwarded->positional)->toBe([$item])
                ->and($forwarded->named)->toBe(['raw_name' => $item])
                ->and($forwarded->separator)->toBe('space')
                ->and($access->unusedKeywordNames($outer))->toBe([])
                ->and($access->unusedKeywordNames($inner))->toBe(['raw_name']);
            $access->keywords($inner);
            expect($access->unusedKeywordNames($inner))->toBe([]);
        },
    );

    it('records reads of an empty arglist and permits repeated reads', function () {
        $access = new ArgumentListKeywordAccess();
        $args   = new SassArgumentList();

        expect($access->unusedKeywordNames($args))->toBe([])->and(
            $access->wereAccessed($args),
        )->toBeFalse()
            ->and($access->keywords($args))->toEqual(new SassMap([]))
            ->and($access->keywords($args))->toEqual(new SassMap([]))
            ->and($access->wereAccessed($args))->toBeTrue();
    });

    it('does not retain argument lists after their owners release them', function () {
        $access    = new ArgumentListKeywordAccess();
        $args      = new SassArgumentList(keywords: ['a' => new SassNumber(1)]);
        $reference = WeakReference::create($args);

        $access->markAccessed($args);
        unset($args);

        expect($reference->get())->toBeNull();
    });

    it(
        'rejects other semantic values instead of treating them as keyword maps',
        function (Closure $create, string $type) {
            $access = new ArgumentListKeywordAccess();

            expect(fn() => $access->keywords($create()))
                ->toThrow(
                    InvalidArgumentTypeException::class,
                    'meta.keywords() expects arglist, got ' . $type . '.',
                );
        },
    )->with([
        'list'        => [fn() => new SassList(), 'list'],
        'map'         => [fn() => new SassMap([]), 'map'],
        'number'      => [fn() => new SassNumber(1), 'number'],
        'string'      => [fn() => new SassString('arglist'), 'string'],
        'bool'        => [fn() => SassBoolean::fromBool(false), 'bool'],
        'null'        => [fn() => SassNull::instance(), 'null'],
        'color'       => [fn() => new SassColor('rgb', [1.0, 2.0, 3.0]), 'color'],
        'calculation' => [fn() => new SassCalculation('calc'), 'calculation'],
        'function'    => [fn() => new SassFunctionRef('f'), 'function'],
        'mixin'       => [fn() => new SassMixin('m'), 'mixin'],
        'module'      => [fn() => new SassModule(), 'module'],
    ]);

    it(
        'retains readiness guards for raw shapes and unknown values',
        function (Closure $create) {
            expect(fn() => (new ArgumentListKeywordAccess())->keywords($create()))->toThrow(
                LogicException::class,
            );
        },
    )->with([
        [fn() => new SassCssFunction('var')],
        [fn() => new SassCalculationGroup(new SassNumber(1))],
        [fn() => new class implements SassValue {}],
    ]);
});
