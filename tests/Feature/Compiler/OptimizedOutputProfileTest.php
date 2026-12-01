<?php

declare(strict_types=1);

use Bugo\SCSS\Compiler;
use Bugo\SCSS\CompilerOptions;
use Bugo\SCSS\Output\OptimizedOutputProfile;
use Bugo\SCSS\Output\OutputProfiles;
use Bugo\SCSS\Style;

it(
    'shortens CSS from a mixin in either output style',
    function (Style $style, string $expected) {
        $source = <<<'SCSS'
        @mixin button-style($color) {
          background-color: $color;
          border-radius: 7px;
          &:hover {
            background-color: blue;
          }
        }

        .test {
          @include button-style(#f00);
          border-radius: 3px;
        }
        SCSS;

        $standard = new CompilerOptions(style: $style);

        $optimized = new CompilerOptions(
            style: $style,
            profiles: OutputProfiles::both(new OptimizedOutputProfile()),
        );

        $css      = (new Compiler($optimized))->compileString($source);
        $original = (new Compiler($standard))->compileString($source);

        expect($css)->toBe($expected)
            ->and(strlen($css))->toBeLessThan(strlen($original))
            ->and($original)->toContain('7px', '3px')
            ->and($optimized->outputProfileKey)->not->toBe($standard->outputProfileKey);
    },
)->with([
    'expanded' => [Style::EXPANDED, <<<'CSS'
    .test {
      background-color: red;
      border-radius: 3px;
    }
    .test:hover {
      background-color: blue;
    }
    CSS],
    'compressed' => [
        Style::COMPRESSED,
        '.test{background-color:red;border-radius:3px}.test:hover{background-color:blue}',
    ],
]);

it(
    'preserves fallback order, fractional colors, and overlapping rules',
    function (Style $style) {
        $source = <<<'SCSS'
        .test {
          display: block;
          display: grid;
          border-radius: 7px !important;
          border-radius: var(--radius);
          color: rgb(1 2 3 / .501);
          color: oklch(.6 .2 225);
        }
        .test.active { border-top-left-radius: 1px; }
        .test { border-radius: 3px; }
        SCSS;

        $standard = new CompilerOptions(style: $style);

        $optimized = new CompilerOptions(
            style: $style,
            profiles: OutputProfiles::both(new OptimizedOutputProfile()),
        );

        expect((new Compiler($optimized))->compileString($source))
            ->toBe((new Compiler($standard))->compileString($source));
    },
)->with(Style::cases());

it('preserves output and mappings when source maps are enabled', function (Style $style) {
    $map = tempnam(sys_get_temp_dir(), 'scss-profile-');
    expect($map)->toBeString();

    try {
        $source   = '.p { color: #ff0000; border-radius: 7px; border-radius: 3px; }';
        $standard = new Compiler(new CompilerOptions(style: $style, sourceMapFile: $map));

        $optimized = new Compiler(new CompilerOptions(
            style: $style,
            sourceMapFile: $map,
            profiles: OutputProfiles::both(new OptimizedOutputProfile()),
        ));

        $css      = $standard->compileString($source);
        $mappings = file_get_contents($map);

        expect($optimized->compileString($source))->toBe($css)
            ->and(file_get_contents($map))->toBe($mappings);
    } finally {
        unlink($map);
    }
})->with(Style::cases());

it('shortens static values in compressed Optimized output', function () {
    $source = <<<'SCSS'
    #ff0000 .probe {
      width: 0px;
      margin: 1px 2px 1px 2px;
      padding: 0px 0px 0px 0px !important;
      color: rgb(1 2 3 / .501);
      filter: hue-rotate(0deg) saturate(100%);
    }
    .fallback {
      flex: 0px;
      width: calc(var(--width) + 0px);
      margin: var(--box) var(--box);
    }
    .tokens { --size: 0px; --color: #ff0000; }
    SCSS;

    $profile  = OutputProfiles::both(new OptimizedOutputProfile());
    $default  = new Compiler(new CompilerOptions(style: Style::COMPRESSED));
    $compact  = new Compiler(new CompilerOptions(style: Style::COMPRESSED, profiles: $profile));
    $expanded = new Compiler(new CompilerOptions(profiles: $profile));
    $fallback = '.fallback{flex:0px;width:calc(var(--width) + 0px);margin:var(--box) var(--box)}';
    $tokens   = '.tokens{--size: 0px;--color: #ff0000}';

    expect($default->compileString($source))->toEqualCss(
        '#ff0000 .probe{width:0px;margin:1px 2px 1px 2px;padding:0px 0px 0px 0px !important;'
        . 'color:rgba(1,2,3,.501);filter:hue-rotate(0deg) saturate(100%)}' . $fallback . $tokens,
    )->and($compact->compileString($source))->toEqualCss(
        '#ff0000 .probe{width:0;margin:1px 2px;padding:0 !important;'
        . 'color:rgba(1,2,3,.501);filter:hue-rotate(0)saturate(100%)}' . $fallback . $tokens,
    )->and($expanded->compileString($source))->toEqualCss(
        (new Compiler())->compileString($source),
    );
});

it(
    'shortens exact RGB colors in compressed output while preserving fractional colors',
    function () {
        $source = <<<'SCSS'
        @use "sass:color";
        .probe {
          background-color: rgb(170 187 204 / .8);
          border-color: color.mix(#036, #d2e1dd, $method: rgb);
          color: rgba(1, 2, 3, .5);
        }
        SCSS;

        $default = new Compiler(new CompilerOptions(style: Style::COMPRESSED));

        $optimized = new Compiler(new CompilerOptions(
            style: Style::COMPRESSED,
            profiles: new OutputProfiles(compressed: new OptimizedOutputProfile()),
        ));

        $standard   = $default->compileString($source);
        $compact    = $optimized->compileString($source);
        $fractional = 'border-color:rgb(41.1764705882%,54.1176470588%,63.3333333333%);color:rgba(1,2,3,.5)}';

        expect($standard)->toEqualCss(
            '.probe{background-color:rgba(170,187,204,.8);' . $fractional,
        )
            ->and($compact)->toEqualCss('.probe{background-color:#abcc;' . $fractional)
            ->and(strlen($compact))->toBeLessThan(strlen($standard));
    },
);
