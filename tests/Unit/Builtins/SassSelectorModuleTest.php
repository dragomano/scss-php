<?php

declare(strict_types=1);

use Bugo\SCSS\Builtins\SassSelectorModule;
use Bugo\SCSS\Exceptions\BuiltinArgumentException;
use Bugo\SCSS\Exceptions\MissingArgumentException;
use Bugo\SCSS\Exceptions\SassErrorException;
use Bugo\SCSS\Exceptions\UnknownParameterException;
use Bugo\SCSS\Exceptions\UnknownSassFunctionException;
use Bugo\SCSS\Values\SassBoolean;
use Bugo\SCSS\Values\SassList;
use Bugo\SCSS\Values\SassNull;
use Bugo\SCSS\Values\SassString;
use Bugo\SCSS\Values\SassValue;

function renderSelectorValue(SassValue $node): string
{
    if ($node instanceof SassNull) {
        return 'null';
    }

    if ($node instanceof SassString) {
        return $node->value;
    }

    /** @var SassList $node */
    return implode(', ', array_map(
        static function (SassValue $complex): string {
            if ($complex instanceof SassString) {
                return $complex->value;
            }

            /** @var SassList $complex */
            return implode(' ', array_map(
                static fn(SassValue $part): string => $part->value,
                $complex->items,
            ));
        },
        $node->items,
    ));
}

describe('SassSelectorModule', function () {
    beforeEach(function () {
        $this->module = new SassSelectorModule();
    });

    it('exposes metadata', function () {
        expect($this->module->getName())->toBe('selector')
            ->and($this->module->getFunctions())->toBe([
                'append',
                'extend',
                'is-superselector',
                'nest',
                'parse',
                'replace',
                'simple-selectors',
                'unify',
            ])
            ->and($this->module->getGlobalAliases())->toBe([
                'is-superselector' => 'is-superselector',
                'simple-selectors' => 'simple-selectors',
                'selector-append'  => 'append',
                'selector-extend'  => 'extend',
                'selector-nest'    => 'nest',
                'selector-parse'   => 'parse',
                'selector-replace' => 'replace',
                'selector-unify'   => 'unify',
            ]);
    });

    it('rejects calls to unexported methods after validating named arguments', function () {
        $value = new SassString('.example');

        expect(fn() => $this->module->call('selectorTextArgument', [$value], []))
            ->toThrow(
                UnknownSassFunctionException::class,
                "Unknown sass:selector function 'selectorTextArgument'.",
            )
            ->and(fn() => $this->module->call('selectorTextArgument', [], ['value' => $value]))
            ->toThrow(UnknownParameterException::class, 'No parameter named $value.');
    });

    it('evaluates append', function () {
        $result = $this->module->call(
            'append',
            [new SassString('.btn'), new SassString('.primary')],
            [],
        );

        expect(renderSelectorValue($result))->toBe('.btn.primary');
    });

    it('requires arguments for append and rejects parent references', function () {
        expect(fn() => $this->module->call('append', [], []))
            ->toThrow(BuiltinArgumentException::class)
            ->and(fn() => $this->module->call(
                'append',
                [
                    new SassString('.card'),
                    new SassString('&:hover'),
                ],
                [],
            ), )
            ->toThrow(SassErrorException::class);
    });

    it('evaluates extend', function () {
        $result = $this->module->call(
            'extend',
            [
                new SassString('.button .icon'),
                new SassString('.icon'),
                new SassString('.glyph'),
            ],
            [],
        );

        expect(renderSelectorValue($result))->toBe('.button .icon, .button .glyph');
    });

    it('requires arguments for extend and rejects complex targets', function () {
        expect(fn() => $this->module->call(
            'extend',
            [
                new SassString('.button'),
                new SassString('.icon'),
            ],
            [],
        ), )
            ->toThrow(MissingArgumentException::class)
            ->and(fn() => $this->module->call(
                'extend',
                [
                    new SassString('.button .icon'),
                    new SassString('> .icon'),
                    new SassString('.glyph'),
                ],
                [],
            ), )
            ->toThrow(SassErrorException::class, 'Complex selectors may not be extended.');
    });

    it('extends selectors intelligently for nested and incompatible cases', function () {
        $result = $this->module->call(
            'extend',
            [
                new SassString('p.info, .guide .info, main.content .info'),
                new SassString('.info'),
                new SassString('.content nav.sidebar'),
            ],
            [],
        );

        expect(renderSelectorValue($result))->toBe(
            'p.info, .guide .info, .guide .content nav.sidebar, .content .guide nav.sidebar, main.content .info, main.content nav.sidebar',
        );
    });

    it('evaluates is-superselector', function () {
        $result = $this->module->call(
            'is-superselector',
            [new SassString('.btn'), new SassString('.btn.primary')],
            [],
        );

        expect($result)->toBeInstanceOf(SassBoolean::class)
            ->and($result->value)->toBeTrue();
    });

    it(
        'requires two selectors for is-superselector and returns true for equal selectors',
        function () {
            $result = $this->module->call(
                'is-superselector',
                [new SassString('.btn'), new SassString('.btn')],
                [],
            );

            expect($result->value)->toBeTrue()
                ->and(fn() => $this->module->call(
                    'is-superselector',
                    [
                        new SassString('.btn'),
                    ],
                    [],
                ), )
                ->toThrow(MissingArgumentException::class);
        },
    );

    it('evaluates nest', function () {
        $result = $this->module->call(
            'nest',
            [new SassString('.card'), new SassString('&:hover')],
            [],
        );

        expect(renderSelectorValue($result))->toBe('.card:hover');
    });

    it('requires arguments for nest', function () {
        expect(fn() => $this->module->call('nest', [], []))
            ->toThrow(BuiltinArgumentException::class);
    });

    it('evaluates parse', function () {
        $result = $this->module->call(
            'parse',
            [new SassString('  .card   >  .title ')],
            [],
        );

        expect(renderSelectorValue($result))->toBe('.card > .title');
    });

    it('evaluates replace', function () {
        $result = $this->module->call(
            'replace',
            [
                new SassString('.button .icon'),
                new SassString('.icon'),
                new SassString('.badge'),
            ],
            [],
        );

        expect(renderSelectorValue($result))->toBe('.button .badge');
    });

    it('rejects complex replacement targets', function () {
        expect(fn() => $this->module->call(
            'replace',
            [
                new SassString('.button > .icon'),
                new SassString('> .icon'),
                new SassString('> .badge'),
            ],
            [],
        ))->toThrow(SassErrorException::class);
    });

    it('extends with a complex extender', function () {
        $result = $this->module->call(
            'extend',
            [
                new SassString('.button .icon'),
                new SassString('.icon'),
                new SassString('> .badge'),
            ],
            [],
        );

        expect(renderSelectorValue($result))->toBe('.button .icon, .button > .badge');
    });

    it('keeps the selector unchanged when extend does not find the target', function () {
        $result = $this->module->call(
            'extend',
            [
                new SassString('.button .label'),
                new SassString('.icon'),
                new SassString('> .badge'),
            ],
            [],
        );

        expect(renderSelectorValue($result))->toBe('.button .label');
    });

    it('requires arguments for replace', function () {
        expect(fn() => $this->module->call(
            'replace',
            [
                new SassString('.button'),
                new SassString('.icon'),
            ],
            [],
        ), )
            ->toThrow(MissingArgumentException::class);
    });

    it('evaluates simple-selectors', function () {
        $result = $this->module->call(
            'simple-selectors',
            [new SassString('.btn.primary:hover')],
            [],
        );

        expect($result)->toBeInstanceOf(SassList::class)
            ->and($result->separator)->toBe('comma')
            ->and($result->items[0]->value)->toBe('.btn')
            ->and($result->items[1]->value)->toBe('.primary')
            ->and($result->items[2]->value)->toBe(':hover');
    });

    it('requires a string selector for simple-selectors', function () {
        expect(fn() => $this->module->call('simple-selectors', [], []))
            ->toThrow(MissingArgumentException::class)
            ->and(fn() => $this->module->call('simple-selectors', [new SassList([])], []))
            ->toThrow(SassErrorException::class);
    });

    it('evaluates unify', function () {
        $result = $this->module->call(
            'unify',
            [new SassString('.button'), new SassString('.primary')],
            [],
        );

        expect(renderSelectorValue($result))->toBe('.button.primary');
    });

    it('requires two string selectors for unify and rejects parent references', function () {
        expect(fn() => $this->module->call('unify', [new SassString('.button')], []))
            ->toThrow(MissingArgumentException::class)
            ->and($this->module->call(
                'unify',
                [new SassList([]), new SassString('.button')],
                [],
            ), )
            ->toBeInstanceOf(SassNull::class)
            ->and(fn() => $this->module->call(
                'unify',
                [
                    new SassString('.button'),
                    new SassString('&:hover'),
                ],
                [],
            ), )
            ->toThrow(SassErrorException::class);
    });

    it('unifies complex selectors as intersection', function () {
        $result = $this->module->call(
            'unify',
            [new SassString('.warning a'), new SassString('main a')],
            [],
        );

        expect(renderSelectorValue($result))->toBe('.warning main a, main .warning a');
    });

    it(
        'unifies selectors with leading combinators and returns null when incompatible',
        function () {
            $leading = $this->module->call(
                'unify',
                [new SassString('> .c'), new SassString('.d')],
                [],
            );
            $incompatible = $this->module->call(
                'unify',
                [new SassString('a'), new SassString('b')],
                [],
            );
            $empty = $this->module->call(
                'unify',
                [new SassString(''), new SassString('.button')],
                [],
            );

            expect(renderSelectorValue($leading))->toBe('> .c.d')
                ->and($incompatible)->toBeInstanceOf(SassNull::class)
                ->and($empty)->toBeInstanceOf(SassNull::class);
        },
    );

    it('falls back when structured replacement target has no selector tokens', function () {
        $result = $this->module->call(
            'replace',
            [new SassString('.button'), new SassString('#'), new SassString('.badge')],
            [],
        );

        expect(renderSelectorValue($result))->toBe('.button');
    });

    it('prunes covered ancestor compounds while unifying selectors', function () {
        $result = $this->module->call(
            'unify',
            [new SassString('.foo .bar'), new SassString('.foo .baz')],
            [],
        );

        expect(renderSelectorValue($result))->toBe('.foo .bar.baz');
    });

    it('rejects bogus compounds in simple-selectors', function () {
        expect(fn() => $this->module->call('simple-selectors', [new SassString('.')], []))
            ->toThrow(SassErrorException::class);
    });
});

describe('SassSelectorModule edge cases', function () {
    beforeEach(function () {
        $this->module = new SassSelectorModule();
    });

    it('rejects complex replacement target with multiple compounds', function () {
        expect(fn() => $this->module->call(
            'replace',
            [new SassString('.a .b'), new SassString('.x .y'), new SassString('.z')],
            [],
        ))->toThrow(SassErrorException::class, "Can't extend complex selector .x .y.");
    });

    it('rejects parent selectors in extend and replace', function () {
        expect(fn() => $this->module->call(
            'extend',
            [
                new SassString('.a'),
                new SassString('.b'),
                new SassString('&'),
            ],
            [],
        ), )
            ->toThrow(SassErrorException::class, "Parent selectors aren't allowed here.")
            ->and(fn() => $this->module->call(
                'replace',
                [
                    new SassString('.a'),
                    new SassString('&'),
                    new SassString('.b'),
                ],
                [],
            ), )
            ->toThrow(SassErrorException::class, "Parent selectors aren't allowed here.");
    });

    it('rejects unbalanced selector syntax', function () {
        expect(fn() => $this->module->call('parse', [new SassString('a)')], []))
            ->toThrow(SassErrorException::class, 'expected more input.')
            ->and(fn() => $this->module->call('parse', [new SassString('.a]')], []))
            ->toThrow(SassErrorException::class, 'expected more input.');
    });

    it('normalizes quoted and bracketed syntax when parsing', function () {
        $quoted  = $this->module->call(
            'parse',
            [new SassString('a[foo="("]')],
            [],
        );
        $pseudo  = $this->module->call(
            'nest',
            [new SassString('.a'), new SassString(':foo("x&y")')],
            [],
        );
        $attrib  = $this->module->call(
            'nest',
            [new SassString('.a'), new SassString('[b="c"]')],
            [],
        );
        $nested  = $this->module->call(
            'nest',
            [new SassString('.a'), new SassString('[[b]]')],
            [],
        );

        expect(renderSelectorValue($quoted))->toBe('a[foo="("]')
            ->and(renderSelectorValue($pseudo))->toBe('.a :foo("x&y")')
            ->and(renderSelectorValue($attrib))->toBe('.a [b="c"]')
            ->and(renderSelectorValue($nested))->toBe('.a [[b]]');
    });

    it('describes invalid selector values with a nested list of non-strings', function () {
        expect(fn() => $this->module->call(
            'parse',
            [
                new SassList(
                    [new SassString('.a'), SassNull::instance()],
                    'space',
                    true,
                ),
            ],
            [],
        ), )
            ->toThrow(SassErrorException::class, '.a nullNode is not a valid selector');
    });

    it('rejects appending child selectors with leading combinators', function () {
        expect(fn() => $this->module->call(
            'append',
            [
                new SassString('.a'),
                new SassString('> .b'),
            ],
            [],
        ), )
            ->toThrow(SassErrorException::class, "Can't append > .b to .a.")
            ->and(fn() => $this->module->call(
                'append',
                [
                    new SassString('.a'),
                    new SassString('+'),
                ],
                [],
            ), )
            ->toThrow(SassErrorException::class, "Can't append + to .a.");
    });

    it('rejects appending namespaced and universal child selectors', function () {
        expect(fn() => $this->module->call(
            'append',
            [
                new SassString('.a'),
                new SassString('ns|b'),
            ],
            [],
        ), )
            ->toThrow(SassErrorException::class, "Can't append ns|b to .a.")
            ->and(fn() => $this->module->call(
                'append',
                [
                    new SassString('.a'),
                    new SassString('*'),
                ],
                [],
            ), )
            ->toThrow(SassErrorException::class, "Can't append * to .a.");
    });

    it('applies leading combinators when nesting parent references', function () {
        $withParentRef = $this->module->call(
            'nest',
            [new SassString('.a'), new SassString('> &.b')],
            [],
        );
        $alreadyLead   = $this->module->call(
            'nest',
            [new SassString('> .x'), new SassString('> &:y')],
            [],
        );

        expect(renderSelectorValue($withParentRef))->toBe('> .a.b')
            ->and(renderSelectorValue($alreadyLead))->toBe('> .x:y');
    });

    it('expands escaped parent references across multiple parents', function () {
        $single = $this->module->call(
            'nest',
            [new SassString('.a'), new SassString('x\\&y')],
            [],
        );
        $empty  = $this->module->call(
            'nest',
            [new SassString(''), new SassString('x\\&y')],
            [],
        );

        expect(renderSelectorValue($single))->toBe('.a')
            ->and(renderSelectorValue($empty))->toBe('x\\&y');
    });

    it('resolves escaped pseudo tokens containing parent references', function () {
        $noParen = $this->module->call(
            'nest',
            [new SassString('.a'), new SassString('&((a):b\\&\\)')],
            [],
        );
        $noAmp   = $this->module->call(
            'nest',
            [new SassString('.a'), new SassString('&:a\\&(b)')],
            [],
        );

        expect(renderSelectorValue($noParen))->toBe('.aa.a')
            ->and(renderSelectorValue($noAmp))->toBe('.a.a');
    });

    it('rejects trailing-combinator parents in compound selectors', function () {
        expect(fn() => $this->module->call(
            'nest',
            [
                new SassString('.a>'),
                new SassString('&.c'),
            ],
            [],
        ), )
            ->toThrow(
                SassErrorException::class,
                "can't be used as a parent in a compound selector",
            );
    });

    it('keeps parent reference when parent compound has no tokens', function () {
        $result = $this->module->call(
            'nest',
            [new SassString('#'), new SassString('&.c')],
            [],
        );

        expect(renderSelectorValue($result))->toBe('&.c');
    });

    it('deduplicates identical complexes after nesting and unifying', function () {
        $unified = $this->module->call(
            'unify',
            [new SassString('.a,.a'), new SassString('.b')],
            [],
        );
        $nested  = $this->module->call(
            'nest',
            [new SassString('.a, .a'), new SassString('&.b')],
            [],
        );

        expect(renderSelectorValue($unified))->toBe('.a.b')
            ->and(renderSelectorValue($nested))->toBe('.a.b');
    });

    it('resolves parent references inside pseudo selector arguments', function () {
        $single = $this->module->call(
            'nest',
            [new SassString('.a'), new SassString('a:not(&)')],
            [],
        );
        $multi  = $this->module->call(
            'nest',
            [new SassString('.a, .b'), new SassString('a:not(&)')],
            [],
        );

        expect(renderSelectorValue($single))->toBe('a:not(.a)')
            ->and(renderSelectorValue($multi))->toBe('a:not(.a, .b)');
    });
});
