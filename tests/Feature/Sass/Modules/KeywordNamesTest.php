<?php

declare(strict_types=1);

use Bugo\SCSS\Compiler;
use Bugo\SCSS\CompilerOptions;
use Bugo\SCSS\Exceptions\InvalidCssValueException;
use Bugo\SCSS\Exceptions\MissingArgumentException;
use Bugo\SCSS\Exceptions\UnknownParameterException;
use Bugo\SCSS\Output\CustomOutputProfile;
use Bugo\SCSS\Output\OutputProfiles;
use Bugo\SCSS\Style;
use Tests\Support\MemoryLoader;

describe('Keyword argument names', function () {
    it('preserves keyword spellings and compiler reuse', function (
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
        'keyword-names-fixed-quoted-some_name' => [
            '@use "sass:meta"; @function f($some-name:9){@return $some-name;} .a{v:meta.inspect(f(("some_name":2)...));}',
            [],
            UnknownParameterException::class,
            'No parameter named $some_name.',
            'No parameter named $some_name.',
        ],
        'keyword-names-rest-quoted-some_name' => [
            '@use "sass:meta"; @function f($some-name:9,$rest...){@return ($some-name,meta.keywords($rest));} .a{v:meta.inspect(f(("some_name":2)...));}',
            [],
            null,
            <<<'RESULT'
            .a {
              v: 9, (some_name: 2);
            }
            RESULT,
            '.a{v:9,(some_name:2)}',
        ],
        'keyword-names-forwarded-quoted-some_name' => [
            '@use "sass:meta"; @function f($some-name:9,$rest...){@return ($some-name,meta.keywords($rest));}@function forward($args...){@return f($args...);} .a{v:meta.inspect(forward(("some_name":2)...));}',
            [],
            null,
            <<<'RESULT'
            .a {
              v: 9, (some_name: 2);
            }
            RESULT,
            '.a{v:9,(some_name:2)}',
        ],
        'keyword-names-fixed-unquoted-some_name' => [
            '@use "sass:meta"; @function f($some-name:9){@return $some-name;} .a{v:meta.inspect(f((some_name:2)...));}',
            [],
            UnknownParameterException::class,
            'No parameter named $some_name.',
            'No parameter named $some_name.',
        ],
        'keyword-names-rest-unquoted-some_name' => [
            '@use "sass:meta"; @function f($some-name:9,$rest...){@return ($some-name,meta.keywords($rest));} .a{v:meta.inspect(f((some_name:2)...));}',
            [],
            null,
            <<<'RESULT'
            .a {
              v: 9, (some_name: 2);
            }
            RESULT,
            '.a{v:9,(some_name:2)}',
        ],
        'keyword-names-forwarded-unquoted-some_name' => [
            '@use "sass:meta"; @function f($some-name:9,$rest...){@return ($some-name,meta.keywords($rest));}@function forward($args...){@return f($args...);} .a{v:meta.inspect(forward((some_name:2)...));}',
            [],
            null,
            <<<'RESULT'
            .a {
              v: 9, (some_name: 2);
            }
            RESULT,
            '.a{v:9,(some_name:2)}',
        ],
        'keyword-names-fixed-quoted-some-name' => [
            '@use "sass:meta"; @function f($some-name:9){@return $some-name;} .a{v:meta.inspect(f(("some-name":2)...));}',
            [],
            null,
            <<<'RESULT'
            .a {
              v: 2;
            }
            RESULT,
            '.a{v:2}',
        ],
        'keyword-names-rest-quoted-some-name' => [
            '@use "sass:meta"; @function f($some-name:9,$rest...){@return ($some-name,meta.keywords($rest));} .a{v:meta.inspect(f(("some-name":2)...));}',
            [],
            null,
            <<<'RESULT'
            .a {
              v: 2, ();
            }
            RESULT,
            '.a{v:2,()}',
        ],
        'keyword-names-forwarded-quoted-some-name' => [
            '@use "sass:meta"; @function f($some-name:9,$rest...){@return ($some-name,meta.keywords($rest));}@function forward($args...){@return f($args...);} .a{v:meta.inspect(forward(("some-name":2)...));}',
            [],
            null,
            <<<'RESULT'
            .a {
              v: 2, ();
            }
            RESULT,
            '.a{v:2,()}',
        ],
        'keyword-names-fixed-unquoted-some-name' => [
            '@use "sass:meta"; @function f($some-name:9){@return $some-name;} .a{v:meta.inspect(f((some-name:2)...));}',
            [],
            null,
            <<<'RESULT'
            .a {
              v: 2;
            }
            RESULT,
            '.a{v:2}',
        ],
        'keyword-names-rest-unquoted-some-name' => [
            '@use "sass:meta"; @function f($some-name:9,$rest...){@return ($some-name,meta.keywords($rest));} .a{v:meta.inspect(f((some-name:2)...));}',
            [],
            null,
            <<<'RESULT'
            .a {
              v: 2, ();
            }
            RESULT,
            '.a{v:2,()}',
        ],
        'keyword-names-forwarded-unquoted-some-name' => [
            '@use "sass:meta"; @function f($some-name:9,$rest...){@return ($some-name,meta.keywords($rest));}@function forward($args...){@return f($args...);} .a{v:meta.inspect(forward((some-name:2)...));}',
            [],
            null,
            <<<'RESULT'
            .a {
              v: 2, ();
            }
            RESULT,
            '.a{v:2,()}',
        ],
        'keyword-names-fixed-quoted-1' => [
            '@use "sass:meta"; @function f($some-name:9){@return $some-name;} .a{v:meta.inspect(f(("1":2)...));}',
            [],
            UnknownParameterException::class,
            'No parameter named $1.',
            'No parameter named $1.',
        ],
        'keyword-names-rest-quoted-1' => [
            '@use "sass:meta"; @function f($some-name:9,$rest...){@return ($some-name,meta.keywords($rest));} .a{v:meta.inspect(f(("1":2)...));}',
            [],
            null,
            <<<'RESULT'
            .a {
              v: 9, (1: 2);
            }
            RESULT,
            '.a{v:9,(1:2)}',
        ],
        'keyword-names-forwarded-quoted-1' => [
            '@use "sass:meta"; @function f($some-name:9,$rest...){@return ($some-name,meta.keywords($rest));}@function forward($args...){@return f($args...);} .a{v:meta.inspect(forward(("1":2)...));}',
            [],
            null,
            <<<'RESULT'
            .a {
              v: 9, (1: 2);
            }
            RESULT,
            '.a{v:9,(1:2)}',
        ],
        'keyword-names-fixed-quoted-01' => [
            '@use "sass:meta"; @function f($some-name:9){@return $some-name;} .a{v:meta.inspect(f(("01":2)...));}',
            [],
            UnknownParameterException::class,
            'No parameter named $01.',
            'No parameter named $01.',
        ],
        'keyword-names-rest-quoted-01' => [
            '@use "sass:meta"; @function f($some-name:9,$rest...){@return ($some-name,meta.keywords($rest));} .a{v:meta.inspect(f(("01":2)...));}',
            [],
            null,
            <<<'RESULT'
            .a {
              v: 9, (01: 2);
            }
            RESULT,
            '.a{v:9,(01:2)}',
        ],
        'keyword-names-forwarded-quoted-01' => [
            '@use "sass:meta"; @function f($some-name:9,$rest...){@return ($some-name,meta.keywords($rest));}@function forward($args...){@return f($args...);} .a{v:meta.inspect(forward(("01":2)...));}',
            [],
            null,
            <<<'RESULT'
            .a {
              v: 9, (01: 2);
            }
            RESULT,
            '.a{v:9,(01:2)}',
        ],
        'keyword-names-builtin-explicit' => [
            '@use "sass:string"; .a {v:string.slice($string:abcd,$start_at:2);}',
            [],
            null,
            <<<'RESULT'
            .a {
              v: bcd;
            }
            RESULT,
            '.a{v:bcd}',
        ],
        'keyword-names-builtin-map-underscore' => [
            '@use "sass:string"; .a {v:string.slice((string:abcd,start_at:2)...);}',
            [],
            MissingArgumentException::class,
            'Missing argument $start-at.',
            'Missing argument $start-at.',
        ],
        'keyword-names-builtin-map-hyphen' => [
            '@use "sass:string"; .a {v:string.slice((string:abcd,start-at:2)...);}',
            [],
            null,
            <<<'RESULT'
            .a {
              v: bcd;
            }
            RESULT,
            '.a{v:bcd}',
        ],
        'keyword-names-builtin-unknown' => [
            '@use "sass:math"; .a {v:math.abs((number:1,some_name:2)...);}',
            [],
            UnknownParameterException::class,
            'No parameter named $some_name.',
            'No parameter named $some_name.',
        ],
        'keyword-names-user-explicit' => [
            '@function f($some_name){@return $some-name;} .a {v:f($some_name:2);}',
            [],
            null,
            <<<'RESULT'
            .a {
              v: 2;
            }
            RESULT,
            '.a{v:2}',
        ],
        'keyword-names-user-missing' => [
            '@function f($some-name){@return $some-name;} .a {v:f((some_name:2)...);}',
            [],
            MissingArgumentException::class,
            'Missing argument $some-name.',
            'Missing argument $some-name.',
        ],
        'keyword-names-user-duplicate' => [
            '@function f($some-name){@return $some-name;} .a {v:f(1,(some_name:2)...);}',
            [],
            UnknownParameterException::class,
            'No parameter named $some_name.',
            'No parameter named $some_name.',
        ],
        'keyword-names-mixed-rest' => [
            '@use "sass:meta"; @function f($some-name:9,$args...){@return ($some-name,meta.keywords($args));} .a {v:meta.inspect(f($some_name:1,(some_name:2)...));}',
            [],
            null,
            <<<'RESULT'
            .a {
              v: 1, (some_name: 2);
            }
            RESULT,
            '.a{v:1,(some_name:2)}',
        ],
        'keyword-names-both-literal' => [
            '@use "sass:meta"; @function f($args...){@return meta.keywords($args);} .a {v:meta.inspect(f((some_name:1,some-name:2)...));}',
            [],
            null,
            <<<'RESULT'
            .a {
              v: (some_name: 1, some-name: 2);
            }
            RESULT,
            '.a{v:(some_name:1,some-name:2)}',
        ],
        'keyword-names-mixed-overwrite' => [
            '@use "sass:meta"; @function f($args...){@return meta.keywords($args);} .a {v:meta.inspect(f($some_name:1,(some-name:2)...));}',
            [],
            null,
            <<<'RESULT'
            .a {
              v: (some-name: 2);
            }
            RESULT,
            '.a{v:(some-name:2)}',
        ],
        'keyword-names-saved-user' => [
            '@use "sass:meta"; @function f($some-name:9,$args...){@return ($some-name,meta.keywords($args));} $f:meta.get-function(f); .a {v:meta.inspect(meta.call($f,(some_name:2)...));}',
            [],
            null,
            <<<'RESULT'
            .a {
              v: 9, (some_name: 2);
            }
            RESULT,
            '.a{v:9,(some_name:2)}',
        ],
        'keyword-names-saved-builtin' => [
            '@use "sass:meta"; @use "sass:string"; $f:meta.get-function(slice,$module:string); .a {v:meta.call($f,(string:abcd,start_at:2)...);}',
            [],
            MissingArgumentException::class,
            'Missing argument $start-at.',
            'Missing argument $start-at.',
        ],
        'keyword-names-saved-builtin-explicit' => [
            '@use "sass:meta"; @use "sass:string"; $f:meta.get-function(slice,$module:string); .a {v:meta.call($f,$string:abcd,$start_at:2);}',
            [],
            null,
            <<<'RESULT'
            .a {
              v: bcd;
            }
            RESULT,
            '.a{v:bcd}',
        ],
        'keyword-names-legacy-string' => [
            '@use "sass:meta"; .a {v:meta.call("str-slice",(string:abcd,start_at:2)...);}',
            [],
            MissingArgumentException::class,
            'Missing argument $start-at.',
            'Missing argument $start-at.',
        ],
        'keyword-names-mixin-rest' => [
            '@use "sass:meta"; @mixin f($some-name:9,$args...){v:meta.inspect(($some-name,meta.keywords($args)));} .a {@include f((some_name:2)...);}',
            [],
            null,
            <<<'RESULT'
            .a {
              v: 9, (some_name: 2);
            }
            RESULT,
            '.a{v:9,(some_name:2)}',
        ],
        'keyword-names-content-rest' => [
            '@use "sass:meta"; @mixin f {@content((some_name:2)...);} .a {@include f using($some-name:9,$args...){v:meta.inspect(($some-name,meta.keywords($args)));}}',
            [],
            null,
            <<<'RESULT'
            .a {
              v: 9, (some_name: 2);
            }
            RESULT,
            '.a{v:9,(some_name:2)}',
        ],
        'keyword-names-saved-mixin' => [
            '@use "sass:meta"; @mixin f($some-name:9,$args...){v:meta.inspect(($some-name,meta.keywords($args)));} $f:meta.get-mixin(f); .a {@include meta.apply($f,(some_name:2)...);}',
            [],
            null,
            <<<'RESULT'
            .a {
              v: 9, (some_name: 2);
            }
            RESULT,
            '.a{v:9,(some_name:2)}',
        ],
        'keyword-names-var-explicit' => [
            ' .a {v:var($some_name:2);}',
            [],
            InvalidCssValueException::class,
            'Plain CSS functions don\'t support keyword arguments.',
            'Plain CSS functions don\'t support keyword arguments.',
        ],
        'keyword-names-ready-once' => [
            '@use "sass:meta"; $count:0; @function value(){$count:$count + 1 !global;@return 2;} @function f($some-name:9,$args...){@return ($some-name,meta.keywords($args));} .a {v:meta.inspect(f((some_name:value())...));count:$count;}',
            [],
            null,
            <<<'RESULT'
            .a {
              v: 9, (some_name: 2);
              count: 1;
            }
            RESULT,
            '.a{v:9,(some_name:2);count:1}',
        ],
        'keyword-names-module-forward' => [
            '@use "forwarded" as f; @use "sass:meta"; .a{v:meta.inspect(f.f((some_name:2)...));}',
            ['/forwarded.scss' => '@forward "target";', '/target.scss' => '@use "sass:meta"; @function f($some-name:9,$args...){@return ($some-name,meta.keywords($args));}'],
            null,
            <<<'RESULT'
            .a {
              v: 9, (some_name: 2);
            }
            RESULT,
            '.a{v:9,(some_name:2)}',
        ],
    ])->with([Style::EXPANDED, Style::COMPRESSED]);
});
