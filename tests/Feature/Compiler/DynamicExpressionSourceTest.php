<?php

declare(strict_types=1);

use axy\sourcemap\SourceMap;
use Bugo\SCSS\Compiler;
use Bugo\SCSS\CompilerOptions;
use Bugo\SCSS\Exceptions\CompilationSyntaxException;
use Bugo\SCSS\Output\CustomOutputProfile;
use Bugo\SCSS\Output\OutputProfiles;
use Bugo\SCSS\Parser\Exceptions\SassSyntaxException;
use Bugo\SCSS\Style;
use Tests\Support\ArrayLogger;
use Tests\Support\MemoryLoader;

describe('Dynamic expression source locations', function () {
    it(
        'reports the location of an interpolated call inside each defining module without a source map',
        function () {
            $scss = "\n\n@mixin choice { .selected-#{if(true, yes, no)} { width: 1px; } }";
            $sass = "// intro\r\n@mixin choice\r\n\t.selected-#{if(true, yes, no)}\r\n\t\twidth: 1px\r\n";
            $loader = new MemoryLoader(
                ['/project/_other.scss' => $scss, '/project/_where.sass' => $sass],
                '/project',
            );
            $options = new CompilerOptions(verboseLogging: true);
            $logger = new ArrayLogger();
            $compiler = new Compiler(
                $options,
                $loader,
                logger: $logger,
            );

            $css = $compiler->compileString(
                '@use "other"; @use "where"; @include other.choice; @include where.choice;',
                sourceFile: '/project/entry.scss',
            );

            expect($css)->toContain('.selected-yes');
            expect($logger->records)->not->toBeEmpty();

            $contexts = [];

            foreach ($logger->records as $record) {
                expect($record['message'])->toContain('The Sass if() syntax is deprecated');
                $context = $record['context'];
                $contexts[$context['sourceFile']][] = [$context['line'], $context['column']];
            }

            expect($contexts)->toHaveKeys(['/project/_other.scss', '/project/_where.sass']);

            foreach ($contexts['/project/_other.scss'] as $location) {
                expect($location)->toBe([3, 29]);
            }

            foreach ($contexts['/project/_where.sass'] as $location) {
                expect($location)->toBe([3, 14]);
            }
        },
    );

    it(
        'rebases a syntax error in a nested interpolation to the loaded stylesheet',
        function () {
            $source = <<<'SCSS'

            @mixin error {
              .selected-#{ "choice-#{call($arg: 1, $arg: 2)}" } { width: 1px; }
            }
            SCSS;
            $loader = new MemoryLoader(['/project/_bad.scss' => $source], '/project');
            $compiler = new Compiler(loader: $loader);

            try {
                $compiler->compileString(
                    '@use "bad"; @include bad.error;',
                    sourceFile: '/project/entry.scss',
                );
                test()->fail('Expected a syntax error in a loaded Sass module.');
            } catch (CompilationSyntaxException $error) {
                $line = explode("\n", $source)[2];

                expect($error->getPrevious())->toBeInstanceOf(SassSyntaxException::class)
                    ->and($error->sourceFile)->toBe('/project/_bad.scss')
                    ->and($error->sourceLine)->toBe(3)
                    ->and($error->sourceColumn)->toBe((int) strrpos($line, '$arg') + 1);
            }
        },
    );

    it('locates repeated conditions and media operands independently', function () {
        $file = '/project/_ranges.scss';
        $condition = 'if(true, true, false)';
        $operand = 'if(true, 1px, 2px)';
        $source = "@if ($condition) /* gap */ and ($condition) { .condition { width: 1px; } }\n"
            . "@media (($operand) < width < ($operand)) { .range { width: 1px; } }\n"
            . "@supports (width: $operand + 1px) { .supports { width: 2px; } }";
        $logger = new ArrayLogger();
        $compiler = new Compiler(
            new CompilerOptions(verboseLogging: true),
            new MemoryLoader([$file => $source], '/project'),
            logger: $logger,
        );

        $css = $compiler->compileString('@use "ranges";');

        expect($css)->toContain('.condition')->toContain('.range')->toContain('.supports');
        $lines = explode("\n", $source);
        $locations = [];

        foreach ($logger->records as $record) {
            $context = $record['context'];
            expect($context['sourceFile'])->toBe($file);
            $locations[$context['line']][$context['column']] = true;
        }

        expect(array_keys($locations[1]))->toBe(
            [(int) strpos($lines[0], $condition) + 1, (int) strrpos($lines[0], $condition) + 1],
        )
            ->and(array_keys($locations[2]))->toBe(
                [(int) strpos($lines[1], $operand) + 1, (int) strrpos($lines[1], $operand) + 1],
            )
            ->and(array_keys($locations[3]))->toBe([(int) strpos($lines[2], $operand) + 1]);
    });

    it('locates a call in the content of a preserved comment', function () {
        $comment = '/*! result #{if(true, yes, no)} */';
        $logger = new ArrayLogger();
        $compiler = new Compiler(new CompilerOptions(verboseLogging: true), logger: $logger);

        expect(
            $compiler->compileString("\n" . $comment, sourceFile: 'comments.scss'),
        )->toContain(
            'result yes',
        );
        $context = $logger->records[0]['context'];

        expect([$context['sourceFile'], $context['line'], $context['column']])
            ->toBe(['comments.scss', 2, (int) strpos($comment, 'if(') + 1]);
    });

    it(
        'reports an ambiguous unary operator at its token in a reparsed Sass value',
        function () {
            $file = '/project/_unary.scss';
            $source = <<<'SCSS'
            @mixin unary {
              $a: 10px;
              $b: 5px;
              .result { margin: #{$a -$b}; }
            }
            SCSS;
            $logger = new ArrayLogger();
            $compiler = new Compiler(
                new CompilerOptions(verboseLogging: true),
                new MemoryLoader([$file => $source], '/project'),
                logger: $logger,
            );

            expect($compiler->compileString('@use "unary"; @include unary.unary;'))->toContain(
                'margin: 5px',
            );
            $line = explode("\n", $source)[3];
            $record = $logger->records[0];
            $context = $record['context'];

            expect($record['message'])->toContain('This expression will be parsed differently')
                ->and([$context['sourceFile'], $context['line'], $context['column']])
                ->toBe([$file, 4, (int) strpos($line, '-$b') + 1]);
        },
    );

    it(
        'maps a value parsed in a multiline Sass condition to the configuring module',
        function () {
            $mapFile = tempnam(sys_get_temp_dir(), 'dynamic-condition-');
            $theme = "\$label: 'fallback' !default; .theme { content: \$label; }";
            $module = "// intro\r\n@use 'sass:meta'\r\n@mixin load-theme\r\n\t@if meta.load('theme',\r\n\t\t\$with: (label: 'configured'))\r\n\t\t@include meta.css('theme')\r\n";
            $loader = new MemoryLoader(
                ['/project/_loader.sass' => $module, '/project/_theme.scss' => $theme],
                '/project',
            );
            $compiler = new Compiler(new CompilerOptions(
                style: Style::COMPRESSED,
                sourceMapFile: $mapFile,
                includeSources: true,
                profiles: new OutputProfiles(compressed: new CustomOutputProfile()),
            ), $loader);

            try {
                $css = $compiler->compileString(
                    '@use "loader"; @include loader.load-theme;',
                    sourceFile: '/project/entry.scss',
                );
                $data = json_decode(
                    (string) file_get_contents($mapFile),
                    true,
                    flags: JSON_THROW_ON_ERROR,
                );
                $map = new SourceMap($data);
                $rule = $map->getPosition(0, 0);
                $value = $map->getPosition(0, (int) strpos($css, '"configured"'));

                expect($css)->toStartWith('.theme{content:"configured"}')
                    ->and($data['sourcesContent'][1])->toBe($module)
                    ->and($rule->source->fileName)->toBe('/project/_theme.scss')
                    ->and([
                        $value->source->fileName,
                        $value->source->line,
                        $value->source->column,
                    ], )
                    ->toBe(['/project/_loader.sass', 4, 17]);
            } finally {
                unlink($mapFile);
            }
        },
    );
});
