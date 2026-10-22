<?php

declare(strict_types=1);

use Bugo\SCSS\Output\ValueSerializer;
use Bugo\SCSS\Values\SassMap;
use Bugo\SCSS\Values\SassString;

describe('SassMap', function () {
    it('empty map produces "()"', function () {
        $map = new SassMap([]);

        expect((new ValueSerializer())->serialize($map))->toBe('()');
    });

    it('single-pair map renders key: value', function () {
        $map = new SassMap([
            ['key' => new SassString('color'), 'value' => new SassString('red')],
        ]);

        expect((new ValueSerializer())->serialize($map))->toBe('(color: red)');
    });

    it('multi-pair map renders comma-separated pairs', function () {
        $map = new SassMap([
            ['key' => new SassString('a'), 'value' => new SassString('1')],
            ['key' => new SassString('b'), 'value' => new SassString('2')],
        ]);

        expect((new ValueSerializer())->serialize($map))->toBe('(a: 1, b: 2)');
    });

    it('serializes its data through the output serializer', function () {
        $map = new SassMap([
            ['key' => new SassString('k'), 'value' => new SassString('v')],
        ]);

        expect((new ValueSerializer())->serialize($map))->toBe('(k: v)');
    });
});
