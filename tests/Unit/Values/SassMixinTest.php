<?php

declare(strict_types=1);

use Bugo\SCSS\Output\ValueSerializer;
use Bugo\SCSS\Values\SassMixin;

describe('SassMixin', function () {
    it('serializes a mixin name as a get-mixin() call', function () {
        $mixin = new SassMixin('card');

        expect((new ValueSerializer())->serialize($mixin))->toBe('get-mixin("card")');
    });
});
