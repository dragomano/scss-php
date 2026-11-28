<?php

declare(strict_types=1);

use Bugo\SCSS\Compiler;
use Bugo\SCSS\CompilerOptions;
use Bugo\SCSS\Output\CustomOutputProfile;
use Bugo\SCSS\Output\OutputProfiles;
use Bugo\SCSS\Style;

describe('Declaration value semantics', function () {
    it(
        'preserves slash, calculations, colors, custom properties, and repeated compilations',
        function (Style $style) {
            $source = <<<'SCSS'
            @use 'sass:list';
            @function third($value) { @return $value / 3; }
            $width: 12px;
            .test {
              font: 16px / 24px Arial;
              aspect-ratio: 16 / 9;
              literal: 6px / 2px;
              computed: (6px + 2px) / 2;
              chain: ($width / 2 / 3);
              via-function: third($width);
              slash-list: list.slash(1, 2);
              calculation: calc(12px / 3);
              color: #ff0000;
              quoted: '(12px / 3)';
              --raw: 6px / 2px #ff0000;
              omitted: null;
            }
            SCSS;

            /** @lang text */
            $expanded = <<<'CSS'
            .test {
              font: 16px/24px Arial;
              aspect-ratio: 16/9;
              literal: 6px/2px;
              computed: 4px;
              chain: 2px;
              via-function: 4px;
              slash-list: 1 / 2;
              calculation: 4px;
              color: #ff0000;
              quoted: "(12px / 3)";
              --raw: 6px / 2px #ff0000;
            }
            CSS;

            /** @lang text */
            $compressed = <<<'CSS'
            .test{font:16px/24px Arial;aspect-ratio:16/9;literal:6px/2px;computed:4px;chain:2px;via-function:4px;slash-list:1/2;calculation:4px;color:#f00;quoted:"(12px / 3)";--raw:6px/2px #f00}
            CSS;

            /** @lang text */
            $otherExpanded = <<<'CSS'
            .other {
              width: 4px;
            }
            CSS;

            $expected      = $style === Style::EXPANDED ? $expanded : $compressed;
            $otherExpected = $style === Style::EXPANDED ? $otherExpanded : '.other{width:4px}';
            $compiler      = new Compiler(new CompilerOptions(
                style: $style,
                profiles: new OutputProfiles(compressed: new CustomOutputProfile()),
            ));

            expect($compiler->compileString($source))->toEqualCss($expected)
                ->and($compiler->compileString('.other { width: (8px / 2); }'))->toEqualCss(
                    $otherExpected,
                )
                ->and($compiler->compileString($source))->toEqualCss($expected);
        },
    )->with([Style::EXPANDED, Style::COMPRESSED]);
});
