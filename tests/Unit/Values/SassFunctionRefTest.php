<?php

declare(strict_types=1);

use Bugo\SCSS\Output\ValueSerializer;
use Bugo\SCSS\Values\SassFunctionRef;

describe('SassFunctionRef', function () {
    it('toCss() wraps name in get-function() call', function () {
        $ref = new SassFunctionRef('darken');

        expect((new ValueSerializer())->serialize($ref))->toBe('get-function("darken")');
    });

    it('serializes its data through the output serializer', function () {
        $ref = new SassFunctionRef('lighten');

        expect((new ValueSerializer())->serialize($ref))->toBe('get-function("lighten")');
    });
});
