<?php

declare(strict_types=1);

use Bugo\SCSS\Output\ValueSerializer;
use Bugo\SCSS\Values\SassBoolean;

describe('SassBoolean', function () {
    it('fromBool(true) returns the true representation', function () {
        $bool = SassBoolean::fromBool(true);

        expect((new ValueSerializer())->serialize($bool))->toBe('true');
    });

    it('fromBool(false) returns the false representation', function () {
        $bool = SassBoolean::fromBool(false);

        expect((new ValueSerializer())->serialize($bool))->toBe('false');
    });

    it('true instances are the same singleton', function () {
        $a = SassBoolean::fromBool(true);
        $b = SassBoolean::fromBool(true);

        expect($a)->toBe($b);
    });

    it('false instances are the same singleton', function () {
        $a = SassBoolean::fromBool(false);
        $b = SassBoolean::fromBool(false);

        expect($a)->toBe($b);
    });

    it('true and false instances are distinct', function () {
        expect(SassBoolean::fromBool(true))->not->toBe(SassBoolean::fromBool(false));
    });

    it('__toString() returns css representation', function () {
        expect((new ValueSerializer())->serialize(SassBoolean::fromBool(true)))->toBe('true')
            ->and((new ValueSerializer())->serialize(SassBoolean::fromBool(false)))->toBe(
                'false',
            );
    });
});
