<?php

declare(strict_types=1);

use Bugo\SCSS\Output\ValueSerializer;
use Bugo\SCSS\Values\SassString;

describe('SassString', function () {
    it('serializes an unquoted string', function () {
        $string = new SassString('hello');

        expect((new ValueSerializer())->serialize($string))->toBe('hello');
    });

    it('quoted string wraps value in double quotes', function () {
        $string = new SassString('hello', quoted: true);

        expect((new ValueSerializer())->serialize($string))->toBe('"hello"');
    });

    it('serializes its data through the output serializer', function () {
        $string = new SassString('world');

        expect((new ValueSerializer())->serialize($string))->toBe('world');
    });

    it('empty unquoted string returns empty string', function () {
        $string = new SassString('');

        expect((new ValueSerializer())->serialize($string))->toBe('');
    });

    it('empty quoted string returns empty double-quoted string', function () {
        $string = new SassString('', quoted: true);

        expect((new ValueSerializer())->serialize($string))->toBe('""');
    });

    it('escapes inner double quotes when double quotes are used', function () {
        $string = new SassString('say "hi" and it\'s done', quoted: true);

        expect((new ValueSerializer())->serialize($string))->toBe(
            '"say \\"hi\\" and it\'s done"',
        );
    });
});
