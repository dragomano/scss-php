<?php

declare(strict_types=1);

use Bugo\SCSS\Compiler;

describe('string content and quoting policies', function () {
    it(
        'preserves literal quotes, original insertion quoting and trailing split elements',
        function () {
            $source = <<<'SCSS'
            @use 'sass:string';
            @use 'sass:meta';
            .strings {
              insert: meta.inspect(string.insert(ab, 'X', 2));
              quoted-insert: meta.inspect(string.insert('ab', X, -1));
              quote: meta.inspect(string.quote('"already"'));
              unquote: meta.inspect(string.unquote('"already"'));
              split: meta.inspect(string.split('a,', ','));
              split-empty: meta.inspect(string.split(',', ','));
              split-limit: meta.inspect(string.split('a,b,c', ',', 1));
              split-empty-separator-limit: meta.inspect(string.split('abc', '', 1));
            }
            SCSS;

            $expected = /** @lang text */ <<<'CSS'
            .strings {
              insert: aXb;
              quoted-insert: "abX";
              quote: '"already"';
              unquote: "already";
              split: ["a", ""];
              split-empty: ["", ""];
              split-limit: ["a", "b,c"];
              split-empty-separator-limit: ["a", "b", "c"];
            }
            CSS;

            expect((new Compiler())->compileString($source))->toEqualCss($expected);
        },
    );
});
