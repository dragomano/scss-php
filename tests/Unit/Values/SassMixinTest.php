<?php

declare(strict_types=1);

use Bugo\SCSS\Output\ValueSerializer;
use Bugo\SCSS\Values\SassMixin;

describe('SassMixin', function () {
    it('toCss() wraps name in get-mixin() call', function () {
        $mixin = new SassMixin('card');

        expect((new ValueSerializer())->serialize($mixin))->toBe('get-mixin("card")');
    });

    it('serializes its data through the output serializer', function () {
        $mixin = new SassMixin('icon');

        expect((new ValueSerializer())->serialize($mixin))->toBe('get-mixin("icon")');
    });
});
