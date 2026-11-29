<?php

declare(strict_types=1);

use Bugo\SCSS\Compiler;

describe('CSS prelude comments', function () {
    it('preserves internal and trailing comments in a statement prelude', function () {
        $css = (new Compiler())->compileString(
            '@custom /* lead */ first /* middle */ second /* tail */;',
        );

        expect($css)->toEqualCss('@custom first /* middle */ second /* tail */;');
    });

    it(
        'removes all comments from a moz document prelude while preserving the URL',
        function () {
            $css = (new Compiler())->compileString(
                '@-moz-document /* lead */ url-prefix("https://example.test") /* tail */ { .a { color: red; } }',
            );

            expect($css)->toEqualCss(/** @lang text */ <<<'CSS'
            @-moz-document url-prefix("https://example.test") {
              .a {
                color: red;
              }
            }
            CSS);
        },
    );
});
