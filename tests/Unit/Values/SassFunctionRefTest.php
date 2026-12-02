<?php

declare(strict_types=1);

use Bugo\SCSS\Output\ValueSerializer;
use Bugo\SCSS\Values\SassFunctionRef;

describe('SassFunctionRef', function () {
    it('serializes a function name as a get-function() call', function () {
        $ref = new SassFunctionRef('darken');

        expect((new ValueSerializer())->serialize($ref))->toBe('get-function("darken")');
    });
});
