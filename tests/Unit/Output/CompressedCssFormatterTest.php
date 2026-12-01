<?php

declare(strict_types=1);

use Bugo\SCSS\Output\CompressedCssFormatter;

describe('CompressedCssFormatter', function () {
    beforeEach(function () {
        $this->format = (new CompressedCssFormatter())->format(...);
    });

    describe('format()', function () {
        it('strips whitespace between declarations', function () {
            $css = ".a {\n  color: red;\n  margin: 0;\n}";

            expect(($this->format)($css))->toBe('.a{color:red;margin:0}');
        });

        it('removes trailing semicolon before closing brace', function () {
            expect(($this->format)('.a { color: red; }'))->toBe('.a{color:red}');
        });

        it('removes regular comments', function () {
            expect(($this->format)('.a { /* comment */ color: red; }'))->toBe('.a{color:red}');
        });

        it('preserves bang-important comments', function () {
            $css = '/*! license */ .a { color: red; }';

            expect(($this->format)($css))->toBe('/*! license */.a{color:red}');
        });

        it('keeps trailing content when a regular comment is not closed', function () {
            expect(($this->format)('.a{/* unclosed'))->toBe('.a{/* unclosed');
        });

        it('trims surrounding whitespace from result', function () {
            expect(($this->format)('  .a{color:red}  '))->toBe('.a{color:red}');
        });

        it('keeps spaces inside calc() expressions', function () {
            $css = '.a { width: calc(100% - 20px); }';

            expect(($this->format)($css))->toBe('.a{width:calc(100% - 20px)}');
        });

        it('preserves quoted string content as-is', function () {
            $css = '.a { content: "hello world"; }';

            expect(($this->format)($css))->toBe('.a{content:"hello world"}');
        });

        it('keeps escaped quotes inside strings', function () {
            $css = '.a { content: "a\"b"; color: red; }';

            expect(($this->format)($css))->toBe('.a{content:"a\"b";color:red}');
        });

        it('keeps spaces between selector and block', function () {
            expect(($this->format)('.a .b { color: red; }'))->toBe('.a .b{color:red}');
        });

        it('skips space before preserved comments that follow a value', function () {
            $css = '.a{width:calc(1px /*!keep*/ / 2px)}';

            expect(($this->format)($css))->toBe('.a{width:calc(1px/*!keep*//2px)}');
        });

        it('keeps a terminal semicolon when no non-space character follows it', function () {
            expect(($this->format)('@charset "UTF-8";'))->toBe('@charset "UTF-8";');
        });

        it(
            'removes trailing semicolon before closing brace even with extra whitespace',
            function () {
                expect(($this->format)('.a{color:red; }'))->toBe('.a{color:red}');
            },
        );

        it('skips space before multiplication or division operator inside calc', function () {
            $css = '.a{width:calc(1px *2px)}';

            expect(($this->format)($css))->toBe('.a{width:calc(1px*2px)}');
        });

        it('does not skip space for non-calc context multiplication', function () {
            $css = '.a{content:"hello" * 2}';

            expect(($this->format)($css))->toBe('.a{content:"hello" * 2}');
        });

        it('treats digits as math operand start in calc expressions', function () {
            $css = '.a{width:calc(1px/ 2)}';

            expect(($this->format)($css))->toBe('.a{width:calc(1px/2)}');
        });

        it('treats letters as math operand start in calc expressions', function () {
            $css = '.a{width:calc(1px * a)}';

            expect(($this->format)($css))->toBe('.a{width:calc(1px*a)}');
        });

        it('treats percent as math operand start in calc expressions', function () {
            $css = '.a{width:calc(100% / 2)}';

            expect(($this->format)($css))->toBe('.a{width:calc(100%/2)}');
        });

        it('treats dollar sign as math operand start in calc expressions', function () {
            $css = '.a{width:calc(1px * $var)}';

            expect(($this->format)($css))->toBe('.a{width:calc(1px*$var)}');
        });

        it('treats minus as math operand start in calc expressions', function () {
            $css = '.a{width:calc(1px * -1)}';

            expect(($this->format)($css))->toBe('.a{width:calc(1px*-1)}');
        });

        it('treats hash as math operand start in calc expressions', function () {
            $css = '.a{width:calc(1px * #foo)}';

            expect(($this->format)($css))->toBe('.a{width:calc(1px*#foo)}');
        });

        it('treats dot as math operand start in calc expressions', function () {
            $css = '.a{width:calc(1px * .5)}';

            expect(($this->format)($css))->toBe('.a{width:calc(1px*.5)}');
        });

        it('treats open paren as math operand start in calc expressions', function () {
            $css = '.a{width:calc(1px * (1 + 2))}';

            expect(($this->format)($css))->toBe('.a{width:calc(1px*(1 + 2))}');
        });

        it('preserves whitespace between filter functions', function () {
            $css = '.a { filter: hue-rotate(0deg) saturate(100%); }';

            expect(($this->format)($css))->toBe('.a{filter:hue-rotate(0deg) saturate(100%)}');
        });

        it('preserves dimensions in calculations and function arguments', function () {
            $css = '.a { width: calc(100% - 0px); flex: 0px; }';

            expect(($this->format)($css))->toBe('.a{width:calc(100% - 0px);flex:0px}');
        });
    });
});
