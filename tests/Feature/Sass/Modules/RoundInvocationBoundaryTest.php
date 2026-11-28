<?php

declare(strict_types=1);

use Bugo\SCSS\Compiler;
use Bugo\SCSS\CompilerOptions;
use Bugo\SCSS\Exceptions\DuplicateArgumentException;
use Bugo\SCSS\Exceptions\MissingArgumentException;
use Bugo\SCSS\Exceptions\TooManyArgumentsException;
use Bugo\SCSS\Output\CustomOutputProfile;
use Bugo\SCSS\Output\OutputProfiles;
use Bugo\SCSS\Style;
use Tests\Support\MemoryLoader;

describe('CSS and Sass round invocation boundaries', function () {
    it('preserves CSS calculations, Sass binding and compiler reuse', function (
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
        'round-boundaries-saved-0' => [
            '@use "sass:meta"; $f:meta.get-function("round"); .a {v:meta.call($f);}',
            [],
            MissingArgumentException::class,
            'Missing argument $number.',
            'Missing argument $number.',
        ],
        'round-boundaries-qualified-0' => [
            '@use "sass:math"; .a {v:math.round();}',
            [],
            MissingArgumentException::class,
            'Missing argument $number.',
            'Missing argument $number.',
        ],
        'round-boundaries-direct-3' => [
            '.a {v:round(1.5);}',
            [],
            null,
            <<<'RESULT'
            .a {
              v: 2;
            }
            RESULT,
            '.a{v:2}',
        ],
        'round-boundaries-saved-3' => [
            '@use "sass:meta"; $f:meta.get-function("round"); .a {v:meta.call($f,1.5);}',
            [],
            null,
            <<<'RESULT'
            .a {
              v: 2;
            }
            RESULT,
            '.a{v:2}',
        ],
        'round-boundaries-qualified-3' => [
            '@use "sass:math"; .a {v:math.round(1.5);}',
            [],
            null,
            <<<'RESULT'
            .a {
              v: 2;
            }
            RESULT,
            '.a{v:2}',
        ],
        'round-boundaries-direct-6' => [
            '.a {v:round(15px,10px);}',
            [],
            null,
            <<<'RESULT'
            .a {
              v: 20px;
            }
            RESULT,
            '.a{v:20px}',
        ],
        'round-boundaries-saved-6' => [
            '@use "sass:meta"; $f:meta.get-function("round"); .a {v:meta.call($f,15px,10px);}',
            [],
            TooManyArgumentsException::class,
            'Only 1 argument allowed, but 2 were passed.',
            'Only 1 argument allowed, but 2 were passed.',
        ],
        'round-boundaries-qualified-6' => [
            '@use "sass:math"; .a {v:math.round(15px,10px);}',
            [],
            TooManyArgumentsException::class,
            'Only 1 argument allowed, but 2 were passed.',
            'Only 1 argument allowed, but 2 were passed.',
        ],
        'round-boundaries-direct-9' => [
            '.a {v:round(nearest,15px,10px);}',
            [],
            null,
            <<<'RESULT'
            .a {
              v: 20px;
            }
            RESULT,
            '.a{v:20px}',
        ],
        'round-boundaries-saved-9' => [
            '@use "sass:meta"; $f:meta.get-function("round"); .a {v:meta.call($f,nearest,15px,10px);}',
            [],
            TooManyArgumentsException::class,
            'Only 1 argument allowed, but 3 were passed.',
            'Only 1 argument allowed, but 3 were passed.',
        ],
        'round-boundaries-qualified-9' => [
            '@use "sass:math"; .a {v:math.round(nearest,15px,10px);}',
            [],
            TooManyArgumentsException::class,
            'Only 1 argument allowed, but 3 were passed.',
            'Only 1 argument allowed, but 3 were passed.',
        ],
        'round-boundaries-direct-12' => [
            '.a {v:round(1,2,3,4);}',
            [],
            TooManyArgumentsException::class,
            'Only 3 arguments allowed, but 4 were passed.',
            'Only 3 arguments allowed, but 4 were passed.',
        ],
        'round-boundaries-saved-12' => [
            '@use "sass:meta"; $f:meta.get-function("round"); .a {v:meta.call($f,1,2,3,4);}',
            [],
            TooManyArgumentsException::class,
            'Only 1 argument allowed, but 4 were passed.',
            'Only 1 argument allowed, but 4 were passed.',
        ],
        'round-boundaries-qualified-12' => [
            '@use "sass:math"; .a {v:math.round(1,2,3,4);}',
            [],
            TooManyArgumentsException::class,
            'Only 1 argument allowed, but 4 were passed.',
            'Only 1 argument allowed, but 4 were passed.',
        ],
        'round-boundaries-direct-15' => [
            '.a {v:round(var(--size));}',
            [],
            null,
            <<<'RESULT'
            .a {
              v: round(var(--size));
            }
            RESULT,
            '.a{v:round(var(--size))}',
        ],
        'round-boundaries-direct-18' => [
            '.a {v:round(var(--size),10px);}',
            [],
            null,
            <<<'RESULT'
            .a {
              v: round(var(--size), 10px);
            }
            RESULT,
            '.a{v:round(var(--size),10px)}',
        ],
        'round-boundaries-saved-18' => [
            '@use "sass:meta"; $f:meta.get-function("round"); .a {v:meta.call($f,var(--size),10px);}',
            [],
            TooManyArgumentsException::class,
            'Only 1 argument allowed, but 2 were passed.',
            'Only 1 argument allowed, but 2 were passed.',
        ],
        'round-boundaries-qualified-18' => [
            '@use "sass:math"; .a {v:math.round(var(--size),10px);}',
            [],
            TooManyArgumentsException::class,
            'Only 1 argument allowed, but 2 were passed.',
            'Only 1 argument allowed, but 2 were passed.',
        ],
        'round-boundaries-direct-21' => [
            '.a {v:round(nearest,var(--size),var(--step));}',
            [],
            null,
            <<<'RESULT'
            .a {
              v: round(nearest, var(--size), var(--step));
            }
            RESULT,
            '.a{v:round(nearest,var(--size),var(--step))}',
        ],
        'round-boundaries-saved-21' => [
            '@use "sass:meta"; $f:meta.get-function("round"); .a {v:meta.call($f,nearest,var(--size),var(--step));}',
            [],
            TooManyArgumentsException::class,
            'Only 1 argument allowed, but 3 were passed.',
            'Only 1 argument allowed, but 3 were passed.',
        ],
        'round-boundaries-qualified-21' => [
            '@use "sass:math"; .a {v:math.round(nearest,var(--size),var(--step));}',
            [],
            TooManyArgumentsException::class,
            'Only 1 argument allowed, but 3 were passed.',
            'Only 1 argument allowed, but 3 were passed.',
        ],
        'round-boundaries-direct-24' => [
            '.a {v:round(15px,var(--step));}',
            [],
            null,
            <<<'RESULT'
            .a {
              v: round(15px, var(--step));
            }
            RESULT,
            '.a{v:round(15px,var(--step))}',
        ],
        'round-boundaries-saved-24' => [
            '@use "sass:meta"; $f:meta.get-function("round"); .a {v:meta.call($f,15px,var(--step));}',
            [],
            TooManyArgumentsException::class,
            'Only 1 argument allowed, but 2 were passed.',
            'Only 1 argument allowed, but 2 were passed.',
        ],
        'round-boundaries-qualified-24' => [
            '@use "sass:math"; .a {v:math.round(15px,var(--step));}',
            [],
            TooManyArgumentsException::class,
            'Only 1 argument allowed, but 2 were passed.',
            'Only 1 argument allowed, but 2 were passed.',
        ],
        'round-boundaries-direct-27' => [
            '.a {v:round(1,$number:2);}',
            [],
            DuplicateArgumentException::class,
            'Argument $number was passed both by position and by name.',
            'Argument $number was passed both by position and by name.',
        ],
        'round-boundaries-saved-27' => [
            '@use "sass:meta"; $f:meta.get-function("round"); .a {v:meta.call($f,1,$number:2);}',
            [],
            DuplicateArgumentException::class,
            'Argument $number was passed both by position and by name.',
            'Argument $number was passed both by position and by name.',
        ],
        'round-boundaries-qualified-27' => [
            '@use "sass:math"; .a {v:math.round(1,$number:2);}',
            [],
            DuplicateArgumentException::class,
            'Argument $number was passed both by position and by name.',
            'Argument $number was passed both by position and by name.',
        ],
        'round-boundaries-direct-30' => [
            '.a {v:round($number:1.5);}',
            [],
            null,
            <<<'RESULT'
            .a {
              v: 2;
            }
            RESULT,
            '.a{v:2}',
        ],
        'round-boundaries-saved-30' => [
            '@use "sass:meta"; $f:meta.get-function("round"); .a {v:meta.call($f,$number:1.5);}',
            [],
            null,
            <<<'RESULT'
            .a {
              v: 2;
            }
            RESULT,
            '.a{v:2}',
        ],
        'round-boundaries-qualified-30' => [
            '@use "sass:math"; .a {v:math.round($number:1.5);}',
            [],
            null,
            <<<'RESULT'
            .a {
              v: 2;
            }
            RESULT,
            '.a{v:2}',
        ],
        'round-boundaries-direct-33' => [
            '.a {v:round(1,2,$number:3);}',
            [],
            DuplicateArgumentException::class,
            'Argument $number was passed both by position and by name.',
            'Argument $number was passed both by position and by name.',
        ],
        'round-boundaries-saved-33' => [
            '@use "sass:meta"; $f:meta.get-function("round"); .a {v:meta.call($f,1,2,$number:3);}',
            [],
            DuplicateArgumentException::class,
            'Argument $number was passed both by position and by name.',
            'Argument $number was passed both by position and by name.',
        ],
        'round-boundaries-qualified-33' => [
            '@use "sass:math"; .a {v:math.round(1,2,$number:3);}',
            [],
            DuplicateArgumentException::class,
            'Argument $number was passed both by position and by name.',
            'Argument $number was passed both by position and by name.',
        ],
        'round-boundaries-direct-36' => [
            '.a {v:round(1,2,3,$extra:false);}',
            [],
            TooManyArgumentsException::class,
            'Only 1 positional argument allowed, but 3 were passed.',
            'Only 1 positional argument allowed, but 3 were passed.',
        ],
        'round-boundaries-saved-36' => [
            '@use "sass:meta"; $f:meta.get-function("round"); .a {v:meta.call($f,1,2,3,$extra:false);}',
            [],
            TooManyArgumentsException::class,
            'Only 1 positional argument allowed, but 3 were passed.',
            'Only 1 positional argument allowed, but 3 were passed.',
        ],
        'round-boundaries-qualified-36' => [
            '@use "sass:math"; .a {v:math.round(1,2,3,$extra:false);}',
            [],
            TooManyArgumentsException::class,
            'Only 1 positional argument allowed, but 3 were passed.',
            'Only 1 positional argument allowed, but 3 were passed.',
        ],
        'round-boundaries-direct-42' => [
            '.a {v:round(false,2);}',
            [],
            TooManyArgumentsException::class,
            'Only 1 argument allowed, but 2 were passed.',
            'Only 1 argument allowed, but 2 were passed.',
        ],
        'round-boundaries-saved-42' => [
            '@use "sass:meta"; $f:meta.get-function("round"); .a {v:meta.call($f,false,2);}',
            [],
            TooManyArgumentsException::class,
            'Only 1 argument allowed, but 2 were passed.',
            'Only 1 argument allowed, but 2 were passed.',
        ],
        'round-boundaries-qualified-42' => [
            '@use "sass:math"; .a {v:math.round(false,2);}',
            [],
            TooManyArgumentsException::class,
            'Only 1 argument allowed, but 2 were passed.',
            'Only 1 argument allowed, but 2 were passed.',
        ],
        'round-boundaries-direct-45' => [
            '.a {v:round("foo",2);}',
            [],
            TooManyArgumentsException::class,
            'Only 1 argument allowed, but 2 were passed.',
            'Only 1 argument allowed, but 2 were passed.',
        ],
        'round-boundaries-saved-45' => [
            '@use "sass:meta"; $f:meta.get-function("round"); .a {v:meta.call($f,"foo",2);}',
            [],
            TooManyArgumentsException::class,
            'Only 1 argument allowed, but 2 were passed.',
            'Only 1 argument allowed, but 2 were passed.',
        ],
        'round-boundaries-qualified-45' => [
            '@use "sass:math"; .a {v:math.round("foo",2);}',
            [],
            TooManyArgumentsException::class,
            'Only 1 argument allowed, but 2 were passed.',
            'Only 1 argument allowed, but 2 were passed.',
        ],
        'round-boundaries-saved-48' => [
            '@use "sass:meta"; $f:meta.get-function("round"); .a {v:meta.call($f,1,2,3);}',
            [],
            TooManyArgumentsException::class,
            'Only 1 argument allowed, but 3 were passed.',
            'Only 1 argument allowed, but 3 were passed.',
        ],
        'round-boundaries-qualified-48' => [
            '@use "sass:math"; .a {v:math.round(1,2,3);}',
            [],
            TooManyArgumentsException::class,
            'Only 1 argument allowed, but 3 were passed.',
            'Only 1 argument allowed, but 3 were passed.',
        ],
        'round-boundaries-direct-51' => [
            '.a {v:round((a:1),2);}',
            [],
            TooManyArgumentsException::class,
            'Only 1 argument allowed, but 2 were passed.',
            'Only 1 argument allowed, but 2 were passed.',
        ],
        'round-boundaries-saved-51' => [
            '@use "sass:meta"; $f:meta.get-function("round"); .a {v:meta.call($f,(a:1),2);}',
            [],
            TooManyArgumentsException::class,
            'Only 1 argument allowed, but 2 were passed.',
            'Only 1 argument allowed, but 2 were passed.',
        ],
        'round-boundaries-qualified-51' => [
            '@use "sass:math"; .a {v:math.round((a:1),2);}',
            [],
            TooManyArgumentsException::class,
            'Only 1 argument allowed, but 2 were passed.',
            'Only 1 argument allowed, but 2 were passed.',
        ],
        'round-boundaries-uppercase' => [
            '.a {v:ROUND(var(--size),var(--step));}',
            [],
            null,
            <<<'RESULT'
            .a {
              v: round(var(--size), var(--step));
            }
            RESULT,
            '.a{v:round(var(--size),var(--step))}',
        ],
        'round-boundaries-saved-css' => [
            '@use "sass:meta"; $f:meta.get-function("round",$css:true); .a {v:meta.call($f,1,2,3,4);}',
            [],
            null,
            <<<'RESULT'
            .a {
              v: round(1, 2, 3, 4);
            }
            RESULT,
            '.a{v:round(1,2,3,4)}',
        ],
        'round-boundaries-string-call' => [
            '@use "sass:meta"; .a {v:meta.call("round",15px,10px);}',
            [],
            TooManyArgumentsException::class,
            'Only 1 argument allowed, but 2 were passed.',
            'Only 1 argument allowed, but 2 were passed.',
        ],
        'round-boundaries-alias' => [
            '@use "sass:meta"; @use "sass:math" as numbers; $f:meta.get-function("round",$module:numbers); .a {v:meta.call($f,15px,10px);}',
            [],
            TooManyArgumentsException::class,
            'Only 1 argument allowed, but 2 were passed.',
            'Only 1 argument allowed, but 2 were passed.',
        ],
        'round-boundaries-export' => [
            '@use "sass:meta"; @use "sass:math"; @use "sass:map"; $f:map.get(meta.module-functions("math"),"round"); .a {v:meta.call($f,15px,10px);}',
            [],
            TooManyArgumentsException::class,
            'Only 1 argument allowed, but 2 were passed.',
            'Only 1 argument allowed, but 2 were passed.',
        ],
        'round-boundaries-shadow' => [
            '@use "sass:meta"; @function round($first,$second){@return $first+$second;} .a {v:round(1,2); s:meta.call(meta.get-function("round"),3,4);}',
            [],
            null,
            <<<'RESULT'
            .a {
              v: 3;
              s: 7;
            }
            RESULT,
            '.a{v:3;s:7}',
        ],
        'round-boundaries-forwarded' => [
            '@use "forwarded" as f; .a {v:f.n-round(1,2);}',
            ['/forwarded.scss' => '@forward "sass:math" as n-*;'],
            TooManyArgumentsException::class,
            'Only 1 argument allowed, but 2 were passed.',
            'Only 1 argument allowed, but 2 were passed.',
        ],
        'round-boundaries-star' => [
            '@use "sass:meta"; @use "sass:math" as *; .a {v:meta.call(meta.get-function("round"),1,2);}',
            [],
            TooManyArgumentsException::class,
            'Only 1 argument allowed, but 2 were passed.',
            'Only 1 argument allowed, but 2 were passed.',
        ],
        'round-boundaries-nested' => [
            '.a {v:calc(round(var(--size),var(--step)) + 1px);}',
            [],
            null,
            <<<'RESULT'
            .a {
              v: calc(round(var(--size), var(--step)) + 1px);
            }
            RESULT,
            '.a{v:calc(round(var(--size),var(--step)) + 1px)}',
        ],
        'round-boundaries-interpolated' => [
            '.a {v:#{round}(1,2,3,4);}',
            [],
            null,
            <<<'RESULT'
            .a {
              v: round(1, 2, 3, 4);
            }
            RESULT,
            '.a{v:round(1,2,3,4)}',
        ],
        'round-boundaries-shape-0' => [
            '.a {v:round(foo,2);}',
            [],
            null,
            <<<'RESULT'
            .a {
              v: round(foo, 2);
            }
            RESULT,
            '.a{v:round(foo,2)}',
        ],
        'round-boundaries-shape-1' => [
            '.a {v:round(up,foo,2);}',
            [],
            null,
            <<<'RESULT'
            .a {
              v: round(up, foo, 2);
            }
            RESULT,
            '.a{v:round(up,foo,2)}',
        ],
        'round-boundaries-shape-3' => [
            '.a {v:round("up",1,2);}',
            [],
            TooManyArgumentsException::class,
            'Only 1 argument allowed, but 3 were passed.',
            'Only 1 argument allowed, but 3 were passed.',
        ],
        'round-boundaries-shape-4' => [
            '.a {v:round(env(safe-area-inset-top),2);}',
            [],
            null,
            <<<'RESULT'
            .a {
              v: round(env(safe-area-inset-top), 2);
            }
            RESULT,
            '.a{v:round(env(safe-area-inset-top),2)}',
        ],
        'round-boundaries-shape-6' => [
            '.a {v:round(#fff,2);}',
            [],
            TooManyArgumentsException::class,
            'Only 1 argument allowed, but 2 were passed.',
            'Only 1 argument allowed, but 2 were passed.',
        ],
        'round-boundaries-shape-7' => [
            '.a {v:round(1,false);}',
            [],
            TooManyArgumentsException::class,
            'Only 1 argument allowed, but 2 were passed.',
            'Only 1 argument allowed, but 2 were passed.',
        ],
        'round-boundaries-shape-8' => [
            '.a {v:round(nearest,1,false);}',
            [],
            TooManyArgumentsException::class,
            'Only 1 argument allowed, but 3 were passed.',
            'Only 1 argument allowed, but 3 were passed.',
        ],
        'round-boundaries-shape-9' => [
            '.a {v:round(false,1,2,3);}',
            [],
            TooManyArgumentsException::class,
            'Only 1 argument allowed, but 4 were passed.',
            'Only 1 argument allowed, but 4 were passed.',
        ],
        'round-boundaries-shape-10' => [
            '.a {v:round(var(--bundle));}',
            [],
            null,
            <<<'RESULT'
            .a {
              v: round(var(--bundle));
            }
            RESULT,
            '.a{v:round(var(--bundle))}',
        ],
        'round-boundaries-shape-11' => [
            '.a {v:round(up,var(--bundle));}',
            [],
            null,
            <<<'RESULT'
            .a {
              v: round(up, var(--bundle));
            }
            RESULT,
            '.a{v:round(up,var(--bundle))}',
        ],
        'round-boundaries-shape-12' => [
            '.a {v:round(1,2,3,4,$number:5);}',
            [],
            DuplicateArgumentException::class,
            'Argument $number was passed both by position and by name.',
            'Argument $number was passed both by position and by name.',
        ],
        'round-boundaries-locked' => [
            '@use "sass:meta"; @use "sass:math"; @function round($a,$b){@return $a+$b;} $f:meta.get-function("round"); @function round($a){@return $a*10;} .a {locked:meta.call($f,1,2); current:round(3); builtin:math.round(1.5);}',
            [],
            null,
            <<<'RESULT'
            .a {
              locked: 3;
              current: 30;
              builtin: 2;
            }
            RESULT,
            '.a{locked:3;current:30;builtin:2}',
        ],
        'round-boundaries-css-shadow' => [
            '@use "sass:meta"; @function round($a,$b){@return $a+$b;} $f:meta.get-function("round",$css:true); .a {v:meta.call($f,1,2,3,4);}',
            [],
            null,
            <<<'RESULT'
            .a {
              v: round(1, 2, 3, 4);
            }
            RESULT,
            '.a{v:round(1,2,3,4)}',
        ],
    ])->with([Style::EXPANDED, Style::COMPRESSED]);
});
