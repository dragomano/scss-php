<?php

declare(strict_types=1);

use Bugo\SCSS\Compiler;
use Bugo\SCSS\Exceptions\UndefinedSymbolException;
use Tests\Support\MemoryLoader;

describe('Module global slots', function () {
    it(
        'keeps newly assigned module globals separate from caller variables across runs and failures',
        function (string $configuration, string $size) {
            $module = <<<'SCSS'
            $existing: 5px !default;
            @mixin assign {
              @if false { $then: 1px !global; }
              @else if true { $branch: 2px !global; }
              @else { $otherwise: 3px !global; }
              $global_size: $existing !global;
              width: $global_size;
            }
            @function assign-function() { $from_function: 4px !global; @return $from_function; }
            @function read-global() { @return $global_size; }
            @mixin never { $uninvoked: 9px !global; }
            SCSS;

            $compiler = new Compiler(loader: new MemoryLoader(['/_slots.scss' => $module]));

            $source = '@use "slots" as lib' . $configuration . '; $global_size: 40px;'
                . ' .test { @include lib.assign; function: lib.assign-function(); module-value: lib.read-global(); caller-value: $global_size; }';

            $expected = /** @lang text */ <<<CSS
            .test {
              width: $size;
              function: 4px;
              module-value: $size;
              caller-value: 40px;
            }
            CSS;

            expect($compiler->compileString($source))->toEqualCss($expected)
                ->and($compiler->compileString($source))->toEqualCss($expected)
                ->and(
                    fn() => $compiler->compileString(
                        '@use "slots"; .error { @include slots.missing; }',
                    ),
                )
                ->toThrow(UndefinedSymbolException::class, 'Undefined mixin: missing')
                ->and($compiler->compileString($source))->toEqualCss($expected);
        },
    )->with([
        'ordinary use'   => ['', '5px'],
        'configured use' => [' with ($existing: 7px)', '7px'],
    ]);
});
