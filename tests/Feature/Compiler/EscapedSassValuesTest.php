<?php

declare(strict_types=1);

use Bugo\SCSS\Compiler;
use Bugo\SCSS\CompilerOptions;
use Bugo\SCSS\Style;
use Tests\Support\MemoryLoader;

describe('Escaped Sass values', function () {
    it('keeps escaped percentage units distinct from percentage values', function () {
        $source = <<<'SCSS'
        @use 'sass:math';
        a {
          unit: math.unit(1\%);
          percent: 1\% == 1%;
          sum: 1\% + 2\25;
          nested: math.unit(1foo\25 x);
        }
        SCSS;

        $expected = /** @lang text */ <<<'CSS'
        a {
          unit: "\\%";
          percent: false;
          sum: 3\%;
          nested: "foo\\%x";
        }
        CSS;

        expect((new Compiler())->compileString($source))->toEqualCss($expected);
    });

    it('escapes units that could be read as numeric exponents', function () {
        $source = <<<'SCSS'
        a {
          lowercase: 1\65 1;
          uppercase: 1\45 1;
          after-exponent: 1e1e1;
          normal: 1em;
          compound: 2\65 1 * 3px;
        }
        SCSS;

        $expanded = /** @lang text */ <<<'CSS'
        a {
          lowercase: 1\65 1;
          uppercase: 1\65 1;
          after-exponent: 10\65 1;
          normal: 1em;
          compound: calc(6e1 * 1px);
        }
        CSS;

        $compressed = /** @lang text */ <<<'CSS'
        a{lowercase:1\65 1;uppercase:1\65 1;after-exponent:10\65 1;normal:1em;compound:calc(6e1*1px)}
        CSS;

        expect((new Compiler())->compileString($source))->toEqualCss($expanded)
            ->and(
                (new Compiler(new CompilerOptions(style: Style::COMPRESSED)))->compileString(
                    $source,
                ),
            )->toEqualCss(
                $compressed,
            );
    });

    it(
        'looks up names passed as plain CSS function values and preserves callable escapes',
        function () {
            $compiler = new Compiler(loader: new MemoryLoader([
                '_helpers.scss' => <<<'SCSS'
                @function \24() { @return null; }
                @mixin \24 {}
                SCSS,
            ]));

            $source = <<<'SCSS'
            @use 'sass:meta';
            @use 'sass:string';
            @use 'helpers';
            $\$: 1;
            @function \$() { @return null; }
            @mixin \$ {}

            a {
              function: meta.function-exists(unquoted("\\24"));
              mixin: meta.mixin-exists(unquoted("\\24"));
              global-variable: meta.global-variable-exists(unquoted("\\24"));
              variable: meta.variable-exists(unquoted("\\24"));
              normalized: meta.mixin-exists(string.unquote("\\$"));
              functions: meta.inspect(meta.module-functions('helpers'));
              mixins: meta.inspect(meta.module-mixins('helpers'));
            }
            SCSS;

            $expected = /** @lang text */ <<<'CSS'
            a {
              function: false;
              mixin: false;
              global-variable: false;
              variable: false;
              normalized: true;
              functions: ("\\$": get-function("\\$"));
              mixins: ("\\$": get-mixin("\\$"));
            }
            CSS;

            expect($compiler->compileString($source))->toEqualCss($expected);
        },
    );
});
