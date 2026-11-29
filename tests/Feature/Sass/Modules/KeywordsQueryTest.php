<?php

declare(strict_types=1);

use Bugo\SCSS\Compiler;
use Bugo\SCSS\CompilerOptions;
use Bugo\SCSS\Exceptions\DuplicateArgumentException;
use Bugo\SCSS\Exceptions\InvalidArgumentTypeException;
use Bugo\SCSS\Exceptions\MissingArgumentException;
use Bugo\SCSS\Exceptions\TooManyArgumentsException;
use Bugo\SCSS\Exceptions\UnknownParameterException;
use Bugo\SCSS\Output\CustomOutputProfile;
use Bugo\SCSS\Output\OutputProfiles;
use Bugo\SCSS\Style;
use Tests\Support\MemoryLoader;

describe('Keyword argument list query', function () {
    it('validates keyword queries and preserves compiler reuse', function (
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
        'keywords-query-null-direct' => [
            '@use "sass:meta"; .a{v:meta.inspect(meta.keywords(null));}',
            [],
            InvalidArgumentTypeException::class,
            'meta.keywords() expects arglist, got null.',
            'meta.keywords() expects arglist, got null.',
        ],
        'keywords-query-null-named' => [
            '@use "sass:meta"; .a{v:meta.inspect(meta.keywords($args:null));}',
            [],
            InvalidArgumentTypeException::class,
            'meta.keywords() expects arglist, got null.',
            'meta.keywords() expects arglist, got null.',
        ],
        'keywords-query-null-saved' => [
            '@use "sass:meta"; .a{v:meta.inspect(meta.call(meta.get-function(keywords,$module:meta),null));}',
            [],
            InvalidArgumentTypeException::class,
            'meta.keywords() expects arglist, got null.',
            'meta.keywords() expects arglist, got null.',
        ],
        'keywords-query-null-global' => [
            '@use "sass:meta"; .a{v:meta.inspect(keywords(null));}',
            [],
            InvalidArgumentTypeException::class,
            'keywords() (meta module) expects arglist, got null.',
            'keywords() (meta module) expects arglist, got null.',
        ],
        'keywords-query-false-direct' => [
            '@use "sass:meta"; .a{v:meta.inspect(meta.keywords(false));}',
            [],
            InvalidArgumentTypeException::class,
            'meta.keywords() expects arglist, got bool.',
            'meta.keywords() expects arglist, got bool.',
        ],
        'keywords-query-false-named' => [
            '@use "sass:meta"; .a{v:meta.inspect(meta.keywords($args:false));}',
            [],
            InvalidArgumentTypeException::class,
            'meta.keywords() expects arglist, got bool.',
            'meta.keywords() expects arglist, got bool.',
        ],
        'keywords-query-false-saved' => [
            '@use "sass:meta"; .a{v:meta.inspect(meta.call(meta.get-function(keywords,$module:meta),false));}',
            [],
            InvalidArgumentTypeException::class,
            'meta.keywords() expects arglist, got bool.',
            'meta.keywords() expects arglist, got bool.',
        ],
        'keywords-query-false-global' => [
            '@use "sass:meta"; .a{v:meta.inspect(keywords(false));}',
            [],
            InvalidArgumentTypeException::class,
            'keywords() (meta module) expects arglist, got bool.',
            'keywords() (meta module) expects arglist, got bool.',
        ],
        'keywords-query-zero-direct' => [
            '@use "sass:meta"; .a{v:meta.inspect(meta.keywords(0));}',
            [],
            InvalidArgumentTypeException::class,
            'meta.keywords() expects arglist, got number.',
            'meta.keywords() expects arglist, got number.',
        ],
        'keywords-query-zero-named' => [
            '@use "sass:meta"; .a{v:meta.inspect(meta.keywords($args:0));}',
            [],
            InvalidArgumentTypeException::class,
            'meta.keywords() expects arglist, got number.',
            'meta.keywords() expects arglist, got number.',
        ],
        'keywords-query-zero-saved' => [
            '@use "sass:meta"; .a{v:meta.inspect(meta.call(meta.get-function(keywords,$module:meta),0));}',
            [],
            InvalidArgumentTypeException::class,
            'meta.keywords() expects arglist, got number.',
            'meta.keywords() expects arglist, got number.',
        ],
        'keywords-query-zero-global' => [
            '@use "sass:meta"; .a{v:meta.inspect(keywords(0));}',
            [],
            InvalidArgumentTypeException::class,
            'keywords() (meta module) expects arglist, got number.',
            'keywords() (meta module) expects arglist, got number.',
        ],
        'keywords-query-string-direct' => [
            '@use "sass:meta"; .a{v:meta.inspect(meta.keywords("literal"));}',
            [],
            InvalidArgumentTypeException::class,
            'meta.keywords() expects arglist, got string.',
            'meta.keywords() expects arglist, got string.',
        ],
        'keywords-query-string-named' => [
            '@use "sass:meta"; .a{v:meta.inspect(meta.keywords($args:"literal"));}',
            [],
            InvalidArgumentTypeException::class,
            'meta.keywords() expects arglist, got string.',
            'meta.keywords() expects arglist, got string.',
        ],
        'keywords-query-string-saved' => [
            '@use "sass:meta"; .a{v:meta.inspect(meta.call(meta.get-function(keywords,$module:meta),"literal"));}',
            [],
            InvalidArgumentTypeException::class,
            'meta.keywords() expects arglist, got string.',
            'meta.keywords() expects arglist, got string.',
        ],
        'keywords-query-string-global' => [
            '@use "sass:meta"; .a{v:meta.inspect(keywords("literal"));}',
            [],
            InvalidArgumentTypeException::class,
            'keywords() (meta module) expects arglist, got string.',
            'keywords() (meta module) expects arglist, got string.',
        ],
        'keywords-query-empty-string-direct' => [
            '@use "sass:meta"; .a{v:meta.inspect(meta.keywords(""));}',
            [],
            InvalidArgumentTypeException::class,
            'meta.keywords() expects arglist, got string.',
            'meta.keywords() expects arglist, got string.',
        ],
        'keywords-query-empty-string-named' => [
            '@use "sass:meta"; .a{v:meta.inspect(meta.keywords($args:""));}',
            [],
            InvalidArgumentTypeException::class,
            'meta.keywords() expects arglist, got string.',
            'meta.keywords() expects arglist, got string.',
        ],
        'keywords-query-empty-string-saved' => [
            '@use "sass:meta"; .a{v:meta.inspect(meta.call(meta.get-function(keywords,$module:meta),""));}',
            [],
            InvalidArgumentTypeException::class,
            'meta.keywords() expects arglist, got string.',
            'meta.keywords() expects arglist, got string.',
        ],
        'keywords-query-empty-string-global' => [
            '@use "sass:meta"; .a{v:meta.inspect(keywords(""));}',
            [],
            InvalidArgumentTypeException::class,
            'keywords() (meta module) expects arglist, got string.',
            'keywords() (meta module) expects arglist, got string.',
        ],
        'keywords-query-empty-list-direct' => [
            '@use "sass:meta"; .a{v:meta.inspect(meta.keywords(()));}',
            [],
            InvalidArgumentTypeException::class,
            'meta.keywords() expects arglist, got list.',
            'meta.keywords() expects arglist, got list.',
        ],
        'keywords-query-empty-list-named' => [
            '@use "sass:meta"; .a{v:meta.inspect(meta.keywords($args:()));}',
            [],
            InvalidArgumentTypeException::class,
            'meta.keywords() expects arglist, got list.',
            'meta.keywords() expects arglist, got list.',
        ],
        'keywords-query-empty-list-saved' => [
            '@use "sass:meta"; .a{v:meta.inspect(meta.call(meta.get-function(keywords,$module:meta),()));}',
            [],
            InvalidArgumentTypeException::class,
            'meta.keywords() expects arglist, got list.',
            'meta.keywords() expects arglist, got list.',
        ],
        'keywords-query-empty-list-global' => [
            '@use "sass:meta"; .a{v:meta.inspect(keywords(()));}',
            [],
            InvalidArgumentTypeException::class,
            'keywords() (meta module) expects arglist, got list.',
            'keywords() (meta module) expects arglist, got list.',
        ],
        'keywords-query-list-direct' => [
            '@use "sass:meta"; .a{v:meta.inspect(meta.keywords([a,b]));}',
            [],
            InvalidArgumentTypeException::class,
            'meta.keywords() expects arglist, got list.',
            'meta.keywords() expects arglist, got list.',
        ],
        'keywords-query-list-named' => [
            '@use "sass:meta"; .a{v:meta.inspect(meta.keywords($args:[a,b]));}',
            [],
            InvalidArgumentTypeException::class,
            'meta.keywords() expects arglist, got list.',
            'meta.keywords() expects arglist, got list.',
        ],
        'keywords-query-list-saved' => [
            '@use "sass:meta"; .a{v:meta.inspect(meta.call(meta.get-function(keywords,$module:meta),[a,b]));}',
            [],
            InvalidArgumentTypeException::class,
            'meta.keywords() expects arglist, got list.',
            'meta.keywords() expects arglist, got list.',
        ],
        'keywords-query-list-global' => [
            '@use "sass:meta"; .a{v:meta.inspect(keywords([a,b]));}',
            [],
            InvalidArgumentTypeException::class,
            'keywords() (meta module) expects arglist, got list.',
            'keywords() (meta module) expects arglist, got list.',
        ],
        'keywords-query-map-direct' => [
            '@use "sass:meta"; .a{v:meta.inspect(meta.keywords((a:1)));}',
            [],
            InvalidArgumentTypeException::class,
            'meta.keywords() expects arglist, got map.',
            'meta.keywords() expects arglist, got map.',
        ],
        'keywords-query-map-named' => [
            '@use "sass:meta"; .a{v:meta.inspect(meta.keywords($args:(a:1)));}',
            [],
            InvalidArgumentTypeException::class,
            'meta.keywords() expects arglist, got map.',
            'meta.keywords() expects arglist, got map.',
        ],
        'keywords-query-map-saved' => [
            '@use "sass:meta"; .a{v:meta.inspect(meta.call(meta.get-function(keywords,$module:meta),(a:1)));}',
            [],
            InvalidArgumentTypeException::class,
            'meta.keywords() expects arglist, got map.',
            'meta.keywords() expects arglist, got map.',
        ],
        'keywords-query-map-global' => [
            '@use "sass:meta"; .a{v:meta.inspect(keywords((a:1)));}',
            [],
            InvalidArgumentTypeException::class,
            'keywords() (meta module) expects arglist, got map.',
            'keywords() (meta module) expects arglist, got map.',
        ],
        'keywords-query-color-direct' => [
            '@use "sass:meta"; .a{v:meta.inspect(meta.keywords(#112233));}',
            [],
            InvalidArgumentTypeException::class,
            'meta.keywords() expects arglist, got color.',
            'meta.keywords() expects arglist, got color.',
        ],
        'keywords-query-color-named' => [
            '@use "sass:meta"; .a{v:meta.inspect(meta.keywords($args:#112233));}',
            [],
            InvalidArgumentTypeException::class,
            'meta.keywords() expects arglist, got color.',
            'meta.keywords() expects arglist, got color.',
        ],
        'keywords-query-color-saved' => [
            '@use "sass:meta"; .a{v:meta.inspect(meta.call(meta.get-function(keywords,$module:meta),#112233));}',
            [],
            InvalidArgumentTypeException::class,
            'meta.keywords() expects arglist, got color.',
            'meta.keywords() expects arglist, got color.',
        ],
        'keywords-query-color-global' => [
            '@use "sass:meta"; .a{v:meta.inspect(keywords(#112233));}',
            [],
            InvalidArgumentTypeException::class,
            'keywords() (meta module) expects arglist, got color.',
            'keywords() (meta module) expects arglist, got color.',
        ],
        'keywords-query-calculation-direct' => [
            '@use "sass:meta"; .a{v:meta.inspect(meta.keywords(calc(1px + 1%)));}',
            [],
            InvalidArgumentTypeException::class,
            'meta.keywords() expects arglist, got calculation.',
            'meta.keywords() expects arglist, got calculation.',
        ],
        'keywords-query-calculation-named' => [
            '@use "sass:meta"; .a{v:meta.inspect(meta.keywords($args:calc(1px + 1%)));}',
            [],
            InvalidArgumentTypeException::class,
            'meta.keywords() expects arglist, got calculation.',
            'meta.keywords() expects arglist, got calculation.',
        ],
        'keywords-query-calculation-saved' => [
            '@use "sass:meta"; .a{v:meta.inspect(meta.call(meta.get-function(keywords,$module:meta),calc(1px + 1%)));}',
            [],
            InvalidArgumentTypeException::class,
            'meta.keywords() expects arglist, got calculation.',
            'meta.keywords() expects arglist, got calculation.',
        ],
        'keywords-query-calculation-global' => [
            '@use "sass:meta"; .a{v:meta.inspect(keywords(calc(1px + 1%)));}',
            [],
            InvalidArgumentTypeException::class,
            'keywords() (meta module) expects arglist, got calculation.',
            'keywords() (meta module) expects arglist, got calculation.',
        ],
        'keywords-query-missing' => [
            '@use "sass:meta"; .a{v:meta.keywords();}',
            [],
            MissingArgumentException::class,
            'Missing argument $args.',
            'Missing argument $args.',
        ],
        'keywords-query-duplicate' => [
            '@use "sass:meta"; .a{v:meta.keywords(false,$args:false);}',
            [],
            DuplicateArgumentException::class,
            'Argument $args was passed both by position and by name.',
            'Argument $args was passed both by position and by name.',
        ],
        'keywords-query-maximum' => [
            '@use "sass:meta"; .a{v:meta.keywords(false,false);}',
            [],
            TooManyArgumentsException::class,
            'Only 1 argument allowed, but 2 were passed.',
            'Only 1 argument allowed, but 2 were passed.',
        ],
        'keywords-query-unknown' => [
            '@use "sass:meta"; .a{v:meta.keywords(false,$extra:false);}',
            [],
            UnknownParameterException::class,
            'No parameter named $extra.',
            'No parameter named $extra.',
        ],
        'keywords-query-valid' => [
            '@use "sass:meta"; @function f($args...){@return meta.keywords($args);} .a{v:meta.inspect(f($a:false,$b:null));}',
            [],
            null,
            <<<'RESULT'
            .a {
              v: (a: false, b: null);
            }
            RESULT,
            '.a{v:(a:false,b:null)}',
        ],
        'keywords-query-valid-empty' => [
            '@use "sass:meta"; @function f($args...){@return meta.keywords($args);} .a{v:meta.inspect(f());}',
            [],
            null,
            <<<'RESULT'
            .a {
              v: ();
            }
            RESULT,
            '.a{v:()}',
        ],
        'keywords-query-valid-numeric' => [
            '@use "sass:meta"; @function f($args...){@return meta.keywords($args);} .a{v:meta.inspect(f(("1":false,"01":null)...));}',
            [],
            null,
            <<<'RESULT'
            .a {
              v: (1: false, 01: null);
            }
            RESULT,
            '.a{v:(1:false,01:null)}',
        ],
        'keywords-query-valid-forward' => [
            '@use "sass:meta"; @function f($args...){@return meta.keywords($args);} @function forward($args...){@return f($args...);} .a{v:meta.inspect(forward((some_name:false,some-name:null)...));}',
            [],
            null,
            <<<'RESULT'
            .a {
              v: (some_name: false, some-name: null);
            }
            RESULT,
            '.a{v:(some_name:false,some-name:null)}',
        ],
        'keywords-query-valid-alias' => [
            '@use "sass:meta"; @function f($args...){$alias:$args; @return meta.keywords($alias);} .a{v:meta.inspect(f($a:2));}',
            [],
            null,
            <<<'RESULT'
            .a {
              v: (a: 2);
            }
            RESULT,
            '.a{v:(a:2)}',
        ],
        'keywords-query-function-reference' => [
            '@use "sass:meta"; .a{v:meta.keywords(meta.get-function(inspect,$module:meta));}',
            [],
            InvalidArgumentTypeException::class,
            'meta.keywords() expects arglist, got function.',
            'meta.keywords() expects arglist, got function.',
        ],
        'keywords-query-mixin-reference' => [
            '@use "sass:meta"; @mixin f {} .a{v:meta.keywords(meta.get-mixin(f));}',
            [],
            InvalidArgumentTypeException::class,
            'meta.keywords() expects arglist, got mixin.',
            'meta.keywords() expects arglist, got mixin.',
        ],
        'keywords-query-mixin-args' => [
            '@use "sass:meta"; @mixin f($args...){v:meta.inspect(meta.keywords($args));} .a{@include f($a:2);}',
            [],
            null,
            <<<'RESULT'
            .a {
              v: (a: 2);
            }
            RESULT,
            '.a{v:(a:2)}',
        ],
        'keywords-query-content-args' => [
            '@use "sass:meta"; @mixin f {@content($a:2);} .a{@include f using($args...){v:meta.inspect(meta.keywords($args));}}',
            [],
            null,
            <<<'RESULT'
            .a {
              v: (a: 2);
            }
            RESULT,
            '.a{v:(a:2)}',
        ],
        'keywords-query-forwarded' => [
            '@use "forwarded" as f; .a{v:f.m-keywords(false);}',
            ['/forwarded.scss' => '@forward "sass:meta" as m-*;'],
            InvalidArgumentTypeException::class,
            'meta.keywords() expects arglist, got bool.',
            'meta.keywords() expects arglist, got bool.',
        ],
    ])->with([Style::EXPANDED, Style::COMPRESSED]);
});
