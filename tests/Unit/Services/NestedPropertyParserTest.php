<?php

declare(strict_types=1);

use Bugo\SCSS\Services\NestedPropertyParser;

describe('NestedPropertyParser', function () {
    it(
        'parses a property block header with its optional base value',
        function (string $input, string $property, ?string $value) {
            expect(NestedPropertyParser::parse($input))->toBe(
                ['property' => $property, 'value' => $value],
            );
        },
    )->with([
        'simple pair'                     => ['color: red', 'color', 'red'],
        'surrounding whitespace'          => ['  display : flex  ', 'display', 'flex'],
        'first colon only'                => ['background: url(x:y)', 'background', 'url(x:y)'],
        'empty value'                     => ['font:', 'font', null],
        'space-only value'                => ['font:   ', 'font', null],
        'tab-only value'                  => ["font:\t", 'font', null],
        'newline-only value'              => ["font:\n", 'font', null],
        'trimmed control bytes'           => ["\0 font :\0\v ", 'font', null],
        'leading hyphen'                  => ['-foo: bar', '-foo', 'bar'],
        'multiple hyphens'                => ['---foo: bar', '---foo', 'bar'],
        'underscore'                      => ['_: bar', '_', 'bar'],
        'mixed name characters'           => ['-_A1-z: bar', '-_A1-z', 'bar'],
        'custom property name'            => ['--theme: red', '--theme', 'red'],
        'zero value'                      => ['foo: 0', 'foo', '0'],
        'whitespace after required space' => ["font: \t\n bold ", 'font', 'bold'],
        'colon inside quoted value'       => ['content: "a:b"', 'content', '"a:b"'],
        'unparsed expression'             => ['font: $size * 2', 'font', '$size * 2'],
        'unicode value'                   => ['font: шрифт', 'font', 'шрифт'],
    ]);

    it(
        'rejects ordinary selectors and unsupported property block headers',
        function (string $input) {
            expect(NestedPropertyParser::parse($input))->toBeNull();
        },
    )->with([
        'empty'                                          => [''],
        'whitespace only'                                => [" \t\n\r "],
        'no colon'                                       => ['no colon here'],
        'empty property'                                 => [': red'],
        'empty trimmed property'                         => ['  : red'],
        'hyphen only'                                    => ['-: bar'],
        'hyphens only'                                   => ['---: bar'],
        'leading digit'                                  => ['1foo: bar'],
        'digit after hyphens'                            => ['--1foo: bar'],
        'leading punctuation'                            => ['!foo: bar'],
        'trailing punctuation'                           => ['foo!: bar'],
        'space inside name'                              => ['foo bar: baz'],
        'class selector'                                 => ['.foo: hover'],
        'pseudo selector'                                => ['a:hover'],
        'missing separating space'                       => ['font:bold'],
        'zero without separating space'                  => ['foo:0'],
        'tab instead of separating space'                => ["font:\tbold"],
        'newline instead of separating space'            => ["font:\nbold"],
        'carriage return instead of separating space'    => ["font:\rbold"],
        'form feed instead of separating space'          => ["font:\fbold"],
        'non-breaking space instead of separating space' => ["font:\u{00A0}bold"],
        'unicode first character'                        => ['шрифт: bold'],
        'unicode later character'                        => ['fónt: bold'],
        'unicode after hyphen'                           => ['-шрифт: bold'],
        'high first byte'                                => ["\x80foo: bar"],
        'high later byte'                                => ["foo\xFF: bar"],
        'escaped name'                                   => ['f\\6f nt: bold'],
    ]);
});
