<?php

declare(strict_types=1);

use Bugo\SCSS\Compiler;
use Tests\Support\MemoryLoader;

describe('Runtime references', function () {
    it(
        'preserves a function closure after leaving its scope and redefining the same name',
        function () {
            $css = (new Compiler())->compileString(<<<'SCSS'
            @use "sass:meta";
            $saved: null;

            .capture {
              $offset: 7;
              @function local($value) { @return $offset + $value; }
              $saved: meta.get-function("local") !global;
            }

            @function local($value) { @return 100 + $value; }
            .result { captured: meta.call($saved, 2); current: local(2); }
            SCSS);

            expect($css)->toEqualCss(/** @lang text */ <<<'CSS'
            .result {
              captured: 9;
              current: 102;
            }
            CSS);
        },
    );

    it('compares captured definitions separately after a function is redefined', function () {
        $css = (new Compiler())->compileString(<<<'SCSS'
        @use "sass:meta";
        @function saved-call($value) { @return 101; }
        $saved: meta.get-function("saved-call");
        @function saved-call($value) { @return 202; }
        .result {
          captured: meta.call($saved, a b);
          current: saved-call(a b);
          equal: $saved == meta.get-function("saved-call");
        }
        SCSS);

        expect($css)->toEqualCss(/** @lang text */ <<<'CSS'
        .result {
          captured: 101;
          current: 202;
          equal: false;
        }
        CSS);
    });

    it('calls forwarded function references through their namespace', function () {
        $loader = new MemoryLoader([
            '/tools.scss' => '@forward "base" as t-*;',
            '/base.scss'  => '@function increment($value) { @return $value + 1; }',
        ]);

        $css = (new Compiler(loader: $loader))->compileString(<<<'SCSS'
        @use "sass:meta";
        @use "tools";
        $saved: meta.get-function("t-increment", $module: "tools");
        .result { value: meta.call($saved, 1); }
        SCSS);

        expect($css)->toEqualCss(/** @lang text */ <<<'CSS'
        .result {
          value: 2;
        }
        CSS);
    });

    it(
        'preserves the source color space when a computed color is reused and interpolated',
        function () {
            $css = (new Compiler())->compileString(<<<'SCSS'
            @use "sass:color";
            $saved: hwb(201deg 13% 7% / 0.321);
            .result {
              space: color.space($saved);
              repeated: color.space($saved);
              equal: $saved == $saved;
              content: "#{color.space($saved)}";
            }
            SCSS);

            expect($css)->toEqualCss(/** @lang text */ <<<'CSS'
            .result {
              space: hwb;
              repeated: hwb;
              equal: true;
              content: "hwb";
            }
            CSS);
        },
    );
});
