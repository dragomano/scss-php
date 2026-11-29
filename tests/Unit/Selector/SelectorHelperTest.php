<?php

declare(strict_types=1);

use Bugo\SCSS\Selector\SelectorHelper;

describe('SelectorHelper', function () {
    describe('splitList()', function () {
        it('splits comma-separated selectors', function () {
            expect(SelectorHelper::splitList('a, b, c'))->toBe(['a', 'b', 'c']);
        });

        it('trims whitespace from each part', function () {
            expect(SelectorHelper::splitList('  .foo  ,  .bar  '))->toBe(['.foo', '.bar']);
        });

        it('filters empty parts by default', function () {
            expect(SelectorHelper::splitList('a,,b'))->toBe(['a', 'b']);
        });

        it('keeps empty parts when filterEmpty is false', function () {
            expect(SelectorHelper::splitList('a,,b', filterEmpty: false))->toBe(['a', '', 'b']);
        });

        it('handles single selector without commas', function () {
            expect(SelectorHelper::splitList('.foo'))->toBe(['.foo']);
        });

        it('returns empty array for empty string', function () {
            expect(SelectorHelper::splitList(''))->toBe([]);
        });

        it(
            'returns array with empty string when filterEmpty is false and input is empty',
            function () {
                expect(SelectorHelper::splitList('', filterEmpty: false))->toBe(['']);
            },
        );

        it('reindexes array after filtering', function () {
            $result = SelectorHelper::splitList('a,,b');

            expect($result)->toBe(['a', 'b'])
                ->and(array_keys($result))->toBe([0, 1]);
        });

        it('does not split inside parentheses', function () {
            expect(SelectorHelper::splitList(':is(a, b), c'))->toBe([':is(a, b)', 'c']);
        });
    });

    describe('resolveNested()', function () {
        it(
            'returns selector unchanged when selector list is non-empty but parent list becomes empty after filtering',
            function () {
                expect(SelectorHelper::resolveNested('.child, .icon', ', ,'))->toBe(
                    '.child, .icon',
                );
            },
        );

        it(
            'prefixes family-parent selectors and replaces ampersand when resolving selector lists',
            function () {
                expect(SelectorHelper::resolveNested('&:hover, .icon', '.button, .link'))
                    ->toBe('.button:hover, .button .icon, .link:hover, .link .icon');
            },
        );

        it('returns selector unchanged when no ampersand and no commas', function () {
            expect(SelectorHelper::resolveNested('.child', '.parent'))->toBe('.child');
        });

        it('replaces ampersand with parent selector when no commas', function () {
            expect(SelectorHelper::resolveNested('&.active', '.btn'))->toBe('.btn.active');
        });

        it('returns empty selector when selector is empty and no commas', function () {
            expect(SelectorHelper::resolveNested('', '.parent'))->toBe('');
        });

        it('returns empty selector when parent is empty and no commas', function () {
            expect(SelectorHelper::resolveNested('.child', ''))->toBe('.child');
        });

        it('preserves duplicate parent parts like dart sass', function () {
            $result = SelectorHelper::resolveNested('&, &', '.btn');

            expect($result)->toBe('.btn, .btn')
                ->and(array_values(explode(', ', $result)))->toBe(['.btn', '.btn']);
        });

        it('replaces a single ampersand inside parens expanding each parent part', function () {
            expect(SelectorHelper::resolveNested(':is(&)', 'a, b'))->toBe(':is(a, b)');
        });

        it('replaces multiple ampersands inside parens with the full parent list', function () {
            expect(SelectorHelper::resolveNested(':is(&, &) :is(&)', 'a, b'))
                ->toBe(':is(a,  b, a,  b) :is(a,  b)');
        });

        it('expands ampersand variants with quotes, brackets, parens and escapes', function () {
            expect(SelectorHelper::resolveNested('&[a=\'\\q\']> &', 'p, q'))
                ->toBe(
                    'p[a=\'\\q\'] > p, p[a=\'\\q\'] > q, q[a=\'\\q\'] > p, q[a=\'\\q\'] > q',
                );
        });

        it('tracks parenthesized regions when counting and splitting ampersands', function () {
            expect(SelectorHelper::resolveNested('& (z) &', 'p, q'))
                ->toBe('p (z) p, p (z) q, q (z) p, q (z) q');
        });

        it('normalizes combinator spacing escaped outside quotes', function () {
            expect(SelectorHelper::resolveNested('\\&  >  .cls', 'p'))->toBe('\\p > .cls');
        });

        it('normalizes trailing backslash without following char', function () {
            expect(SelectorHelper::resolveNested('&\\', 'p'))->toBe('p\\');
        });
    });

    describe('splitComponents()', function () {
        it(
            'keeps quoted attribute values, parentheses groups and depth as single components',
            function () {
                expect(SelectorHelper::splitComponents('x[a=\'c"d\'] (g h)i'))->toBe([
                    'x[a=\'c"d\']',
                    '(g h)i',
                ]);
            },
        );

        it('treats escaped characters inside quotes as part of the value', function () {
            expect(SelectorHelper::splitComponents('x[a=\'c\\=d\'] y'))->toBe([
                'x[a=\'c\\=d\']',
                'y',
            ]);
        });
    });
});
