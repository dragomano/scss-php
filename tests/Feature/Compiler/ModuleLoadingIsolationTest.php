<?php

declare(strict_types=1);

use Bugo\SCSS\Compiler;
use Bugo\SCSS\Exceptions\SassErrorException;
use Tests\Support\MemoryLoader;

describe('Module loading isolation', function () {
    it('supports nested meta loads across alternating compilers and repeated runs', function () {
        $outer  = '@use "sass:meta"; @use "sass:map"; $inner: meta.load("inner"); .outer { size: map.get(meta.module-variables($inner), "size"); }';
        $first  = new Compiler(loader: new MemoryLoader(['/_outer.scss' => $outer, '/_inner.scss' => '$size: 4px;']));
        $second = new Compiler(loader: new MemoryLoader(['/_outer.scss' => $outer, '/_inner.scss' => '$size: 9px;']));
        $source = '@use "sass:meta"; @include meta.css(meta.load("outer"));';

        $firstCss = /** @lang text */ <<<'CSS'
        .outer {
          size: 4px;
        }
        CSS;
        $secondCss = /** @lang text */ <<<'CSS'
        .outer {
          size: 9px;
        }
        CSS;

        expect($first->compileString($source))->toEqualCss($firstCss)
            ->and($second->compileString($source))->toEqualCss($secondCss)
            ->and($first->compileString($source))->toEqualCss($firstCss);
    });

    it('can compile after a nested module body raises an error', function () {
        $compiler = new Compiler(loader: new MemoryLoader([
            '/_outer.scss'  => '@use "sass:meta"; $inner: meta.load("broken");',
            '/_broken.scss' => '@error "broken module";',
            '/_ready.scss'  => '.ready { size: 2px; }',
        ]));

        expect(fn() => $compiler->compileString('@use "sass:meta"; $outer: meta.load("outer");'))
            ->toThrow(SassErrorException::class, 'broken module');
        $expected = /** @lang text */ <<<'CSS'
        .ready {
          size: 2px;
        }
        CSS;

        expect($compiler->compileString('@use "sass:meta"; @include meta.css(meta.load("ready"));'))
            ->toEqualCss($expected);
    });
});
