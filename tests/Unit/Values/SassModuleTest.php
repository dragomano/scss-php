<?php

declare(strict_types=1);

use Bugo\SCSS\Output\ValueSerializer;
use Bugo\SCSS\Values\SassModule;

describe('SassModule', function () {
    it('toCss() wraps a builtin module name in get-module() call', function () {
        $module = new SassModule(builtinName: 'meta');

        expect((new ValueSerializer())->serialize($module))->toBe('get-module("meta")');
    });

    it('toCss() returns get-module() without a name for user modules', function () {
        $module = new SassModule();

        expect((new ValueSerializer())->serialize($module))->toBe('get-module()');
    });

    it('serializes its data through the output serializer', function () {
        expect((new ValueSerializer())->serialize(new SassModule(builtinName: 'color')))->toBe(
            'get-module("color")',
        )
            ->and((new ValueSerializer())->serialize(new SassModule()))->toBe('get-module()');
    });
});
