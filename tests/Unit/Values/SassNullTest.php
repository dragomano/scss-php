<?php

declare(strict_types=1);

use Bugo\SCSS\Output\ValueSerializer;
use Bugo\SCSS\Values\SassNull;

describe('SassNull', function () {
    it('is a singleton', function () {
        $a = SassNull::instance();
        $b = SassNull::instance();

        expect($a)->toBe($b);
    });

    it('toCss() returns "null"', function () {
        expect((new ValueSerializer())->serialize(SassNull::instance()))->toBe('null');
    });

    it('__toString() returns "null"', function () {
        expect((new ValueSerializer())->serialize(SassNull::instance()))->toBe('null');
    });
});
