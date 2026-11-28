<?php

declare(strict_types=1);

use Bugo\SCSS\Compiler;
use Bugo\SCSS\CompilerOptions;
use Bugo\SCSS\Exceptions\BuiltinArgumentException;
use Bugo\SCSS\Exceptions\UnknownParameterException;
use Bugo\SCSS\Output\CustomOutputProfile;
use Bugo\SCSS\Output\OutputProfiles;
use Bugo\SCSS\Style;
use Tests\Support\MemoryLoader;

describe('Pure variadic builtin argument binding', function () {
    it('validates variadic arguments and preserves compiler reuse', function (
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
        'variadic-heads-math-min-empty' => [
            '@use "sass:meta"; @use "sass:math"; .a {v:meta.inspect(math.min());}',
            [],
            BuiltinArgumentException::class,
            'At least one argument must be passed.',
            'At least one argument must be passed.',
        ],
        'variadic-heads-math-min-single' => [
            '@use "sass:meta"; @use "sass:math"; .a {v:meta.inspect(math.min(2));}',
            [],
            null,
            <<<'RESULT'
            .a {
              v: 2;
            }
            RESULT,
            '.a{v:2}',
        ],
        'variadic-heads-math-min-many' => [
            '@use "sass:meta"; @use "sass:math"; .a {v:meta.inspect(math.min(2,3));}',
            [],
            null,
            <<<'RESULT'
            .a {
              v: 2;
            }
            RESULT,
            '.a{v:2}',
        ],
        'variadic-heads-math-min-rest-name-only' => [
            '@use "sass:meta"; @use "sass:math"; .a {v:meta.inspect(math.min($numbers:false));}',
            [],
            BuiltinArgumentException::class,
            'At least one argument must be passed.',
            'At least one argument must be passed.',
        ],
        'variadic-heads-math-min-rest-name-after' => [
            '@use "sass:meta"; @use "sass:math"; .a {v:meta.inspect(math.min(2,3,$numbers:false));}',
            [],
            UnknownParameterException::class,
            'No parameter named $numbers.',
            'No parameter named $numbers.',
        ],
        'variadic-heads-math-min-unknown-only' => [
            '@use "sass:meta"; @use "sass:math"; .a {v:meta.inspect(math.min($extra:false));}',
            [],
            BuiltinArgumentException::class,
            'At least one argument must be passed.',
            'At least one argument must be passed.',
        ],
        'variadic-heads-math-min-unknown-after' => [
            '@use "sass:meta"; @use "sass:math"; .a {v:meta.inspect(math.min(2,3,$extra:false));}',
            [],
            UnknownParameterException::class,
            'No parameter named $extra.',
            'No parameter named $extra.',
        ],
        'variadic-heads-math-min-two-unknown' => [
            '@use "sass:meta"; @use "sass:math"; .a {v:meta.inspect(math.min(2,3,$last:null,$first:false));}',
            [],
            UnknownParameterException::class,
            'No parameters named $last or $first.',
            'No parameters named $last or $first.',
        ],
        'variadic-heads-math-min-numeric' => [
            '@use "sass:meta"; @use "sass:math"; .a {v:meta.inspect(math.min(2,3,("1":false)...));}',
            [],
            UnknownParameterException::class,
            'No parameter named $1.',
            'No parameter named $1.',
        ],
        'variadic-heads-math-min-underscore' => [
            '@use "sass:meta"; @use "sass:math"; .a {v:meta.inspect(math.min(2,3,$raw_name:false));}',
            [],
            UnknownParameterException::class,
            'No parameter named $raw-name.',
            'No parameter named $raw-name.',
        ],
        'variadic-heads-math-max-empty' => [
            '@use "sass:meta"; @use "sass:math"; .a {v:meta.inspect(math.max());}',
            [],
            BuiltinArgumentException::class,
            'At least one argument must be passed.',
            'At least one argument must be passed.',
        ],
        'variadic-heads-math-max-single' => [
            '@use "sass:meta"; @use "sass:math"; .a {v:meta.inspect(math.max(2));}',
            [],
            null,
            <<<'RESULT'
            .a {
              v: 2;
            }
            RESULT,
            '.a{v:2}',
        ],
        'variadic-heads-math-max-many' => [
            '@use "sass:meta"; @use "sass:math"; .a {v:meta.inspect(math.max(2,3));}',
            [],
            null,
            <<<'RESULT'
            .a {
              v: 3;
            }
            RESULT,
            '.a{v:3}',
        ],
        'variadic-heads-math-max-rest-name-only' => [
            '@use "sass:meta"; @use "sass:math"; .a {v:meta.inspect(math.max($numbers:false));}',
            [],
            BuiltinArgumentException::class,
            'At least one argument must be passed.',
            'At least one argument must be passed.',
        ],
        'variadic-heads-math-max-rest-name-after' => [
            '@use "sass:meta"; @use "sass:math"; .a {v:meta.inspect(math.max(2,3,$numbers:false));}',
            [],
            UnknownParameterException::class,
            'No parameter named $numbers.',
            'No parameter named $numbers.',
        ],
        'variadic-heads-math-max-unknown-only' => [
            '@use "sass:meta"; @use "sass:math"; .a {v:meta.inspect(math.max($extra:false));}',
            [],
            BuiltinArgumentException::class,
            'At least one argument must be passed.',
            'At least one argument must be passed.',
        ],
        'variadic-heads-math-max-unknown-after' => [
            '@use "sass:meta"; @use "sass:math"; .a {v:meta.inspect(math.max(2,3,$extra:false));}',
            [],
            UnknownParameterException::class,
            'No parameter named $extra.',
            'No parameter named $extra.',
        ],
        'variadic-heads-math-max-two-unknown' => [
            '@use "sass:meta"; @use "sass:math"; .a {v:meta.inspect(math.max(2,3,$last:null,$first:false));}',
            [],
            UnknownParameterException::class,
            'No parameters named $last or $first.',
            'No parameters named $last or $first.',
        ],
        'variadic-heads-math-max-numeric' => [
            '@use "sass:meta"; @use "sass:math"; .a {v:meta.inspect(math.max(2,3,("1":false)...));}',
            [],
            UnknownParameterException::class,
            'No parameter named $1.',
            'No parameter named $1.',
        ],
        'variadic-heads-math-max-underscore' => [
            '@use "sass:meta"; @use "sass:math"; .a {v:meta.inspect(math.max(2,3,$raw_name:false));}',
            [],
            UnknownParameterException::class,
            'No parameter named $raw-name.',
            'No parameter named $raw-name.',
        ],
        'variadic-heads-math-hypot-empty' => [
            '@use "sass:meta"; @use "sass:math"; .a {v:meta.inspect(math.hypot());}',
            [],
            BuiltinArgumentException::class,
            'At least one argument must be passed.',
            'At least one argument must be passed.',
        ],
        'variadic-heads-math-hypot-single' => [
            '@use "sass:meta"; @use "sass:math"; .a {v:meta.inspect(math.hypot(3));}',
            [],
            null,
            <<<'RESULT'
            .a {
              v: 3;
            }
            RESULT,
            '.a{v:3}',
        ],
        'variadic-heads-math-hypot-many' => [
            '@use "sass:meta"; @use "sass:math"; .a {v:meta.inspect(math.hypot(3,4));}',
            [],
            null,
            <<<'RESULT'
            .a {
              v: 5;
            }
            RESULT,
            '.a{v:5}',
        ],
        'variadic-heads-math-hypot-rest-name-only' => [
            '@use "sass:meta"; @use "sass:math"; .a {v:meta.inspect(math.hypot($numbers:false));}',
            [],
            BuiltinArgumentException::class,
            'At least one argument must be passed.',
            'At least one argument must be passed.',
        ],
        'variadic-heads-math-hypot-rest-name-after' => [
            '@use "sass:meta"; @use "sass:math"; .a {v:meta.inspect(math.hypot(3,4,$numbers:false));}',
            [],
            UnknownParameterException::class,
            'No parameter named $numbers.',
            'No parameter named $numbers.',
        ],
        'variadic-heads-math-hypot-unknown-only' => [
            '@use "sass:meta"; @use "sass:math"; .a {v:meta.inspect(math.hypot($extra:false));}',
            [],
            BuiltinArgumentException::class,
            'At least one argument must be passed.',
            'At least one argument must be passed.',
        ],
        'variadic-heads-math-hypot-unknown-after' => [
            '@use "sass:meta"; @use "sass:math"; .a {v:meta.inspect(math.hypot(3,4,$extra:false));}',
            [],
            UnknownParameterException::class,
            'No parameter named $extra.',
            'No parameter named $extra.',
        ],
        'variadic-heads-math-hypot-two-unknown' => [
            '@use "sass:meta"; @use "sass:math"; .a {v:meta.inspect(math.hypot(3,4,$last:null,$first:false));}',
            [],
            UnknownParameterException::class,
            'No parameters named $last or $first.',
            'No parameters named $last or $first.',
        ],
        'variadic-heads-math-hypot-numeric' => [
            '@use "sass:meta"; @use "sass:math"; .a {v:meta.inspect(math.hypot(3,4,("1":false)...));}',
            [],
            UnknownParameterException::class,
            'No parameter named $1.',
            'No parameter named $1.',
        ],
        'variadic-heads-math-hypot-underscore' => [
            '@use "sass:meta"; @use "sass:math"; .a {v:meta.inspect(math.hypot(3,4,$raw_name:false));}',
            [],
            UnknownParameterException::class,
            'No parameter named $raw-name.',
            'No parameter named $raw-name.',
        ],
        'variadic-heads-list-zip-empty' => [
            '@use "sass:meta"; @use "sass:list"; .a {v:meta.inspect(list.zip());}',
            [],
            null,
            <<<'RESULT'
            .a {
              v: ();
            }
            RESULT,
            '.a{v:()}',
        ],
        'variadic-heads-list-zip-single' => [
            '@use "sass:meta"; @use "sass:list"; .a {v:meta.inspect(list.zip(1));}',
            [],
            null,
            <<<'RESULT'
            .a {
              v: (1,);
            }
            RESULT,
            '.a{v:(1,)}',
        ],
        'variadic-heads-list-zip-many' => [
            '@use "sass:meta"; @use "sass:list"; .a {v:meta.inspect(list.zip((a,b),(1,2)));}',
            [],
            null,
            <<<'RESULT'
            .a {
              v: a 1, b 2;
            }
            RESULT,
            '.a{v:a 1,b 2}',
        ],
        'variadic-heads-list-zip-rest-name-only' => [
            '@use "sass:meta"; @use "sass:list"; .a {v:meta.inspect(list.zip($lists:false));}',
            [],
            UnknownParameterException::class,
            'No parameter named $lists.',
            'No parameter named $lists.',
        ],
        'variadic-heads-list-zip-rest-name-after' => [
            '@use "sass:meta"; @use "sass:list"; .a {v:meta.inspect(list.zip((a,b),(1,2),$lists:false));}',
            [],
            UnknownParameterException::class,
            'No parameter named $lists.',
            'No parameter named $lists.',
        ],
        'variadic-heads-list-zip-unknown-only' => [
            '@use "sass:meta"; @use "sass:list"; .a {v:meta.inspect(list.zip($extra:false));}',
            [],
            UnknownParameterException::class,
            'No parameter named $extra.',
            'No parameter named $extra.',
        ],
        'variadic-heads-list-zip-unknown-after' => [
            '@use "sass:meta"; @use "sass:list"; .a {v:meta.inspect(list.zip((a,b),(1,2),$extra:false));}',
            [],
            UnknownParameterException::class,
            'No parameter named $extra.',
            'No parameter named $extra.',
        ],
        'variadic-heads-list-zip-two-unknown' => [
            '@use "sass:meta"; @use "sass:list"; .a {v:meta.inspect(list.zip((a,b),(1,2),$last:null,$first:false));}',
            [],
            UnknownParameterException::class,
            'No parameters named $last or $first.',
            'No parameters named $last or $first.',
        ],
        'variadic-heads-list-zip-numeric' => [
            '@use "sass:meta"; @use "sass:list"; .a {v:meta.inspect(list.zip((a,b),(1,2),("1":false)...));}',
            [],
            UnknownParameterException::class,
            'No parameter named $1.',
            'No parameter named $1.',
        ],
        'variadic-heads-list-zip-underscore' => [
            '@use "sass:meta"; @use "sass:list"; .a {v:meta.inspect(list.zip((a,b),(1,2),$raw_name:false));}',
            [],
            UnknownParameterException::class,
            'No parameter named $raw-name.',
            'No parameter named $raw-name.',
        ],
        'variadic-heads-list-slash-empty' => [
            '@use "sass:meta"; @use "sass:list"; .a {v:meta.inspect(list.slash());}',
            [],
            BuiltinArgumentException::class,
            'At least two elements are required.',
            'At least two elements are required.',
        ],
        'variadic-heads-list-slash-single' => [
            '@use "sass:meta"; @use "sass:list"; .a {v:meta.inspect(list.slash(1));}',
            [],
            BuiltinArgumentException::class,
            'At least two elements are required.',
            'At least two elements are required.',
        ],
        'variadic-heads-list-slash-many' => [
            '@use "sass:meta"; @use "sass:list"; .a {v:meta.inspect(list.slash(1,2));}',
            [],
            null,
            <<<'RESULT'
            .a {
              v: 1 / 2;
            }
            RESULT,
            '.a{v:1/2}',
        ],
        'variadic-heads-list-slash-rest-name-only' => [
            '@use "sass:meta"; @use "sass:list"; .a {v:meta.inspect(list.slash($elements:false));}',
            [],
            BuiltinArgumentException::class,
            'At least two elements are required.',
            'At least two elements are required.',
        ],
        'variadic-heads-list-slash-rest-name-after' => [
            '@use "sass:meta"; @use "sass:list"; .a {v:meta.inspect(list.slash(1,2,$elements:false));}',
            [],
            UnknownParameterException::class,
            'No parameter named $elements.',
            'No parameter named $elements.',
        ],
        'variadic-heads-list-slash-unknown-only' => [
            '@use "sass:meta"; @use "sass:list"; .a {v:meta.inspect(list.slash($extra:false));}',
            [],
            BuiltinArgumentException::class,
            'At least two elements are required.',
            'At least two elements are required.',
        ],
        'variadic-heads-list-slash-unknown-after' => [
            '@use "sass:meta"; @use "sass:list"; .a {v:meta.inspect(list.slash(1,2,$extra:false));}',
            [],
            UnknownParameterException::class,
            'No parameter named $extra.',
            'No parameter named $extra.',
        ],
        'variadic-heads-list-slash-two-unknown' => [
            '@use "sass:meta"; @use "sass:list"; .a {v:meta.inspect(list.slash(1,2,$last:null,$first:false));}',
            [],
            UnknownParameterException::class,
            'No parameters named $last or $first.',
            'No parameters named $last or $first.',
        ],
        'variadic-heads-list-slash-numeric' => [
            '@use "sass:meta"; @use "sass:list"; .a {v:meta.inspect(list.slash(1,2,("1":false)...));}',
            [],
            UnknownParameterException::class,
            'No parameter named $1.',
            'No parameter named $1.',
        ],
        'variadic-heads-list-slash-underscore' => [
            '@use "sass:meta"; @use "sass:list"; .a {v:meta.inspect(list.slash(1,2,$raw_name:false));}',
            [],
            UnknownParameterException::class,
            'No parameter named $raw-name.',
            'No parameter named $raw-name.',
        ],
        'variadic-heads-selector-append-empty' => [
            '@use "sass:meta"; @use "sass:selector"; .a {v:meta.inspect(selector.append());}',
            [],
            BuiltinArgumentException::class,
            '$selectors: At least one selector must be passed.',
            '$selectors: At least one selector must be passed.',
        ],
        'variadic-heads-selector-append-single' => [
            '@use "sass:meta"; @use "sass:selector"; .a {v:meta.inspect(selector.append(".a"));}',
            [],
            null,
            <<<'RESULT'
            .a {
              v: (.a,);
            }
            RESULT,
            '.a{v:(.a,)}',
        ],
        'variadic-heads-selector-append-many' => [
            '@use "sass:meta"; @use "sass:selector"; .a {v:meta.inspect(selector.append(".a","-b"));}',
            [],
            null,
            <<<'RESULT'
            .a {
              v: (.a-b,);
            }
            RESULT,
            '.a{v:(.a-b,)}',
        ],
        'variadic-heads-selector-append-rest-name-only' => [
            '@use "sass:meta"; @use "sass:selector"; .a {v:meta.inspect(selector.append($selectors:false));}',
            [],
            BuiltinArgumentException::class,
            '$selectors: At least one selector must be passed.',
            '$selectors: At least one selector must be passed.',
        ],
        'variadic-heads-selector-append-rest-name-after' => [
            '@use "sass:meta"; @use "sass:selector"; .a {v:meta.inspect(selector.append(".a","-b",$selectors:false));}',
            [],
            UnknownParameterException::class,
            'No parameter named $selectors.',
            'No parameter named $selectors.',
        ],
        'variadic-heads-selector-append-unknown-only' => [
            '@use "sass:meta"; @use "sass:selector"; .a {v:meta.inspect(selector.append($extra:false));}',
            [],
            BuiltinArgumentException::class,
            '$selectors: At least one selector must be passed.',
            '$selectors: At least one selector must be passed.',
        ],
        'variadic-heads-selector-append-unknown-after' => [
            '@use "sass:meta"; @use "sass:selector"; .a {v:meta.inspect(selector.append(".a","-b",$extra:false));}',
            [],
            UnknownParameterException::class,
            'No parameter named $extra.',
            'No parameter named $extra.',
        ],
        'variadic-heads-selector-append-two-unknown' => [
            '@use "sass:meta"; @use "sass:selector"; .a {v:meta.inspect(selector.append(".a","-b",$last:null,$first:false));}',
            [],
            UnknownParameterException::class,
            'No parameters named $last or $first.',
            'No parameters named $last or $first.',
        ],
        'variadic-heads-selector-append-numeric' => [
            '@use "sass:meta"; @use "sass:selector"; .a {v:meta.inspect(selector.append(".a","-b",("1":false)...));}',
            [],
            UnknownParameterException::class,
            'No parameter named $1.',
            'No parameter named $1.',
        ],
        'variadic-heads-selector-append-underscore' => [
            '@use "sass:meta"; @use "sass:selector"; .a {v:meta.inspect(selector.append(".a","-b",$raw_name:false));}',
            [],
            UnknownParameterException::class,
            'No parameter named $raw-name.',
            'No parameter named $raw-name.',
        ],
        'variadic-heads-selector-nest-empty' => [
            '@use "sass:meta"; @use "sass:selector"; .a {v:meta.inspect(selector.nest());}',
            [],
            BuiltinArgumentException::class,
            '$selectors: At least one selector must be passed.',
            '$selectors: At least one selector must be passed.',
        ],
        'variadic-heads-selector-nest-single' => [
            '@use "sass:meta"; @use "sass:selector"; .a {v:meta.inspect(selector.nest(".a"));}',
            [],
            null,
            <<<'RESULT'
            .a {
              v: (.a,);
            }
            RESULT,
            '.a{v:(.a,)}',
        ],
        'variadic-heads-selector-nest-many' => [
            '@use "sass:meta"; @use "sass:selector"; .a {v:meta.inspect(selector.nest(".a",".b"));}',
            [],
            null,
            <<<'RESULT'
            .a {
              v: (.a .b,);
            }
            RESULT,
            '.a{v:(.a .b,)}',
        ],
        'variadic-heads-selector-nest-rest-name-only' => [
            '@use "sass:meta"; @use "sass:selector"; .a {v:meta.inspect(selector.nest($selectors:false));}',
            [],
            BuiltinArgumentException::class,
            '$selectors: At least one selector must be passed.',
            '$selectors: At least one selector must be passed.',
        ],
        'variadic-heads-selector-nest-rest-name-after' => [
            '@use "sass:meta"; @use "sass:selector"; .a {v:meta.inspect(selector.nest(".a",".b",$selectors:false));}',
            [],
            UnknownParameterException::class,
            'No parameter named $selectors.',
            'No parameter named $selectors.',
        ],
        'variadic-heads-selector-nest-unknown-only' => [
            '@use "sass:meta"; @use "sass:selector"; .a {v:meta.inspect(selector.nest($extra:false));}',
            [],
            BuiltinArgumentException::class,
            '$selectors: At least one selector must be passed.',
            '$selectors: At least one selector must be passed.',
        ],
        'variadic-heads-selector-nest-unknown-after' => [
            '@use "sass:meta"; @use "sass:selector"; .a {v:meta.inspect(selector.nest(".a",".b",$extra:false));}',
            [],
            UnknownParameterException::class,
            'No parameter named $extra.',
            'No parameter named $extra.',
        ],
        'variadic-heads-selector-nest-two-unknown' => [
            '@use "sass:meta"; @use "sass:selector"; .a {v:meta.inspect(selector.nest(".a",".b",$last:null,$first:false));}',
            [],
            UnknownParameterException::class,
            'No parameters named $last or $first.',
            'No parameters named $last or $first.',
        ],
        'variadic-heads-selector-nest-numeric' => [
            '@use "sass:meta"; @use "sass:selector"; .a {v:meta.inspect(selector.nest(".a",".b",("1":false)...));}',
            [],
            UnknownParameterException::class,
            'No parameter named $1.',
            'No parameter named $1.',
        ],
        'variadic-heads-selector-nest-underscore' => [
            '@use "sass:meta"; @use "sass:selector"; .a {v:meta.inspect(selector.nest(".a",".b",$raw_name:false));}',
            [],
            UnknownParameterException::class,
            'No parameter named $raw-name.',
            'No parameter named $raw-name.',
        ],
        'variadic-heads-global-min' => [
            '.a {v:min($numbers:1);}',
            [],
            BuiltinArgumentException::class,
            'At least one argument must be passed.',
            'At least one argument must be passed.',
        ],
        'variadic-heads-global-min-tail' => [
            '.a {v:min(1,2,$numbers:3);}',
            [],
            UnknownParameterException::class,
            'No parameter named $numbers.',
            'No parameter named $numbers.',
        ],
        'variadic-heads-global-zip' => [
            '@use "sass:meta"; .a {v:meta.inspect(zip($lists:(1,2)));}',
            [],
            UnknownParameterException::class,
            'No parameter named $lists.',
            'No parameter named $lists.',
        ],
        'variadic-heads-global-selector' => [
            '@use "sass:meta"; .a {v:meta.inspect(selector-nest($selectors:".a"));}',
            [],
            BuiltinArgumentException::class,
            '$selectors: At least one selector must be passed.',
            '$selectors: At least one selector must be passed.',
        ],
        'variadic-heads-alias' => [
            '@use "sass:math" as m; .a {v:m.min(1,$numbers:2);}',
            [],
            UnknownParameterException::class,
            'No parameter named $numbers.',
            'No parameter named $numbers.',
        ],
        'variadic-heads-saved' => [
            '@use "sass:meta"; @use "sass:math"; $f:meta.get-function("min",$module:math); .a {v:meta.call($f,$numbers:2);}',
            [],
            BuiltinArgumentException::class,
            'At least one argument must be passed.',
            'At least one argument must be passed.',
        ],
        'variadic-heads-forwarded' => [
            '@use "forwarded" as f; .a {v:f.n-min($numbers:2);}',
            ['/forwarded.scss' => '@forward "sass:math" as n-*;'],
            BuiltinArgumentException::class,
            'At least one argument must be passed.',
            'At least one argument must be passed.',
        ],
        'variadic-heads-css-opaque' => [
            '.a {v:min(var(--items));}',
            [],
            null,
            <<<'RESULT'
            .a {
              v: min(var(--items));
            }
            RESULT,
            '.a{v:min(var(--items))}',
        ],
        'variadic-heads-valid-splat' => [
            '@use "sass:meta"; @use "sass:list"; .a {v:meta.inspect(list.zip(((a,b),(1,2))...));}',
            [],
            null,
            <<<'RESULT'
            .a {
              v: a 1, b 2;
            }
            RESULT,
            '.a{v:a 1,b 2}',
        ],
        'variadic-heads-map-control' => [
            '@use "sass:meta"; @use "sass:map"; .a {v:meta.inspect(map.set((),a,b,c,3)); get:map.get((a:(b:2)),a,b);}',
            [],
            null,
            <<<'RESULT'
            .a {
              v: (a: (b: (c: 3)));
              get: 2;
            }
            RESULT,
            '.a{v:(a:(b:(c:3)));get:2}',
        ],
    ])->with([Style::EXPANDED, Style::COMPRESSED]);
});
