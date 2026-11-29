<?php

declare(strict_types=1);

use Bugo\SCSS\Compiler;
use Bugo\SCSS\CompilerOptions;
use Bugo\SCSS\Exceptions\SassErrorException;
use Bugo\SCSS\LoadedFile;
use Bugo\SCSS\LoaderInterface;
use Bugo\SCSS\Style;
use Psr\Log\AbstractLogger;
use Tests\Support\MemoryLoader;

describe('Compilation session isolation', function () {
    it('restores module extends and prefetches after nested compilation', function (
        bool $innerFails,
    ) {
        $files = [
            '/_base.scss'  => '.base { color: red; }',
            '/_left.scss'  => '@use "base"; .left { @extend .base; }',
            '/_right.scss' => '@use "base"; .right { @extend .base; }',
            '/_inner.scss' => '.inner { color: blue; }',
        ];

        $loader = new class (new MemoryLoader($files)) implements LoaderInterface {
            /** @var list<string> */
            public array $calls = [];

            public function __construct(private readonly MemoryLoader $loader) {}

            public function addPath(string $path): void
            {
                $this->loader->addPath($path);
            }

            public function load(string $url, bool $fromImport = false): LoadedFile
            {
                $this->calls[] = $url;

                return $this->loader->load($url, $fromImport);
            }
        };

        $logger = new class extends AbstractLogger {
            public Closure $onDebug;

            public function log($level, string|Stringable $message, array $context = []): void
            {
                if ($level === 'debug') {
                    ($this->onDebug)();
                }
            }
        };

        $compiler = new Compiler(loader: $loader, logger: $logger);

        $logger->onDebug = function () use ($compiler, $innerFails): void {
            $source = '@use "inner"; .inner-child { @extend .inner; }';

            if ($innerFails) {
                expect(fn() => $compiler->compileString($source . ' @error "inner failure";'))
                    ->toThrow(SassErrorException::class, 'inner failure');
            } else {
                expect($compiler->compileString($source))->toEqualCss(
                    ".inner, .inner-child {\n  color: blue;\n}",
                );
            }
        };

        $source   = '@use "left"; @use "right"; @debug "nested"; .outer { @extend .base; }';
        $expected = (new Compiler(loader: new MemoryLoader($files)))->compileString($source);

        expect($compiler->compileString($source))->toBe($expected)
            ->and($expected)->toContain('.outer')
            ->and($expected)->not->toContain('.inner')
            ->and(array_count_values($loader->calls))->toBe(
                ['left' => 1, 'base' => 2, 'right' => 1, 'inner' => 1],
            );

        $loader->calls = [];

        expect($compiler->compileString($source))->toBe($expected)
            ->and(array_count_values($loader->calls))->toBe(
                ['left' => 1, 'base' => 2, 'right' => 1, 'inner' => 1],
            );
    })->with([false, true]);

    it('restores outer output and mappings after nested compilation', function (
        Style $style,
        bool $innerFails,
    ) {
        $mapPath = tempnam(sys_get_temp_dir(), 'scss-nested-map-');
        $options = new CompilerOptions(
            style: $style,
            sourceMapFile: $mapPath,
            includeSources: true,
        );

        $logger = new class extends AbstractLogger {
            public Closure $onDebug;

            public function log($level, string|Stringable $message, array $context = []): void
            {
                if ($level === 'debug') {
                    ($this->onDebug)();
                }
            }
        };

        $compiler = new Compiler(options: $options, logger: $logger);

        $logger->onDebug = function () use ($compiler, $innerFails, $mapPath): void {
            $source = '@import "inner.css"; .inner { font: { size: 9px; @if true { family: serif; } } @media print { @at-root (without: media) { .escaped-inner { color: blue; } } } }';

            if ($innerFails) {
                expect(fn() => $compiler->compileString(
                    $source . ' @error "inner failure";',
                    sourceFile: 'inner.scss',
                ), )
                    ->toThrow(SassErrorException::class, 'inner failure');
            } else {
                $innerCss = $compiler->compileString($source, sourceFile: 'inner.scss');

                expect($innerCss)->toContain('.inner')
                    ->and($innerCss)->toContain('font-size')
                    ->and($innerCss)->not->toContain('border-font');
                $map = json_decode(
                    file_get_contents($mapPath),
                    true,
                    flags: JSON_THROW_ON_ERROR,
                );

                expect($map['sources'])->toBe(['inner.scss'])
                    ->and($map['sourcesContent'])->toBe([$source]);
            }
        };

        $source = '.before { color: red; } @import "outer.css"; .outer { border: { width: 1px; @if true { @debug "nested"; color: red; } } @media screen { padding: { left: 2px; } @at-root (without: media) { .escaped { color: blue; } } } .child { content: "панда"; } }';

        try {
            $css = $compiler->compileString($source, sourceFile: 'outer.scss');
            $map = file_get_contents($mapPath);

            $freshCss = (new Compiler(options: $options))->compileString(
                $source,
                sourceFile: 'outer.scss',
            );

            expect($css)->toBe($freshCss)
                ->and(file_get_contents($mapPath))->toBe($map)
                ->and(json_decode($map, true, flags: JSON_THROW_ON_ERROR)['sources'])->toBe(
                    ['outer.scss'],
                )
                ->and($css)->toContain('outer.css')
                ->and($css)->not->toContain('inner.css');
        } finally {
            unlink($mapPath);
        }
    })->with([Style::EXPANDED, Style::COMPRESSED])->with([false, true]);

    it(
        'restores outer state when a diagnostic triggers another compilation',
        function (bool $innerFails) {
            $logger = new class extends AbstractLogger {
                public Closure $onDebug;

                /** @var list<string> */
                public array $files = [];

                public function log(
                    $level,
                    string|Stringable $message,
                    array $context = [],
                ): void {
                    $this->files[] = $context['sourceFile'];

                    if ($level === 'debug') {
                        ($this->onDebug)();
                    }
                }
            };

            $compiler = new Compiler(options: new CompilerOptions(
                verboseLogging: true,
            ), logger: $logger);

            $innerCss = null;

            $logger->onDebug = function () use ($compiler, $innerFails, &$innerCss): void {
                $source = $innerFails
                    ? '@use "sass:list" as calc; @function fail-inner() { @error "inner failure"; } .inner { value: fail-inner(); }'
                    : '@use "sass:list" as calc; @function count-inner() { @warn "inner"; @return calc.length(1 2); } .inner { count: count-inner(); }';

                if ($innerFails) {
                    expect(fn() => $compiler->compileString($source, sourceFile: 'inner.scss'))
                        ->toThrow(SassErrorException::class, 'inner failure');
                } else {
                    $innerCss = $compiler->compileString($source, sourceFile: 'inner.scss');
                }
            };

            $source = '@use "sass:math" as calc; $size: 12px; @function outer-width() { @debug "nested"; @return calc.div($size, 3); } .outer { width: outer-width(); } @warn "outer";';

            $expected = /** @lang text */ <<<'CSS'
            .outer {
              width: 4px;
            }
            CSS;

            expect($compiler->compileString($source, sourceFile: 'outer.scss'))->toEqualCss(
                $expected,
            )
                ->and($logger->files)->toBe(['outer.scss', 'inner.scss', 'outer.scss']);

            if (! $innerFails) {
                expect($innerCss)->toEqualCss(".inner {\n  count: 2;\n}");
            }
        },
    )->with([false, true]);

    it(
        'loads configured modules afresh across runs while preserving loader path changes',
        function () {
            $loader = new MemoryLoader([
                '/_theme.scss'           => '$size: 1px !default; .theme { width: $size; }',
                '/alternate/_theme.scss' => '$size: 7px !default; .alternate { width: $size; }',
            ]);

            $compiler = new Compiler(loader: $loader);

            expect($compiler->compileString('@use "theme" with ($size: 3px);'))->toEqualCss(
                ".theme {\n  width: 3px;\n}",
            )
                ->and($compiler->compileString('@use "theme" with ($size: 5px);'))->toEqualCss(
                    ".theme {\n  width: 5px;\n}",
                );

            $loader->addPath('/alternate');

            expect($compiler->compileString('@use "theme";'))->toEqualCss(
                ".alternate {\n  width: 7px;\n}",
            );
        },
    );

    it(
        'isolates extends and imports after a failure and alternating compiler instances',
        function () {
            $first  = new Compiler();
            $second = new Compiler();

            expect(
                fn() => $first->compileString(
                    '@import "old.css"; .base { color: red; } .old { @extend .base; } @error "stop";',
                ),
            )
                ->toThrow(SassErrorException::class, 'stop');

            $source = '.base { color: blue; } .new { @extend .base; }';
            $expected = /** @lang text */ <<<'CSS'
            .base, .new {
              color: blue;
            }
            CSS;

            expect($second->compileString($source))->toEqualCss($expected)
                ->and($first->compileString($source))->toEqualCss($expected)
                ->and($first->compileString($source))->toEqualCss($expected);
        },
    );

    it('discards failed source mappings before the next compressed compilation', function () {
        $mapPath  = tempnam(sys_get_temp_dir(), 'scss-session-map-');
        $options  = new CompilerOptions(style: Style::COMPRESSED, sourceMapFile: $mapPath);
        $compiler = new Compiler(options: $options);

        try {
            $compiler->compileString('.first { color: red; }', sourceFile: 'first.scss');

            expect(fn() => $compiler->compileString(
                '.broken { color: blue; } @error "stop";',
                sourceFile: 'broken.scss',
            ), )
                ->toThrow(SassErrorException::class, 'stop');

            $source   = '.second { width: 4px; }';
            $css      = $compiler->compileString($source, sourceFile: 'second.scss');
            $map      = file_get_contents($mapPath);
            $freshCss = (new Compiler(options: $options))->compileString(
                $source,
                sourceFile: 'second.scss',
            );

            expect($css)->toBe($freshCss)
                ->and(file_get_contents($mapPath))->toBe($map)
                ->and(json_decode($map, true, flags: JSON_THROW_ON_ERROR)['sources'])->toBe(
                    ['second.scss'],
                );
        } finally {
            unlink($mapPath);
        }
    });
});
