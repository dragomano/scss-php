<?php

declare(strict_types=1);

use Bugo\SCSS\Compiler;
use Bugo\SCSS\Parser\Syntax;
use Tests\Support\MemoryLoader;

describe('Compiler frontend isolation', function () {
    it('normalizes nested Sass modules and parses SCSS after a CSS module', function () {
        $compiler = new Compiler(loader: new MemoryLoader([
            'plain.css'   => '.plain { color: blue; }',
            'nested.sass' => ".nested\n  width: 2px",
            'theme.scss'  => "@use \"nested\";\n// ignored\n.theme { width: 1px; }",
        ]));

        /** @lang text */
        $expected = <<<'CSS'
        .plain {
          color: blue;
        }

        .nested {
          width: 2px;
        }

        .theme {
          width: 1px;
        }

        .root {
          color: red;
        }
        CSS;

        expect(
            $compiler->compileString('@use "plain.css"; @use "theme"; .root { color: red; }'),
        )
            ->toEqualCss($expected);
    });

    it('keeps source syntax independent between successful compilations', function () {
        $compiler = new Compiler();

        expect($compiler->compileString('.plain { width: 1px; }', Syntax::CSS))
            ->toEqualCss(".plain {\n  width: 1px;\n}")
            ->and($compiler->compileString("// ignored\n.scss { width: 2px; }"))
            ->toEqualCss(".scss {\n  width: 2px;\n}")
            ->and($compiler->compileString(".sass\n  width: 3px", Syntax::SASS))
            ->toEqualCss(".sass {\n  width: 3px;\n}");
    });
});
