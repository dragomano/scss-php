<?php

declare(strict_types=1);

use Bugo\SCSS\Compiler;
use Bugo\SCSS\CompilerOptions;
use Bugo\SCSS\Exceptions\BuiltinArgumentException;
use Bugo\SCSS\Exceptions\DuplicateArgumentException;
use Bugo\SCSS\Exceptions\InvalidArgumentTypeException;
use Bugo\SCSS\Exceptions\MissingArgumentException;
use Bugo\SCSS\Exceptions\TooManyArgumentsException;
use Bugo\SCSS\Exceptions\UnknownParameterException;
use Bugo\SCSS\Output\CustomOutputProfile;
use Bugo\SCSS\Output\OutputProfiles;
use Bugo\SCSS\Style;
use Tests\Support\MemoryLoader;

describe('Map type validation', function () {
    it('preserves Map validation order and compiler reuse', function (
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
        'map-type-get-false-only' => [
            '@use "sass:map"; @use "sass:meta"; .a {v:meta.inspect(map.get(false));}',
            [],
            MissingArgumentException::class,
            'Missing argument $key.',
            'Missing argument $key.',
        ],
        'map-type-get-false-unknown' => [
            '@use "sass:map"; @use "sass:meta"; .a {v:meta.inspect(map.get(false,a,$extra:false));}',
            [],
            InvalidArgumentTypeException::class,
            'map.get expects map, got Bugo\\SCSS\\Nodes\\BooleanNode.',
            'map.get expects map, got Bugo\\SCSS\\Nodes\\BooleanNode.',
        ],
        'map-type-get-false-duplicate' => [
            '@use "sass:map"; @use "sass:meta"; .a {v:meta.inspect(map.get(false,a,$map:false));}',
            [],
            DuplicateArgumentException::class,
            'Argument $map was passed both by position and by name.',
            'Argument $map was passed both by position and by name.',
        ],
        'map-type-get-valid' => [
            '@use "sass:map"; @use "sass:meta"; .a {v:meta.inspect(map.get((a:1),a));}',
            [],
            null,
            <<<'RESULT'
            .a {
              v: 1;
            }
            RESULT,
            '.a{v:1}',
        ],
        'map-type-get-valid-unknown' => [
            '@use "sass:map"; @use "sass:meta"; .a {v:meta.inspect(map.get((a:1),a,$extra:false));}',
            [],
            UnknownParameterException::class,
            'No parameter named $extra.',
            'No parameter named $extra.',
        ],
        'map-type-get-missing-head' => [
            '@use "sass:map"; @use "sass:meta"; .a {v:meta.inspect(map.get($extra:false));}',
            [],
            MissingArgumentException::class,
            'Missing argument $map.',
            'Missing argument $map.',
        ],
        'map-type-has-key-false-only' => [
            '@use "sass:map"; @use "sass:meta"; .a {v:meta.inspect(map.has-key(false));}',
            [],
            MissingArgumentException::class,
            'Missing argument $key.',
            'Missing argument $key.',
        ],
        'map-type-has-key-false-unknown' => [
            '@use "sass:map"; @use "sass:meta"; .a {v:meta.inspect(map.has-key(false,a,$extra:false));}',
            [],
            InvalidArgumentTypeException::class,
            'map.has-key expects map, got Bugo\\SCSS\\Nodes\\BooleanNode.',
            'map.has-key expects map, got Bugo\\SCSS\\Nodes\\BooleanNode.',
        ],
        'map-type-has-key-false-duplicate' => [
            '@use "sass:map"; @use "sass:meta"; .a {v:meta.inspect(map.has-key(false,a,$map:false));}',
            [],
            DuplicateArgumentException::class,
            'Argument $map was passed both by position and by name.',
            'Argument $map was passed both by position and by name.',
        ],
        'map-type-has-key-valid' => [
            '@use "sass:map"; @use "sass:meta"; .a {v:meta.inspect(map.has-key((a:1),a));}',
            [],
            null,
            <<<'RESULT'
            .a {
              v: true;
            }
            RESULT,
            '.a{v:true}',
        ],
        'map-type-has-key-valid-unknown' => [
            '@use "sass:map"; @use "sass:meta"; .a {v:meta.inspect(map.has-key((a:1),a,$extra:false));}',
            [],
            UnknownParameterException::class,
            'No parameter named $extra.',
            'No parameter named $extra.',
        ],
        'map-type-has-key-missing-head' => [
            '@use "sass:map"; @use "sass:meta"; .a {v:meta.inspect(map.has-key($extra:false));}',
            [],
            MissingArgumentException::class,
            'Missing argument $map.',
            'Missing argument $map.',
        ],
        'map-type-deep-remove-false-only' => [
            '@use "sass:map"; @use "sass:meta"; .a {v:meta.inspect(map.deep-remove(false));}',
            [],
            MissingArgumentException::class,
            'Missing argument $key.',
            'Missing argument $key.',
        ],
        'map-type-deep-remove-false-unknown' => [
            '@use "sass:map"; @use "sass:meta"; .a {v:meta.inspect(map.deep-remove(false,a,$extra:false));}',
            [],
            InvalidArgumentTypeException::class,
            'map.deep-remove expects map, got Bugo\\SCSS\\Nodes\\BooleanNode.',
            'map.deep-remove expects map, got Bugo\\SCSS\\Nodes\\BooleanNode.',
        ],
        'map-type-deep-remove-false-duplicate' => [
            '@use "sass:map"; @use "sass:meta"; .a {v:meta.inspect(map.deep-remove(false,a,$map:false));}',
            [],
            DuplicateArgumentException::class,
            'Argument $map was passed both by position and by name.',
            'Argument $map was passed both by position and by name.',
        ],
        'map-type-deep-remove-valid' => [
            '@use "sass:map"; @use "sass:meta"; .a {v:meta.inspect(map.deep-remove((a:1),a));}',
            [],
            null,
            <<<'RESULT'
            .a {
              v: ();
            }
            RESULT,
            '.a{v:()}',
        ],
        'map-type-deep-remove-valid-unknown' => [
            '@use "sass:map"; @use "sass:meta"; .a {v:meta.inspect(map.deep-remove((a:1),a,$extra:false));}',
            [],
            UnknownParameterException::class,
            'No parameter named $extra.',
            'No parameter named $extra.',
        ],
        'map-type-deep-remove-missing-head' => [
            '@use "sass:map"; @use "sass:meta"; .a {v:meta.inspect(map.deep-remove($extra:false));}',
            [],
            MissingArgumentException::class,
            'Missing argument $map.',
            'Missing argument $map.',
        ],
        'map-type-remove-false-only' => [
            '@use "sass:map"; @use "sass:meta"; .a {v:meta.inspect(map.remove(false));}',
            [],
            InvalidArgumentTypeException::class,
            'map.remove expects map, got Bugo\\SCSS\\Nodes\\BooleanNode.',
            'map.remove expects map, got Bugo\\SCSS\\Nodes\\BooleanNode.',
        ],
        'map-type-remove-false-unknown' => [
            '@use "sass:map"; @use "sass:meta"; .a {v:meta.inspect(map.remove(false,a,$extra:false));}',
            [],
            InvalidArgumentTypeException::class,
            'map.remove expects map, got Bugo\\SCSS\\Nodes\\BooleanNode.',
            'map.remove expects map, got Bugo\\SCSS\\Nodes\\BooleanNode.',
        ],
        'map-type-remove-false-duplicate' => [
            '@use "sass:map"; @use "sass:meta"; .a {v:meta.inspect(map.remove(false,a,$map:false));}',
            [],
            DuplicateArgumentException::class,
            'Argument $map was passed both by position and by name.',
            'Argument $map was passed both by position and by name.',
        ],
        'map-type-remove-valid' => [
            '@use "sass:map"; @use "sass:meta"; .a {v:meta.inspect(map.remove((a:1),a));}',
            [],
            null,
            <<<'RESULT'
            .a {
              v: ();
            }
            RESULT,
            '.a{v:()}',
        ],
        'map-type-remove-valid-unknown' => [
            '@use "sass:map"; @use "sass:meta"; .a {v:meta.inspect(map.remove((a:1),a,$extra:false));}',
            [],
            UnknownParameterException::class,
            'No parameter named $extra.',
            'No parameter named $extra.',
        ],
        'map-type-remove-missing-head' => [
            '@use "sass:map"; @use "sass:meta"; .a {v:meta.inspect(map.remove($extra:false));}',
            [],
            MissingArgumentException::class,
            'Missing argument $map.',
            'Missing argument $map.',
        ],
        'map-type-keys-false-only' => [
            '@use "sass:map"; @use "sass:meta"; .a {v:meta.inspect(map.keys(false));}',
            [],
            InvalidArgumentTypeException::class,
            'map.keys expects map, got Bugo\\SCSS\\Nodes\\BooleanNode.',
            'map.keys expects map, got Bugo\\SCSS\\Nodes\\BooleanNode.',
        ],
        'map-type-keys-false-unknown' => [
            '@use "sass:map"; @use "sass:meta"; .a {v:meta.inspect(map.keys(false,$extra:false));}',
            [],
            UnknownParameterException::class,
            'No parameter named $extra.',
            'No parameter named $extra.',
        ],
        'map-type-keys-false-duplicate' => [
            '@use "sass:map"; @use "sass:meta"; .a {v:meta.inspect(map.keys(false,$map:false));}',
            [],
            DuplicateArgumentException::class,
            'Argument $map was passed both by position and by name.',
            'Argument $map was passed both by position and by name.',
        ],
        'map-type-keys-valid' => [
            '@use "sass:map"; @use "sass:meta"; .a {v:meta.inspect(map.keys((a:1)));}',
            [],
            null,
            <<<'RESULT'
            .a {
              v: (a,);
            }
            RESULT,
            '.a{v:(a,)}',
        ],
        'map-type-keys-valid-unknown' => [
            '@use "sass:map"; @use "sass:meta"; .a {v:meta.inspect(map.keys((a:1),$extra:false));}',
            [],
            UnknownParameterException::class,
            'No parameter named $extra.',
            'No parameter named $extra.',
        ],
        'map-type-keys-missing-head' => [
            '@use "sass:map"; @use "sass:meta"; .a {v:meta.inspect(map.keys($extra:false));}',
            [],
            MissingArgumentException::class,
            'Missing argument $map.',
            'Missing argument $map.',
        ],
        'map-type-values-false-only' => [
            '@use "sass:map"; @use "sass:meta"; .a {v:meta.inspect(map.values(false));}',
            [],
            InvalidArgumentTypeException::class,
            'map.values expects map, got Bugo\\SCSS\\Nodes\\BooleanNode.',
            'map.values expects map, got Bugo\\SCSS\\Nodes\\BooleanNode.',
        ],
        'map-type-values-false-unknown' => [
            '@use "sass:map"; @use "sass:meta"; .a {v:meta.inspect(map.values(false,$extra:false));}',
            [],
            UnknownParameterException::class,
            'No parameter named $extra.',
            'No parameter named $extra.',
        ],
        'map-type-values-false-duplicate' => [
            '@use "sass:map"; @use "sass:meta"; .a {v:meta.inspect(map.values(false,$map:false));}',
            [],
            DuplicateArgumentException::class,
            'Argument $map was passed both by position and by name.',
            'Argument $map was passed both by position and by name.',
        ],
        'map-type-values-valid' => [
            '@use "sass:map"; @use "sass:meta"; .a {v:meta.inspect(map.values((a:1)));}',
            [],
            null,
            <<<'RESULT'
            .a {
              v: (1,);
            }
            RESULT,
            '.a{v:(1,)}',
        ],
        'map-type-values-valid-unknown' => [
            '@use "sass:map"; @use "sass:meta"; .a {v:meta.inspect(map.values((a:1),$extra:false));}',
            [],
            UnknownParameterException::class,
            'No parameter named $extra.',
            'No parameter named $extra.',
        ],
        'map-type-values-missing-head' => [
            '@use "sass:map"; @use "sass:meta"; .a {v:meta.inspect(map.values($extra:false));}',
            [],
            MissingArgumentException::class,
            'Missing argument $map.',
            'Missing argument $map.',
        ],
        'map-type-deep-merge-false-only' => [
            '@use "sass:map"; @use "sass:meta"; .a {v:meta.inspect(map.deep-merge(false));}',
            [],
            MissingArgumentException::class,
            'Missing argument $map2.',
            'Missing argument $map2.',
        ],
        'map-type-deep-merge-false-unknown' => [
            '@use "sass:map"; @use "sass:meta"; .a {v:meta.inspect(map.deep-merge(false,(b:2),$extra:false));}',
            [],
            UnknownParameterException::class,
            'No parameter named $extra.',
            'No parameter named $extra.',
        ],
        'map-type-deep-merge-false-duplicate' => [
            '@use "sass:map"; @use "sass:meta"; .a {v:meta.inspect(map.deep-merge(false,(b:2),$map1:false));}',
            [],
            DuplicateArgumentException::class,
            'Argument $map1 was passed both by position and by name.',
            'Argument $map1 was passed both by position and by name.',
        ],
        'map-type-deep-merge-valid' => [
            '@use "sass:map"; @use "sass:meta"; .a {v:meta.inspect(map.deep-merge((a:1),(b:2)));}',
            [],
            null,
            <<<'RESULT'
            .a {
              v: (a: 1, b: 2);
            }
            RESULT,
            '.a{v:(a:1,b:2)}',
        ],
        'map-type-deep-merge-valid-unknown' => [
            '@use "sass:map"; @use "sass:meta"; .a {v:meta.inspect(map.deep-merge((a:1),(b:2),$extra:false));}',
            [],
            UnknownParameterException::class,
            'No parameter named $extra.',
            'No parameter named $extra.',
        ],
        'map-type-deep-merge-missing-head' => [
            '@use "sass:map"; @use "sass:meta"; .a {v:meta.inspect(map.deep-merge($extra:false));}',
            [],
            MissingArgumentException::class,
            'Missing argument $map1.',
            'Missing argument $map1.',
        ],
        'map-type-merge-false-only' => [
            '@use "sass:map"; @use "sass:meta"; .a {v:meta.inspect(map.merge(false));}',
            [],
            InvalidArgumentTypeException::class,
            'map.merge expects map, got Bugo\\SCSS\\Nodes\\BooleanNode.',
            'map.merge expects map, got Bugo\\SCSS\\Nodes\\BooleanNode.',
        ],
        'map-type-merge-false-unknown' => [
            '@use "sass:map"; @use "sass:meta"; .a {v:meta.inspect(map.merge(false,(b:2),$extra:false));}',
            [],
            InvalidArgumentTypeException::class,
            'map.merge expects map, got Bugo\\SCSS\\Nodes\\BooleanNode.',
            'map.merge expects map, got Bugo\\SCSS\\Nodes\\BooleanNode.',
        ],
        'map-type-merge-false-duplicate' => [
            '@use "sass:map"; @use "sass:meta"; .a {v:meta.inspect(map.merge(false,(b:2),$map1:false));}',
            [],
            DuplicateArgumentException::class,
            'Argument $map1 was passed both by position and by name.',
            'Argument $map1 was passed both by position and by name.',
        ],
        'map-type-merge-valid' => [
            '@use "sass:map"; @use "sass:meta"; .a {v:meta.inspect(map.merge((a:1),(b:2)));}',
            [],
            null,
            <<<'RESULT'
            .a {
              v: (a: 1, b: 2);
            }
            RESULT,
            '.a{v:(a:1,b:2)}',
        ],
        'map-type-merge-valid-unknown' => [
            '@use "sass:map"; @use "sass:meta"; .a {v:meta.inspect(map.merge((a:1),(b:2),$extra:false));}',
            [],
            BuiltinArgumentException::class,
            'Expected $args to contain a map.',
            'Expected $args to contain a map.',
        ],
        'map-type-merge-missing-head' => [
            '@use "sass:map"; @use "sass:meta"; .a {v:meta.inspect(map.merge($extra:false));}',
            [],
            MissingArgumentException::class,
            'Missing argument $map1.',
            'Missing argument $map1.',
        ],
        'map-type-set-false-only' => [
            '@use "sass:map"; @use "sass:meta"; .a {v:meta.inspect(map.set(false));}',
            [],
            InvalidArgumentTypeException::class,
            'map.set expects map, got Bugo\\SCSS\\Nodes\\BooleanNode.',
            'map.set expects map, got Bugo\\SCSS\\Nodes\\BooleanNode.',
        ],
        'map-type-set-false-unknown' => [
            '@use "sass:map"; @use "sass:meta"; .a {v:meta.inspect(map.set(false,a,false,$extra:false));}',
            [],
            InvalidArgumentTypeException::class,
            'map.set expects map, got Bugo\\SCSS\\Nodes\\BooleanNode.',
            'map.set expects map, got Bugo\\SCSS\\Nodes\\BooleanNode.',
        ],
        'map-type-set-false-duplicate' => [
            '@use "sass:map"; @use "sass:meta"; .a {v:meta.inspect(map.set(false,a,false,$map:false));}',
            [],
            DuplicateArgumentException::class,
            'Argument $map was passed both by position and by name.',
            'Argument $map was passed both by position and by name.',
        ],
        'map-type-set-valid' => [
            '@use "sass:map"; @use "sass:meta"; .a {v:meta.inspect(map.set((a:1),a,false));}',
            [],
            null,
            <<<'RESULT'
            .a {
              v: (a: false);
            }
            RESULT,
            '.a{v:(a:false)}',
        ],
        'map-type-set-valid-unknown' => [
            '@use "sass:map"; @use "sass:meta"; .a {v:meta.inspect(map.set((a:1),a,false,$extra:false));}',
            [],
            UnknownParameterException::class,
            'No parameter named $extra.',
            'No parameter named $extra.',
        ],
        'map-type-set-missing-head' => [
            '@use "sass:map"; @use "sass:meta"; .a {v:meta.inspect(map.set($extra:false));}',
            [],
            MissingArgumentException::class,
            'Missing argument $map.',
            'Missing argument $map.',
        ],
        'map-type-merge-second-false-short' => [
            '@use "sass:map"; @use "sass:meta"; .a {v:meta.inspect(map.merge((a:1),false));}',
            [],
            InvalidArgumentTypeException::class,
            'map.merge expects map, got Bugo\\SCSS\\Nodes\\BooleanNode.',
            'map.merge expects map, got Bugo\\SCSS\\Nodes\\BooleanNode.',
        ],
        'map-type-merge-second-false-unknown' => [
            '@use "sass:map"; @use "sass:meta"; .a {v:meta.inspect(map.merge((a:1),false,$extra:false));}',
            [],
            BuiltinArgumentException::class,
            'Expected $args to contain a map.',
            'Expected $args to contain a map.',
        ],
        'map-type-merge-second-false-nested' => [
            '@use "sass:map"; @use "sass:meta"; .a {v:meta.inspect(map.merge((a:(b:2)),a,false));}',
            [],
            InvalidArgumentTypeException::class,
            'map.merge expects map, got Bugo\\SCSS\\Nodes\\BooleanNode.',
            'map.merge expects map, got Bugo\\SCSS\\Nodes\\BooleanNode.',
        ],
        'map-type-merge-second-false-nested-unknown' => [
            '@use "sass:map"; @use "sass:meta"; .a {v:meta.inspect(map.merge((a:(b:2)),a,false,$extra:false));}',
            [],
            InvalidArgumentTypeException::class,
            'map.merge expects map, got Bugo\\SCSS\\Nodes\\BooleanNode.',
            'map.merge expects map, got Bugo\\SCSS\\Nodes\\BooleanNode.',
        ],
        'map-type-merge-second-false-both-bad' => [
            '@use "sass:map"; @use "sass:meta"; .a {v:meta.inspect(map.merge(false,false,$extra:false));}',
            [],
            InvalidArgumentTypeException::class,
            'map.merge expects map, got Bugo\\SCSS\\Nodes\\BooleanNode.',
            'map.merge expects map, got Bugo\\SCSS\\Nodes\\BooleanNode.',
        ],
        'map-type-merge-second-null-short' => [
            '@use "sass:map"; @use "sass:meta"; .a {v:meta.inspect(map.merge((a:1),null));}',
            [],
            InvalidArgumentTypeException::class,
            'map.merge expects map, got Bugo\\SCSS\\Nodes\\NullNode.',
            'map.merge expects map, got Bugo\\SCSS\\Nodes\\NullNode.',
        ],
        'map-type-merge-second-null-unknown' => [
            '@use "sass:map"; @use "sass:meta"; .a {v:meta.inspect(map.merge((a:1),null,$extra:false));}',
            [],
            BuiltinArgumentException::class,
            'Expected $args to contain a map.',
            'Expected $args to contain a map.',
        ],
        'map-type-merge-second-null-nested' => [
            '@use "sass:map"; @use "sass:meta"; .a {v:meta.inspect(map.merge((a:(b:2)),a,null));}',
            [],
            InvalidArgumentTypeException::class,
            'map.merge expects map, got Bugo\\SCSS\\Nodes\\NullNode.',
            'map.merge expects map, got Bugo\\SCSS\\Nodes\\NullNode.',
        ],
        'map-type-merge-second-null-nested-unknown' => [
            '@use "sass:map"; @use "sass:meta"; .a {v:meta.inspect(map.merge((a:(b:2)),a,null,$extra:false));}',
            [],
            InvalidArgumentTypeException::class,
            'map.merge expects map, got Bugo\\SCSS\\Nodes\\NullNode.',
            'map.merge expects map, got Bugo\\SCSS\\Nodes\\NullNode.',
        ],
        'map-type-merge-second-null-both-bad' => [
            '@use "sass:map"; @use "sass:meta"; .a {v:meta.inspect(map.merge(false,null,$extra:false));}',
            [],
            InvalidArgumentTypeException::class,
            'map.merge expects map, got Bugo\\SCSS\\Nodes\\BooleanNode.',
            'map.merge expects map, got Bugo\\SCSS\\Nodes\\BooleanNode.',
        ],
        'map-type-merge-second-string-short' => [
            '@use "sass:map"; @use "sass:meta"; .a {v:meta.inspect(map.merge((a:1),"bad"));}',
            [],
            InvalidArgumentTypeException::class,
            'map.merge expects map, got Bugo\\SCSS\\Nodes\\StringNode.',
            'map.merge expects map, got Bugo\\SCSS\\Nodes\\StringNode.',
        ],
        'map-type-merge-second-string-unknown' => [
            '@use "sass:map"; @use "sass:meta"; .a {v:meta.inspect(map.merge((a:1),"bad",$extra:false));}',
            [],
            BuiltinArgumentException::class,
            'Expected $args to contain a map.',
            'Expected $args to contain a map.',
        ],
        'map-type-merge-second-string-nested' => [
            '@use "sass:map"; @use "sass:meta"; .a {v:meta.inspect(map.merge((a:(b:2)),a,"bad"));}',
            [],
            InvalidArgumentTypeException::class,
            'map.merge expects map, got Bugo\\SCSS\\Nodes\\StringNode.',
            'map.merge expects map, got Bugo\\SCSS\\Nodes\\StringNode.',
        ],
        'map-type-merge-second-string-nested-unknown' => [
            '@use "sass:map"; @use "sass:meta"; .a {v:meta.inspect(map.merge((a:(b:2)),a,"bad",$extra:false));}',
            [],
            InvalidArgumentTypeException::class,
            'map.merge expects map, got Bugo\\SCSS\\Nodes\\StringNode.',
            'map.merge expects map, got Bugo\\SCSS\\Nodes\\StringNode.',
        ],
        'map-type-merge-second-string-both-bad' => [
            '@use "sass:map"; @use "sass:meta"; .a {v:meta.inspect(map.merge(false,"bad",$extra:false));}',
            [],
            InvalidArgumentTypeException::class,
            'map.merge expects map, got Bugo\\SCSS\\Nodes\\BooleanNode.',
            'map.merge expects map, got Bugo\\SCSS\\Nodes\\BooleanNode.',
        ],
        'map-type-deep-merge-second-false-short' => [
            '@use "sass:map"; @use "sass:meta"; .a {v:meta.inspect(map.deep-merge((a:1),false));}',
            [],
            InvalidArgumentTypeException::class,
            'map.deep-merge expects map, got Bugo\\SCSS\\Nodes\\BooleanNode.',
            'map.deep-merge expects map, got Bugo\\SCSS\\Nodes\\BooleanNode.',
        ],
        'map-type-deep-merge-second-false-unknown' => [
            '@use "sass:map"; @use "sass:meta"; .a {v:meta.inspect(map.deep-merge((a:1),false,$extra:false));}',
            [],
            UnknownParameterException::class,
            'No parameter named $extra.',
            'No parameter named $extra.',
        ],
        'map-type-deep-merge-second-false-nested' => [
            '@use "sass:map"; @use "sass:meta"; .a {v:meta.inspect(map.deep-merge((a:(b:2)),a,false));}',
            [],
            TooManyArgumentsException::class,
            'Only 2 arguments allowed, but 3 were passed.',
            'Only 2 arguments allowed, but 3 were passed.',
        ],
        'map-type-deep-merge-second-false-nested-unknown' => [
            '@use "sass:map"; @use "sass:meta"; .a {v:meta.inspect(map.deep-merge((a:(b:2)),a,false,$extra:false));}',
            [],
            TooManyArgumentsException::class,
            'Only 2 positional arguments allowed, but 3 were passed.',
            'Only 2 positional arguments allowed, but 3 were passed.',
        ],
        'map-type-deep-merge-second-false-both-bad' => [
            '@use "sass:map"; @use "sass:meta"; .a {v:meta.inspect(map.deep-merge(false,false,$extra:false));}',
            [],
            UnknownParameterException::class,
            'No parameter named $extra.',
            'No parameter named $extra.',
        ],
        'map-type-deep-merge-second-null-short' => [
            '@use "sass:map"; @use "sass:meta"; .a {v:meta.inspect(map.deep-merge((a:1),null));}',
            [],
            InvalidArgumentTypeException::class,
            'map.deep-merge expects map, got Bugo\\SCSS\\Nodes\\NullNode.',
            'map.deep-merge expects map, got Bugo\\SCSS\\Nodes\\NullNode.',
        ],
        'map-type-deep-merge-second-null-unknown' => [
            '@use "sass:map"; @use "sass:meta"; .a {v:meta.inspect(map.deep-merge((a:1),null,$extra:false));}',
            [],
            UnknownParameterException::class,
            'No parameter named $extra.',
            'No parameter named $extra.',
        ],
        'map-type-deep-merge-second-null-nested' => [
            '@use "sass:map"; @use "sass:meta"; .a {v:meta.inspect(map.deep-merge((a:(b:2)),a,null));}',
            [],
            TooManyArgumentsException::class,
            'Only 2 arguments allowed, but 3 were passed.',
            'Only 2 arguments allowed, but 3 were passed.',
        ],
        'map-type-deep-merge-second-null-nested-unknown' => [
            '@use "sass:map"; @use "sass:meta"; .a {v:meta.inspect(map.deep-merge((a:(b:2)),a,null,$extra:false));}',
            [],
            TooManyArgumentsException::class,
            'Only 2 positional arguments allowed, but 3 were passed.',
            'Only 2 positional arguments allowed, but 3 were passed.',
        ],
        'map-type-deep-merge-second-null-both-bad' => [
            '@use "sass:map"; @use "sass:meta"; .a {v:meta.inspect(map.deep-merge(false,null,$extra:false));}',
            [],
            UnknownParameterException::class,
            'No parameter named $extra.',
            'No parameter named $extra.',
        ],
        'map-type-deep-merge-second-string-short' => [
            '@use "sass:map"; @use "sass:meta"; .a {v:meta.inspect(map.deep-merge((a:1),"bad"));}',
            [],
            InvalidArgumentTypeException::class,
            'map.deep-merge expects map, got Bugo\\SCSS\\Nodes\\StringNode.',
            'map.deep-merge expects map, got Bugo\\SCSS\\Nodes\\StringNode.',
        ],
        'map-type-deep-merge-second-string-unknown' => [
            '@use "sass:map"; @use "sass:meta"; .a {v:meta.inspect(map.deep-merge((a:1),"bad",$extra:false));}',
            [],
            UnknownParameterException::class,
            'No parameter named $extra.',
            'No parameter named $extra.',
        ],
        'map-type-deep-merge-second-string-nested' => [
            '@use "sass:map"; @use "sass:meta"; .a {v:meta.inspect(map.deep-merge((a:(b:2)),a,"bad"));}',
            [],
            TooManyArgumentsException::class,
            'Only 2 arguments allowed, but 3 were passed.',
            'Only 2 arguments allowed, but 3 were passed.',
        ],
        'map-type-deep-merge-second-string-nested-unknown' => [
            '@use "sass:map"; @use "sass:meta"; .a {v:meta.inspect(map.deep-merge((a:(b:2)),a,"bad",$extra:false));}',
            [],
            TooManyArgumentsException::class,
            'Only 2 positional arguments allowed, but 3 were passed.',
            'Only 2 positional arguments allowed, but 3 were passed.',
        ],
        'map-type-deep-merge-second-string-both-bad' => [
            '@use "sass:map"; @use "sass:meta"; .a {v:meta.inspect(map.deep-merge(false,"bad",$extra:false));}',
            [],
            UnknownParameterException::class,
            'No parameter named $extra.',
            'No parameter named $extra.',
        ],
        'map-type-alias' => [
            '@use "sass:map" as maps; .a {v:maps.get(false,a,$extra:false);}',
            [],
            InvalidArgumentTypeException::class,
            'maps.get expects map, got Bugo\\SCSS\\Nodes\\BooleanNode.',
            'maps.get expects map, got Bugo\\SCSS\\Nodes\\BooleanNode.',
        ],
        'map-type-saved' => [
            '@use "sass:map"; @use "sass:meta"; $f:meta.get-function("has-key",$module:map); .a {v:meta.call($f,false,a,$extra:false);}',
            [],
            InvalidArgumentTypeException::class,
            'map.has-key expects map, got Bugo\\SCSS\\Nodes\\BooleanNode.',
            'map.has-key expects map, got Bugo\\SCSS\\Nodes\\BooleanNode.',
        ],
        'map-type-forwarded' => [
            '@use "forwarded" as f; .a {v:f.m-deep-remove(false,a,$extra:false);}',
            ['/forwarded.scss' => '@forward "sass:map" as m-*;'],
            InvalidArgumentTypeException::class,
            'map.deep-remove expects map, got Bugo\\SCSS\\Nodes\\BooleanNode.',
            'map.deep-remove expects map, got Bugo\\SCSS\\Nodes\\BooleanNode.',
        ],
        'map-type-global' => [
            ' .a {v:map-remove(false,a,$extra:false);}',
            [],
            InvalidArgumentTypeException::class,
            'map-remove() (map module) expects map, got Bugo\\SCSS\\Nodes\\BooleanNode.',
            'map-remove() (map module) expects map, got Bugo\\SCSS\\Nodes\\BooleanNode.',
        ],
        'map-type-saved-merge' => [
            '@use "sass:map"; @use "sass:meta"; $f:meta.get-function("merge",$module:map); .a {v:meta.call($f,(a:1),a,false,$extra:false);}',
            [],
            InvalidArgumentTypeException::class,
            'map.merge expects map, got Bugo\\SCSS\\Nodes\\BooleanNode.',
            'map.merge expects map, got Bugo\\SCSS\\Nodes\\BooleanNode.',
        ],
        'map-type-ready-once' => [
            '@use "sass:map"; $count:0; @function value() {$count:$count + 1 !global; @return $count;} $map:map.set((),a,value()); .a {v:map.get($map,a); count:$count;}',
            [],
            null,
            <<<'RESULT'
            .a {
              v: 1;
              count: 1;
            }
            RESULT,
            '.a{v:1;count:1}',
        ],
    ])->with([Style::EXPANDED, Style::COMPRESSED]);
});
