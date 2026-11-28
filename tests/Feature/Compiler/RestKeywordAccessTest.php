<?php

declare(strict_types=1);

use Bugo\SCSS\Compiler;
use Bugo\SCSS\Exceptions\SassErrorException;
use Bugo\SCSS\Exceptions\UnknownParameterException;

describe('Rest keyword access', function () {
    it('checks unread keywords after the callable body succeeds', function (string $source) {
        $compiler = new Compiler();

        expect(fn() => $compiler->compileString($source))
            ->toThrow(UnknownParameterException::class, 'No parameter named $extra.');

        expect($compiler->compileString('.result { value: ok; }'))->toEqualCss(<<<'CSS'
        .result {
          value: ok;
        }
        CSS);
    })->with([
        'function' => ['@function f($args...) { @return ok; } .a { value: f($extra: 1); }'],
        'mixin' => ['@mixin m($args...) { value: ok; } .a { @include m($extra: 1); }'],
        'content' => [
            '@mixin m { @content($extra: 1); } .a { @include m using ($args...) { value: ok; } }',
        ],
    ]);

    it(
        'preserves errors thrown by a callable body before terminal keyword validation',
        function () {
            $source = '@mixin fail($args...) { @error "body failed"; } @include fail($ignored: 1);';

            expect(fn() => (new Compiler())->compileString($source))->toThrow(
                SassErrorException::class,
                'body failed',
            );
        },
    );

    it(
        'tracks read access through nested functions and forwarding to content',
        function (string $source) {
            expect((new Compiler())->compileString($source))->toEqualCss(<<<'CSS'
            .a {
              value: (x: 2);
            }
            CSS);
        },
    )->with([
        'nested read' => [
            '@use "sass:meta"; @function read($args) { @return meta.keywords($args); } @function f($args...) { @return read($args); } .a { value: meta.inspect(f($x: 2)); }',
        ],
        'forwarded content' => [
            '@use "sass:meta"; @mixin m($args...) { @content($args...); } .a { @include m($x: 2) using ($args...) { value: meta.inspect(meta.keywords($args)); } }',
        ],
    ]);
});
