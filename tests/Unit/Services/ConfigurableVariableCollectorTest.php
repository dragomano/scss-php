<?php

declare(strict_types=1);

use Bugo\SCSS\LoadedFile;
use Bugo\SCSS\LoaderInterface;
use Bugo\SCSS\Nodes\ForwardNode;
use Bugo\SCSS\Nodes\ImportNode;
use Bugo\SCSS\Nodes\RootNode;
use Bugo\SCSS\Nodes\RuleNode;
use Bugo\SCSS\Nodes\StringNode;
use Bugo\SCSS\Nodes\UseNode;
use Bugo\SCSS\Nodes\VariableDeclarationNode;
use Bugo\SCSS\Parser;
use Bugo\SCSS\Services\CompilerFrontend;
use Bugo\SCSS\Services\ConfigurableVariableCollector;
use Tests\Support\MemoryLoader;

describe('Configurable variable collection', function () {
    beforeEach(function () {
        $this->frontend = new CompilerFrontend(new Parser());
    });

    it(
        'collects only top-level defaults without evaluating or changing their values',
        function () {
            $loader = mock(LoaderInterface::class);
            $loader->shouldNotReceive('load', 'addPath');

            $value  = new StringNode('unresolved($missing)');
            $first  = new VariableDeclarationNode(
                'line_height',
                $value,
                default: true,
            );
            $second = new VariableDeclarationNode(
                'line-height',
                new StringNode('second'),
                default: true,
            );

            $ast = new RootNode([
                $first,
                $second,
                new VariableDeclarationNode('fixed', $value),
                new RuleNode('.nested', [
                    new VariableDeclarationNode(
                        'nested',
                        $value,
                        default: true,
                    ),
                ]),
                new UseNode('unused'),
            ]);

            $collector = new ConfigurableVariableCollector($loader, $this->frontend);

            expect($collector->collect($ast))->toBe(['line-height' => true])
                ->and($collector->collect(new RootNode()))->toBe([])
                ->and($first->value)->toBe($value)
                ->and($second->name)->toBe('line-height');
        },
    );

    it(
        'collects forwarded defaults with normalized prefixes',
        function (?string $prefix, string $name) {
            $loader = new MemoryLoader(
                ['/_base.scss' => '$line_height: 2px !default; $fixed: 1px;'],
            );

            $collector = new ConfigurableVariableCollector($loader, $this->frontend);

            expect($collector->collect(new RootNode([new ForwardNode('base', $prefix)])))
                ->toBe([$name => true]);
        },
    )->with([
        'absent prefix'     => [null, 'line-height'],
        'empty prefix'      => ['', 'line-height'],
        'normalized prefix' => ['brand_', 'brand-line-height'],
    ]);

    it('combines nested forward and import declarations in source order', function () {
        $loader = new MemoryLoader([
            '/_middle.scss'        => '@forward "base" as inner-*; @import "legacy";',
            '/_base.scss'          => '$line_height: 2px !default;',
            '/_legacy.import.scss' => '$gap: 3px !default;',
            '/_legacy.scss'        => '$ordinary: 99px !default;',
        ]);

        $collector = new ConfigurableVariableCollector($loader, $this->frontend);
        $ast       = $this->frontend->parse(
            '$own: 1px !default; @forward "middle" as outer-*; @import "base";',
        )->ast;

        expect($collector->collect($ast))->toBe([
            'own'                     => true,
            'outer-inner-line-height' => true,
            'outer-gap'               => true,
            'line-height'             => true,
        ]);
    });

    it(
        'collects forward configuration defaults without prefixing or evaluating them',
        function () {
            $loader    = new MemoryLoader([]);
            $value     = new StringNode('unresolved($missing)');
            $collector = new ConfigurableVariableCollector($loader, $this->frontend);
            $node      = new ForwardNode(
                'missing',
                'brand-',
                configuration: [
                    'line_height' => ['value' => $value, 'default' => true],
                    'fixed'	   => ['value' => $value, 'default' => false],
                ],
            );

            expect($collector->collect(new RootNode([$node])))->toBe(['line-height' => true])
                ->and($node->configuration['line_height']['value'])->toBe($value);
        },
    );

    it(
        'loads forward and import targets with their distinct loader flags',
        function (bool $fromImport) {
            $loader = mock(LoaderInterface::class);
            $loader->shouldReceive('load')->once()->with('theme', $fromImport)
                ->andReturn(new LoadedFile('/modules/_theme.scss', '$gap: 1px !default;'));
            $loader->shouldNotReceive('addPath');

            $collector = new ConfigurableVariableCollector($loader, $this->frontend);
            $node      = $fromImport ? new ImportNode(['"theme"']) : new ForwardNode('theme');

            expect($collector->collect(new RootNode([$node])))->toBe(['gap' => true]);
        },
    )->with([false, true]);

    it('prefers the loaded directory when collecting relative dependencies', function () {
        $loader = new MemoryLoader([
            '/modules/_entry.scss' => '@forward "child";',
            '/modules/_child.scss' => '$gap: 1px !default;',
            '/_child.scss'         => '$other: 2px !default;',
        ]);

        $collector = new ConfigurableVariableCollector($loader, $this->frontend);

        expect($collector->collect(new RootNode([new ForwardNode('modules/entry')])))->toBe(
            ['gap' => true],
        );
    });

    it(
        'selects and normalizes the syntax of dependency files',
        function (string $path, string $source, array $expected) {
            $collector = new ConfigurableVariableCollector(
                new MemoryLoader([$path => $source]),
                $this->frontend,
            );

            expect($collector->collect(new RootNode([new ForwardNode($path)])))->toBe(
                $expected,
            );
        },
    )->with([
        'scss' => ['/_theme.scss', '$line_height: 2px !default;', ['line-height' => true]],
        'sass' => ['/_theme.sass', '$line_height: 2px !default' . "\n", ['line-height' => true]],
        'css'  => ['/theme.css', '.theme { width: 2px; }', []],
    ]);

    it('does not load css import targets', function () {
        $loader = mock(LoaderInterface::class);
        $loader->shouldNotReceive('load', 'addPath');

        $collector = new ConfigurableVariableCollector($loader, $this->frontend);
        $node      = new ImportNode([
            '"style.css"',
            'url("theme")',
            '"theme" screen',
            'https://example.test/theme',
        ]);

        expect($collector->collect(new RootNode([$node])))->toBe([]);
    });

    it(
        'keeps direct defaults when an optional dependency lookup fails',
        function (string $failure, bool $fromImport) {
            $loader = mock(LoaderInterface::class);
            $path   = $failure === 'syntax' ? '/modules/_theme.unknown' : '/modules/_theme.scss';

            if ($failure === 'path') {
                $loader->shouldReceive('addPath')->once()->with('/modules')
                    ->andThrow(new RuntimeException('path unavailable'));
                $loader->shouldNotReceive('load');
            } else {
                $loader->shouldReceive('addPath')->once()->with('/modules');
                $load = $loader->shouldReceive('load')->once()->with('theme', $fromImport);

                if ($failure === 'load') {
                    $load->andThrow(new RuntimeException('unavailable'));
                } else {
                    $source = $failure === 'parse' ? '$gap: (' : '$gap: 1px !default;';
                    $load->andReturn(new LoadedFile($path, $source));
                }
            }

            $collector = new ConfigurableVariableCollector($loader, $this->frontend);
            $node      = $fromImport ? new ImportNode(['"theme"']) : new ForwardNode('theme');
            $ast       = new RootNode([
                new VariableDeclarationNode(
                    'own',
                    new StringNode('value'),
                    default: true,
                ),
                $node,
            ]);

            expect($collector->collect($ast, '/modules'))->toBe(['own' => true]);
        },
    )->with(['load', 'path', 'syntax', 'parse'])->with([false, true]);

    it(
        'includes depth ten and excludes depth eleven in forward and import chains',
        function (bool $fromImport) {
            $files = [];

            for ($depth = 1; $depth <= 11; $depth++) {
                $next = $fromImport ? '@import' : '@forward';

                $files['/_level' . $depth . '.scss'] = '$level' . $depth . ': 1 !default;'
                    . ($depth < 11 ? $next . ' "level' . ($depth + 1) . '";' : '');
            }

            $collector = new ConfigurableVariableCollector(new MemoryLoader(
                $files,
            ), $this->frontend);
            $node      = $fromImport ? new ImportNode(['"level1"']) : new ForwardNode('level1');
            $names     = $collector->collect(new RootNode([$node]));

            expect($names)->toHaveCount(10)->toHaveKey('level10')->not->toHaveKey('level11');
        },
    )->with([false, true]);

    it('limits cycles without retaining collected declarations between calls', function () {
        $loader = mock(LoaderInterface::class);
        $loader->shouldReceive('load')->times(11)->with('cycle', false)
            ->andReturn(
                new LoadedFile('/modules/_cycle.scss', '$gap: 1px !default; @forward "cycle";'),
            );
        $loader->shouldReceive('addPath')->times(10)->with('/modules');

        $collector = new ConfigurableVariableCollector($loader, $this->frontend);

        expect($collector->collect(new RootNode([new ForwardNode('cycle')])))->toBe(
            ['gap' => true],
        )
            ->and($collector->collect(new RootNode()))->toBe([]);
    });
});
