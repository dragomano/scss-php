<?php

declare(strict_types=1);

use Bugo\SCSS\Compiler;
use Bugo\SCSS\Exceptions\SassArgumentException;

describe('Legacy color constructor signatures', function () {
    it(
        'rejects extra, duplicate, unknown and incomplete arguments',
        function (string $expression) {
            expect(
                fn() => (new Compiler())->compileString(
                    '@use "sass:color"; a { value: ' . $expression . '; }',
                ),
            )
                ->toThrow(SassArgumentException::class);
        },
    )->with([
        'rgb()', 'rgba()', 'hsl()', 'hsla()', 'hwb()', 'color.hwb()',
        'rgb(1, 2, 3, .5, 4)', 'rgba(1, 2, 3, .5, 4)', 'hsl(1, 2%, 3%, .5, 4)',
        'hsla(1, 2%, 3%, .5, 4)', 'color.hwb(1, 2%, 3%, .5, 4)',
        'rgb(1, 2, 3, $red: 4)', 'rgba(1, 2, 3, $blue: 4)', 'hsl(1, 2%, 3%, $hue: 4)',
        'hsla(1, 2%, 3%, $alpha: .5, $bogus: 4)', 'color.hwb(1, 2%, 3%, $whiteness: 4%)',
        'rgb($red: 1, $blue: 3, $alpha: .5)', 'rgba($green: 2, $blue: 3, $alpha: .5)',
        'hsl($hue: 1, $lightness: 3%, $alpha: .5)', 'hsla($saturation: 2%, $lightness: 3%, $alpha: .5)',
        'color.hwb($hue: 1, $blackness: 3%, $alpha: .5)',
        'rgb(red, $alpha: .5, $bogus: 1)', 'rgba(red, $color: blue, $alpha: .5)',
        'rgba(10, 20)', 'rgba("not-a-color", .5)',
        'hwb(1, 2%, 3%)', 'hwb($hue: 1, $whiteness: 2%, $blackness: 3%)',
        'hwb(1 2% 3%, $alpha: .5)', 'color.hwb(1 2% 3%, $alpha: .5)',
    ]);

    it(
        'does not remap unrelated names into constructor positions',
        function (string $name, string $parameter) {
            expect(
                fn() => (new Compiler())->compileString(
                    'a { value: ' . $name . '($' . $parameter . ': 10 20 30); }',
                ),
            )
                ->toThrow(SassArgumentException::class);
        },
    )->with(['rgb', 'rgba', 'hsl', 'hsla', 'hwb'])->with(
        ['color', 'amount', 'degrees', 'channel'],
    );

    it('binds overloads through direct calls, argument expansion and meta.call', function () {
        $source = <<<'SCSS'
        @use "sass:color";
        @use "sass:meta";
        $channels: (10, 20, 30);
        $named: ("blue": 30, "red": 10, "green": 20);
        a {
          mixed: color.channel(rgb(10, $blue: 30, $green: 20), "green");
          reversed: color.channel(hsla($lightness: 40%, $hue: 210, $saturation: 50%), "hue");
          color-alpha: color.channel(rgba($alpha: .5, $color: red), "alpha");
          positional-color: color.channel(rgb(red, $alpha: 50%), "alpha");
          list: color.channel(rgba($channels: 10 20 30 / .5), "alpha");
          hwb-list: hwb($channels: 210 20% 40%);
          hwb-channels: color.channel(color.hwb(210, $blackness: 40%, $whiteness: 20%), "blackness");
          expanded: color.channel(rgb($channels...), "red");
          named-expanded: color.channel(rgba($named...), "blue");
          indirect: color.channel(meta.call(meta.get-function("rgba"), $named...), "green");
        }
        SCSS;

        $expected = /** @lang text */ <<<'CSS'
        a {
          mixed: 20;
          reversed: 210deg;
          color-alpha: 0.5;
          positional-color: 0.5;
          list: 0.5;
          hwb-list: #336699;
          hwb-channels: 40%;
          expanded: 10;
          named-expanded: 30;
          indirect: 20;
        }
        CSS;

        expect((new Compiler())->compileString($source))->toEqualCss($expected);
    });

    it('preserves CSS variable and relative color calls', function () {
        $source = <<<'SCSS'
        a {
          rgb: rgb(var(--channels));
          rgba: rgba(var(--channels));
          hsl: hsl(var(--channels));
          hsla: hsla(from var(--base) h s l);
          hwb: hwb(from var(--base) h w b);
        }
        SCSS;

        expect((new Compiler())->compileString($source))->toEqualCss($source);
    });

    it(
        'preserves CSS calls whose variables or attributes can expand multiple channels',
        function (string $expression) {
            expect((new Compiler())->compileString('a { value: ' . $expression . '; }'))
                ->toEqualCss(/** @lang text */ "a {\n  value: $expression;\n}");
        },
    )->with([
        'hsl(var(--channels), 50%)', 'hsl(210, var(--channels))',
        'hsla(attr(data-color), 50%)', 'hsla(210, attr(data-color))',
        'rgb(attr(data-color), 50%)', 'rgba(attr(data-color), 50%)',
    ]);

    it('keeps differently cased constructor names as CSS calls', function (string $expression) {
        expect((new Compiler())->compileString('a { value: ' . $expression . '; }'))
            ->toEqualCss(/** @lang text */ "a {\n  value: $expression;\n}");
    })->with([
        'RGB(10, 20, 30)',
        'RGBA(foo, 0, 0)',
        'rGb(var(--x))',
        'HSL(210, 50%, 40%)',
        'HSLA(210 50% 40%)',
        'HWB(210 20% 40%)',
    ], );

    it(
        'emits bound positional arguments when a named constructor call defers to CSS',
        function (string $expression, string $expected) {
            expect(
                (new Compiler())->compileString(
                    '@use "sass:color"; a { value: ' . $expression . '; }',
                ),
            )
                ->toEqualCss(/** @lang text */ "a {\n  value: $expected;\n}");
        },
    )->with([
        ['hsl($hue: var(--channels), $saturation: 50%)', 'hsl(var(--channels), 50%)'],
        ['hsla(210, $saturation: attr(data-color))', 'hsla(210, attr(data-color))'],
        ['rgb($blue: 30, $red: var(--red), $green: 20)', 'rgb(var(--red), 20, 30)'],
        ['rgba($channels: var(--channels))', 'rgba(var(--channels))'],
        ['hwb($channels: var(--channels))', 'hwb(var(--channels))'],
        [
            'color.hwb($hue: var(--hue), $whiteness: 20%, $blackness: 40%)',
            'hwb(var(--hue) 20% 40%)',
        ],
    ]);
});
