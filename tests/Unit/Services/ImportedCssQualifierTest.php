<?php

declare(strict_types=1);

use Bugo\SCSS\Selector\NestedSelectorCombiner;
use Bugo\SCSS\Selector\SelectorTokenizer;
use Bugo\SCSS\Services\ImportedCssQualifier;

describe('ImportedCssQualifier', function () {
    it('qualifies top-level rules without changing nested CSS layout', function (
        string $css,
        string $parent,
        string $expected,
    ) {
        $qualifier = new ImportedCssQualifier(new NestedSelectorCombiner(
            new SelectorTokenizer(),
        ));

        expect($qualifier->qualify($css, $parent))->toBe($expected);
    })->with([
        'empty CSS'                           => ['', '.parent', ''],
        'bare brace'                          => [
            "{\n  color: red;\n}\n",
            '.parent',
            "{\n  color: red;\n}\n",
        ],
        'indented rule'                       => [
            "  .child {\n    color: red;\n  }\n",
            '.parent',
            "  .parent .child {\n    color: red;\n  }\n",
        ],
        'nested rule'                         => [
            ".child {\n  .inner {\n    color: red;\n  }\n}",
            '.parent',
            ".parent .child {\n  .inner {\n    color: red;\n  }\n}",
        ],
        'selector lists'                      => [
            ".a, :is(.b, .c) {\n  color: red;\n}",
            '.x, .y',
            ".x .a, .x :is(.b, .c), .y .a, .y :is(.b, .c) {\n  color: red;\n}",
        ],
        'literal parent token'                => [
            "&.active {\n  color: red;\n}\n",
            '.parent',
            ".parent {\n  &.active {\n    color: red;\n  }\n}\n",
        ],
        'wrapper with blank and nested lines' => [
            "& {\n\n  .inner {\n    color: red;\n  }\n}\n.next {\n  color: blue;\n}",
            '.parent',
            ".parent {\n  & {\n\n    .inner {\n      color: red;\n    }\n  }\n}\n.parent .next {\n  color: blue;\n}",
        ],
        'at-rule followed by selector'        => [
            "@media screen {\n  .child {\n    color: red;\n  }\n}\n.next {\n  color: blue;\n}",
            '.parent',
            "@media screen {\n  .child {\n    color: red;\n  }\n}\n.parent .next {\n  color: blue;\n}",
        ],
        'text outside rules'                  => [
            "/* banner */\n\n@import \"theme.css\";\n",
            '.parent',
            "/* banner */\n\n@import \"theme.css\";\n",
        ],
    ]);
});
