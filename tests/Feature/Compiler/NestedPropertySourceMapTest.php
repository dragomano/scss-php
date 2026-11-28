<?php

declare(strict_types=1);

use axy\sourcemap\SourceMap;
use Bugo\SCSS\Compiler;
use Bugo\SCSS\CompilerOptions;
use Bugo\SCSS\Style;

use function count;
use function explode;
use function file_get_contents;
use function is_file;
use function json_decode;
use function rtrim;
use function strlen;
use function strpos;
use function sys_get_temp_dir;
use function uniqid;
use function unlink;

describe('Nested property source maps', function () {
    it(
        'maps flattened declarations to their emitted positions',
        function (string $source, array $tokens, Style $style) {
            $mapFile  = sys_get_temp_dir() . '/scss-nested-map-' . uniqid('', true) . '.map';
            $compiler = new Compiler(new CompilerOptions(
                style: $style,
                sourceMapFile: $mapFile,
            ));

            $findToken = static function (string $text, string $token): array {
                foreach (explode("\n", $text) as $line => $value) {
                    $column = strpos($value, $token);

                    if ($column !== false) {
                        return [$line, $column];
                    }
                }

                throw new LogicException('Token not found: ' . $token);
            };

            try {
                $css   = $compiler->compileString($source);
                $body  = explode("\n/*# sourceMappingURL=", $css)[0];
                $plain = (new Compiler(new CompilerOptions(style: $style)))->compileString(
                    $source,
                );
                $map   = new SourceMap(json_decode((string) file_get_contents($mapFile), true));

                expect(rtrim($body))->toBe(rtrim($plain));

                $lines       = explode("\n", $body);
                $sourceLines = explode("\n", $source);

                foreach ($map->find() as $position) {
                    expect($position->generated->line)->toBeGreaterThanOrEqual(0)
                        ->toBeLessThan(count($lines))
                        ->and($position->generated->column)->toBeGreaterThanOrEqual(0)
                        ->toBeLessThanOrEqual(strlen($lines[$position->generated->line]))
                        ->and($position->source->line)->toBeGreaterThanOrEqual(0)
                        ->toBeLessThan(count($sourceLines))
                        ->and($position->source->column)->toBeGreaterThanOrEqual(0)
                        ->toBeLessThanOrEqual(strlen($sourceLines[$position->source->line]));
                }

                foreach ($tokens as $generatedToken => $sourceToken) {
                    [$line, $column]             = $findToken($body, $generatedToken);
                    [$sourceLine, $sourceColumn] = $findToken($source, $sourceToken);

                    $position = $map->getPosition($line, $column);

                    expect($position)->not->toBeNull()
                        ->and($position->generated->line)->toBe($line)
                        ->and($position->generated->column)->toBe($column)
                        ->and($position->source->line)->toBe($sourceLine)
                        ->and($position->source->column)->toBe($sourceColumn);
                }
            } finally {
                if (is_file($mapFile)) {
                    unlink($mapFile);
                }
            }
        },
    )->with([
        'children' => [
            <<<'SCSS'
            .a {
              font: {
                weight: 600;
                family: serif;
              }
            }
            SCSS,
            ['font-weight:' => 'weight:', 'font-family:' => 'family:'],
        ],
        'base value' => [
            <<<'SCSS'
            .a {
              font: italic {
                family: serif;
              }
            }
            SCSS,
            ['font:' => 'font:', 'font-family:' => 'family:'],
        ],
        'recursive properties' => [
            <<<'SCSS'
            .a {
              font: {
                variant: {
                  weight: 600;
                }
                size: 12px;
              }
            }
            SCSS,
            ['font-variant-weight:' => 'weight:', 'font-size:' => 'size:'],
        ],
        'for body' => [
            <<<'SCSS'
            .a {
              font: {
                @for $i from 1 through 2 {
                  size-#{$i}: $i * 1px;
                }
                weight: 600;
              }
            }
            SCSS,
            ['font-size-1:' => 'size-#{$i}:', 'font-size-2:' => 'size-#{$i}:', 'font-weight:' => 'weight:'],
        ],
        'if body' => [
            <<<'SCSS'
            .a {
              font: {
                @if true {
                  weight: 600;
                }
                family: serif;
              }
            }
            SCSS,
            ['font-weight:' => 'weight:', 'font-family:' => 'family:'],
        ],
        'nested flow body' => [
            <<<'SCSS'
            .a {
              font: {
                @if true {
                  @if true { weight: 600; }
                }
                family: serif;
              }
            }
            SCSS,
            ['font-weight:' => 'weight:', 'font-family:' => 'family:'],
        ],
        'preceding declaration' => [
            <<<'SCSS'
            .a {
              display: block;
              font: {
                weight: 600;
              }
            }
            SCSS,
            ['display:' => 'display:', 'font-weight:' => 'weight:'],
        ],
        'included property block' => [
            <<<'SCSS'
            @mixin font {
              font: {
                weight: 600;
              }
            }
            .a {
              @include font;
            }
            SCSS,
            ['font-weight:' => 'weight:'],
        ],
        'comment' => [
            <<<'SCSS'
            .a {
              font: {
                weight: 600; /*! stable */
                family: serif;
              }
            }
            SCSS,
            ['font-weight:' => 'weight:', '/*! stable */' => '/*! stable */', 'font-family:' => 'family:'],
        ],
        'empty branches' => [
            <<<'SCSS'
            .a {
              font: {
                @for $i from 1 through 2 { empty: {} }
                @if false { ignored: 0; }
                empty: {}
                weight: 600;
              }
            }
            SCSS,
            ['font-weight:' => 'weight:'],
        ],
        'recursive base value' => [
            <<<'SCSS'
            .a {
              font: {
                variant: small-caps {
                  weight: 600;
                }
              }
            }
            SCSS,
            ['font-variant:' => 'variant:', 'font-variant-weight:' => 'weight:'],
        ],
        'included declarations' => [
            <<<'SCSS'
            @mixin weight { weight: 600; }
            .a {
              font: {
                @include weight;
                family: serif;
              }
            }
            SCSS,
            ['font-weight:' => 'weight:', 'font-family:' => 'family:'],
        ],
        'media wrapper' => [
            <<<'SCSS'
            @media screen {
              .a {
                font: {
                  weight: 600;
                }
              }
            }
            SCSS,
            ['font-weight:' => 'weight:'],
        ],
    ])->with([Style::EXPANDED, Style::COMPRESSED]);
});
