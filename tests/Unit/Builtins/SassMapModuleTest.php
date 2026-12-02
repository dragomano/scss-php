<?php

declare(strict_types=1);

use Bugo\SCSS\Builtins\SassMapModule;
use Bugo\SCSS\Exceptions\BuiltinArgumentException;
use Bugo\SCSS\Exceptions\MissingArgumentException;
use Bugo\SCSS\Exceptions\UnknownSassFunctionException;
use Bugo\SCSS\Nodes\StringNode;
use Bugo\SCSS\Runtime\BuiltinCallContext;
use Bugo\SCSS\Values\SassBoolean;
use Bugo\SCSS\Values\SassList;
use Bugo\SCSS\Values\SassMap;
use Bugo\SCSS\Values\SassNull;
use Bugo\SCSS\Values\SassNumber;
use Bugo\SCSS\Values\SassString;

describe('SassMapModule', function () {
    beforeEach(function () {
        $this->module = new SassMapModule();
        $this->map    = new SassMap([
            ['key' => new SassString('a'), 'value' => new SassNumber(1)],
            ['key' => new SassString('nested'), 'value' => new SassMap([
                ['key' => new SassString('b'), 'value' => new SassNumber(2)],
            ])],
        ]);
    });

    it('exposes metadata', function () {
        expect($this->module->getName())->toBe('map')
            ->and($this->module->getFunctions())->toBe([
                'deep-merge',
                'deep-remove',
                'get',
                'has-key',
                'keys',
                'merge',
                'remove',
                'set',
                'values',
            ])
            ->and($this->module->getGlobalAliases())->toBe([
                'map-get'     => 'get',
                'map-has-key' => 'has-key',
                'map-keys'    => 'keys',
                'map-merge'   => 'merge',
                'map-remove'  => 'remove',
                'map-set'     => 'set',
                'map-values'  => 'values',
            ]);
    });

    it('evaluates deep-merge', function () {
        $left = new SassMap([
            ['key' => new SassString('a'), 'value' => new SassMap([
                ['key' => new SassString('x'), 'value' => new SassNumber(1)],
            ])],
        ]);
        $right = new SassMap([
            ['key' => new SassString('a'), 'value' => new SassMap([
                ['key' => new SassString('y'), 'value' => new SassNumber(2)],
            ])],
        ]);

        $result = $this->module->call(
            'deep-merge',
            [$left, $right],
            [],
        );

        expect($result)->toBeInstanceOf(SassMap::class)
            ->and($result->pairs[0]['value'])->toBeInstanceOf(SassMap::class)
            ->and(count($result->pairs[0]['value']->pairs))->toBe(2);
    });

    it('evaluates deep-remove', function () {
        $set    = $this->module->call(
            'set',
            [$this->map, new SassString('nested'), new SassString('x'), new SassNumber(5)],
            [],
        );
        $result = $this->module->call(
            'deep-remove',
            [$set, new SassString('nested'), new SassString('x')],
            [],
        );

        expect($result)->toBeInstanceOf(SassMap::class);
    });

    it('evaluates get', function () {
        $result = $this->module->call(
            'get',
            [$this->map, new SassString('nested'), new SassString('b')],
            [],
        );

        expect($result->value)->toBe(2);
    });

    it('returns null for missing key in get', function () {
        $result = $this->module->call(
            'get',
            [$this->map, new SassString('missing')],
            [],
        );

        expect($result)->toBeInstanceOf(SassNull::class);
    });

    it('evaluates has-key', function () {
        $result = $this->module->call(
            'has-key',
            [$this->map, new SassString('nested'), new SassString('b')],
            [],
        );

        expect($result)->toBeInstanceOf(SassBoolean::class)
            ->and($result->value)->toBeTrue();
    });

    it('returns false for missing key in has-key', function () {
        $result = $this->module->call(
            'has-key',
            [$this->map, new SassString('missing')],
            [],
        );

        expect($result)->toBeInstanceOf(SassBoolean::class)
            ->and($result->value)->toBeFalse();
    });

    it('evaluates keys', function () {
        $result = $this->module->call(
            'keys',
            [$this->map],
            [],
        );

        expect($result)->toBeInstanceOf(SassList::class)
            ->and(count($result->items))->toBe(2);
    });

    it('evaluates merge (two args)', function () {
        $right  = new SassMap([['key' => new SassString('a'), 'value' => new SassNumber(9)]]);
        $result = $this->module->call(
            'merge',
            [$this->map, $right],
            [],
        );

        expect($result)->toBeInstanceOf(SassMap::class)
            ->and($result->pairs[0]['value']->value)->toBe(9);
    });

    it('evaluates merge (variadic path)', function () {
        $patch = new SassMap([
            ['key' => new SassString('b'), 'value' => new SassNumber(7)],
            ['key' => new SassString('c'), 'value' => new SassNumber(8)],
        ]);

        $result = $this->module->call(
            'merge',
            [$this->map, new SassString('nested'), $patch],
            [],
        );

        expect($result)->toBeInstanceOf(SassMap::class)
            ->and($result->pairs[1]['value'])->toBeInstanceOf(SassMap::class)
            ->and(count($result->pairs[1]['value']->pairs))->toBe(2);
    });

    it('evaluates remove', function () {
        $result = $this->module->call(
            'remove',
            [$this->map, new SassString('a')],
            [],
        );

        expect($result)->toBeInstanceOf(SassMap::class)
            ->and(count($result->pairs))->toBe(1);
    });

    it('evaluates remove without keys', function () {
        $result = $this->module->call(
            'remove',
            [$this->map],
            [],
        );

        expect($result)->toBeInstanceOf(SassMap::class)
            ->and(count($result->pairs))->toBe(2);
    });

    it('evaluates set', function () {
        $result = $this->module->call(
            'set',
            [$this->map, new SassString('nested'), new SassString('x'), new SassNumber(5)],
            [],
        );

        expect($result)->toBeInstanceOf(SassMap::class)
            ->and($result->pairs[1]['value'])->toBeInstanceOf(SassMap::class);
    });

    it('evaluates values', function () {
        $result = $this->module->call(
            'values',
            [$this->map],
            [],
        );

        expect($result)->toBeInstanceOf(SassList::class)
            ->and(count($result->items))->toBe(2);
    });

    it('throws for unknown functions and missing required arguments', function () {
        expect(fn() => $this->module->call('unknown', [], []))
            ->toThrow(UnknownSassFunctionException::class)
            ->and(fn() => $this->module->call('deep-merge', [$this->map], []))
            ->toThrow(MissingArgumentException::class)
            ->and(fn() => $this->module->call('deep-remove', [$this->map], []))
            ->toThrow(MissingArgumentException::class)
            ->and(fn() => $this->module->call('has-key', [$this->map], []))
            ->toThrow(MissingArgumentException::class)
            ->and(fn() => $this->module->call('keys', [], []))
            ->toThrow(MissingArgumentException::class)
            ->and(fn() => $this->module->call('merge', [$this->map], []))
            ->toThrow(BuiltinArgumentException::class)
            ->and(fn() => $this->module->call('remove', [], []))
            ->toThrow(MissingArgumentException::class)
            ->and(fn() => $this->module->call('set', [$this->map, new SassString('a')], []))
            ->toThrow(BuiltinArgumentException::class)
            ->and(fn() => $this->module->call('values', [], []))
            ->toThrow(MissingArgumentException::class);
    });

    it('returns null when get() traverses into a non-map value', function () {
        $result = $this->module->call(
            'get',
            [$this->map, new SassString('a'), new SassString('x')],
            [],
        );

        expect($result)->toBeInstanceOf(SassNull::class);
    });

    it('returns null when get() misses an intermediate nested key', function () {
        $result = $this->module->call(
            'get',
            [$this->map, new SassString('missing'), new SassString('x')],
            [],
        );

        expect($result)->toBeInstanceOf(SassNull::class);
    });

    it('returns key and value lists preserving map order', function () {
        $keys   = $this->module->call(
            'keys',
            [$this->map],
            [],
        );
        $values = $this->module->call(
            'values',
            [$this->map],
            [],
        );

        expect($keys)->toBeInstanceOf(SassList::class)
            ->and($keys->items[0]->value)->toBe('a')
            ->and($keys->items[1]->value)->toBe('nested')
            ->and($values)->toBeInstanceOf(SassList::class)
            ->and($values->items[0]->value)->toBe(1)
            ->and($values->items[1])->toBeInstanceOf(SassMap::class);
    });

    it('throws when merge second argument is not a map', function () {
        expect(fn() => $this->module->call('merge', [$this->map, new SassString('nested')], []))
            ->toThrow('merge() (map module) expects map');
    });

    it('replaces scalar path values with the provided map in variadic merge', function () {
        $patch = new SassMap([
            ['key' => new SassString('x'), 'value' => new SassNumber(9)],
        ]);

        $result = $this->module->call(
            'merge',
            [$this->map, new SassString('a'), $patch],
            [],
        );

        expect($result)->toBeInstanceOf(SassMap::class)
            ->and($result->pairs[0]['value'])->toBeInstanceOf(SassMap::class)
            ->and($result->pairs[0]['value']->pairs[0]['value']->value)->toBe(9);
    });

    it(
        'returns the original map when deep-remove cannot descend into a scalar or missing path',
        function () {
            $scalarPathResult  = $this->module->call(
                'deep-remove',
                [$this->map, new SassString('a'), new SassString('x')],
                [],
            );
            $missingPathResult = $this->module->call(
                'deep-remove',
                [$this->map, new SassString('missing')],
                [],
            );

            expect($scalarPathResult)->toBeInstanceOf(SassMap::class)
                ->and($scalarPathResult)->toEqual($this->map)
                ->and($missingPathResult)->toBeInstanceOf(SassMap::class)
                ->and($missingPathResult)->toEqual($this->map);
        },
    );

    it('creates nested maps when set() descends through a scalar or missing key', function () {
        $throughScalar = $this->module->call(
            'set',
            [
                $this->map,
                new SassString('a'),
                new SassString('x'),
                new SassNumber(5),
            ],
            [],
        );

        $throughMissing = $this->module->call(
            'set',
            [
                $this->map,
                new SassString('new'),
                new SassString('leaf'),
                new SassNumber(8),
            ],
            [],
        );

        expect($throughScalar)->toBeInstanceOf(SassMap::class)
            ->and($throughScalar->pairs[0]['value'])->toBeInstanceOf(SassMap::class)
            ->and($throughScalar->pairs[0]['value']->pairs[0]['key']->value)->toBe('x')
            ->and($throughScalar->pairs[0]['value']->pairs[0]['value']->value)->toBe(5)
            ->and($throughMissing)->toBeInstanceOf(SassMap::class)
            ->and($throughMissing->pairs[2]['key']->value)->toBe('new')
            ->and($throughMissing->pairs[2]['value'])->toBeInstanceOf(SassMap::class)
            ->and($throughMissing->pairs[2]['value']->pairs[0]['key']->value)->toBe('leaf')
            ->and($throughMissing->pairs[2]['value']->pairs[0]['value']->value)->toBe(8);
    });

    it('uses raw arguments in global alias deprecation suggestions', function () {
        $warnings = [];
        $context  = new BuiltinCallContext(
            logWarning: static function (string $message) use (&$warnings): void {
                $warnings[] = $message;
            },
            builtinDisplayName: 'map-get',
            rawArguments: [new StringNode('raw-map'), new StringNode('raw-key')],
        );

        $this->module->call(
            'get',
            [$this->map, new SassString('a')],
            [],
            $context,
        );

        expect($warnings)->toHaveCount(1)
            ->and($warnings[0])->toContain('map-get() is deprecated')
            ->and($warnings[0])->toContain('map.get(raw-map, raw-key)');
    });

    it('throws for get without a map or without a key', function () {
        expect(fn() => $this->module->call('get', [], []))
            ->toThrow(MissingArgumentException::class, 'Missing argument $map.')
            ->and(fn() => $this->module->call('get', [], ['key' => new SassString('a')]))
            ->toThrow(MissingArgumentException::class, 'Missing argument $map.')
            ->and(fn() => $this->module->call('get', [$this->map], []))
            ->toThrow(MissingArgumentException::class, 'Missing argument $key.')
            ->and(fn() => $this->module->call('get', [], ['map' => $this->map]))
            ->toThrow(MissingArgumentException::class, 'Missing argument $key.');
    });

    it('resolves get from named map and key arguments', function () {
        $result = $this->module->call(
            'get',
            [],
            ['map' => $this->map, 'key' => new SassString('a')],
        );

        expect($result->value)->toBe(1);
    });

    it(
        'keeps null keys present and preserves nested maps when merging an empty list',
        function () {
            $key = new SassString('key');
            $nested = new SassMap([['key' => $key, 'value' => SassNull::instance()]]);
            $map = new SassMap([['key' => $key, 'value' => $nested]]);
            $right = new SassMap([['key' => $key, 'value' => new SassList(bracketed: true)]]);

            expect($this->module->call('has-key', [$map, $key, $key], [])->value)->toBeTrue()
                ->and($this->module->call('deep-merge', [$map, $right], [])->get($key))->toBe(
                    $nested,
                );
        },
    );
});
