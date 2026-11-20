<?php

declare(strict_types=1);

use Bugo\SCSS\Compiler;
use Bugo\SCSS\CompilerOptions;
use Bugo\SCSS\Output\CustomOutputProfile;
use Bugo\SCSS\Output\OutputProfileInterface;
use Bugo\SCSS\Output\OutputProfileRules;
use Bugo\SCSS\Output\OutputProfiles;
use Bugo\SCSS\Style;

describe('CSS output profiles', function () {
    it('keeps Dart Sass compressed presentation and the existing opt-in reductions', function () {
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
    });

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

        expect((new Compiler(new CompilerOptions(profiles: $split)))->compileString($source))->toBe("/* EXPANDED */\n" . $normal)
            ->and((new Compiler(new CompilerOptions(style: Style::COMPRESSED, profiles: $split)))->compileString($source))->toBe('.probe{width:0}')
            ->and((new Compiler(new CompilerOptions(profiles: $both)))->compileString($source))->toBe("/* EXPANDED */\n" . $normal)
            ->and((new Compiler(new CompilerOptions(style: Style::COMPRESSED, profiles: $both)))->compileString($source))->toBe("/* COMPRESSED */\n.probe{width:0px}");
    });

    it('writes profiled CSS and its source map without leaking internal fragments', function () {
        $map   = tempnam(sys_get_temp_dir(), 'scss-profile-');
        $scss  = '/*! license */ .probe { value: outer(calc(var(--x) * (var(--a) var(--b))), var(--x)); }';
        $plain = (new Compiler(new CompilerOptions(style: Style::COMPRESSED)))->compileString($scss);

        try {
            $mapped = (new Compiler(new CompilerOptions(style: Style::COMPRESSED, sourceMapFile: $map)))->compileString($scss);
            $data   = json_decode(file_get_contents($map), true, flags: JSON_THROW_ON_ERROR);

            expect($mapped)->toBe($plain . "\n/*# sourceMappingURL=" . $map . ' */')
                ->and($data['mappings'])->not->toBe('')
                ->and($mapped)->not->toContain("\x1E", "\x1F");
        } finally {
            unlink($map);
        }
    });
});
