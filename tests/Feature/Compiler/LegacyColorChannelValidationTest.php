<?php

declare(strict_types=1);

use Bugo\SCSS\Compiler;
use Bugo\SCSS\Exceptions\InvalidColorChannelsException;
use Bugo\SCSS\Exceptions\SassArgumentException;

use function str_starts_with;

describe('Legacy color channel validation', function () {
    it(
        'requires numeric comma-separated RGB channels',
        function (string $function, string $channel) {
            expect(
                fn() => (new Compiler())->compileString(
                    'a {value: ' . $function . '(' . $channel . ', 20, 30);}',
                ),
            )
                ->toThrow(SassArgumentException::class);
        },
    )->with(['rgb', 'rgba'])->with(['none', '"none"', 'null', 'true', 'foo', 'foo()']);

    it(
        'requires numeric comma-separated HSL channels',
        function (string $function, string $channel) {
            expect(
                fn() => (new Compiler())->compileString(
                    'a {value: ' . $function . '(210, ' . $channel . ', 40%);}',
                ),
            )
                ->toThrow(SassArgumentException::class);
        },
    )->with(['hsl', 'hsla'])->with(['none', '"none"', 'null', 'true', 'foo', 'foo()']);

    it(
        'requires numeric alpha in resolved comma forms',
        function (string $function, string $alpha) {
            $channels = str_starts_with($function, 'rgb') ? '10, 20, 30' : '210, 50%, 40%';

            expect(
                fn() => (new Compiler())->compileString(
                    'a {value: ' . $function . '(' . $channels . ', ' . $alpha . ');}',
                ),
            )
                ->toThrow(SassArgumentException::class);
        },
    )->with(['rgb', 'rgba', 'hsl', 'hsla'])->with(['none', '"none"', 'null', 'foo']);

    it(
        'validates calculated alpha units before evaluating channel division',
        function (string $function, string $alpha) {
            $channels = str_starts_with($function, 'rgb') ? '10 20 30' : '210 50% 40%';

            expect(
                fn() => (new Compiler())->compileString(
                    'a {value: ' . $function . '(' . $channels . ' / ' . $alpha . ');}',
                ),
            )
                ->toThrow(InvalidColorChannelsException::class, '$alpha: Expected');
        },
    )->with(['rgb', 'rgba', 'hsl', 'hsla'])->with(['calc(1px * 1px)', 'calc(1px / 1s)']);

    it('keeps unresolved comma forms on their CSS path', function (string $expression) {
        expect((new Compiler())->compileString('a {value: ' . $expression . ';}'))
            ->toEqualCss(/** @lang text */ "a {\n  value: $expression;\n}");
    })->with([
        'rgb(none, 20, 30, var(--a))', 'rgba(10, "none", 30, var(--a))',
        'hsl(none, 50%, 40%, var(--a))', 'hsla(210, 50%, none, var(--a))',
        'rgb(var(--r), 20, 30, 1px)', 'hsl(var(--h), 50%, 40%, 1px)',
    ]);

    it('keeps channel division distinct from a final alpha separator', function () {
        $source = <<<'SCSS'
        @use "sass:color";
        $missing: hsl(210 none 40% / none);
        a {
          rgb: rgb(10, 20, 30 / .5);
          rgba: rgba(10, 20, 30 / .5, .2);
          hsl: hsl(210, 50%, 40% / .5);
          hsla: hsla(210, 50%, 40% / .5, .2);
          calculated: hsl(210 50% 40% / calc(50% * 2));
          rgb-missing: rgb(none 20 30 / none);
          saturation-missing: color.is-missing($missing, "saturation");
          alpha-missing: color.is-missing($missing, "alpha");
          named: hsl($channels: 210 50% 40% / calc(50% * 2));
        }
        SCSS;

        expect((new Compiler())->compileString($source))->toEqualCss(/** @lang text */ <<<'CSS'
        a {
          rgb: rgb(10, 20, 60);
          rgba: rgba(10, 20, 60, 0.2);
          hsl: hsl(210, 50%, 80%);
          hsla: hsla(210, 50%, 80%, 0.2);
          calculated: hsl(210, 50%, 40%);
          rgb-missing: rgb(none 20 30 / none);
          saturation-missing: true;
          alpha-missing: true;
          named: hsl(210, 50%, 40%);
        }
        CSS);
    });
});
