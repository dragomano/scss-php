<?php

declare(strict_types=1);

use Bugo\SCSS\Compiler;

describe('Compiler', function () {
    beforeEach(function () {
        $this->compiler = new Compiler();
    });

    describe('compileString()', function () {
        it('preserves multiline comment formatting at the top of the file', function () {
            $source = <<<'SCSS'
            /*
            This is a multiline comment
                that spans multiple lines
            */
            body {
              color: red;
            }
            SCSS;

            $expected = <<<'CSS'
            /*
            This is a multiline comment
                that spans multiple lines
            */
            body {
              color: red;
            }
            CSS;

            expect($this->compiler->compileString($source))->toEqualCss($expected);
        });

        it(
            'keeps selector list entries and line breaks across an inline silent comment',
            function () {
                $source = <<<'SCSS'
                button,
                [type="button"], // note
                [type="reset"],
                [type="submit"] {
                  -webkit-appearance: button;
                }
                SCSS;

                expect($this->compiler->compileString($source))->toEqualCss(
                    /** @lang text */
                    <<<'CSS'
                    button,
                    [type=button],
                    [type=reset],
                    [type=submit] {
                      -webkit-appearance: button;
                    }
                    CSS,
                );
            },
        );
    });
});
