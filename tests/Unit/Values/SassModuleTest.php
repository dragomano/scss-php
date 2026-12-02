<?php

declare(strict_types=1);

use Bugo\SCSS\Output\ValueSerializer;
use Bugo\SCSS\Values\SassModule;

describe('SassModule', function () {
    it('serializes a builtin module name as a get-module() call', function () {
        $module = new SassModule(builtinName: 'meta');

        expect((new ValueSerializer())->serialize($module))->toBe('get-module("meta")');
    });

    it('serializes user modules as get-module() without a name', function () {
        $module = new SassModule();

        expect((new ValueSerializer())->serialize($module))->toBe('get-module()');
    });
});
