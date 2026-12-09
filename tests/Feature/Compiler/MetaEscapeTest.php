<?php

declare(strict_types=1);

use Bugo\SCSS\Compiler;
use Bugo\SCSS\Exceptions\InvalidCssValueException;
use Bugo\SCSS\Exceptions\ModuleResolutionException;
use Bugo\SCSS\Exceptions\SassErrorException;
use Bugo\SCSS\Exceptions\UnknownParameterException;
use Tests\Support\ArrayLogger;

describe('meta-escape', function () {
    beforeEach(function () {
        $this->logger   = new ArrayLogger();
        $this->compiler = new Compiler(logger: $this->logger);
    });

    it('warns about lookup names without changing the bindings', function () {
        $scss = <<<'SCSS'
        @use 'sass:meta' as m;
        @use 'sass:string';
        $token\$: blue;
        @function token\$() { @return green; }
        @mixin token\$() { mixin: red; }

        a {
          canonical: m.function-exists(token\$);
          ordinary: m.function-exists('plain');
          quoted: m.function-exists('token\\$');
          noncanonical: m.function-exists(string.unquote('token\\24'));
          invalid: m.function-exists(string.unquote('token$'));
          css-value: m.function-exists(unknown());
          variable: m.variable-exists('token\\$');
          global: m.global-variable-exists('token\\$');
          mixin-exists: m.mixin-exists('token\\$');
          call: m.call(m.get-function('token\\$'));
          @include m.apply(m.get-mixin('token\\$'));
        }
        SCSS;

        expect($this->compiler->compileString($scss))->toEqualCss(<<<'CSS'
        a {
          canonical: true;
          ordinary: false;
          quoted: true;
          noncanonical: false;
          invalid: false;
          css-value: false;
          variable: true;
          global: true;
          mixin-exists: true;
          call: green;
          mixin: red;
        }
        CSS);

        $messages = array_column($this->logger->records, 'message');
        expect(array_column($this->logger->records, 'level'))->toBe(array_fill(0, 9, 'warning'))
            ->and($messages[0])->toStartWith(
                'input.scss:10 >>> [meta-escape] meta.function-exists()',
            )
            ->and($messages[1])->toContain('Use `token\\$` in canonical form.')
            ->and($messages[2])->toContain("isn't a valid CSS identifier")
            ->and($messages[3])->toContain('`unknown()`')
            ->and($messages[4])->toContain('[meta-escape] meta.variable-exists()')
            ->and($messages[5])->toContain('[meta-escape] meta.global-variable-exists()')
            ->and($messages[6])->toContain('[meta-escape] meta.mixin-exists()')
            ->and($messages[7])->toContain('[meta-escape] meta.get-function()')
            ->and($messages[8])->toContain('[meta-escape] meta.get-mixin()');
    });

    it('warns about a string namespace before the lookup fails', function (
        string $call,
        string $name,
        string $namespace = 'bad module',
    ) {
        $source = "@use 'sass:meta' as m; a { result: $call; }";

        expect(fn() => $this->compiler->compileString($source))
            ->toThrow(ModuleResolutionException::class, $namespace)
            ->and($this->logger->records)->toHaveCount(1)
            ->and($this->logger->records[0]['message'])->toContain(
                "[meta-escape] meta.$name()",
            );
    })->with([
        ['m.get-module("bad module")', 'get-module'],
        ['m.module-functions("bad module")', 'get-module'],
        ['m.module-mixins("bad module")', 'get-module'],
        ['m.module-variables("bad module")', 'get-module'],
        ['m.get-function("foo", $module: "bad module")', 'get-function'],
        ['m.get-function("foo!", false, "bad module")', 'get-function'],
        ['m.get-mixin("foo", $module: "bad module")', 'get-module'],
        ['m.function-exists("foo", $module: "bad module")', 'function-exists'],
        ['m.function-exists("foo", $module: bad())', 'function-exists', 'bad()'],
    ]);

    it('accepts module values and preserves the deprecated global lookup warning', function () {
        $scss = <<<'SCSS'
        @use 'sass:math';
        @use 'sass:meta';
        a {
          module: meta.function-exists('abs', meta.get-module('math'));
          legacy: function-exists('bad name');
          feature: meta.feature-exists('bad name');
        }
        SCSS;

        expect($this->compiler->compileString($scss))->toEqualCss(<<<'CSS'
        a {
          module: true;
          legacy: false;
          feature: false;
        }
        CSS)
            ->and($this->logger->records)->toHaveCount(2)
            ->and($this->logger->records[0]['message'])->toContain(
                'function-exists() is deprecated',
            )
            ->and($this->logger->records[1]['message'])->toContain(
                '[meta-escape] meta.function-exists()',
            );
    });

    it('warns once per risky map key across callable forwarding', function () {
        $scss = <<<'SCSS'
        @use 'sass:meta';
        @function echo-keyword($token\$) { @return $token\$; }
        @function forward-keywords($args...) { @return echo-keyword($args...); }
        @mixin echo-keyword($token\$) { mixin: $token\$; }
        @mixin forward-content() { @content(('token\\$': 6)...); }
        a {
          canonical: echo-keyword((token\$: 2)...);
          forwarded: forward-keywords(('token\\$': 3)...);
          indirect: meta.call(meta.get-function('echo-keyword'), ('token\\$': 4)...);
          @include meta.apply(meta.get-mixin('echo-keyword'), ('token\\$': 5)...);
          @include forward-content() using ($token\$) { content: $token\$; }
        }
        SCSS;

        expect($this->compiler->compileString($scss))->toEqualCss(<<<'CSS'
        a {
          canonical: 2;
          forwarded: 3;
          indirect: 4;
          mixin: 5;
          content: 6;
        }
        CSS);

        $messages = array_column($this->logger->records, 'message');
        expect($messages)->toHaveCount(4);

        foreach ($messages as $message) {
            expect($message)->toContain('[meta-escape] Function calls', 'an argument name');
        }
    });

    it(
        'warns before a rejected keyword for builtin calls but not CSS calls',
        function (string $import, string $function) {
            $scss = <<<'SCSS'
            @use 'sass:list' IMPORT_SUFFIX;
            @use 'sass:string';
            a { result: NTH((list: (x, y), n: 1, string.unquote('bad\\24'): 0)...); }
            SCSS;

            $scss = str_replace([' IMPORT_SUFFIX', 'NTH'], [$import, $function], $scss);
            expect(fn() => $this->compiler->compileString($scss))->toThrow(
                UnknownParameterException::class,
            )
                ->and($this->logger->records)->toHaveCount(1)
                ->and($this->logger->records[0]['message'])->toContain(
                    '[meta-escape]',
                    'Use `bad\\$`',
                );

            $this->logger->records = [];

            expect(
                fn() => $this->compiler->compileString(
                    'a { result: css-only(("bad name": 1)...); }',
                ),
            )
                ->toThrow(InvalidCssValueException::class)
                ->and($this->logger->records)->toBeEmpty();
        },
    )->with([
        ['', 'list.nth'],
        [' as *', 'nth'],
    ]);

    it(
        'warns only for keys reached before spread expansion fails',
        function (string $map, int $warnings) {
            $source = '@function f($rest...) { @return 1; } a { result: f((' . $map . ')...); }';

            expect(fn() => $this->compiler->compileString($source))
                ->toThrow(
                    SassErrorException::class,
                    'Keyword argument names from spread maps must be strings',
                )
                ->and($this->logger->records)->toHaveCount($warnings);
        },
    )->with([
        ['"bad name": 1, 1: 2', 1],
        ['1: 2, "bad name": 1', 0],
    ]);
});
