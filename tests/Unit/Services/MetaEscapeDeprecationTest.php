<?php

declare(strict_types=1);

use Bugo\SCSS\Services\MetaEscapeDeprecation;
use Bugo\SCSS\Values\SassString;

describe('MetaEscapeDeprecation', function () {
    it('accepts plain and canonical CSS identifiers', function (string $text, bool $quoted) {
        expect(
            (new MetaEscapeDeprecation())->warning(new SassString($text, $quoted)),
        )->toBeNull();
    })->with([
        ['ordinary_name', true],
        ['-é', false],
        ['--', true],
        ['--1', false],
        ['a\\$', false],
        ['-\\31 ', false],
        ['\\2d ', false],
        ['a\\9 ', false],
        ['a\\\\', false],
    ]);

    it(
        'warns when unquoted text has a different canonical form',
        function (string $text, string $expected) {
            $message = (new MetaEscapeDeprecation())->warning(new SassString($text));

            expect($message)->toContain('[meta-escape]', "Use `$expected` in canonical form.");
        },
    )->with([
        ['\\31', '\\31 '],
        ['\\-', '\\2d '],
        ['\\2d 1', '-\\31 '],
        ['--\\24', '--\\$'],
        ['a\\', 'a�'],
        ["a\\24\nx", 'a\\$x'],
        ['a\\000000', 'a�'],
    ]);

    it('warns about unquoted strings that are invalid identifiers', function (string $text) {
        $message = (new MetaEscapeDeprecation())->warning(new SassString($text));

        expect($message)->toContain('[meta-escape]', "isn't a valid CSS identifier");
    })->with(['', '-', '-10', '?', 'u+123', '--.', "a\\\nb", 'trim-me ']);
});
