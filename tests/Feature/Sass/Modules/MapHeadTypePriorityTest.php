<?php

declare(strict_types=1);

use Bugo\SCSS\Compiler;
use Bugo\SCSS\CompilerOptions;
use Bugo\SCSS\Exceptions\BuiltinArgumentException;
use Bugo\SCSS\Exceptions\DuplicateArgumentException;
use Bugo\SCSS\Exceptions\InvalidArgumentTypeException;
use Bugo\SCSS\Exceptions\MissingArgumentException;
use Bugo\SCSS\Exceptions\UnknownParameterException;
use Bugo\SCSS\Output\CustomOutputProfile;
use Bugo\SCSS\Output\OutputProfiles;
use Bugo\SCSS\Style;
use Tests\Support\MemoryLoader;

describe('Map head type error priority', function () {
    it('validates Map heads in order and preserves compiler reuse', function (
        string $source,
        array $files,
        ?string $exception,
        string $expanded,
        string $compressed,
        Style $style,
    ) {
        $compiler = new Compiler(new CompilerOptions(
            style: $style,
            profiles: new OutputProfiles(compressed: new CustomOutputProfile()),
        ), loader: new MemoryLoader($files, '/'));
        $expected = $style === Style::EXPANDED ? $expanded : $compressed;

        if ($exception !== null) {
            expect(fn() => $compiler->compileString($source))->toThrow($exception, $expected);
            expect(
                $compiler->compileString(
                    '@use "sass:string"; .recovered { value:string.slice(abc,2); }',
                ),
            )
                ->toEqualCss(
                    $style === Style::EXPANDED ? ".recovered {\n  value: bc;\n}" : '.recovered{value:bc}',
                );

            return;
        }

        expect($compiler->compileString($source))->toEqualCss($expected);
    })->with([
        'map-head-types-merge-false-only' => [
            '@use "sass:meta"; @use "sass:map"; .a {v:meta.inspect(map.merge(false));}',
            [],
            InvalidArgumentTypeException::class,
            'map.merge expects map, got Bugo\\SCSS\\Nodes\\BooleanNode.',
            'map.merge expects map, got Bugo\\SCSS\\Nodes\\BooleanNode.',
        ],
        'map-head-types-merge-false-named-head' => [
            '@use "sass:meta"; @use "sass:map"; .a {v:meta.inspect(map.merge($map1:false));}',
            [],
            InvalidArgumentTypeException::class,
            'map.merge expects map, got Bugo\\SCSS\\Nodes\\BooleanNode.',
            'map.merge expects map, got Bugo\\SCSS\\Nodes\\BooleanNode.',
        ],
        'map-head-types-merge-false-unknown' => [
            '@use "sass:meta"; @use "sass:map"; .a {v:meta.inspect(map.merge(false,$extra:false));}',
            [],
            InvalidArgumentTypeException::class,
            'map.merge expects map, got Bugo\\SCSS\\Nodes\\BooleanNode.',
            'map.merge expects map, got Bugo\\SCSS\\Nodes\\BooleanNode.',
        ],
        'map-head-types-merge-false-key-unknown' => [
            '@use "sass:meta"; @use "sass:map"; .a {v:meta.inspect(map.merge(false,a,$extra:false));}',
            [],
            InvalidArgumentTypeException::class,
            'map.merge expects map, got Bugo\\SCSS\\Nodes\\BooleanNode.',
            'map.merge expects map, got Bugo\\SCSS\\Nodes\\BooleanNode.',
        ],
        'map-head-types-merge-false-tail' => [
            '@use "sass:meta"; @use "sass:map"; .a {v:meta.inspect(map.merge(false,a,(b:2)));}',
            [],
            InvalidArgumentTypeException::class,
            'map.merge expects map, got Bugo\\SCSS\\Nodes\\BooleanNode.',
            'map.merge expects map, got Bugo\\SCSS\\Nodes\\BooleanNode.',
        ],
        'map-head-types-merge-false-head-duplicate' => [
            '@use "sass:meta"; @use "sass:map"; .a {v:meta.inspect(map.merge(false,a,$map1:false));}',
            [],
            DuplicateArgumentException::class,
            'Argument $map1 was passed both by position and by name.',
            'Argument $map1 was passed both by position and by name.',
        ],
        'map-head-types-merge-null-only' => [
            '@use "sass:meta"; @use "sass:map"; .a {v:meta.inspect(map.merge(null));}',
            [],
            InvalidArgumentTypeException::class,
            'map.merge expects map, got Bugo\\SCSS\\Nodes\\NullNode.',
            'map.merge expects map, got Bugo\\SCSS\\Nodes\\NullNode.',
        ],
        'map-head-types-merge-null-named-head' => [
            '@use "sass:meta"; @use "sass:map"; .a {v:meta.inspect(map.merge($map1:null));}',
            [],
            InvalidArgumentTypeException::class,
            'map.merge expects map, got Bugo\\SCSS\\Nodes\\NullNode.',
            'map.merge expects map, got Bugo\\SCSS\\Nodes\\NullNode.',
        ],
        'map-head-types-merge-null-unknown' => [
            '@use "sass:meta"; @use "sass:map"; .a {v:meta.inspect(map.merge(null,$extra:false));}',
            [],
            InvalidArgumentTypeException::class,
            'map.merge expects map, got Bugo\\SCSS\\Nodes\\NullNode.',
            'map.merge expects map, got Bugo\\SCSS\\Nodes\\NullNode.',
        ],
        'map-head-types-merge-null-key-unknown' => [
            '@use "sass:meta"; @use "sass:map"; .a {v:meta.inspect(map.merge(null,a,$extra:false));}',
            [],
            InvalidArgumentTypeException::class,
            'map.merge expects map, got Bugo\\SCSS\\Nodes\\NullNode.',
            'map.merge expects map, got Bugo\\SCSS\\Nodes\\NullNode.',
        ],
        'map-head-types-merge-null-tail' => [
            '@use "sass:meta"; @use "sass:map"; .a {v:meta.inspect(map.merge(null,a,(b:2)));}',
            [],
            InvalidArgumentTypeException::class,
            'map.merge expects map, got Bugo\\SCSS\\Nodes\\NullNode.',
            'map.merge expects map, got Bugo\\SCSS\\Nodes\\NullNode.',
        ],
        'map-head-types-merge-null-head-duplicate' => [
            '@use "sass:meta"; @use "sass:map"; .a {v:meta.inspect(map.merge(null,a,$map1:null));}',
            [],
            DuplicateArgumentException::class,
            'Argument $map1 was passed both by position and by name.',
            'Argument $map1 was passed both by position and by name.',
        ],
        'map-head-types-merge-number-only' => [
            '@use "sass:meta"; @use "sass:map"; .a {v:meta.inspect(map.merge(0));}',
            [],
            InvalidArgumentTypeException::class,
            'map.merge expects map, got Bugo\\SCSS\\Nodes\\NumberNode.',
            'map.merge expects map, got Bugo\\SCSS\\Nodes\\NumberNode.',
        ],
        'map-head-types-merge-number-named-head' => [
            '@use "sass:meta"; @use "sass:map"; .a {v:meta.inspect(map.merge($map1:0));}',
            [],
            InvalidArgumentTypeException::class,
            'map.merge expects map, got Bugo\\SCSS\\Nodes\\NumberNode.',
            'map.merge expects map, got Bugo\\SCSS\\Nodes\\NumberNode.',
        ],
        'map-head-types-merge-number-unknown' => [
            '@use "sass:meta"; @use "sass:map"; .a {v:meta.inspect(map.merge(0,$extra:false));}',
            [],
            InvalidArgumentTypeException::class,
            'map.merge expects map, got Bugo\\SCSS\\Nodes\\NumberNode.',
            'map.merge expects map, got Bugo\\SCSS\\Nodes\\NumberNode.',
        ],
        'map-head-types-merge-number-key-unknown' => [
            '@use "sass:meta"; @use "sass:map"; .a {v:meta.inspect(map.merge(0,a,$extra:false));}',
            [],
            InvalidArgumentTypeException::class,
            'map.merge expects map, got Bugo\\SCSS\\Nodes\\NumberNode.',
            'map.merge expects map, got Bugo\\SCSS\\Nodes\\NumberNode.',
        ],
        'map-head-types-merge-number-tail' => [
            '@use "sass:meta"; @use "sass:map"; .a {v:meta.inspect(map.merge(0,a,(b:2)));}',
            [],
            InvalidArgumentTypeException::class,
            'map.merge expects map, got Bugo\\SCSS\\Nodes\\NumberNode.',
            'map.merge expects map, got Bugo\\SCSS\\Nodes\\NumberNode.',
        ],
        'map-head-types-merge-number-head-duplicate' => [
            '@use "sass:meta"; @use "sass:map"; .a {v:meta.inspect(map.merge(0,a,$map1:0));}',
            [],
            DuplicateArgumentException::class,
            'Argument $map1 was passed both by position and by name.',
            'Argument $map1 was passed both by position and by name.',
        ],
        'map-head-types-merge-string-only' => [
            '@use "sass:meta"; @use "sass:map"; .a {v:meta.inspect(map.merge("bad"));}',
            [],
            InvalidArgumentTypeException::class,
            'map.merge expects map, got Bugo\\SCSS\\Nodes\\StringNode.',
            'map.merge expects map, got Bugo\\SCSS\\Nodes\\StringNode.',
        ],
        'map-head-types-merge-string-named-head' => [
            '@use "sass:meta"; @use "sass:map"; .a {v:meta.inspect(map.merge($map1:"bad"));}',
            [],
            InvalidArgumentTypeException::class,
            'map.merge expects map, got Bugo\\SCSS\\Nodes\\StringNode.',
            'map.merge expects map, got Bugo\\SCSS\\Nodes\\StringNode.',
        ],
        'map-head-types-merge-string-unknown' => [
            '@use "sass:meta"; @use "sass:map"; .a {v:meta.inspect(map.merge("bad",$extra:false));}',
            [],
            InvalidArgumentTypeException::class,
            'map.merge expects map, got Bugo\\SCSS\\Nodes\\StringNode.',
            'map.merge expects map, got Bugo\\SCSS\\Nodes\\StringNode.',
        ],
        'map-head-types-merge-string-key-unknown' => [
            '@use "sass:meta"; @use "sass:map"; .a {v:meta.inspect(map.merge("bad",a,$extra:false));}',
            [],
            InvalidArgumentTypeException::class,
            'map.merge expects map, got Bugo\\SCSS\\Nodes\\StringNode.',
            'map.merge expects map, got Bugo\\SCSS\\Nodes\\StringNode.',
        ],
        'map-head-types-merge-string-tail' => [
            '@use "sass:meta"; @use "sass:map"; .a {v:meta.inspect(map.merge("bad",a,(b:2)));}',
            [],
            InvalidArgumentTypeException::class,
            'map.merge expects map, got Bugo\\SCSS\\Nodes\\StringNode.',
            'map.merge expects map, got Bugo\\SCSS\\Nodes\\StringNode.',
        ],
        'map-head-types-merge-string-head-duplicate' => [
            '@use "sass:meta"; @use "sass:map"; .a {v:meta.inspect(map.merge("bad",a,$map1:"bad"));}',
            [],
            DuplicateArgumentException::class,
            'Argument $map1 was passed both by position and by name.',
            'Argument $map1 was passed both by position and by name.',
        ],
        'map-head-types-merge-list-only' => [
            '@use "sass:meta"; @use "sass:map"; .a {v:meta.inspect(map.merge([a,b]));}',
            [],
            InvalidArgumentTypeException::class,
            'map.merge expects map, got Bugo\\SCSS\\Nodes\\ListNode.',
            'map.merge expects map, got Bugo\\SCSS\\Nodes\\ListNode.',
        ],
        'map-head-types-merge-list-named-head' => [
            '@use "sass:meta"; @use "sass:map"; .a {v:meta.inspect(map.merge($map1:[a,b]));}',
            [],
            InvalidArgumentTypeException::class,
            'map.merge expects map, got Bugo\\SCSS\\Nodes\\ListNode.',
            'map.merge expects map, got Bugo\\SCSS\\Nodes\\ListNode.',
        ],
        'map-head-types-merge-list-unknown' => [
            '@use "sass:meta"; @use "sass:map"; .a {v:meta.inspect(map.merge([a,b],$extra:false));}',
            [],
            InvalidArgumentTypeException::class,
            'map.merge expects map, got Bugo\\SCSS\\Nodes\\ListNode.',
            'map.merge expects map, got Bugo\\SCSS\\Nodes\\ListNode.',
        ],
        'map-head-types-merge-list-key-unknown' => [
            '@use "sass:meta"; @use "sass:map"; .a {v:meta.inspect(map.merge([a,b],a,$extra:false));}',
            [],
            InvalidArgumentTypeException::class,
            'map.merge expects map, got Bugo\\SCSS\\Nodes\\ListNode.',
            'map.merge expects map, got Bugo\\SCSS\\Nodes\\ListNode.',
        ],
        'map-head-types-merge-list-tail' => [
            '@use "sass:meta"; @use "sass:map"; .a {v:meta.inspect(map.merge([a,b],a,(b:2)));}',
            [],
            InvalidArgumentTypeException::class,
            'map.merge expects map, got Bugo\\SCSS\\Nodes\\ListNode.',
            'map.merge expects map, got Bugo\\SCSS\\Nodes\\ListNode.',
        ],
        'map-head-types-merge-list-head-duplicate' => [
            '@use "sass:meta"; @use "sass:map"; .a {v:meta.inspect(map.merge([a,b],a,$map1:[a,b]));}',
            [],
            DuplicateArgumentException::class,
            'Argument $map1 was passed both by position and by name.',
            'Argument $map1 was passed both by position and by name.',
        ],
        'map-head-types-merge-empty' => [
            '@use "sass:meta"; @use "sass:map"; .a {v:meta.inspect(map.merge());}',
            [],
            MissingArgumentException::class,
            'Missing argument $map1.',
            'Missing argument $map1.',
        ],
        'map-head-types-merge-missing-head' => [
            '@use "sass:meta"; @use "sass:map"; .a {v:meta.inspect(map.merge($extra:false));}',
            [],
            MissingArgumentException::class,
            'Missing argument $map1.',
            'Missing argument $map1.',
        ],
        'map-head-types-merge-valid-missing-tail' => [
            '@use "sass:meta"; @use "sass:map"; .a {v:meta.inspect(map.merge((a:1)));}',
            [],
            BuiltinArgumentException::class,
            'Expected $args to contain a key.',
            'Expected $args to contain a key.',
        ],
        'map-head-types-merge-valid-unknown' => [
            '@use "sass:meta"; @use "sass:map"; .a {v:meta.inspect(map.merge((a:1),$extra:false));}',
            [],
            BuiltinArgumentException::class,
            'Expected $args to contain a key.',
            'Expected $args to contain a key.',
        ],
        'map-head-types-merge-valid-all-named' => [
            '@use "sass:meta"; @use "sass:map"; .a {v:meta.inspect(map.merge($map1:(a:1),$map2:(b:2)));}',
            [],
            null,
            <<<'RESULT'
            .a {
              v: (a: 1, b: 2);
            }
            RESULT,
            '.a{v:(a:1,b:2)}',
        ],
        'map-head-types-merge-bad-second' => [
            '@use "sass:meta"; @use "sass:map"; .a {v:meta.inspect(map.merge((a:1),false,$extra:false));}',
            [],
            BuiltinArgumentException::class,
            'Expected $args to contain a map.',
            'Expected $args to contain a map.',
        ],
        'map-head-types-set-false-only' => [
            '@use "sass:meta"; @use "sass:map"; .a {v:meta.inspect(map.set(false));}',
            [],
            InvalidArgumentTypeException::class,
            'map.set expects map, got Bugo\\SCSS\\Nodes\\BooleanNode.',
            'map.set expects map, got Bugo\\SCSS\\Nodes\\BooleanNode.',
        ],
        'map-head-types-set-false-named-head' => [
            '@use "sass:meta"; @use "sass:map"; .a {v:meta.inspect(map.set($map:false));}',
            [],
            InvalidArgumentTypeException::class,
            'map.set expects map, got Bugo\\SCSS\\Nodes\\BooleanNode.',
            'map.set expects map, got Bugo\\SCSS\\Nodes\\BooleanNode.',
        ],
        'map-head-types-set-false-unknown' => [
            '@use "sass:meta"; @use "sass:map"; .a {v:meta.inspect(map.set(false,$extra:false));}',
            [],
            InvalidArgumentTypeException::class,
            'map.set expects map, got Bugo\\SCSS\\Nodes\\BooleanNode.',
            'map.set expects map, got Bugo\\SCSS\\Nodes\\BooleanNode.',
        ],
        'map-head-types-set-false-key-unknown' => [
            '@use "sass:meta"; @use "sass:map"; .a {v:meta.inspect(map.set(false,a,$extra:false));}',
            [],
            InvalidArgumentTypeException::class,
            'map.set expects map, got Bugo\\SCSS\\Nodes\\BooleanNode.',
            'map.set expects map, got Bugo\\SCSS\\Nodes\\BooleanNode.',
        ],
        'map-head-types-set-false-tail' => [
            '@use "sass:meta"; @use "sass:map"; .a {v:meta.inspect(map.set(false,a,false));}',
            [],
            InvalidArgumentTypeException::class,
            'map.set expects map, got Bugo\\SCSS\\Nodes\\BooleanNode.',
            'map.set expects map, got Bugo\\SCSS\\Nodes\\BooleanNode.',
        ],
        'map-head-types-set-false-head-duplicate' => [
            '@use "sass:meta"; @use "sass:map"; .a {v:meta.inspect(map.set(false,a,$map:false));}',
            [],
            DuplicateArgumentException::class,
            'Argument $map was passed both by position and by name.',
            'Argument $map was passed both by position and by name.',
        ],
        'map-head-types-set-null-only' => [
            '@use "sass:meta"; @use "sass:map"; .a {v:meta.inspect(map.set(null));}',
            [],
            InvalidArgumentTypeException::class,
            'map.set expects map, got Bugo\\SCSS\\Nodes\\NullNode.',
            'map.set expects map, got Bugo\\SCSS\\Nodes\\NullNode.',
        ],
        'map-head-types-set-null-named-head' => [
            '@use "sass:meta"; @use "sass:map"; .a {v:meta.inspect(map.set($map:null));}',
            [],
            InvalidArgumentTypeException::class,
            'map.set expects map, got Bugo\\SCSS\\Nodes\\NullNode.',
            'map.set expects map, got Bugo\\SCSS\\Nodes\\NullNode.',
        ],
        'map-head-types-set-null-unknown' => [
            '@use "sass:meta"; @use "sass:map"; .a {v:meta.inspect(map.set(null,$extra:false));}',
            [],
            InvalidArgumentTypeException::class,
            'map.set expects map, got Bugo\\SCSS\\Nodes\\NullNode.',
            'map.set expects map, got Bugo\\SCSS\\Nodes\\NullNode.',
        ],
        'map-head-types-set-null-key-unknown' => [
            '@use "sass:meta"; @use "sass:map"; .a {v:meta.inspect(map.set(null,a,$extra:false));}',
            [],
            InvalidArgumentTypeException::class,
            'map.set expects map, got Bugo\\SCSS\\Nodes\\NullNode.',
            'map.set expects map, got Bugo\\SCSS\\Nodes\\NullNode.',
        ],
        'map-head-types-set-null-tail' => [
            '@use "sass:meta"; @use "sass:map"; .a {v:meta.inspect(map.set(null,a,false));}',
            [],
            InvalidArgumentTypeException::class,
            'map.set expects map, got Bugo\\SCSS\\Nodes\\NullNode.',
            'map.set expects map, got Bugo\\SCSS\\Nodes\\NullNode.',
        ],
        'map-head-types-set-null-head-duplicate' => [
            '@use "sass:meta"; @use "sass:map"; .a {v:meta.inspect(map.set(null,a,$map:null));}',
            [],
            DuplicateArgumentException::class,
            'Argument $map was passed both by position and by name.',
            'Argument $map was passed both by position and by name.',
        ],
        'map-head-types-set-number-only' => [
            '@use "sass:meta"; @use "sass:map"; .a {v:meta.inspect(map.set(0));}',
            [],
            InvalidArgumentTypeException::class,
            'map.set expects map, got Bugo\\SCSS\\Nodes\\NumberNode.',
            'map.set expects map, got Bugo\\SCSS\\Nodes\\NumberNode.',
        ],
        'map-head-types-set-number-named-head' => [
            '@use "sass:meta"; @use "sass:map"; .a {v:meta.inspect(map.set($map:0));}',
            [],
            InvalidArgumentTypeException::class,
            'map.set expects map, got Bugo\\SCSS\\Nodes\\NumberNode.',
            'map.set expects map, got Bugo\\SCSS\\Nodes\\NumberNode.',
        ],
        'map-head-types-set-number-unknown' => [
            '@use "sass:meta"; @use "sass:map"; .a {v:meta.inspect(map.set(0,$extra:false));}',
            [],
            InvalidArgumentTypeException::class,
            'map.set expects map, got Bugo\\SCSS\\Nodes\\NumberNode.',
            'map.set expects map, got Bugo\\SCSS\\Nodes\\NumberNode.',
        ],
        'map-head-types-set-number-key-unknown' => [
            '@use "sass:meta"; @use "sass:map"; .a {v:meta.inspect(map.set(0,a,$extra:false));}',
            [],
            InvalidArgumentTypeException::class,
            'map.set expects map, got Bugo\\SCSS\\Nodes\\NumberNode.',
            'map.set expects map, got Bugo\\SCSS\\Nodes\\NumberNode.',
        ],
        'map-head-types-set-number-tail' => [
            '@use "sass:meta"; @use "sass:map"; .a {v:meta.inspect(map.set(0,a,false));}',
            [],
            InvalidArgumentTypeException::class,
            'map.set expects map, got Bugo\\SCSS\\Nodes\\NumberNode.',
            'map.set expects map, got Bugo\\SCSS\\Nodes\\NumberNode.',
        ],
        'map-head-types-set-number-head-duplicate' => [
            '@use "sass:meta"; @use "sass:map"; .a {v:meta.inspect(map.set(0,a,$map:0));}',
            [],
            DuplicateArgumentException::class,
            'Argument $map was passed both by position and by name.',
            'Argument $map was passed both by position and by name.',
        ],
        'map-head-types-set-string-only' => [
            '@use "sass:meta"; @use "sass:map"; .a {v:meta.inspect(map.set("bad"));}',
            [],
            InvalidArgumentTypeException::class,
            'map.set expects map, got Bugo\\SCSS\\Nodes\\StringNode.',
            'map.set expects map, got Bugo\\SCSS\\Nodes\\StringNode.',
        ],
        'map-head-types-set-string-named-head' => [
            '@use "sass:meta"; @use "sass:map"; .a {v:meta.inspect(map.set($map:"bad"));}',
            [],
            InvalidArgumentTypeException::class,
            'map.set expects map, got Bugo\\SCSS\\Nodes\\StringNode.',
            'map.set expects map, got Bugo\\SCSS\\Nodes\\StringNode.',
        ],
        'map-head-types-set-string-unknown' => [
            '@use "sass:meta"; @use "sass:map"; .a {v:meta.inspect(map.set("bad",$extra:false));}',
            [],
            InvalidArgumentTypeException::class,
            'map.set expects map, got Bugo\\SCSS\\Nodes\\StringNode.',
            'map.set expects map, got Bugo\\SCSS\\Nodes\\StringNode.',
        ],
        'map-head-types-set-string-key-unknown' => [
            '@use "sass:meta"; @use "sass:map"; .a {v:meta.inspect(map.set("bad",a,$extra:false));}',
            [],
            InvalidArgumentTypeException::class,
            'map.set expects map, got Bugo\\SCSS\\Nodes\\StringNode.',
            'map.set expects map, got Bugo\\SCSS\\Nodes\\StringNode.',
        ],
        'map-head-types-set-string-tail' => [
            '@use "sass:meta"; @use "sass:map"; .a {v:meta.inspect(map.set("bad",a,false));}',
            [],
            InvalidArgumentTypeException::class,
            'map.set expects map, got Bugo\\SCSS\\Nodes\\StringNode.',
            'map.set expects map, got Bugo\\SCSS\\Nodes\\StringNode.',
        ],
        'map-head-types-set-string-head-duplicate' => [
            '@use "sass:meta"; @use "sass:map"; .a {v:meta.inspect(map.set("bad",a,$map:"bad"));}',
            [],
            DuplicateArgumentException::class,
            'Argument $map was passed both by position and by name.',
            'Argument $map was passed both by position and by name.',
        ],
        'map-head-types-set-list-only' => [
            '@use "sass:meta"; @use "sass:map"; .a {v:meta.inspect(map.set([a,b]));}',
            [],
            InvalidArgumentTypeException::class,
            'map.set expects map, got Bugo\\SCSS\\Nodes\\ListNode.',
            'map.set expects map, got Bugo\\SCSS\\Nodes\\ListNode.',
        ],
        'map-head-types-set-list-named-head' => [
            '@use "sass:meta"; @use "sass:map"; .a {v:meta.inspect(map.set($map:[a,b]));}',
            [],
            InvalidArgumentTypeException::class,
            'map.set expects map, got Bugo\\SCSS\\Nodes\\ListNode.',
            'map.set expects map, got Bugo\\SCSS\\Nodes\\ListNode.',
        ],
        'map-head-types-set-list-unknown' => [
            '@use "sass:meta"; @use "sass:map"; .a {v:meta.inspect(map.set([a,b],$extra:false));}',
            [],
            InvalidArgumentTypeException::class,
            'map.set expects map, got Bugo\\SCSS\\Nodes\\ListNode.',
            'map.set expects map, got Bugo\\SCSS\\Nodes\\ListNode.',
        ],
        'map-head-types-set-list-key-unknown' => [
            '@use "sass:meta"; @use "sass:map"; .a {v:meta.inspect(map.set([a,b],a,$extra:false));}',
            [],
            InvalidArgumentTypeException::class,
            'map.set expects map, got Bugo\\SCSS\\Nodes\\ListNode.',
            'map.set expects map, got Bugo\\SCSS\\Nodes\\ListNode.',
        ],
        'map-head-types-set-list-tail' => [
            '@use "sass:meta"; @use "sass:map"; .a {v:meta.inspect(map.set([a,b],a,false));}',
            [],
            InvalidArgumentTypeException::class,
            'map.set expects map, got Bugo\\SCSS\\Nodes\\ListNode.',
            'map.set expects map, got Bugo\\SCSS\\Nodes\\ListNode.',
        ],
        'map-head-types-set-list-head-duplicate' => [
            '@use "sass:meta"; @use "sass:map"; .a {v:meta.inspect(map.set([a,b],a,$map:[a,b]));}',
            [],
            DuplicateArgumentException::class,
            'Argument $map was passed both by position and by name.',
            'Argument $map was passed both by position and by name.',
        ],
        'map-head-types-set-empty' => [
            '@use "sass:meta"; @use "sass:map"; .a {v:meta.inspect(map.set());}',
            [],
            MissingArgumentException::class,
            'Missing argument $map.',
            'Missing argument $map.',
        ],
        'map-head-types-set-missing-head' => [
            '@use "sass:meta"; @use "sass:map"; .a {v:meta.inspect(map.set($extra:false));}',
            [],
            MissingArgumentException::class,
            'Missing argument $map.',
            'Missing argument $map.',
        ],
        'map-head-types-set-valid-missing-tail' => [
            '@use "sass:meta"; @use "sass:map"; .a {v:meta.inspect(map.set((a:1)));}',
            [],
            BuiltinArgumentException::class,
            'Expected $args to contain a key.',
            'Expected $args to contain a key.',
        ],
        'map-head-types-set-valid-unknown' => [
            '@use "sass:meta"; @use "sass:map"; .a {v:meta.inspect(map.set((a:1),$extra:false));}',
            [],
            BuiltinArgumentException::class,
            'Expected $args to contain a key.',
            'Expected $args to contain a key.',
        ],
        'map-head-types-set-valid-all-named' => [
            '@use "sass:meta"; @use "sass:map"; .a {v:meta.inspect(map.set($map:(a:1),$key:b,$value:false));}',
            [],
            null,
            <<<'RESULT'
            .a {
              v: (a: 1, b: false);
            }
            RESULT,
            '.a{v:(a:1,b:false)}',
        ],
        'map-head-types-set-bad-second' => [
            '@use "sass:meta"; @use "sass:map"; .a {v:meta.inspect(map.set((a:1),a,false,$extra:false));}',
            [],
            UnknownParameterException::class,
            'No parameter named $extra.',
            'No parameter named $extra.',
        ],
        'map-head-types-saved' => [
            '@use "sass:meta"; @use "sass:map"; $f:meta.get-function("merge",$module:map); .a {v:meta.call($f,false,$extra:false);}',
            [],
            InvalidArgumentTypeException::class,
            'map.merge expects map, got Bugo\\SCSS\\Nodes\\BooleanNode.',
            'map.merge expects map, got Bugo\\SCSS\\Nodes\\BooleanNode.',
        ],
        'map-head-types-alias' => [
            '@use "sass:map" as maps; .a {v:maps.set(false,a,b,$value:false);}',
            [],
            InvalidArgumentTypeException::class,
            'maps.set expects map, got Bugo\\SCSS\\Nodes\\BooleanNode.',
            'maps.set expects map, got Bugo\\SCSS\\Nodes\\BooleanNode.',
        ],
        'map-head-types-forwarded' => [
            '@use "forwarded" as f; .a {v:f.m-merge(false,$extra:false);}',
            ['/forwarded.scss' => '@forward "sass:map" as m-*;'],
            InvalidArgumentTypeException::class,
            'map.merge expects map, got Bugo\\SCSS\\Nodes\\BooleanNode.',
            'map.merge expects map, got Bugo\\SCSS\\Nodes\\BooleanNode.',
        ],
        'map-head-types-nested-valid' => [
            '@use "sass:meta"; @use "sass:map"; .a {v:meta.inspect(map.set((),a,b,false)); m:meta.inspect(map.merge((a:(b:2)),a,(c:3)));}',
            [],
            null,
            <<<'RESULT'
            .a {
              v: (a: (b: false));
              m: (a: (b: 2, c: 3));
            }
            RESULT,
            '.a{v:(a:(b:false));m:(a:(b:2,c:3))}',
        ],
    ])->with([Style::EXPANDED, Style::COMPRESSED]);
});
