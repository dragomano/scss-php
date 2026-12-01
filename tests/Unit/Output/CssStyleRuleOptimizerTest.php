<?php

declare(strict_types=1);

use Bugo\SCSS\Output\CssStyleRuleOptimizer;

it('reduces CSS rules within their cascade context', function (string $css, string $expected) {
    expect((new CssStyleRuleOptimizer())->optimize($css))->toBe($expected);
})->with([
    'flat duplicates' => [
        '.a{border-radius:0;border-radius:7px;display:grid;display:grid;color:#F00!important}',
        '.a{border-radius:7px;display:grid;color:red!important}',
    ],
    'adjacent rules' => [
        '.a{width:3px}.a{height:2px}.a{width:1px}',
        '.a{width:3px;height:2px;width:1px}',
    ],
    'conditional groups' => [
        '@media screen{@layer layer{.a{color:#FF0000}.a{background:#ff6347}.a{color:blue}}}',
        '@media screen{@layer layer{.a{background:tomato;color:blue}}}',
    ],
    'strings and selector tokens' => [
        <<<'CSS'
        #ff0000[data-foo="};{"]{content:"\\\"#f00";color:#00f;background:URL(asset.svg#ff0000);fill:#F00}
        CSS,
        <<<'CSS'
        #ff0000[data-foo="};{"]{content:"\\\"#f00";color:#00f;background:URL(asset.svg#ff0000);fill:red}
        CSS,
    ],
    'escaped tokens' => [
        '.a\\{.b{custom:foo\\;bar;color:#f00}',
        '.a\\{.b{custom:foo\\;bar;color:red}',
    ],
    'unknown property family blocks non-adjacent merging' => [
        '.a{color:red}.b{width:1px}.a{color:blue}',
        '.a{color:red}.b{width:1px}.a{color:blue}',
    ],
    'all and shorthand block non-adjacent merging' => [
        '.a{color:red}.a:is(.b){all:initial}.a{color:blue}.c{background-color:red}.c:focus{background:none}.c{background-color:blue}',
        '.a{color:red}.a:is(.b){all:initial}.a{color:blue}.c{background-color:red}.c:focus{background:none}.c{background-color:blue}',
    ],
    'comments and opaque rule bodies' => [
        '.a{color:#f00}/*! keep */.a{--value:{color:#f00;}}@font-face{color:#f00}.a{}',
        '.a{color:red}/*! keep */.a{--value:{color:#f00;}}@font-face{color:#f00}.a{}',
    ],
    'inline comment containing braces' => [
        '.a{color:#f00; /* } */ width:2px}.b{color:#f00}',
        '.a{color:#f00; /* } */ width:2px}.b{color:red}',
    ],
    'malformed block' => ['.a{color:#f00}.b{value: (] }', '.a{color:#f00}.b{value: (] }'],
    'unfinished string' => [
        '.a{color:#f00}.b{content:"unfinished}',
        '.a{color:#f00}.b{content:"unfinished}',
    ],
    'unfinished comment' => ['.a{color:#f00}/* keep', '.a{color:#f00}/* keep'],
    'keeps rule-scoped rollback' => [
        '.a{color:red}.a{color:revert-rule}.a{color:var(--x)}',
        '.a{color:red}.a{color:revert-rule}.a{color:var(--x)}',
    ],
]);

it('shortens static declaration values with their property grammar', function (
    string $css,
    string $expected,
) {
    expect((new CssStyleRuleOptimizer())->optimize($css, compressValues: true))->toBe(
        $expected,
    );
})->with([
    'explicit length positions and unchanged percentages' => [
        '@media screen{.a{width:0px;height:0rem;inset:auto auto;margin:0% 0%;padding:0 0}}',
        '@media screen{.a{width:0;height:0rem;inset:auto;margin:0%;padding:0}}',
    ],
    'logical and physical box values' => [
        '.a{margin:-.5em +2px -.5em +2px;padding-block:0pt 0in;scroll-margin:-1px -1px}',
        '.a{margin:-.5em +2px;padding-block:0;scroll-margin:-1px}',
    ],
    'widths styles and colors' => [
        '.a{border-width:thin thin;border-style:solid dotted solid;border-color:transparent transparent;outline-color:#aabbccdd}',
        '.a{border-width:thin;border-style:solid dotted;border-color:transparent;outline-color:#abcd}',
    ],
    'hex literals preserve channels and exact alpha' => [
        '.a{color:#AABBCC;fill:#12345678;border-color:#aabbcc #ddeeff77 #aabbcc #ddeeff77}',
        '.a{color:#abc;fill:#12345678;border-color:#abc #def7}',
    ],
    'exact rgb channels and alpha become shorter color literals' => [
        '.a{color:rgb(255,0,0);background:rgb(20%,40%,60%);fill:RGBA(170,187,204,.800);stroke:rgb(1 2 3/+100%)}',
        '.a{color:red;background:#369;fill:#abcc;stroke:#010203}',
    ],
    'exact modern RGB channels may mix numbers and percentages' => [
        '.a{color:rgb(51 40% 153/60%);outline-color:rgba(255,0,0,.2)!important;border-color:rgba(17,34,51,0)}',
        '.a{color:#3699;outline-color:#f003!important;border-color:#1230}',
    ],
    'fractional rgb channels and alpha keep their precision' => [
        '.a{color:rgb(41.1764705882%,54.1176470588%,63.3333333333%);background:rgba(1,2,3,.5);fill:rgb(10.5,20,30)}',
        '.a{color:rgb(41.1764705882%,54.1176470588%,63.3333333333%);background:rgba(1,2,3,.5);fill:rgb(10.5,20,30)}',
    ],
    'unresolved and invalid rgb values keep their syntax' => [
        '.a{color:rgb(from red r g b);background:rgb(var(--paint));fill:rgb(0,20%,0);stroke:rgb(1,2,3,4,5);border-color:rgb(1.,2,3)}',
        '.a{color:rgb(from red r g b);background:rgb(var(--paint));fill:rgb(0,20%,0);stroke:rgb(1,2,3,4,5);border-color:rgb(1.,2,3)}',
    ],
    'border color keywords' => [
        '.a{border-color:currentColor red currentColor red}',
        '.a{border-color:currentColor red}',
    ],
    'invalid declarations do not become valid fallbacks' => [
        '.a{padding:1px;padding:inherit inherit;padding:-1px -1px;padding:7 7;border-width:1%;border-style:thin thin;border-color:nope nope}',
        '.a{padding:1px;padding:inherit inherit;padding:-1px -1px;padding:7 7;border-width:1%;border-style:thin thin;border-color:nope nope}',
    ],
    'complex and malformed values are opaque' => [
        '.a{padding-inline:1px 2px 1px;padding:1.px 1.px;border-radius:4px/4px;margin:var(--gaps) var(--gaps);color:#abzdef}',
        '.a{padding-inline:1px 2px 1px;padding:1.px 1.px;border-radius:4px/4px;margin:var(--gaps) var(--gaps);color:#abzdef}',
    ],
    'plain filter chain' => [
        '.a{filter:hue-rotate(0deg) saturate(100%);backdrop-filter:blur(1px) grayscale(.25)}',
        '.a{filter:hue-rotate(0)saturate(100%);backdrop-filter:blur(1px)grayscale(.25)}',
    ],
    'complex filter chains and fallback keywords' => [
        '.a{filter:none;filter:url(img.svg#effect) hue-rotate(0deg);filter:hue-rotate(calc(0deg)) saturate(100%)}',
        '.a{filter:none;filter:url(img.svg#effect) hue-rotate(0deg);filter:hue-rotate(calc(0deg)) saturate(100%)}',
    ],
]);
