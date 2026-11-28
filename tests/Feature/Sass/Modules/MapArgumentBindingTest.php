<?php

declare(strict_types=1);

use Bugo\SCSS\Compiler;
use Bugo\SCSS\CompilerOptions;
use Bugo\SCSS\Exceptions\BuiltinArgumentException;
use Bugo\SCSS\Exceptions\DuplicateArgumentException;
use Bugo\SCSS\Exceptions\MissingArgumentException;
use Bugo\SCSS\Exceptions\UnknownParameterException;
use Bugo\SCSS\Output\CustomOutputProfile;
use Bugo\SCSS\Output\OutputProfiles;
use Bugo\SCSS\Style;
use Tests\Support\MemoryLoader;

describe('Map mixed signatures and overload binding', function () {
    it('selects Map signatures and preserves compiler reuse', function (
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
        'map-signatures-get-empty' => [
            '@use "sass:meta"; @use "sass:map"; .a {v:meta.inspect(map.get());}',
            [],
            MissingArgumentException::class,
            'Missing argument $map.',
            'Missing argument $map.',
        ],
        'map-signatures-get-map-only' => [
            '@use "sass:meta"; @use "sass:map"; .a {v:meta.inspect(map.get((a:(b:2,c:3),x:4)));}',
            [],
            MissingArgumentException::class,
            'Missing argument $key.',
            'Missing argument $key.',
        ],
        'map-signatures-get-named-map-only' => [
            '@use "sass:meta"; @use "sass:map"; .a {v:meta.inspect(map.get($map:(a:(b:2,c:3),x:4)));}',
            [],
            MissingArgumentException::class,
            'Missing argument $key.',
            'Missing argument $key.',
        ],
        'map-signatures-get-key-only' => [
            '@use "sass:meta"; @use "sass:map"; .a {v:meta.inspect(map.get($key:a));}',
            [],
            MissingArgumentException::class,
            'Missing argument $map.',
            'Missing argument $map.',
        ],
        'map-signatures-get-named-map-key' => [
            '@use "sass:meta"; @use "sass:map"; .a {v:meta.inspect(map.get($map:(a:(b:2,c:3),x:4),$key:a));}',
            [],
            null,
            <<<'RESULT'
            .a {
              v: (b: 2, c: 3);
            }
            RESULT,
            '.a{v:(b:2,c:3)}',
        ],
        'map-signatures-get-map-key' => [
            '@use "sass:meta"; @use "sass:map"; .a {v:meta.inspect(map.get((a:(b:2,c:3),x:4),a));}',
            [],
            null,
            <<<'RESULT'
            .a {
              v: (b: 2, c: 3);
            }
            RESULT,
            '.a{v:(b:2,c:3)}',
        ],
        'map-signatures-get-path' => [
            '@use "sass:meta"; @use "sass:map"; .a {v:meta.inspect(map.get((a:(b:2,c:3),x:4),a,b));}',
            [],
            null,
            <<<'RESULT'
            .a {
              v: 2;
            }
            RESULT,
            '.a{v:2}',
        ],
        'map-signatures-get-named-key-path' => [
            '@use "sass:meta"; @use "sass:map"; .a {v:meta.inspect(map.get((a:(b:2,c:3),x:4),a,b,$key:x));}',
            [],
            DuplicateArgumentException::class,
            'Argument $key was passed both by position and by name.',
            'Argument $key was passed both by position and by name.',
        ],
        'map-signatures-get-named-map-path' => [
            '@use "sass:meta"; @use "sass:map"; .a {v:meta.inspect(map.get(a,b,$map:(a:(b:2,c:3),x:4)));}',
            [],
            DuplicateArgumentException::class,
            'Argument $map was passed both by position and by name.',
            'Argument $map was passed both by position and by name.',
        ],
        'map-signatures-get-keys-name' => [
            '@use "sass:meta"; @use "sass:map"; .a {v:meta.inspect(map.get((a:(b:2,c:3),x:4),$keys:(a,b)));}',
            [],
            MissingArgumentException::class,
            'Missing argument $key.',
            'Missing argument $key.',
        ],
        'map-signatures-get-unknown-only' => [
            '@use "sass:meta"; @use "sass:map"; .a {v:meta.inspect(map.get($extra:false));}',
            [],
            MissingArgumentException::class,
            'Missing argument $map.',
            'Missing argument $map.',
        ],
        'map-signatures-get-unknown-missing-key' => [
            '@use "sass:meta"; @use "sass:map"; .a {v:meta.inspect(map.get((a:(b:2,c:3),x:4),$extra:false));}',
            [],
            MissingArgumentException::class,
            'Missing argument $key.',
            'Missing argument $key.',
        ],
        'map-signatures-get-unknown-path' => [
            '@use "sass:meta"; @use "sass:map"; .a {v:meta.inspect(map.get((a:(b:2,c:3),x:4),a,b,$extra:false));}',
            [],
            UnknownParameterException::class,
            'No parameter named $extra.',
            'No parameter named $extra.',
        ],
        'map-signatures-get-named-unknown' => [
            '@use "sass:meta"; @use "sass:map"; .a {v:meta.inspect(map.get($map:(a:(b:2,c:3),x:4),$extra:false));}',
            [],
            MissingArgumentException::class,
            'Missing argument $key.',
            'Missing argument $key.',
        ],
        'map-signatures-get-bad-map-no-key' => [
            '@use "sass:meta"; @use "sass:map"; .a {v:meta.inspect(map.get(false));}',
            [],
            MissingArgumentException::class,
            'Missing argument $key.',
            'Missing argument $key.',
        ],
        'map-signatures-has-key-empty' => [
            '@use "sass:meta"; @use "sass:map"; .a {v:meta.inspect(map.has-key());}',
            [],
            MissingArgumentException::class,
            'Missing argument $map.',
            'Missing argument $map.',
        ],
        'map-signatures-has-key-map-only' => [
            '@use "sass:meta"; @use "sass:map"; .a {v:meta.inspect(map.has-key((a:(b:2,c:3),x:4)));}',
            [],
            MissingArgumentException::class,
            'Missing argument $key.',
            'Missing argument $key.',
        ],
        'map-signatures-has-key-named-map-only' => [
            '@use "sass:meta"; @use "sass:map"; .a {v:meta.inspect(map.has-key($map:(a:(b:2,c:3),x:4)));}',
            [],
            MissingArgumentException::class,
            'Missing argument $key.',
            'Missing argument $key.',
        ],
        'map-signatures-has-key-key-only' => [
            '@use "sass:meta"; @use "sass:map"; .a {v:meta.inspect(map.has-key($key:a));}',
            [],
            MissingArgumentException::class,
            'Missing argument $map.',
            'Missing argument $map.',
        ],
        'map-signatures-has-key-named-map-key' => [
            '@use "sass:meta"; @use "sass:map"; .a {v:meta.inspect(map.has-key($map:(a:(b:2,c:3),x:4),$key:a));}',
            [],
            null,
            <<<'RESULT'
            .a {
              v: true;
            }
            RESULT,
            '.a{v:true}',
        ],
        'map-signatures-has-key-map-key' => [
            '@use "sass:meta"; @use "sass:map"; .a {v:meta.inspect(map.has-key((a:(b:2,c:3),x:4),a));}',
            [],
            null,
            <<<'RESULT'
            .a {
              v: true;
            }
            RESULT,
            '.a{v:true}',
        ],
        'map-signatures-has-key-path' => [
            '@use "sass:meta"; @use "sass:map"; .a {v:meta.inspect(map.has-key((a:(b:2,c:3),x:4),a,b));}',
            [],
            null,
            <<<'RESULT'
            .a {
              v: true;
            }
            RESULT,
            '.a{v:true}',
        ],
        'map-signatures-has-key-named-key-path' => [
            '@use "sass:meta"; @use "sass:map"; .a {v:meta.inspect(map.has-key((a:(b:2,c:3),x:4),a,b,$key:x));}',
            [],
            DuplicateArgumentException::class,
            'Argument $key was passed both by position and by name.',
            'Argument $key was passed both by position and by name.',
        ],
        'map-signatures-has-key-named-map-path' => [
            '@use "sass:meta"; @use "sass:map"; .a {v:meta.inspect(map.has-key(a,b,$map:(a:(b:2,c:3),x:4)));}',
            [],
            DuplicateArgumentException::class,
            'Argument $map was passed both by position and by name.',
            'Argument $map was passed both by position and by name.',
        ],
        'map-signatures-has-key-keys-name' => [
            '@use "sass:meta"; @use "sass:map"; .a {v:meta.inspect(map.has-key((a:(b:2,c:3),x:4),$keys:(a,b)));}',
            [],
            MissingArgumentException::class,
            'Missing argument $key.',
            'Missing argument $key.',
        ],
        'map-signatures-has-key-unknown-only' => [
            '@use "sass:meta"; @use "sass:map"; .a {v:meta.inspect(map.has-key($extra:false));}',
            [],
            MissingArgumentException::class,
            'Missing argument $map.',
            'Missing argument $map.',
        ],
        'map-signatures-has-key-unknown-missing-key' => [
            '@use "sass:meta"; @use "sass:map"; .a {v:meta.inspect(map.has-key((a:(b:2,c:3),x:4),$extra:false));}',
            [],
            MissingArgumentException::class,
            'Missing argument $key.',
            'Missing argument $key.',
        ],
        'map-signatures-has-key-unknown-path' => [
            '@use "sass:meta"; @use "sass:map"; .a {v:meta.inspect(map.has-key((a:(b:2,c:3),x:4),a,b,$extra:false));}',
            [],
            UnknownParameterException::class,
            'No parameter named $extra.',
            'No parameter named $extra.',
        ],
        'map-signatures-has-key-named-unknown' => [
            '@use "sass:meta"; @use "sass:map"; .a {v:meta.inspect(map.has-key($map:(a:(b:2,c:3),x:4),$extra:false));}',
            [],
            MissingArgumentException::class,
            'Missing argument $key.',
            'Missing argument $key.',
        ],
        'map-signatures-has-key-bad-map-no-key' => [
            '@use "sass:meta"; @use "sass:map"; .a {v:meta.inspect(map.has-key(false));}',
            [],
            MissingArgumentException::class,
            'Missing argument $key.',
            'Missing argument $key.',
        ],
        'map-signatures-deep-remove-empty' => [
            '@use "sass:meta"; @use "sass:map"; .a {v:meta.inspect(map.deep-remove());}',
            [],
            MissingArgumentException::class,
            'Missing argument $map.',
            'Missing argument $map.',
        ],
        'map-signatures-deep-remove-map-only' => [
            '@use "sass:meta"; @use "sass:map"; .a {v:meta.inspect(map.deep-remove((a:(b:2,c:3),x:4)));}',
            [],
            MissingArgumentException::class,
            'Missing argument $key.',
            'Missing argument $key.',
        ],
        'map-signatures-deep-remove-named-map-only' => [
            '@use "sass:meta"; @use "sass:map"; .a {v:meta.inspect(map.deep-remove($map:(a:(b:2,c:3),x:4)));}',
            [],
            MissingArgumentException::class,
            'Missing argument $key.',
            'Missing argument $key.',
        ],
        'map-signatures-deep-remove-key-only' => [
            '@use "sass:meta"; @use "sass:map"; .a {v:meta.inspect(map.deep-remove($key:a));}',
            [],
            MissingArgumentException::class,
            'Missing argument $map.',
            'Missing argument $map.',
        ],
        'map-signatures-deep-remove-named-map-key' => [
            '@use "sass:meta"; @use "sass:map"; .a {v:meta.inspect(map.deep-remove($map:(a:(b:2,c:3),x:4),$key:a));}',
            [],
            null,
            <<<'RESULT'
            .a {
              v: (x: 4);
            }
            RESULT,
            '.a{v:(x:4)}',
        ],
        'map-signatures-deep-remove-map-key' => [
            '@use "sass:meta"; @use "sass:map"; .a {v:meta.inspect(map.deep-remove((a:(b:2,c:3),x:4),a));}',
            [],
            null,
            <<<'RESULT'
            .a {
              v: (x: 4);
            }
            RESULT,
            '.a{v:(x:4)}',
        ],
        'map-signatures-deep-remove-path' => [
            '@use "sass:meta"; @use "sass:map"; .a {v:meta.inspect(map.deep-remove((a:(b:2,c:3),x:4),a,b));}',
            [],
            null,
            <<<'RESULT'
            .a {
              v: (a: (c: 3), x: 4);
            }
            RESULT,
            '.a{v:(a:(c:3),x:4)}',
        ],
        'map-signatures-deep-remove-named-key-path' => [
            '@use "sass:meta"; @use "sass:map"; .a {v:meta.inspect(map.deep-remove((a:(b:2,c:3),x:4),a,b,$key:x));}',
            [],
            DuplicateArgumentException::class,
            'Argument $key was passed both by position and by name.',
            'Argument $key was passed both by position and by name.',
        ],
        'map-signatures-deep-remove-named-map-path' => [
            '@use "sass:meta"; @use "sass:map"; .a {v:meta.inspect(map.deep-remove(a,b,$map:(a:(b:2,c:3),x:4)));}',
            [],
            DuplicateArgumentException::class,
            'Argument $map was passed both by position and by name.',
            'Argument $map was passed both by position and by name.',
        ],
        'map-signatures-deep-remove-keys-name' => [
            '@use "sass:meta"; @use "sass:map"; .a {v:meta.inspect(map.deep-remove((a:(b:2,c:3),x:4),$keys:(a,b)));}',
            [],
            MissingArgumentException::class,
            'Missing argument $key.',
            'Missing argument $key.',
        ],
        'map-signatures-deep-remove-unknown-only' => [
            '@use "sass:meta"; @use "sass:map"; .a {v:meta.inspect(map.deep-remove($extra:false));}',
            [],
            MissingArgumentException::class,
            'Missing argument $map.',
            'Missing argument $map.',
        ],
        'map-signatures-deep-remove-unknown-missing-key' => [
            '@use "sass:meta"; @use "sass:map"; .a {v:meta.inspect(map.deep-remove((a:(b:2,c:3),x:4),$extra:false));}',
            [],
            MissingArgumentException::class,
            'Missing argument $key.',
            'Missing argument $key.',
        ],
        'map-signatures-deep-remove-unknown-path' => [
            '@use "sass:meta"; @use "sass:map"; .a {v:meta.inspect(map.deep-remove((a:(b:2,c:3),x:4),a,b,$extra:false));}',
            [],
            UnknownParameterException::class,
            'No parameter named $extra.',
            'No parameter named $extra.',
        ],
        'map-signatures-deep-remove-named-unknown' => [
            '@use "sass:meta"; @use "sass:map"; .a {v:meta.inspect(map.deep-remove($map:(a:(b:2,c:3),x:4),$extra:false));}',
            [],
            MissingArgumentException::class,
            'Missing argument $key.',
            'Missing argument $key.',
        ],
        'map-signatures-deep-remove-bad-map-no-key' => [
            '@use "sass:meta"; @use "sass:map"; .a {v:meta.inspect(map.deep-remove(false));}',
            [],
            MissingArgumentException::class,
            'Missing argument $key.',
            'Missing argument $key.',
        ],
        'map-signatures-remove-empty' => [
            '@use "sass:meta"; @use "sass:map"; .a {v:meta.inspect(map.remove());}',
            [],
            MissingArgumentException::class,
            'Missing argument $map.',
            'Missing argument $map.',
        ],
        'map-signatures-remove-map-only' => [
            '@use "sass:meta"; @use "sass:map"; .a {v:meta.inspect(map.remove((a:(b:2,c:3),x:4)));}',
            [],
            null,
            <<<'RESULT'
            .a {
              v: (a: (b: 2, c: 3), x: 4);
            }
            RESULT,
            '.a{v:(a:(b:2,c:3),x:4)}',
        ],
        'map-signatures-remove-named-map-only' => [
            '@use "sass:meta"; @use "sass:map"; .a {v:meta.inspect(map.remove($map:(a:(b:2,c:3),x:4)));}',
            [],
            null,
            <<<'RESULT'
            .a {
              v: (a: (b: 2, c: 3), x: 4);
            }
            RESULT,
            '.a{v:(a:(b:2,c:3),x:4)}',
        ],
        'map-signatures-remove-key-only' => [
            '@use "sass:meta"; @use "sass:map"; .a {v:meta.inspect(map.remove($key:a));}',
            [],
            MissingArgumentException::class,
            'Missing argument $map.',
            'Missing argument $map.',
        ],
        'map-signatures-remove-named-map-key' => [
            '@use "sass:meta"; @use "sass:map"; .a {v:meta.inspect(map.remove($map:(a:(b:2,c:3),x:4),$key:a));}',
            [],
            null,
            <<<'RESULT'
            .a {
              v: (x: 4);
            }
            RESULT,
            '.a{v:(x:4)}',
        ],
        'map-signatures-remove-map-key' => [
            '@use "sass:meta"; @use "sass:map"; .a {v:meta.inspect(map.remove((a:(b:2,c:3),x:4),a));}',
            [],
            null,
            <<<'RESULT'
            .a {
              v: (x: 4);
            }
            RESULT,
            '.a{v:(x:4)}',
        ],
        'map-signatures-remove-path' => [
            '@use "sass:meta"; @use "sass:map"; .a {v:meta.inspect(map.remove((a:(b:2,c:3),x:4),a,b));}',
            [],
            null,
            <<<'RESULT'
            .a {
              v: (x: 4);
            }
            RESULT,
            '.a{v:(x:4)}',
        ],
        'map-signatures-remove-named-key-path' => [
            '@use "sass:meta"; @use "sass:map"; .a {v:meta.inspect(map.remove((a:(b:2,c:3),x:4),a,b,$key:x));}',
            [],
            DuplicateArgumentException::class,
            'Argument $key was passed both by position and by name.',
            'Argument $key was passed both by position and by name.',
        ],
        'map-signatures-remove-named-map-path' => [
            '@use "sass:meta"; @use "sass:map"; .a {v:meta.inspect(map.remove(a,b,$map:(a:(b:2,c:3),x:4)));}',
            [],
            DuplicateArgumentException::class,
            'Argument $map was passed both by position and by name.',
            'Argument $map was passed both by position and by name.',
        ],
        'map-signatures-remove-keys-name' => [
            '@use "sass:meta"; @use "sass:map"; .a {v:meta.inspect(map.remove((a:(b:2,c:3),x:4),$keys:(a,b)));}',
            [],
            UnknownParameterException::class,
            'No parameter named $keys.',
            'No parameter named $keys.',
        ],
        'map-signatures-remove-unknown-only' => [
            '@use "sass:meta"; @use "sass:map"; .a {v:meta.inspect(map.remove($extra:false));}',
            [],
            MissingArgumentException::class,
            'Missing argument $map.',
            'Missing argument $map.',
        ],
        'map-signatures-remove-unknown-missing-key' => [
            '@use "sass:meta"; @use "sass:map"; .a {v:meta.inspect(map.remove((a:(b:2,c:3),x:4),$extra:false));}',
            [],
            UnknownParameterException::class,
            'No parameter named $extra.',
            'No parameter named $extra.',
        ],
        'map-signatures-remove-unknown-path' => [
            '@use "sass:meta"; @use "sass:map"; .a {v:meta.inspect(map.remove((a:(b:2,c:3),x:4),a,b,$extra:false));}',
            [],
            UnknownParameterException::class,
            'No parameter named $extra.',
            'No parameter named $extra.',
        ],
        'map-signatures-remove-named-unknown' => [
            '@use "sass:meta"; @use "sass:map"; .a {v:meta.inspect(map.remove($map:(a:(b:2,c:3),x:4),$extra:false));}',
            [],
            UnknownParameterException::class,
            'No parameter named $extra.',
            'No parameter named $extra.',
        ],
        'map-signatures-merge-empty' => [
            '@use "sass:meta"; @use "sass:map"; .a {v:meta.inspect(map.merge());}',
            [],
            MissingArgumentException::class,
            'Missing argument $map1.',
            'Missing argument $map1.',
        ],
        'map-signatures-merge-map-only' => [
            '@use "sass:meta"; @use "sass:map"; .a {v:meta.inspect(map.merge((a:(b:2,c:3),x:4)));}',
            [],
            BuiltinArgumentException::class,
            'Expected $args to contain a key.',
            'Expected $args to contain a key.',
        ],
        'map-signatures-merge-fixed' => [
            '@use "sass:meta"; @use "sass:map"; .a {v:meta.inspect(map.merge((a:(b:2,c:3),x:4),(d:5)));}',
            [],
            null,
            <<<'RESULT'
            .a {
              v: (a: (b: 2, c: 3), x: 4, d: 5);
            }
            RESULT,
            '.a{v:(a:(b:2,c:3),x:4,d:5)}',
        ],
        'map-signatures-merge-path' => [
            '@use "sass:meta"; @use "sass:map"; .a {v:meta.inspect(map.merge((a:(b:2,c:3),x:4),a,(d:5)));}',
            [],
            null,
            <<<'RESULT'
            .a {
              v: (a: (b: 2, c: 3, d: 5), x: 4);
            }
            RESULT,
            '.a{v:(a:(b:2,c:3,d:5),x:4)}',
        ],
        'map-signatures-merge-all-named' => [
            '@use "sass:meta"; @use "sass:map"; .a {v:meta.inspect(map.merge($map1:(a:(b:2,c:3),x:4),$map2:(d:5)));}',
            [],
            null,
            <<<'RESULT'
            .a {
              v: (a: (b: 2, c: 3), x: 4, d: 5);
            }
            RESULT,
            '.a{v:(a:(b:2,c:3),x:4,d:5)}',
        ],
        'map-signatures-merge-named-tail' => [
            '@use "sass:meta"; @use "sass:map"; .a {v:meta.inspect(map.merge((a:(b:2,c:3),x:4),$map2:(d:5)));}',
            [],
            null,
            <<<'RESULT'
            .a {
              v: (a: (b: 2, c: 3), x: 4, d: 5);
            }
            RESULT,
            '.a{v:(a:(b:2,c:3),x:4,d:5)}',
        ],
        'map-signatures-merge-named-tail-path' => [
            '@use "sass:meta"; @use "sass:map"; .a {v:meta.inspect(map.merge((a:(b:2,c:3),x:4),a,$map2:(d:5)));}',
            [],
            BuiltinArgumentException::class,
            'Expected $args to contain a map.',
            'Expected $args to contain a map.',
        ],
        'map-signatures-merge-named-first-path' => [
            '@use "sass:meta"; @use "sass:map"; .a {v:meta.inspect(map.merge(a,(d:5),$map1:(a:(b:2,c:3),x:4)));}',
            [],
            DuplicateArgumentException::class,
            'Argument $map1 was passed both by position and by name.',
            'Argument $map1 was passed both by position and by name.',
        ],
        'map-signatures-merge-rest-name' => [
            '@use "sass:meta"; @use "sass:map"; .a {v:meta.inspect(map.merge((a:(b:2,c:3),x:4),$args:(a,b)));}',
            [],
            BuiltinArgumentException::class,
            'Expected $args to contain a key.',
            'Expected $args to contain a key.',
        ],
        'map-signatures-merge-unknown-missing' => [
            '@use "sass:meta"; @use "sass:map"; .a {v:meta.inspect(map.merge((a:(b:2,c:3),x:4),$extra:false));}',
            [],
            BuiltinArgumentException::class,
            'Expected $args to contain a key.',
            'Expected $args to contain a key.',
        ],
        'map-signatures-merge-unknown-fixed' => [
            '@use "sass:meta"; @use "sass:map"; .a {v:meta.inspect(map.merge((a:(b:2,c:3),x:4),(d:5),$extra:false));}',
            [],
            BuiltinArgumentException::class,
            'Expected $args to contain a map.',
            'Expected $args to contain a map.',
        ],
        'map-signatures-merge-unknown-path' => [
            '@use "sass:meta"; @use "sass:map"; .a {v:meta.inspect(map.merge((a:(b:2,c:3),x:4),a,(d:5),$extra:false));}',
            [],
            UnknownParameterException::class,
            'No parameter named $extra.',
            'No parameter named $extra.',
        ],
        'map-signatures-merge-tail-only' => [
            '@use "sass:meta"; @use "sass:map"; .a {v:meta.inspect(map.merge($map2:(d:5)));}',
            [],
            MissingArgumentException::class,
            'Missing argument $map1.',
            'Missing argument $map1.',
        ],
        'map-signatures-merge-named-key-path' => [
            '@use "sass:meta"; @use "sass:map"; .a {v:meta.inspect(map.merge((a:(b:2,c:3),x:4),a,(d:5),$map2:(d:5)));}',
            [],
            UnknownParameterException::class,
            'No parameter named $map2.',
            'No parameter named $map2.',
        ],
        'map-signatures-merge-four-positionals' => [
            '@use "sass:meta"; @use "sass:map"; .a {v:meta.inspect(map.merge((a:(b:2,c:3),x:4),a,b,(d:5)));}',
            [],
            null,
            <<<'RESULT'
            .a {
              v: (a: (b: (d: 5), c: 3), x: 4);
            }
            RESULT,
            '.a{v:(a:(b:(d:5),c:3),x:4)}',
        ],
        'map-signatures-set-empty' => [
            '@use "sass:meta"; @use "sass:map"; .a {v:meta.inspect(map.set());}',
            [],
            MissingArgumentException::class,
            'Missing argument $map.',
            'Missing argument $map.',
        ],
        'map-signatures-set-map-only' => [
            '@use "sass:meta"; @use "sass:map"; .a {v:meta.inspect(map.set((a:(b:2,c:3),x:4)));}',
            [],
            BuiltinArgumentException::class,
            'Expected $args to contain a key.',
            'Expected $args to contain a key.',
        ],
        'map-signatures-set-second' => [
            '@use "sass:meta"; @use "sass:map"; .a {v:meta.inspect(map.set((a:(b:2,c:3),x:4),a));}',
            [],
            BuiltinArgumentException::class,
            'Expected $args to contain a value.',
            'Expected $args to contain a value.',
        ],
        'map-signatures-set-fixed' => [
            '@use "sass:meta"; @use "sass:map"; .a {v:meta.inspect(map.set((a:(b:2,c:3),x:4),a,5));}',
            [],
            null,
            <<<'RESULT'
            .a {
              v: (a: 5, x: 4);
            }
            RESULT,
            '.a{v:(a:5,x:4)}',
        ],
        'map-signatures-set-path' => [
            '@use "sass:meta"; @use "sass:map"; .a {v:meta.inspect(map.set((a:(b:2,c:3),x:4),a,b,5));}',
            [],
            null,
            <<<'RESULT'
            .a {
              v: (a: (b: 5, c: 3), x: 4);
            }
            RESULT,
            '.a{v:(a:(b:5,c:3),x:4)}',
        ],
        'map-signatures-set-all-named' => [
            '@use "sass:meta"; @use "sass:map"; .a {v:meta.inspect(map.set($map:(a:(b:2,c:3),x:4),$key:a,$value:5));}',
            [],
            null,
            <<<'RESULT'
            .a {
              v: (a: 5, x: 4);
            }
            RESULT,
            '.a{v:(a:5,x:4)}',
        ],
        'map-signatures-set-named-tail' => [
            '@use "sass:meta"; @use "sass:map"; .a {v:meta.inspect(map.set((a:(b:2,c:3),x:4),a,$value:5));}',
            [],
            null,
            <<<'RESULT'
            .a {
              v: (a: 5, x: 4);
            }
            RESULT,
            '.a{v:(a:5,x:4)}',
        ],
        'map-signatures-set-named-tail-path' => [
            '@use "sass:meta"; @use "sass:map"; .a {v:meta.inspect(map.set((a:(b:2,c:3),x:4),a,b,$value:5));}',
            [],
            UnknownParameterException::class,
            'No parameter named $value.',
            'No parameter named $value.',
        ],
        'map-signatures-set-named-first-path' => [
            '@use "sass:meta"; @use "sass:map"; .a {v:meta.inspect(map.set(a,b,5,$map:(a:(b:2,c:3),x:4)));}',
            [],
            DuplicateArgumentException::class,
            'Argument $map was passed both by position and by name.',
            'Argument $map was passed both by position and by name.',
        ],
        'map-signatures-set-rest-name' => [
            '@use "sass:meta"; @use "sass:map"; .a {v:meta.inspect(map.set((a:(b:2,c:3),x:4),$args:(a,b)));}',
            [],
            BuiltinArgumentException::class,
            'Expected $args to contain a key.',
            'Expected $args to contain a key.',
        ],
        'map-signatures-set-unknown-missing' => [
            '@use "sass:meta"; @use "sass:map"; .a {v:meta.inspect(map.set((a:(b:2,c:3),x:4),$extra:false));}',
            [],
            BuiltinArgumentException::class,
            'Expected $args to contain a key.',
            'Expected $args to contain a key.',
        ],
        'map-signatures-set-unknown-fixed' => [
            '@use "sass:meta"; @use "sass:map"; .a {v:meta.inspect(map.set((a:(b:2,c:3),x:4),a,5,$extra:false));}',
            [],
            UnknownParameterException::class,
            'No parameter named $extra.',
            'No parameter named $extra.',
        ],
        'map-signatures-set-unknown-path' => [
            '@use "sass:meta"; @use "sass:map"; .a {v:meta.inspect(map.set((a:(b:2,c:3),x:4),a,b,5,$extra:false));}',
            [],
            UnknownParameterException::class,
            'No parameter named $extra.',
            'No parameter named $extra.',
        ],
        'map-signatures-set-tail-only' => [
            '@use "sass:meta"; @use "sass:map"; .a {v:meta.inspect(map.set($value:5));}',
            [],
            MissingArgumentException::class,
            'Missing argument $map.',
            'Missing argument $map.',
        ],
        'map-signatures-set-named-key-path' => [
            '@use "sass:meta"; @use "sass:map"; .a {v:meta.inspect(map.set((a:(b:2,c:3),x:4),a,b,5,$key:x));}',
            [],
            UnknownParameterException::class,
            'No parameter named $key.',
            'No parameter named $key.',
        ],
        'map-signatures-set-four-positionals' => [
            '@use "sass:meta"; @use "sass:map"; .a {v:meta.inspect(map.set((a:(b:2,c:3),x:4),a,b,5));}',
            [],
            null,
            <<<'RESULT'
            .a {
              v: (a: (b: 5, c: 3), x: 4);
            }
            RESULT,
            '.a{v:(a:(b:5,c:3),x:4)}',
        ],
        'map-signatures-merge-named-head-only' => [
            '@use "sass:meta"; @use "sass:map"; .a {v:meta.inspect(map.merge($map1:(a:(b:2),x:4)));}',
            [],
            BuiltinArgumentException::class,
            'Expected $args to contain a key.',
            'Expected $args to contain a key.',
        ],
        'map-signatures-merge-known-name-duplicate' => [
            '@use "sass:meta"; @use "sass:map"; .a {v:meta.inspect(map.merge((a:(b:2),x:4),$map1:(a:(b:2),x:4)));}',
            [],
            DuplicateArgumentException::class,
            'Argument $map1 was passed both by position and by name.',
            'Argument $map1 was passed both by position and by name.',
        ],
        'map-signatures-merge-named-head-unknown' => [
            '@use "sass:meta"; @use "sass:map"; .a {v:meta.inspect(map.merge($map1:(a:(b:2),x:4),$extra:false));}',
            [],
            BuiltinArgumentException::class,
            'Expected $args to contain a key.',
            'Expected $args to contain a key.',
        ],
        'map-signatures-merge-short-unknown' => [
            '@use "sass:meta"; @use "sass:map"; .a {v:meta.inspect(map.merge((a:(b:2),x:4),a,$extra:false));}',
            [],
            BuiltinArgumentException::class,
            'Expected $args to contain a map.',
            'Expected $args to contain a map.',
        ],
        'map-signatures-merge-all-named-extra' => [
            '@use "sass:meta"; @use "sass:map"; .a {v:meta.inspect(map.merge($map1:(a:(b:2),x:4),$map2:(c:3),$extra:false));}',
            [],
            BuiltinArgumentException::class,
            'Expected $args to contain a key.',
            'Expected $args to contain a key.',
        ],
        'map-signatures-merge-three-named' => [
            '@use "sass:meta"; @use "sass:map"; .a {v:meta.inspect(map.merge($map1:(a:(b:2),x:4),$map2:(c:3),$unknown:false));}',
            [],
            BuiltinArgumentException::class,
            'Expected $args to contain a key.',
            'Expected $args to contain a key.',
        ],
        'map-signatures-merge-numeric-unknown' => [
            '@use "sass:meta"; @use "sass:map"; .a {v:meta.inspect(map.merge((a:(b:2),x:4),a,("1":false)...));}',
            [],
            BuiltinArgumentException::class,
            'Expected $args to contain a map.',
            'Expected $args to contain a map.',
        ],
        'map-signatures-set-named-head-only' => [
            '@use "sass:meta"; @use "sass:map"; .a {v:meta.inspect(map.set($map:(a:(b:2),x:4)));}',
            [],
            BuiltinArgumentException::class,
            'Expected $args to contain a key.',
            'Expected $args to contain a key.',
        ],
        'map-signatures-set-known-name-duplicate' => [
            '@use "sass:meta"; @use "sass:map"; .a {v:meta.inspect(map.set((a:(b:2),x:4),$map:(a:(b:2),x:4)));}',
            [],
            DuplicateArgumentException::class,
            'Argument $map was passed both by position and by name.',
            'Argument $map was passed both by position and by name.',
        ],
        'map-signatures-set-named-head-unknown' => [
            '@use "sass:meta"; @use "sass:map"; .a {v:meta.inspect(map.set($map:(a:(b:2),x:4),$extra:false));}',
            [],
            BuiltinArgumentException::class,
            'Expected $args to contain a key.',
            'Expected $args to contain a key.',
        ],
        'map-signatures-set-short-unknown' => [
            '@use "sass:meta"; @use "sass:map"; .a {v:meta.inspect(map.set((a:(b:2),x:4),a,$extra:false));}',
            [],
            BuiltinArgumentException::class,
            'Expected $args to contain a value.',
            'Expected $args to contain a value.',
        ],
        'map-signatures-set-all-named-extra' => [
            '@use "sass:meta"; @use "sass:map"; .a {v:meta.inspect(map.set($map:(a:(b:2),x:4),$key:a,$value:5,$extra:false));}',
            [],
            BuiltinArgumentException::class,
            'Expected $args to contain a key.',
            'Expected $args to contain a key.',
        ],
        'map-signatures-set-three-named' => [
            '@use "sass:meta"; @use "sass:map"; .a {v:meta.inspect(map.set($map:(a:(b:2),x:4),$key:a,$unknown:false));}',
            [],
            BuiltinArgumentException::class,
            'Expected $args to contain a key.',
            'Expected $args to contain a key.',
        ],
        'map-signatures-set-numeric-unknown' => [
            '@use "sass:meta"; @use "sass:map"; .a {v:meta.inspect(map.set((a:(b:2),x:4),a,("1":false)...));}',
            [],
            BuiltinArgumentException::class,
            'Expected $args to contain a value.',
            'Expected $args to contain a value.',
        ],
        'map-signatures-set-value-null' => [
            '@use "sass:meta"; @use "sass:map"; .a {v:meta.inspect(map.set((a:(b:2),x:4),$key:a,$value:null));}',
            [],
            null,
            <<<'RESULT'
            .a {
              v: (a: null, x: 4);
            }
            RESULT,
            '.a{v:(a:null,x:4)}',
        ],
        'map-signatures-set-path-named-null' => [
            '@use "sass:meta"; @use "sass:map"; .a {v:meta.inspect(map.set((a:(b:2),x:4),a,b,$value:null));}',
            [],
            UnknownParameterException::class,
            'No parameter named $value.',
            'No parameter named $value.',
        ],
        'map-signatures-set-value-false' => [
            '@use "sass:meta"; @use "sass:map"; .a {v:meta.inspect(map.set((a:(b:2),x:4),$key:a,$value:false));}',
            [],
            null,
            <<<'RESULT'
            .a {
              v: (a: false, x: 4);
            }
            RESULT,
            '.a{v:(a:false,x:4)}',
        ],
        'map-signatures-set-path-named-false' => [
            '@use "sass:meta"; @use "sass:map"; .a {v:meta.inspect(map.set((a:(b:2),x:4),a,b,$value:false));}',
            [],
            UnknownParameterException::class,
            'No parameter named $value.',
            'No parameter named $value.',
        ],
        'map-signatures-set-value-zero' => [
            '@use "sass:meta"; @use "sass:map"; .a {v:meta.inspect(map.set((a:(b:2),x:4),$key:a,$value:0));}',
            [],
            null,
            <<<'RESULT'
            .a {
              v: (a: 0, x: 4);
            }
            RESULT,
            '.a{v:(a:0,x:4)}',
        ],
        'map-signatures-set-path-named-zero' => [
            '@use "sass:meta"; @use "sass:map"; .a {v:meta.inspect(map.set((a:(b:2),x:4),a,b,$value:0));}',
            [],
            UnknownParameterException::class,
            'No parameter named $value.',
            'No parameter named $value.',
        ],
        'map-signatures-set-value-empty' => [
            '@use "sass:meta"; @use "sass:map"; .a {v:meta.inspect(map.set((a:(b:2),x:4),$key:a,$value:""));}',
            [],
            null,
            <<<'RESULT'
            .a {
              v: (a: "", x: 4);
            }
            RESULT,
            '.a{v:(a:"",x:4)}',
        ],
        'map-signatures-set-path-named-empty' => [
            '@use "sass:meta"; @use "sass:map"; .a {v:meta.inspect(map.set((a:(b:2),x:4),a,b,$value:""));}',
            [],
            UnknownParameterException::class,
            'No parameter named $value.',
            'No parameter named $value.',
        ],
        'map-signatures-saved-merge' => [
            '@use "sass:meta"; @use "sass:map"; $f:meta.get-function("merge",$module:map); .a {v:meta.call($f,(a:1),$extra:false);}',
            [],
            BuiltinArgumentException::class,
            'Expected $args to contain a key.',
            'Expected $args to contain a key.',
        ],
        'map-signatures-saved-set' => [
            '@use "sass:meta"; @use "sass:map"; $f:meta.get-function("set",$module:map); .a {v:meta.call($f,(a:1),b,c,$value:false);}',
            [],
            UnknownParameterException::class,
            'No parameter named $value.',
            'No parameter named $value.',
        ],
        'map-signatures-alias-merge' => [
            '@use "sass:map" as maps; .a {v:maps.merge((a:1),b,$map2:(c:3));}',
            [],
            BuiltinArgumentException::class,
            'Expected $args to contain a map.',
            'Expected $args to contain a map.',
        ],
        'map-signatures-forwarded-set' => [
            '@use "forwarded" as f; .a {v:f.m-set((a:1),b,c,$value:false);}',
            ['/forwarded.scss' => '@forward "sass:map" as m-*;'],
            UnknownParameterException::class,
            'No parameter named $value.',
            'No parameter named $value.',
        ],
        'map-signatures-spread-set' => [
            '@use "sass:meta"; @use "sass:map"; .a {v:meta.inspect(map.set(((a:1),b,2)...));}',
            [],
            null,
            <<<'RESULT'
            .a {
              v: (a: 1, b: 2);
            }
            RESULT,
            '.a{v:(a:1,b:2)}',
        ],
    ])->with([Style::EXPANDED, Style::COMPRESSED]);
});
