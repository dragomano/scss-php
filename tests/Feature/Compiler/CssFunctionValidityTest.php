<?php

declare(strict_types=1);

use Bugo\SCSS\Compiler;
use Bugo\SCSS\Exceptions\InvalidCssValueException;

describe('CSS function argument validity', function () {
    it('rejects invalid evaluated CSS operands', function (string $source) {
        expect(fn() => (new Compiler())->compileString($source))
            ->toThrow(InvalidCssValueException::class);
    })->with([
        [
            '@use "sass:meta"; @use "sass:string"; @function identity($value) {@return $value;} @function callback() {@return 1;} @mixin sample() {} a {value: custom(());}',
        ],
        [
            '@use "sass:meta"; @use "sass:string"; @function identity($value) {@return $value;} @function callback() {@return 1;} @mixin sample() {} a {value: #{"custom"}(());}',
        ],
        [
            '@use "sass:meta"; @use "sass:string"; @function identity($value) {@return $value;} @function callback() {@return 1;} @mixin sample() {} a {value: custom(var(--x), ());}',
        ],
        [
            '@use "sass:meta"; @use "sass:string"; @function identity($value) {@return $value;} @function callback() {@return 1;} @mixin sample() {} a {value: #{"custom"}(var(--x), ());}',
        ],
        [
            '@use "sass:meta"; @use "sass:string"; @function identity($value) {@return $value;} @function callback() {@return 1;} @mixin sample() {} a {value: custom(var(--x) / ());}',
        ],
        [
            '@use "sass:meta"; @use "sass:string"; @function identity($value) {@return $value;} @function callback() {@return 1;} @mixin sample() {} a {value: #{"custom"}(var(--x) / ());}',
        ],
        [
            '@use "sass:meta"; @use "sass:string"; @function identity($value) {@return $value;} @function callback() {@return 1;} @mixin sample() {} a {value: custom(() / var(--x));}',
        ],
        [
            '@use "sass:meta"; @use "sass:string"; @function identity($value) {@return $value;} @function callback() {@return 1;} @mixin sample() {} a {value: #{"custom"}(() / var(--x));}',
        ],
        [
            '@use "sass:meta"; @use "sass:string"; @function identity($value) {@return $value;} @function callback() {@return 1;} @mixin sample() {} a {value: custom(inner(()));}',
        ],
        [
            '@use "sass:meta"; @use "sass:string"; @function identity($value) {@return $value;} @function callback() {@return 1;} @mixin sample() {} a {value: #{"custom"}(inner(()));}',
        ],
        [
            '@use "sass:meta"; @use "sass:string"; @function identity($value) {@return $value;} @function callback() {@return 1;} @mixin sample() {} $v: (); a {value: custom($v);}',
        ],
        [
            '@use "sass:meta"; @use "sass:string"; @function identity($value) {@return $value;} @function callback() {@return 1;} @mixin sample() {} $v: (); a {value: custom(var(--x) / $v);}',
        ],
        [
            '@use "sass:meta"; @use "sass:string"; @function identity($value) {@return $value;} @function callback() {@return 1;} @mixin sample() {} $v: (); a {value: custom(identity($v));}',
        ],
        [
            '@use "sass:meta"; @use "sass:string"; @function identity($value) {@return $value;} @function callback() {@return 1;} @mixin sample() {} a {value: custom((a: b));}',
        ],
        [
            '@use "sass:meta"; @use "sass:string"; @function identity($value) {@return $value;} @function callback() {@return 1;} @mixin sample() {} a {value: #{"custom"}((a: b));}',
        ],
        [
            '@use "sass:meta"; @use "sass:string"; @function identity($value) {@return $value;} @function callback() {@return 1;} @mixin sample() {} a {value: custom(var(--x), (a: b));}',
        ],
        [
            '@use "sass:meta"; @use "sass:string"; @function identity($value) {@return $value;} @function callback() {@return 1;} @mixin sample() {} a {value: #{"custom"}(var(--x), (a: b));}',
        ],
        [
            '@use "sass:meta"; @use "sass:string"; @function identity($value) {@return $value;} @function callback() {@return 1;} @mixin sample() {} a {value: custom(var(--x) / (a: b));}',
        ],
        [
            '@use "sass:meta"; @use "sass:string"; @function identity($value) {@return $value;} @function callback() {@return 1;} @mixin sample() {} a {value: #{"custom"}(var(--x) / (a: b));}',
        ],
        [
            '@use "sass:meta"; @use "sass:string"; @function identity($value) {@return $value;} @function callback() {@return 1;} @mixin sample() {} a {value: custom((a: b) / var(--x));}',
        ],
        [
            '@use "sass:meta"; @use "sass:string"; @function identity($value) {@return $value;} @function callback() {@return 1;} @mixin sample() {} a {value: #{"custom"}((a: b) / var(--x));}',
        ],
        [
            '@use "sass:meta"; @use "sass:string"; @function identity($value) {@return $value;} @function callback() {@return 1;} @mixin sample() {} a {value: custom((1 (a: b)));}',
        ],
        [
            '@use "sass:meta"; @use "sass:string"; @function identity($value) {@return $value;} @function callback() {@return 1;} @mixin sample() {} a {value: #{"custom"}((1 (a: b)));}',
        ],
        [
            '@use "sass:meta"; @use "sass:string"; @function identity($value) {@return $value;} @function callback() {@return 1;} @mixin sample() {} a {value: custom(inner((a: b)));}',
        ],
        [
            '@use "sass:meta"; @use "sass:string"; @function identity($value) {@return $value;} @function callback() {@return 1;} @mixin sample() {} a {value: #{"custom"}(inner((a: b)));}',
        ],
        [
            '@use "sass:meta"; @use "sass:string"; @function identity($value) {@return $value;} @function callback() {@return 1;} @mixin sample() {} $v: (a: b); a {value: custom($v);}',
        ],
        [
            '@use "sass:meta"; @use "sass:string"; @function identity($value) {@return $value;} @function callback() {@return 1;} @mixin sample() {} $v: (a: b); a {value: custom(var(--x) / $v);}',
        ],
        [
            '@use "sass:meta"; @use "sass:string"; @function identity($value) {@return $value;} @function callback() {@return 1;} @mixin sample() {} $v: (a: b); a {value: custom(identity($v));}',
        ],
        [
            '@use "sass:meta"; @use "sass:string"; @function identity($value) {@return $value;} @function callback() {@return 1;} @mixin sample() {} $v: (a: b); a {value: custom(($v,)...);}',
        ],
        [
            '@use "sass:meta"; @use "sass:string"; @function identity($value) {@return $value;} @function callback() {@return 1;} @mixin sample() {} a {value: custom(((a: b),));}',
        ],
        [
            '@use "sass:meta"; @use "sass:string"; @function identity($value) {@return $value;} @function callback() {@return 1;} @mixin sample() {} a {value: #{"custom"}(((a: b),));}',
        ],
        [
            '@use "sass:meta"; @use "sass:string"; @function identity($value) {@return $value;} @function callback() {@return 1;} @mixin sample() {} a {value: custom(var(--x), ((a: b),));}',
        ],
        [
            '@use "sass:meta"; @use "sass:string"; @function identity($value) {@return $value;} @function callback() {@return 1;} @mixin sample() {} a {value: #{"custom"}(var(--x), ((a: b),));}',
        ],
        [
            '@use "sass:meta"; @use "sass:string"; @function identity($value) {@return $value;} @function callback() {@return 1;} @mixin sample() {} a {value: custom(var(--x) / ((a: b),));}',
        ],
        [
            '@use "sass:meta"; @use "sass:string"; @function identity($value) {@return $value;} @function callback() {@return 1;} @mixin sample() {} a {value: #{"custom"}(var(--x) / ((a: b),));}',
        ],
        [
            '@use "sass:meta"; @use "sass:string"; @function identity($value) {@return $value;} @function callback() {@return 1;} @mixin sample() {} a {value: custom(((a: b),) / var(--x));}',
        ],
        [
            '@use "sass:meta"; @use "sass:string"; @function identity($value) {@return $value;} @function callback() {@return 1;} @mixin sample() {} a {value: #{"custom"}(((a: b),) / var(--x));}',
        ],
        [
            '@use "sass:meta"; @use "sass:string"; @function identity($value) {@return $value;} @function callback() {@return 1;} @mixin sample() {} a {value: custom((1 ((a: b),)));}',
        ],
        [
            '@use "sass:meta"; @use "sass:string"; @function identity($value) {@return $value;} @function callback() {@return 1;} @mixin sample() {} a {value: #{"custom"}((1 ((a: b),)));}',
        ],
        [
            '@use "sass:meta"; @use "sass:string"; @function identity($value) {@return $value;} @function callback() {@return 1;} @mixin sample() {} a {value: custom(inner(((a: b),)));}',
        ],
        [
            '@use "sass:meta"; @use "sass:string"; @function identity($value) {@return $value;} @function callback() {@return 1;} @mixin sample() {} a {value: #{"custom"}(inner(((a: b),)));}',
        ],
        [
            '@use "sass:meta"; @use "sass:string"; @function identity($value) {@return $value;} @function callback() {@return 1;} @mixin sample() {} $v: ((a: b),); a {value: custom($v);}',
        ],
        [
            '@use "sass:meta"; @use "sass:string"; @function identity($value) {@return $value;} @function callback() {@return 1;} @mixin sample() {} $v: ((a: b),); a {value: custom(var(--x) / $v);}',
        ],
        [
            '@use "sass:meta"; @use "sass:string"; @function identity($value) {@return $value;} @function callback() {@return 1;} @mixin sample() {} $v: ((a: b),); a {value: custom(identity($v));}',
        ],
        [
            '@use "sass:meta"; @use "sass:string"; @function identity($value) {@return $value;} @function callback() {@return 1;} @mixin sample() {} $v: ((a: b),); a {value: custom(($v,)...);}',
        ],
        [
            '@use "sass:meta"; @use "sass:string"; @function identity($value) {@return $value;} @function callback() {@return 1;} @mixin sample() {} a {value: custom((1 (a: b)));}',
        ],
        [
            '@use "sass:meta"; @use "sass:string"; @function identity($value) {@return $value;} @function callback() {@return 1;} @mixin sample() {} a {value: #{"custom"}((1 (a: b)));}',
        ],
        [
            '@use "sass:meta"; @use "sass:string"; @function identity($value) {@return $value;} @function callback() {@return 1;} @mixin sample() {} a {value: custom(var(--x), (1 (a: b)));}',
        ],
        [
            '@use "sass:meta"; @use "sass:string"; @function identity($value) {@return $value;} @function callback() {@return 1;} @mixin sample() {} a {value: #{"custom"}(var(--x), (1 (a: b)));}',
        ],
        [
            '@use "sass:meta"; @use "sass:string"; @function identity($value) {@return $value;} @function callback() {@return 1;} @mixin sample() {} a {value: custom(var(--x) / (1 (a: b)));}',
        ],
        [
            '@use "sass:meta"; @use "sass:string"; @function identity($value) {@return $value;} @function callback() {@return 1;} @mixin sample() {} a {value: #{"custom"}(var(--x) / (1 (a: b)));}',
        ],
        [
            '@use "sass:meta"; @use "sass:string"; @function identity($value) {@return $value;} @function callback() {@return 1;} @mixin sample() {} a {value: custom((1 (a: b)) / var(--x));}',
        ],
        [
            '@use "sass:meta"; @use "sass:string"; @function identity($value) {@return $value;} @function callback() {@return 1;} @mixin sample() {} a {value: #{"custom"}((1 (a: b)) / var(--x));}',
        ],
        [
            '@use "sass:meta"; @use "sass:string"; @function identity($value) {@return $value;} @function callback() {@return 1;} @mixin sample() {} a {value: custom((1 (1 (a: b))));}',
        ],
        [
            '@use "sass:meta"; @use "sass:string"; @function identity($value) {@return $value;} @function callback() {@return 1;} @mixin sample() {} a {value: #{"custom"}((1 (1 (a: b))));}',
        ],
        [
            '@use "sass:meta"; @use "sass:string"; @function identity($value) {@return $value;} @function callback() {@return 1;} @mixin sample() {} a {value: custom(inner((1 (a: b))));}',
        ],
        [
            '@use "sass:meta"; @use "sass:string"; @function identity($value) {@return $value;} @function callback() {@return 1;} @mixin sample() {} a {value: #{"custom"}(inner((1 (a: b))));}',
        ],
        [
            '@use "sass:meta"; @use "sass:string"; @function identity($value) {@return $value;} @function callback() {@return 1;} @mixin sample() {} $v: (1 (a: b)); a {value: custom($v);}',
        ],
        [
            '@use "sass:meta"; @use "sass:string"; @function identity($value) {@return $value;} @function callback() {@return 1;} @mixin sample() {} $v: (1 (a: b)); a {value: custom(var(--x) / $v);}',
        ],
        [
            '@use "sass:meta"; @use "sass:string"; @function identity($value) {@return $value;} @function callback() {@return 1;} @mixin sample() {} $v: (1 (a: b)); a {value: custom(identity($v));}',
        ],
        [
            '@use "sass:meta"; @use "sass:string"; @function identity($value) {@return $value;} @function callback() {@return 1;} @mixin sample() {} $v: (1 (a: b)); a {value: custom(($v,)...);}',
        ],
        [
            '@use "sass:meta"; @use "sass:string"; @function identity($value) {@return $value;} @function callback() {@return 1;} @mixin sample() {} a {value: custom(meta.get-function("callback"));}',
        ],
        [
            '@use "sass:meta"; @use "sass:string"; @function identity($value) {@return $value;} @function callback() {@return 1;} @mixin sample() {} a {value: #{"custom"}(meta.get-function("callback"));}',
        ],
        [
            '@use "sass:meta"; @use "sass:string"; @function identity($value) {@return $value;} @function callback() {@return 1;} @mixin sample() {} a {value: custom(var(--x), meta.get-function("callback"));}',
        ],
        [
            '@use "sass:meta"; @use "sass:string"; @function identity($value) {@return $value;} @function callback() {@return 1;} @mixin sample() {} a {value: #{"custom"}(var(--x), meta.get-function("callback"));}',
        ],
        [
            '@use "sass:meta"; @use "sass:string"; @function identity($value) {@return $value;} @function callback() {@return 1;} @mixin sample() {} a {value: custom(var(--x) / meta.get-function("callback"));}',
        ],
        [
            '@use "sass:meta"; @use "sass:string"; @function identity($value) {@return $value;} @function callback() {@return 1;} @mixin sample() {} a {value: #{"custom"}(var(--x) / meta.get-function("callback"));}',
        ],
        [
            '@use "sass:meta"; @use "sass:string"; @function identity($value) {@return $value;} @function callback() {@return 1;} @mixin sample() {} a {value: custom(meta.get-function("callback") / var(--x));}',
        ],
        [
            '@use "sass:meta"; @use "sass:string"; @function identity($value) {@return $value;} @function callback() {@return 1;} @mixin sample() {} a {value: #{"custom"}(meta.get-function("callback") / var(--x));}',
        ],
        [
            '@use "sass:meta"; @use "sass:string"; @function identity($value) {@return $value;} @function callback() {@return 1;} @mixin sample() {} a {value: custom((1 meta.get-function("callback")));}',
        ],
        [
            '@use "sass:meta"; @use "sass:string"; @function identity($value) {@return $value;} @function callback() {@return 1;} @mixin sample() {} a {value: #{"custom"}((1 meta.get-function("callback")));}',
        ],
        [
            '@use "sass:meta"; @use "sass:string"; @function identity($value) {@return $value;} @function callback() {@return 1;} @mixin sample() {} a {value: custom(inner(meta.get-function("callback")));}',
        ],
        [
            '@use "sass:meta"; @use "sass:string"; @function identity($value) {@return $value;} @function callback() {@return 1;} @mixin sample() {} a {value: #{"custom"}(inner(meta.get-function("callback")));}',
        ],
        [
            '@use "sass:meta"; @use "sass:string"; @function identity($value) {@return $value;} @function callback() {@return 1;} @mixin sample() {} $v: meta.get-function("callback"); a {value: custom($v);}',
        ],
        [
            '@use "sass:meta"; @use "sass:string"; @function identity($value) {@return $value;} @function callback() {@return 1;} @mixin sample() {} $v: meta.get-function("callback"); a {value: custom(var(--x) / $v);}',
        ],
        [
            '@use "sass:meta"; @use "sass:string"; @function identity($value) {@return $value;} @function callback() {@return 1;} @mixin sample() {} $v: meta.get-function("callback"); a {value: custom(identity($v));}',
        ],
        [
            '@use "sass:meta"; @use "sass:string"; @function identity($value) {@return $value;} @function callback() {@return 1;} @mixin sample() {} $v: meta.get-function("callback"); a {value: custom(($v,)...);}',
        ],
        [
            '@use "sass:meta"; @use "sass:string"; @function identity($value) {@return $value;} @function callback() {@return 1;} @mixin sample() {} a {value: custom(meta.get-mixin("sample"));}',
        ],
        [
            '@use "sass:meta"; @use "sass:string"; @function identity($value) {@return $value;} @function callback() {@return 1;} @mixin sample() {} a {value: #{"custom"}(meta.get-mixin("sample"));}',
        ],
        [
            '@use "sass:meta"; @use "sass:string"; @function identity($value) {@return $value;} @function callback() {@return 1;} @mixin sample() {} a {value: custom(var(--x), meta.get-mixin("sample"));}',
        ],
        [
            '@use "sass:meta"; @use "sass:string"; @function identity($value) {@return $value;} @function callback() {@return 1;} @mixin sample() {} a {value: #{"custom"}(var(--x), meta.get-mixin("sample"));}',
        ],
        [
            '@use "sass:meta"; @use "sass:string"; @function identity($value) {@return $value;} @function callback() {@return 1;} @mixin sample() {} a {value: custom(var(--x) / meta.get-mixin("sample"));}',
        ],
        [
            '@use "sass:meta"; @use "sass:string"; @function identity($value) {@return $value;} @function callback() {@return 1;} @mixin sample() {} a {value: #{"custom"}(var(--x) / meta.get-mixin("sample"));}',
        ],
        [
            '@use "sass:meta"; @use "sass:string"; @function identity($value) {@return $value;} @function callback() {@return 1;} @mixin sample() {} a {value: custom(meta.get-mixin("sample") / var(--x));}',
        ],
        [
            '@use "sass:meta"; @use "sass:string"; @function identity($value) {@return $value;} @function callback() {@return 1;} @mixin sample() {} a {value: #{"custom"}(meta.get-mixin("sample") / var(--x));}',
        ],
        [
            '@use "sass:meta"; @use "sass:string"; @function identity($value) {@return $value;} @function callback() {@return 1;} @mixin sample() {} a {value: custom((1 meta.get-mixin("sample")));}',
        ],
        [
            '@use "sass:meta"; @use "sass:string"; @function identity($value) {@return $value;} @function callback() {@return 1;} @mixin sample() {} a {value: #{"custom"}((1 meta.get-mixin("sample")));}',
        ],
        [
            '@use "sass:meta"; @use "sass:string"; @function identity($value) {@return $value;} @function callback() {@return 1;} @mixin sample() {} a {value: custom(inner(meta.get-mixin("sample")));}',
        ],
        [
            '@use "sass:meta"; @use "sass:string"; @function identity($value) {@return $value;} @function callback() {@return 1;} @mixin sample() {} a {value: #{"custom"}(inner(meta.get-mixin("sample")));}',
        ],
        [
            '@use "sass:meta"; @use "sass:string"; @function identity($value) {@return $value;} @function callback() {@return 1;} @mixin sample() {} $v: meta.get-mixin("sample"); a {value: custom($v);}',
        ],
        [
            '@use "sass:meta"; @use "sass:string"; @function identity($value) {@return $value;} @function callback() {@return 1;} @mixin sample() {} $v: meta.get-mixin("sample"); a {value: custom(var(--x) / $v);}',
        ],
        [
            '@use "sass:meta"; @use "sass:string"; @function identity($value) {@return $value;} @function callback() {@return 1;} @mixin sample() {} $v: meta.get-mixin("sample"); a {value: custom(identity($v));}',
        ],
        [
            '@use "sass:meta"; @use "sass:string"; @function identity($value) {@return $value;} @function callback() {@return 1;} @mixin sample() {} $v: meta.get-mixin("sample"); a {value: custom(($v,)...);}',
        ],
        [
            '@use "sass:meta"; @use "sass:string"; @function identity($value) {@return $value;} @function callback() {@return 1;} @mixin sample() {} a {value: custom(meta.get-module("meta"));}',
        ],
        [
            '@use "sass:meta"; @use "sass:string"; @function identity($value) {@return $value;} @function callback() {@return 1;} @mixin sample() {} a {value: #{"custom"}(meta.get-module("meta"));}',
        ],
        [
            '@use "sass:meta"; @use "sass:string"; @function identity($value) {@return $value;} @function callback() {@return 1;} @mixin sample() {} a {value: custom(var(--x), meta.get-module("meta"));}',
        ],
        [
            '@use "sass:meta"; @use "sass:string"; @function identity($value) {@return $value;} @function callback() {@return 1;} @mixin sample() {} a {value: #{"custom"}(var(--x), meta.get-module("meta"));}',
        ],
        [
            '@use "sass:meta"; @use "sass:string"; @function identity($value) {@return $value;} @function callback() {@return 1;} @mixin sample() {} a {value: custom(var(--x) / meta.get-module("meta"));}',
        ],
        [
            '@use "sass:meta"; @use "sass:string"; @function identity($value) {@return $value;} @function callback() {@return 1;} @mixin sample() {} a {value: #{"custom"}(var(--x) / meta.get-module("meta"));}',
        ],
        [
            '@use "sass:meta"; @use "sass:string"; @function identity($value) {@return $value;} @function callback() {@return 1;} @mixin sample() {} a {value: custom(meta.get-module("meta") / var(--x));}',
        ],
        [
            '@use "sass:meta"; @use "sass:string"; @function identity($value) {@return $value;} @function callback() {@return 1;} @mixin sample() {} a {value: #{"custom"}(meta.get-module("meta") / var(--x));}',
        ],
        [
            '@use "sass:meta"; @use "sass:string"; @function identity($value) {@return $value;} @function callback() {@return 1;} @mixin sample() {} a {value: custom((1 meta.get-module("meta")));}',
        ],
        [
            '@use "sass:meta"; @use "sass:string"; @function identity($value) {@return $value;} @function callback() {@return 1;} @mixin sample() {} a {value: #{"custom"}((1 meta.get-module("meta")));}',
        ],
        [
            '@use "sass:meta"; @use "sass:string"; @function identity($value) {@return $value;} @function callback() {@return 1;} @mixin sample() {} a {value: custom(inner(meta.get-module("meta")));}',
        ],
        [
            '@use "sass:meta"; @use "sass:string"; @function identity($value) {@return $value;} @function callback() {@return 1;} @mixin sample() {} a {value: #{"custom"}(inner(meta.get-module("meta")));}',
        ],
        [
            '@use "sass:meta"; @use "sass:string"; @function identity($value) {@return $value;} @function callback() {@return 1;} @mixin sample() {} $v: meta.get-module("meta"); a {value: custom($v);}',
        ],
        [
            '@use "sass:meta"; @use "sass:string"; @function identity($value) {@return $value;} @function callback() {@return 1;} @mixin sample() {} $v: meta.get-module("meta"); a {value: custom(var(--x) / $v);}',
        ],
        [
            '@use "sass:meta"; @use "sass:string"; @function identity($value) {@return $value;} @function callback() {@return 1;} @mixin sample() {} $v: meta.get-module("meta"); a {value: custom(identity($v));}',
        ],
        [
            '@use "sass:meta"; @use "sass:string"; @function identity($value) {@return $value;} @function callback() {@return 1;} @mixin sample() {} $v: meta.get-module("meta"); a {value: custom(($v,)...);}',
        ],
    ]);

    it(
        'preserves omission inside lists and expanded CSS arguments',
        function (string $source, string $expected) {
            expect((new Compiler())->compileString($source))->toEqualCss($expected);
        },
    )->with([
        [
            '@use "sass:meta"; @use "sass:string"; @function identity($value) {@return $value;} @function callback() {@return 1;} @mixin sample() {} a {value: custom((1 ()));}',
            'a {
  value: custom(1);
}',
        ],
        [
            '@use "sass:meta"; @use "sass:string"; @function identity($value) {@return $value;} @function callback() {@return 1;} @mixin sample() {} $v: (); a {value: custom(($v,)...);}',
            'a {
  value: custom();
}',
        ],
        [
            '@use "sass:meta"; @use "sass:string"; @function identity($value) {@return $value;} @function callback() {@return 1;} @mixin sample() {} a {value: custom((1 ()));}',
            'a {
  value: custom(1);
}',
        ],
        [
            '@use "sass:meta"; @use "sass:string"; @function identity($value) {@return $value;} @function callback() {@return 1;} @mixin sample() {} a {value: custom(var(--x), (1 ()));}',
            'a {
  value: custom(var(--x), 1);
}',
        ],
        [
            '@use "sass:meta"; @use "sass:string"; @function identity($value) {@return $value;} @function callback() {@return 1;} @mixin sample() {} a {value: custom(var(--x) / (1 ()));}',
            'a {
  value: custom(var(--x)/1);
}',
        ],
        [
            '@use "sass:meta"; @use "sass:string"; @function identity($value) {@return $value;} @function callback() {@return 1;} @mixin sample() {} a {value: #{"custom"}(var(--x) / (1 ()));}',
            'a {
  value: custom(var(--x)/1);
}',
        ],
        [
            '@use "sass:meta"; @use "sass:string"; @function identity($value) {@return $value;} @function callback() {@return 1;} @mixin sample() {} a {value: custom((1 (1 ())));}',
            'a {
  value: custom(1 1);
}',
        ],
        [
            '@use "sass:meta"; @use "sass:string"; @function identity($value) {@return $value;} @function callback() {@return 1;} @mixin sample() {} $v: (1 ()); a {value: custom($v);}',
            'a {
  value: custom(1);
}',
        ],
        [
            '@use "sass:meta"; @use "sass:string"; @function identity($value) {@return $value;} @function callback() {@return 1;} @mixin sample() {} $v: (1 ()); a {value: custom(($v,)...);}',
            'a {
  value: custom(1);
}',
        ],
        [
            '@use "sass:meta"; @use "sass:string"; @function identity($value) {@return $value;} @function callback() {@return 1;} @mixin sample() {} a {value: custom((1 null));}',
            'a {
  value: custom(1);
}',
        ],
        [
            '@use "sass:meta"; @use "sass:string"; @function identity($value) {@return $value;} @function callback() {@return 1;} @mixin sample() {} a {value: custom(var(--x), (1 null));}',
            'a {
  value: custom(var(--x), 1);
}',
        ],
        [
            '@use "sass:meta"; @use "sass:string"; @function identity($value) {@return $value;} @function callback() {@return 1;} @mixin sample() {} a {value: custom(var(--x) / (1 null));}',
            'a {
  value: custom(var(--x)/1);
}',
        ],
        [
            '@use "sass:meta"; @use "sass:string"; @function identity($value) {@return $value;} @function callback() {@return 1;} @mixin sample() {} a {value: #{"custom"}(var(--x) / (1 null));}',
            'a {
  value: custom(var(--x)/1);
}',
        ],
        [
            '@use "sass:meta"; @use "sass:string"; @function identity($value) {@return $value;} @function callback() {@return 1;} @mixin sample() {} a {value: custom((1 (1 null)));}',
            'a {
  value: custom(1 1);
}',
        ],
        [
            '@use "sass:meta"; @use "sass:string"; @function identity($value) {@return $value;} @function callback() {@return 1;} @mixin sample() {} $v: (1 null); a {value: custom($v);}',
            'a {
  value: custom(1);
}',
        ],
        [
            '@use "sass:meta"; @use "sass:string"; @function identity($value) {@return $value;} @function callback() {@return 1;} @mixin sample() {} $v: (1 null); a {value: custom(($v,)...);}',
            'a {
  value: custom(1);
}',
        ],
        [
            '@use "sass:meta"; @use "sass:string"; @function identity($value) {@return $value;} @function callback() {@return 1;} @mixin sample() {} a {value: custom((null, 1));}',
            'a {
  value: custom(1);
}',
        ],
        [
            '@use "sass:meta"; @use "sass:string"; @function identity($value) {@return $value;} @function callback() {@return 1;} @mixin sample() {} a {value: custom(var(--x), (null, 1));}',
            'a {
  value: custom(var(--x), 1);
}',
        ],
        [
            '@use "sass:meta"; @use "sass:string"; @function identity($value) {@return $value;} @function callback() {@return 1;} @mixin sample() {} a {value: custom(var(--x) / (null, 1));}',
            'a {
  value: custom(var(--x)/1);
}',
        ],
        [
            '@use "sass:meta"; @use "sass:string"; @function identity($value) {@return $value;} @function callback() {@return 1;} @mixin sample() {} a {value: #{"custom"}(var(--x) / (null, 1));}',
            'a {
  value: custom(var(--x)/1);
}',
        ],
        [
            '@use "sass:meta"; @use "sass:string"; @function identity($value) {@return $value;} @function callback() {@return 1;} @mixin sample() {} a {value: custom((1 (null, 1)));}',
            'a {
  value: custom(1 1);
}',
        ],
        [
            '@use "sass:meta"; @use "sass:string"; @function identity($value) {@return $value;} @function callback() {@return 1;} @mixin sample() {} $v: (null, 1); a {value: custom($v);}',
            'a {
  value: custom(1);
}',
        ],
        [
            '@use "sass:meta"; @use "sass:string"; @function identity($value) {@return $value;} @function callback() {@return 1;} @mixin sample() {} $v: (null, 1); a {value: custom(($v,)...);}',
            'a {
  value: custom(1);
}',
        ],
        [
            '@use "sass:meta"; @use "sass:string"; @function identity($value) {@return $value;} @function callback() {@return 1;} @mixin sample() {} a {value: custom((null ()));}',
            'a {
  value: custom();
}',
        ],
        [
            '@use "sass:meta"; @use "sass:string"; @function identity($value) {@return $value;} @function callback() {@return 1;} @mixin sample() {} a {value: custom(var(--x), (null ()));}',
            'a {
  value: custom(var(--x), );
}',
        ],
        [
            '@use "sass:meta"; @use "sass:string"; @function identity($value) {@return $value;} @function callback() {@return 1;} @mixin sample() {} a {value: custom(var(--x) / (null ()));}',
            'a {
  value: custom(var(--x)/);
}',
        ],
        [
            '@use "sass:meta"; @use "sass:string"; @function identity($value) {@return $value;} @function callback() {@return 1;} @mixin sample() {} a {value: custom((1 (null ())));}',
            'a {
  value: custom(1);
}',
        ],
        [
            '@use "sass:meta"; @use "sass:string"; @function identity($value) {@return $value;} @function callback() {@return 1;} @mixin sample() {} $v: (null ()); a {value: custom($v);}',
            'a {
  value: custom();
}',
        ],
        [
            '@use "sass:meta"; @use "sass:string"; @function identity($value) {@return $value;} @function callback() {@return 1;} @mixin sample() {} $v: (null ()); a {value: custom(($v,)...);}',
            'a {
  value: custom();
}',
        ],
        [
            '@use "sass:meta"; @use "sass:string"; @function identity($value) {@return $value;} @function callback() {@return 1;} @mixin sample() {} a {value: custom([null ()]);}',
            'a {
  value: custom([]);
}',
        ],
        [
            '@use "sass:meta"; @use "sass:string"; @function identity($value) {@return $value;} @function callback() {@return 1;} @mixin sample() {} a {value: custom(var(--x), [null ()]);}',
            'a {
  value: custom(var(--x), []);
}',
        ],
        [
            '@use "sass:meta"; @use "sass:string"; @function identity($value) {@return $value;} @function callback() {@return 1;} @mixin sample() {} a {value: custom(var(--x) / [null ()]);}',
            'a {
  value: custom(var(--x)/[]);
}',
        ],
        [
            '@use "sass:meta"; @use "sass:string"; @function identity($value) {@return $value;} @function callback() {@return 1;} @mixin sample() {} a {value: #{"custom"}(var(--x) / [null ()]);}',
            'a {
  value: custom(var(--x)/[]);
}',
        ],
        [
            '@use "sass:meta"; @use "sass:string"; @function identity($value) {@return $value;} @function callback() {@return 1;} @mixin sample() {} a {value: custom((1 [null ()]));}',
            'a {
  value: custom(1 []);
}',
        ],
        [
            '@use "sass:meta"; @use "sass:string"; @function identity($value) {@return $value;} @function callback() {@return 1;} @mixin sample() {} $v: [null ()]; a {value: custom($v);}',
            'a {
  value: custom([]);
}',
        ],
        [
            '@use "sass:meta"; @use "sass:string"; @function identity($value) {@return $value;} @function callback() {@return 1;} @mixin sample() {} $v: [null ()]; a {value: custom(($v,)...);}',
            'a {
  value: custom([]);
}',
        ],
        [
            '@use "sass:meta"; @use "sass:string"; @function identity($value) {@return $value;} @function callback() {@return 1;} @mixin sample() {} a {value: custom([]);}',
            'a {
  value: custom([]);
}',
        ],
        [
            '@use "sass:meta"; @use "sass:string"; @function identity($value) {@return $value;} @function callback() {@return 1;} @mixin sample() {} a {value: custom(var(--x), []);}',
            'a {
  value: custom(var(--x), []);
}',
        ],
        [
            '@use "sass:meta"; @use "sass:string"; @function identity($value) {@return $value;} @function callback() {@return 1;} @mixin sample() {} a {value: custom(var(--x) / []);}',
            'a {
  value: custom(var(--x)/[]);
}',
        ],
        [
            '@use "sass:meta"; @use "sass:string"; @function identity($value) {@return $value;} @function callback() {@return 1;} @mixin sample() {} a {value: #{"custom"}(var(--x) / []);}',
            'a {
  value: custom(var(--x)/[]);
}',
        ],
        [
            '@use "sass:meta"; @use "sass:string"; @function identity($value) {@return $value;} @function callback() {@return 1;} @mixin sample() {} a {value: custom((1 []));}',
            'a {
  value: custom(1 []);
}',
        ],
        [
            '@use "sass:meta"; @use "sass:string"; @function identity($value) {@return $value;} @function callback() {@return 1;} @mixin sample() {} $v: []; a {value: custom($v);}',
            'a {
  value: custom([]);
}',
        ],
        [
            '@use "sass:meta"; @use "sass:string"; @function identity($value) {@return $value;} @function callback() {@return 1;} @mixin sample() {} $v: []; a {value: custom(($v,)...);}',
            'a {
  value: custom([]);
}',
        ],
        [
            '@use "sass:meta"; @use "sass:string"; @function identity($value) {@return $value;} @function callback() {@return 1;} @mixin sample() {} a {value: custom(null);}',
            'a {
  value: custom();
}',
        ],
        [
            '@use "sass:meta"; @use "sass:string"; @function identity($value) {@return $value;} @function callback() {@return 1;} @mixin sample() {} a {value: custom(var(--x), null);}',
            'a {
  value: custom(var(--x), );
}',
        ],
        [
            '@use "sass:meta"; @use "sass:string"; @function identity($value) {@return $value;} @function callback() {@return 1;} @mixin sample() {} a {value: custom(var(--x) / null);}',
            'a {
  value: custom(var(--x)/);
}',
        ],
        [
            '@use "sass:meta"; @use "sass:string"; @function identity($value) {@return $value;} @function callback() {@return 1;} @mixin sample() {} a {value: custom((1 null));}',
            'a {
  value: custom(1);
}',
        ],
        [
            '@use "sass:meta"; @use "sass:string"; @function identity($value) {@return $value;} @function callback() {@return 1;} @mixin sample() {} $v: null; a {value: custom($v);}',
            'a {
  value: custom();
}',
        ],
        [
            '@use "sass:meta"; @use "sass:string"; @function identity($value) {@return $value;} @function callback() {@return 1;} @mixin sample() {} $v: null; a {value: custom(($v,)...);}',
            'a {
  value: custom();
}',
        ],
        [
            '@use "sass:meta"; @use "sass:string"; @function identity($value) {@return $value;} @function callback() {@return 1;} @mixin sample() {} a {value: custom(string.unquote("null"));}',
            'a {
  value: custom(null);
}',
        ],
        [
            '@use "sass:meta"; @use "sass:string"; @function identity($value) {@return $value;} @function callback() {@return 1;} @mixin sample() {} a {value: custom(var(--x), string.unquote("null"));}',
            'a {
  value: custom(var(--x), null);
}',
        ],
        [
            '@use "sass:meta"; @use "sass:string"; @function identity($value) {@return $value;} @function callback() {@return 1;} @mixin sample() {} a {value: custom(var(--x) / string.unquote("null"));}',
            'a {
  value: custom(var(--x)/null);
}',
        ],
        [
            '@use "sass:meta"; @use "sass:string"; @function identity($value) {@return $value;} @function callback() {@return 1;} @mixin sample() {} a {value: custom((1 string.unquote("null")));}',
            'a {
  value: custom(1 null);
}',
        ],
        [
            '@use "sass:meta"; @use "sass:string"; @function identity($value) {@return $value;} @function callback() {@return 1;} @mixin sample() {} $v: string.unquote("null"); a {value: custom($v);}',
            'a {
  value: custom(null);
}',
        ],
        [
            '@use "sass:meta"; @use "sass:string"; @function identity($value) {@return $value;} @function callback() {@return 1;} @mixin sample() {} $v: string.unquote("null"); a {value: custom(($v,)...);}',
            'a {
  value: custom(null);
}',
        ],
        [
            '@use "sass:meta"; @use "sass:string"; @function identity($value) {@return $value;} @function callback() {@return 1;} @mixin sample() {} a {value: custom("null");}',
            'a {
  value: custom("null");
}',
        ],
        [
            '@use "sass:meta"; @use "sass:string"; @function identity($value) {@return $value;} @function callback() {@return 1;} @mixin sample() {} a {value: custom(var(--x), "null");}',
            'a {
  value: custom(var(--x), "null");
}',
        ],
        [
            '@use "sass:meta"; @use "sass:string"; @function identity($value) {@return $value;} @function callback() {@return 1;} @mixin sample() {} a {value: custom(var(--x) / "null");}',
            'a {
  value: custom(var(--x)/"null");
}',
        ],
        [
            '@use "sass:meta"; @use "sass:string"; @function identity($value) {@return $value;} @function callback() {@return 1;} @mixin sample() {} a {value: #{"custom"}(var(--x) / "null");}',
            'a {
  value: custom(var(--x)/"null");
}',
        ],
        [
            '@use "sass:meta"; @use "sass:string"; @function identity($value) {@return $value;} @function callback() {@return 1;} @mixin sample() {} a {value: custom((1 "null"));}',
            'a {
  value: custom(1 "null");
}',
        ],
        [
            '@use "sass:meta"; @use "sass:string"; @function identity($value) {@return $value;} @function callback() {@return 1;} @mixin sample() {} $v: "null"; a {value: custom($v);}',
            'a {
  value: custom("null");
}',
        ],
        [
            '@use "sass:meta"; @use "sass:string"; @function identity($value) {@return $value;} @function callback() {@return 1;} @mixin sample() {} $v: "null"; a {value: custom(($v,)...);}',
            'a {
  value: custom("null");
}',
        ],
        [
            '@use "sass:meta"; @use "sass:string"; @function identity($value) {@return $value;} @function callback() {@return 1;} @mixin sample() {} a {value: custom("");}',
            'a {
  value: custom("");
}',
        ],
        [
            '@use "sass:meta"; @use "sass:string"; @function identity($value) {@return $value;} @function callback() {@return 1;} @mixin sample() {} a {value: custom(var(--x), "");}',
            'a {
  value: custom(var(--x), "");
}',
        ],
        [
            '@use "sass:meta"; @use "sass:string"; @function identity($value) {@return $value;} @function callback() {@return 1;} @mixin sample() {} a {value: custom(var(--x) / "");}',
            'a {
  value: custom(var(--x)/"");
}',
        ],
        [
            '@use "sass:meta"; @use "sass:string"; @function identity($value) {@return $value;} @function callback() {@return 1;} @mixin sample() {} a {value: #{"custom"}(var(--x) / "");}',
            'a {
  value: custom(var(--x)/"");
}',
        ],
        [
            '@use "sass:meta"; @use "sass:string"; @function identity($value) {@return $value;} @function callback() {@return 1;} @mixin sample() {} a {value: custom((1 ""));}',
            'a {
  value: custom(1 "");
}',
        ],
        [
            '@use "sass:meta"; @use "sass:string"; @function identity($value) {@return $value;} @function callback() {@return 1;} @mixin sample() {} $v: ""; a {value: custom($v);}',
            'a {
  value: custom("");
}',
        ],
        [
            '@use "sass:meta"; @use "sass:string"; @function identity($value) {@return $value;} @function callback() {@return 1;} @mixin sample() {} $v: ""; a {value: custom(($v,)...);}',
            'a {
  value: custom("");
}',
        ],
        [
            '@use "sass:meta"; @use "sass:string"; @function identity($value) {@return $value;} @function callback() {@return 1;} @mixin sample() {} a {value: custom(string.unquote(""));}',
            'a {
  value: custom();
}',
        ],
        [
            '@use "sass:meta"; @use "sass:string"; @function identity($value) {@return $value;} @function callback() {@return 1;} @mixin sample() {} a {value: custom(var(--x), string.unquote(""));}',
            'a {
  value: custom(var(--x), );
}',
        ],
        [
            '@use "sass:meta"; @use "sass:string"; @function identity($value) {@return $value;} @function callback() {@return 1;} @mixin sample() {} a {value: custom(var(--x) / string.unquote(""));}',
            'a {
  value: custom(var(--x)/);
}',
        ],
        [
            '@use "sass:meta"; @use "sass:string"; @function identity($value) {@return $value;} @function callback() {@return 1;} @mixin sample() {} a {value: custom((1 string.unquote("")));}',
            'a {
  value: custom(1);
}',
        ],
        [
            '@use "sass:meta"; @use "sass:string"; @function identity($value) {@return $value;} @function callback() {@return 1;} @mixin sample() {} $v: string.unquote(""); a {value: custom($v);}',
            'a {
  value: custom();
}',
        ],
        [
            '@use "sass:meta"; @use "sass:string"; @function identity($value) {@return $value;} @function callback() {@return 1;} @mixin sample() {} $v: string.unquote(""); a {value: custom(($v,)...);}',
            'a {
  value: custom();
}',
        ],
        [
            '@use "sass:meta"; @use "sass:string"; @function identity($value) {@return $value;} @function callback() {@return 1;} @mixin sample() {} a {value: custom(1px);}',
            'a {
  value: custom(1px);
}',
        ],
        [
            '@use "sass:meta"; @use "sass:string"; @function identity($value) {@return $value;} @function callback() {@return 1;} @mixin sample() {} a {value: custom(var(--x), 1px);}',
            'a {
  value: custom(var(--x), 1px);
}',
        ],
        [
            '@use "sass:meta"; @use "sass:string"; @function identity($value) {@return $value;} @function callback() {@return 1;} @mixin sample() {} a {value: custom(var(--x) / 1px);}',
            'a {
  value: custom(var(--x)/1px);
}',
        ],
        [
            '@use "sass:meta"; @use "sass:string"; @function identity($value) {@return $value;} @function callback() {@return 1;} @mixin sample() {} a {value: #{"custom"}(var(--x) / 1px);}',
            'a {
  value: custom(var(--x)/1px);
}',
        ],
        [
            '@use "sass:meta"; @use "sass:string"; @function identity($value) {@return $value;} @function callback() {@return 1;} @mixin sample() {} a {value: custom((1 1px));}',
            'a {
  value: custom(1 1px);
}',
        ],
        [
            '@use "sass:meta"; @use "sass:string"; @function identity($value) {@return $value;} @function callback() {@return 1;} @mixin sample() {} $v: 1px; a {value: custom($v);}',
            'a {
  value: custom(1px);
}',
        ],
        [
            '@use "sass:meta"; @use "sass:string"; @function identity($value) {@return $value;} @function callback() {@return 1;} @mixin sample() {} $v: 1px; a {value: custom(($v,)...);}',
            'a {
  value: custom(1px);
}',
        ],
        [
            '@use "sass:meta"; @use "sass:string"; @function identity($value) {@return $value;} @function callback() {@return 1;} @mixin sample() {} a {value: custom((1, 2));}',
            'a {
  value: custom(1, 2);
}',
        ],
        [
            '@use "sass:meta"; @use "sass:string"; @function identity($value) {@return $value;} @function callback() {@return 1;} @mixin sample() {} a {value: custom(var(--x), (1, 2));}',
            'a {
  value: custom(var(--x), 1, 2);
}',
        ],
        [
            '@use "sass:meta"; @use "sass:string"; @function identity($value) {@return $value;} @function callback() {@return 1;} @mixin sample() {} a {value: custom(var(--x) / (1, 2));}',
            'a {
  value: custom(var(--x)/1, 2);
}',
        ],
        [
            '@use "sass:meta"; @use "sass:string"; @function identity($value) {@return $value;} @function callback() {@return 1;} @mixin sample() {} a {value: #{"custom"}(var(--x) / (1, 2));}',
            'a {
  value: custom(var(--x)/1, 2);
}',
        ],
        [
            '@use "sass:meta"; @use "sass:string"; @function identity($value) {@return $value;} @function callback() {@return 1;} @mixin sample() {} a {value: custom((1 (1, 2)));}',
            'a {
  value: custom(1 1, 2);
}',
        ],
        [
            '@use "sass:meta"; @use "sass:string"; @function identity($value) {@return $value;} @function callback() {@return 1;} @mixin sample() {} $v: (1, 2); a {value: custom($v);}',
            'a {
  value: custom(1, 2);
}',
        ],
        [
            '@use "sass:meta"; @use "sass:string"; @function identity($value) {@return $value;} @function callback() {@return 1;} @mixin sample() {} $v: (1, 2); a {value: custom(($v,)...);}',
            'a {
  value: custom(1, 2);
}',
        ],
        [
            '@use "sass:meta"; @use "sass:string"; @function identity($value) {@return $value;} @function callback() {@return 1;} @mixin sample() {} a {value: custom(var(--x));}',
            'a {
  value: custom(var(--x));
}',
        ],
        [
            '@use "sass:meta"; @use "sass:string"; @function identity($value) {@return $value;} @function callback() {@return 1;} @mixin sample() {} a {value: custom(var(--x), var(--x));}',
            'a {
  value: custom(var(--x), var(--x));
}',
        ],
        [
            '@use "sass:meta"; @use "sass:string"; @function identity($value) {@return $value;} @function callback() {@return 1;} @mixin sample() {} a {value: custom(var(--x) / var(--x));}',
            'a {
  value: custom(var(--x)/var(--x));
}',
        ],
        [
            '@use "sass:meta"; @use "sass:string"; @function identity($value) {@return $value;} @function callback() {@return 1;} @mixin sample() {} a {value: #{"custom"}(var(--x) / var(--x));}',
            'a {
  value: custom(var(--x)/var(--x));
}',
        ],
        [
            '@use "sass:meta"; @use "sass:string"; @function identity($value) {@return $value;} @function callback() {@return 1;} @mixin sample() {} a {value: custom((1 var(--x)));}',
            'a {
  value: custom(1 var(--x));
}',
        ],
        [
            '@use "sass:meta"; @use "sass:string"; @function identity($value) {@return $value;} @function callback() {@return 1;} @mixin sample() {} $v: var(--x); a {value: custom($v);}',
            'a {
  value: custom(var(--x));
}',
        ],
        [
            '@use "sass:meta"; @use "sass:string"; @function identity($value) {@return $value;} @function callback() {@return 1;} @mixin sample() {} $v: var(--x); a {value: custom(($v,)...);}',
            'a {
  value: custom(var(--x));
}',
        ],
    ]);
});
