<?php

declare(strict_types=1);

use Bugo\SCSS\Compiler;

describe('Unicode ranges', function () {
    it('preserves unicode wildcard suffix boundaries in declarations', function () {
        expect(
            (new Compiler())->compileString('a { b: U+A?BCDE; c: U+A?-BCDE; d: U+A?-1234; }'),
        )
            ->toEqualCss("a {\n  b: U+A? BCDE;\n  c: U+A? -BCDE;\n  d: U+A?-1234;\n}");
    });
});
