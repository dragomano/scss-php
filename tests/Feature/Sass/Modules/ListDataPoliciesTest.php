<?php

declare(strict_types=1);

use Bugo\SCSS\Compiler;

describe('list separator policies', function () {
    it('preserves explicit empty-list separators when appending with auto', function () {
        $source = <<<'SCSS'
        @use 'sass:list';
        @use 'sass:meta';
        $empty-comma: list.join((), (), comma);
        $empty-slash: list.join((), (), slash);
        .lists {
          append-comma: meta.inspect(list.append($empty-comma, x));
          append-slash: meta.inspect(list.append($empty-slash, x));
          append-bracketed: meta.inspect(list.append([], x));
          comma-separator: list.separator(list.append($empty-comma, x));
          slash-separator: list.separator(list.append($empty-slash, x));
          join-single-space: meta.inspect(list.join([1], (2, 3)));
          join-empty-comma: meta.inspect(list.join($empty-comma, (2 3)));
        }
        SCSS;
        
        $expected = /** @lang text */ <<<'CSS'
        .lists {
          append-comma: (x,);
          append-slash: (x/);
          append-bracketed: [x];
          comma-separator: comma;
          slash-separator: slash;
          join-single-space: [1, 2, 3];
          join-empty-comma: 2, 3;
        }
        CSS;

        expect((new Compiler())->compileString($source))->toEqualCss($expected);
    });
});
