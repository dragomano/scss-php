<?php

declare(strict_types=1);

use Bugo\SCSS\Compiler;
use Bugo\SCSS\CompilerOptions;
use Bugo\SCSS\Output\CustomOutputProfile;
use Bugo\SCSS\Output\OutputProfiles;
use Bugo\SCSS\Style;

describe('Long parser productions', function () {
    beforeEach(function () {
        $this->compiler = new Compiler(new CompilerOptions(
            style: Style::COMPRESSED,
            profiles: new OutputProfiles(compressed: new CustomOutputProfile()),
        ));
    });

    it('compiles the final statement of a mixin and the following rule', function () {
        $source = '@mixin long { ' . str_repeat('$local: 1px; ', 1001) . ' width: $local; } '
            . '.first { @include long; } .last { height: 2px; }';

        expect($this->compiler->compileString($source))->toEqualCss(
            '.first{width:1px}.last{height:2px}',
        );
    });

    it(
        'preserves the entire argument list and the following declaration',
        function (string $function, string $prefix) {
            $values = implode(',', range(1, 120));
            $call = $function . '(' . $prefix . $values . ')';
            $source = ".result { font-family: $call; color: red; }";

            expect($this->compiler->compileString($source))->toEqualCss(
                ".result{font-family:$call;color:#f00}",
            );
        },
    )->with([
        'var fallback' => ['var', '--fonts,'],
        'ordinary function' => ['custom', ''],
    ]);

    it('evaluates the end of a long condition', function () {
        $condition = str_repeat('true and ', 260) . 'false';
        $source = "@if $condition { .wrong { width: 1px; } } @else { .right { width: 2px; } }";

        expect($this->compiler->compileString($source))->toEqualCss('.right{width:2px}');
    });

    it('reaches the default branch after a long chain of else-if branches', function () {
        $source = '@if false { .first { width: 1px; } } '
            . str_repeat('@else if false { .wrong { width: 2px; } } ', 12)
            . '@else { .right { width: 3px; } }';

        expect($this->compiler->compileString($source))->toEqualCss('.right{width:3px}');
    });
});
