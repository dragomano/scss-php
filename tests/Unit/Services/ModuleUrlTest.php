<?php

declare(strict_types=1);

use Bugo\SCSS\Services\ModuleUrl;

describe('Module URLs', function () {
    it(
        'classifies imports without loading or evaluating modules',
        function (string $import, array $expected) {
            expect(ModuleUrl::classifyImport($import))->toBe($expected);
        },
    )->with([
        'empty input'                 => ['', ['type' => 'css', 'raw' => '']],
        'only whitespace'             => [" \t\n", ['type' => 'css', 'raw' => '']],
        'unterminated quote'          => ['"theme', ['type' => 'css', 'raw' => '"theme']],
        'empty quoted path'           => ['""', ['type' => 'sass', 'path' => '']],
        'unquoted media query'        => ['theme screen and (color)', ['type' => 'css', 'raw' => 'theme screen and (color)']],
        'unquoted css path'           => ['theme.css', ['type' => 'css', 'raw' => '"theme.css"']],
        'unquoted sass path'          => ['theme', ['type' => 'sass', 'path' => 'theme']],
        'trailing whitespace'         => ['theme ', ['type' => 'sass', 'path' => 'theme']],
        'raw https'                   => ['https://cdn.example.com/theme', ['type' => 'css', 'raw' => 'https://cdn.example.com/theme']],
        'raw http'                    => ['HTTP://cdn.example.com/theme', ['type' => 'css', 'raw' => 'HTTP://cdn.example.com/theme']],
        'url expression'              => ['URL("theme")', ['type' => 'css', 'raw' => 'URL("theme")']],
        'quoted sass path'            => ["'folder/theme.scss'", ['type' => 'sass', 'path' => 'folder/theme.scss']],
        'quoted media query'          => ["'theme' screen", ['type' => 'css', 'raw' => '"theme" screen']],
        'quoted css suffix'           => ["'theme.CSS'", ['type' => 'css', 'raw' => '"theme.CSS"']],
        'quoted http'                 => ['"http://cdn.example.com/theme"', ['type' => 'css', 'raw' => '"http://cdn.example.com/theme"']],
        'quoted https'                => ['"https://cdn.example.com/theme"', ['type' => 'css', 'raw' => '"https://cdn.example.com/theme"']],
        'protocol relative sass path' => ['"//theme"', ['type' => 'sass', 'path' => '//theme']],
    ]);

    it(
        'derives a namespace from both path separators and the first extension',
        function (string $path, string $namespace) {
            expect(ModuleUrl::deriveNamespace($path))->toBe($namespace);
        },
    )->with([
        ['theme', 'theme'],
        ['folder/_theme.scss', 'theme'],
        ['folder\\__theme.sass', 'theme'],
        ['folder/sub\\_theme.extra.scss', 'theme'],
        ['folder/_тема.scss', 'тема'],
        ['folder/', ''],
        ['', ''],
    ]);

    it(
        'identifies import-only Sass files using the shared loader rule',
        function (string $path, bool $expected) {
            expect(ModuleUrl::isImportOnly($path))->toBe($expected);
        },
    )->with([
        ['folder/_theme.import.scss', true],
        ['folder/_theme.IMPORT.SASS', true],
        ['folder/_theme.scss', false],
        ['folder/_theme.import.css', false],
        ['folder/_theme.import.scss.extra', false],
        ['', false],
    ]);
});
