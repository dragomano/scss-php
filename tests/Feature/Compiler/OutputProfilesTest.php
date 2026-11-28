<?php

declare(strict_types=1);

use Bugo\SCSS\Compiler;
use Bugo\SCSS\CompilerOptions;
use Bugo\SCSS\Exceptions\DuplicateMapKeyException;
use Bugo\SCSS\Exceptions\InvalidArgumentTypeException;
use Bugo\SCSS\Exceptions\ModuleResolutionException;
use Bugo\SCSS\Exceptions\TooManyArgumentsException;
use Bugo\SCSS\Exceptions\UndefinedSymbolException;
use Bugo\SCSS\Exceptions\UnknownParameterException;
use Bugo\SCSS\Output\CustomOutputProfile;
use Bugo\SCSS\Output\OutputProfileInterface;
use Bugo\SCSS\Output\OutputProfileRules;
use Bugo\SCSS\Output\OutputProfiles;
use Bugo\SCSS\Style;
use Tests\Support\MemoryLoader;

describe('CSS output profiles', function () {
    it(
        'keeps Dart Sass compressed presentation and the existing opt-in reductions',
        function () {
            $source = <<<'SCSS'
            @use 'sass:color';
            $paint: color.change(hwb(210deg 20% 40% / .85), $alpha: .7);
            .probe {
              color: $paint;
              variant: color.to-space($paint, oklch);
              mixed: color.mix(rgb(1 2 3), rgb(255 128 64), $weight: 25%);
              changed: color.change(hwb(120 10% 20%), $whiteness: 20%);
              translucent: color.change(rgb(1 2 3 / .5), $red: 1.5);
              value: outer(calc(var(--x) * (var(--a) var(--b))), 1px);
              margin: 0px 0px 0px 0px;
            }
            SCSS;

            $default  = new Compiler(new CompilerOptions(style: Style::COMPRESSED));
            $custom   = new Compiler(new CompilerOptions(
                style: Style::COMPRESSED,
                profiles: new OutputProfiles(compressed: new CustomOutputProfile()),
            ));

            expect($default->compileString($source))->toBe(
                '.probe{color:rgba(20%,40%,60%,.7);variant:oklch(.4993144558 .0986643771 250.4330574202/.7);'
                . 'mixed:rgb(75.0980392157%,37.8431372549%,19.1176470588%);changed:#3c3;'
                . 'translucent:hsla(220,33.3333333333%,.8823529412%,.5);'
                . 'value:outer(calc(var(--x) * (var(--a) var(--b))), 1px);margin:0px 0px 0px 0px}',
            )->and($custom->compileString($source))->toBe(
                '.probe{color:#336699b3;variant:oklch(49.9314455845% .0986643771 250.4330574202deg/.7);'
                . 'mixed:#c06131;changed:#3c3;translucent:#02020380;'
                . 'value:outer(calc(var(--x)*(var(--a)var(--b))),1px);margin:0}',
            );
        },
    );

    it(
        'uses canonical compressed syntax for at-rules, selectors and custom properties',
        function () {
            $source = <<<'SCSS'
            @import 'fonts.css';
            @import url(theme.css) screen and (min-width: 10px);
            /*! License + spacing */
            @media (min-width: 200px) and (color), print {
              .parent + .child, .parent :is(.a, .b) {
                --raw: x , y;
                color: white;
                color: cyan;
              }
            }
            @supports (display: flex) { .a > .b { color: #AABBCC; } }
            @layer theme { .a { value: #{"color"}(.5px, null, 2); } }
            SCSS;

            $css = (new Compiler(new CompilerOptions(style: Style::COMPRESSED)))->compileString(
                $source,
            );

            expect($css)->toBe(
                '@import' . "'fonts.css';" . '@import"theme.css"screen and (min-width: 10px);/*! License + spacing */'
                . '@media(min-width: 200px)and (color),print{.parent+.child,.parent :is(.a,.b){--raw: x , y;color:#fff;color:aqua}}'
                . '@supports(display: flex){.a>.b{color:#abc}}'
                . '@layer theme{.a{value:color(0.5px, , 2)}}',
            );
        },
    );

    it(
        'writes the UTF-8 BOM and preserves Sass inspection text in compressed Default',
        function () {
            $source = <<<'SCSS'
            @use 'sass:meta';
            .é {
              value: meta.inspect((a: 1, b: false));
              color: outer(#ff0000ff, min(infinity * 1px, 2%));
              math: round(up, var(--step), .5px);
              quote: "a /* b */ c";
              literal: "/*# sourceMappingURL=keep */";
            }
            SCSS;

            $css = (new Compiler(new CompilerOptions(style: Style::COMPRESSED)))->compileString(
                $source,
            );

            expect($css)->toBe(
                "\xEF\xBB\xBF" . '.é{value:(a: 1, b: false);color:outer(red, min(infinity * 1px, 2%));math:round(up,var(--step),.5px);quote:"a /* b */ c";literal:"/*# sourceMappingURL=keep */"}',
            );
        },
    );

    it('selects independent output profiles or shares a profile across styles', function () {
        $custom = new CustomOutputProfile();
        $user = new class implements OutputProfileInterface {
            public function rulesFor(Style $style): OutputProfileRules
            {
                return new OutputProfileRules(
                    transformCss: static fn(string $css): string => "/* {$style->name} */\n" . $css,
                );
            }

            public function cacheKey(Style $style): string
            {
                return 'example-output:1';
            }
        };
        $source  = '.probe { width: 0px; }';
        $normal  = (new Compiler())->compileString($source);
        $default = new CompilerOptions();
        $customExpanded = new CompilerOptions(profiles: OutputProfiles::both($custom));

        expect($customExpanded->outputProfileKey)->toBe($default->outputProfileKey)
            ->and((new Compiler($customExpanded))->compileString($source))->toBe($normal);

        $split = new OutputProfiles(expanded: $user, compressed: $custom);
        $both  = OutputProfiles::both($user);

        expect(
            (new Compiler(new CompilerOptions(profiles: $split)))->compileString($source),
        )->toBe(
            "/* EXPANDED */\n" . $normal,
        )
            ->and((new Compiler(new CompilerOptions(
                style: Style::COMPRESSED,
                profiles: $split,
            )))->compileString($source), )->toBe('.probe{width:0}')
            ->and(
                (new Compiler(new CompilerOptions(profiles: $both)))->compileString($source),
            )->toBe(
                "/* EXPANDED */\n" . $normal,
            )
            ->and((new Compiler(new CompilerOptions(
                style: Style::COMPRESSED,
                profiles: $both,
            )))->compileString($source), )->toBe("/* COMPRESSED */\n.probe{width:0px}");
    });

    it(
        'compares and concatenates plain CSS functions like Sass strings in compressed Default',
        function () {
            $source = <<<'SCSS'
            $value: foo(1in);
            .probe {
              units: $value == foo(96px);
              number: 1in == 96px;
              same: $value == foo(1.0in);
              text: $value == "foo(1in)";
              reversed: "foo(1in)" == $value;
              other: $value == 1in;
              quotes: foo("a") == foo(a);
              suffix: foo(a, b) + "tail";
              prefix: "head" + foo(a);
            }
            SCSS;

            $default = new Compiler(new CompilerOptions(style: Style::COMPRESSED));
            $custom  = new Compiler(new CompilerOptions(
                style: Style::COMPRESSED,
                profiles: new OutputProfiles(compressed: new CustomOutputProfile()),
            ));

            expect($default->compileString($source))->toBe(
                '.probe{units:false;number:true;same:true;text:true;reversed:true;other:false;'
                . 'quotes:false;suffix:foo(a, b)tail;prefix:"headfoo(a)"}',
            )->and($custom->compileString($source))->toBe(
                '.probe{units:true;number:true;same:true;text:false;reversed:false;other:false;'
                . 'quotes:true;suffix:"foo(a, b)tail";prefix:"headfoo(a)"}',
            );
        },
    );

    it(
        'places direct at-root rules before declarations that follow them in compressed Default',
        function () {
            $source = <<<'SCSS'
            .host {
              @at-root .early { position: relative; }
              a: 1;
              .nested { b: 2; @at-root .out { c: 3; } d: 4; }
              @at-root &.active { e: 5; }
              border: { width: 6px; }
            }
            SCSS;

            $default = new Compiler(new CompilerOptions(style: Style::COMPRESSED));
            $custom  = new Compiler(new CompilerOptions(
                style: Style::COMPRESSED,
                profiles: new OutputProfiles(compressed: new CustomOutputProfile()),
            ));

            expect($default->compileString($source))->toBe(
                '.early{position:relative}.host{a:1}.host .nested{b:2}.out{c:3}'
                . '.host .nested{d:4}.host.active{e:5}.host{border-width:6px}',
            )->and($custom->compileString($source))->toBe(
                '.early{position:relative}.host{a:1}.host .nested{b:2;d:4}'
                . '.host{border-width:6px}.host.active{e:5}.out{c:3}',
            );
        },
    );

    it(
        'validates Dart Sass arguments, map keys and module lookups in compressed Default',
        function (string $source, string $exception, string $message) {
            $files = [
                '/_theme.scss'  => '$tone: red !default; .theme { color: $tone; }',
                '/_bridge.scss' => '@function read() { @return $value; }',
            ];
            $options  = new CompilerOptions(style: Style::COMPRESSED);
            $compiler = new Compiler($options, loader: new MemoryLoader($files, '/'));

            expect(fn() => $compiler->compileString($source))->toThrow($exception, $message);
        },
    )->with([
        'equivalent map keys' => [
            '$m: (1in: a, 96px: b);',
            DuplicateMapKeyException::class,
            'Duplicate key in map.',
        ],
        'variable-exists named argument' => [
            '@use "sass:meta"; @use "theme"; .a { x: meta.variable-exists("tone", $module: "theme"); }',
            UnknownParameterException::class,
            '$module',
        ],
        'variable-exists positional argument' => [
            '@use "sass:meta"; @use "theme"; .a { x: meta.variable-exists("tone", "theme"); }',
            TooManyArgumentsException::class,
            '1 argument',
        ],
        'module function with an undefined lexical variable' => [
            '@use "bridge"; $value: 7; .a { x: bridge.read(); }',
            UndefinedSymbolException::class,
            '$value',
        ],
        'CSS module argument uses a namespace' => [
            '@use "sass:meta"; @use "theme"; @include meta.css("directory/_theme.scss");',
            ModuleResolutionException::class,
            'directory/_theme.scss',
        ],
        'load configuration key' => [
            '@use "sass:meta"; $module: meta.load("theme", $with: (tone: blue, 4: ignored));',
            InvalidArgumentTypeException::class,
            'meta.load() $with key',
        ],
        'load-css configuration key' => [
            '@use "sass:meta"; @include meta.load-css("theme", (4: ignored));',
            InvalidArgumentTypeException::class,
            'meta.load-css() $with key',
        ],
        'configuration must be a map' => [
            '@use "sass:meta"; @include meta.load-css("theme", $with: [red]);',
            InvalidArgumentTypeException::class,
            'meta.load-css() $with expects a map',
        ],
    ]);

    it(
        'accepts lexical bindings, real namespaces and empty configuration in compressed Default',
        function () {
            $options = new CompilerOptions(style: Style::COMPRESSED);
            $files   = ['/_theme.scss' => '$tone: red !default; .theme { color: $tone; }'];
            $first   = new Compiler($options, loader: new MemoryLoader($files, '/'));
            $second  = new Compiler($options, loader: new MemoryLoader($files, '/'));
            $third   = new Compiler($options, loader: new MemoryLoader($files, '/'));

            $namespace = <<<'SCSS'
            @use "sass:meta";
            @use "theme" as renamed;
            $local: 1;
            .probe { visible: meta.variable-exists("local"); }
            @include meta.css("renamed");
            SCSS;
            $reference = '@use "sass:meta"; $module: meta.load("theme", null); @include meta.css($module);';
            $included  = '@use "sass:meta"; @include meta.load-css("theme", ());';

            expect($first->compileString($namespace))->toBe(
                '.theme{color:red}.probe{visible:true}.theme{color:red}',
            )
                ->and($second->compileString($reference))->toBe('.theme{color:red}')
                ->and($third->compileString($included))->toBe('.theme{color:red}');
        },
    );

    it(
        'reports plain CSS calls as strings while keeping Sass functions and calculations typed',
        function () {
            $source = <<<'SCSS'
            @use "sass:meta";
            .probe {
              css: meta.type-of(foo(a));
              function: meta.type-of(meta.get-function("foo", $css: true));
              calculation: meta.type-of(calc(var(--foo) + 1px));
              color: meta.type-of(rgb(1, 2, 3));
              url: meta.type-of(url(a));
            }
            SCSS;

            $default = new Compiler(new CompilerOptions(style: Style::COMPRESSED));
            $custom  = new Compiler(new CompilerOptions(
                style: Style::COMPRESSED,
                profiles: new OutputProfiles(compressed: new CustomOutputProfile()),
            ));

            expect($default->compileString($source))->toBe(
                '.probe{css:string;function:function;calculation:calculation;color:color;url:string}',
            )->and(
                $custom->compileString($source),
            )->toBe(
                '.probe{css:function;function:function;calculation:calculation;color:color;url:string}',
            );
        },
    );

    it(
        'places at-root output according to the retained selectors and at-rules in compressed Default',
        function (string $source, string $defaultCss, string $customCss) {
            $default = new Compiler(new CompilerOptions(style: Style::COMPRESSED));
            $custom  = new Compiler(new CompilerOptions(
                style: Style::COMPRESSED,
                profiles: new OutputProfiles(compressed: new CustomOutputProfile()),
            ));

            expect($default->compileString($source))->toBe($defaultCss)
                ->and($custom->compileString($source))->toBe($customCss);
        },
    )->with([
        'empty emitted style rule' => [
            '.a { x: 1; @at-root .empty { $v: 1; } x: 2; }',
            '.a{x:1}.a{x:2}',
            '.a{x:1;x:2}',
        ],
        'existing parent selector' => [
            '.a { x: 1; @at-root (with: rule) { x: 2; } x: 3; }',
            '.a{x:1;x:2;x:3}',
            '.a{x:1;x:3}.a{x:2}',
        ],
        'existing media block' => [
            '@media screen { .a { x: 1; @at-root &.active { x: 2; } x: 3; } }',
            '@media screen{.a{x:1}.a.active{x:2}.a{x:3}}',
            '@media screen{.a{x:1;x:3}}@media screen{.a.active{x:2}}',
        ],
        'media excluded by query' => [
            '@media screen { .a { x: 1; @at-root (without: media) { x: 2; } x: 3; } }',
            '@media screen{.a{x:1;x:3}}.a{x:2}',
            '@media screen{.a{x:1;x:3}}.a{x:2}',
        ],
        'retained selector and at-rules' => [
            '@media screen { @supports (display: grid) { .host{x:1; @at-root &.active{x:2;} x:3;} } '
                . '.host{x:4; @at-root (with: all){ x:5; } x:6; } }',
            '@media screen{@supports(display: grid){.host{x:1}.host.active{x:2}.host{x:3}}.host{x:4;x:5;x:6}}',
            '@media screen{@supports (display:grid){.host{x:1;x:3}}.host{x:4;x:6}}'
                . '@media screen{@supports (display:grid){.host.active{x:2}}}@media screen{.host{x:5}}',
        ],
    ]);

    it(
        'keeps adjacent declarations together unless at-root actually compiles a style rule',
        function () {
            $source = <<<'SCSS'
            .first { @at-root .before {} x: 1; }
            .variables { x: 1; @at-root { $value: 1; } x: 2; }
            .skipped { x: 1; @at-root { @if false { .empty {} } } x: 2; }
            .evaluated { x: 1; @at-root { @if true { .empty {} } } x: 2; }
            .next { x: 1; @at-root { $value: 1; } x: 2; }
            SCSS;

            $css = (new Compiler(new CompilerOptions(style: Style::COMPRESSED)))->compileString(
                $source,
            );

            expect($css)->toBe(
                '.first{x:1}.variables{x:1;x:2}.skipped{x:1;x:2}.evaluated{x:1}.evaluated{x:2}.next{x:1;x:2}',
            );
        },
    );

    it(
        'compiles at-root bodies that retain the parent through the normal rule pipeline',
        function () {
            $source = <<<'SCSS'
            .host {
              $value: 1;
              a: $value;
              @at-root (with: rule) {
                $value: 2;
                b: $value;
                .child { c: &; }
                d: $value;
              }
              e: $value;
            }
            SCSS;

            $css = (new Compiler(new CompilerOptions(style: Style::COMPRESSED)))->compileString(
                $source,
            );

            expect($css)->toBe('.host{a:1;b:2}.host .child{c:.host .child}.host{d:2;e:2}');
        },
    );

    it(
        'writes profiled CSS and its source map without leaking internal fragments',
        function () {
            $map   = tempnam(sys_get_temp_dir(), 'scss-profile-');
            $scss  = '/*! license */ .probe { value: outer(calc(var(--x) * (var(--a) var(--b))), var(--x)); }';
            $plain = (new Compiler(new CompilerOptions(
                style: Style::COMPRESSED,
            )))->compileString(
                $scss,
            );

            try {
                $mapped = (new Compiler(new CompilerOptions(
                    style: Style::COMPRESSED,
                    sourceMapFile: $map,
                )))->compileString($scss);
                $data   = json_decode(
                    file_get_contents($map),
                    true,
                    flags: JSON_THROW_ON_ERROR,
                );

                expect($mapped)->toBe($plain . "\n/*# sourceMappingURL=" . $map . ' */')
                    ->and($data['mappings'])->not->toBe('')
                    ->and($mapped)->not->toContain("\x1E", "\x1F");
            } finally {
                unlink($map);
            }
        },
    );
});
