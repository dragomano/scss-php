<?php

declare(strict_types=1);

use Bugo\SCSS\CompilerContext;
use Bugo\SCSS\Runtime\Environment;
use Bugo\SCSS\Values\SassString;
use Tests\Support\RuntimeFactory;

describe('Selector', function () {
    beforeEach(function () {
        $this->ctx      = new CompilerContext();
        $this->runtime  = RuntimeFactory::createRuntime(context: $this->ctx);
        $this->selector = $this->runtime->selector();
    });

    describe('resolveNestedSelector()', function () {
        it(
            'returns selector unchanged when selector list or parent list is empty',
            function () {
                expect($this->selector->resolveNestedSelector('', '.button'))->toBe('')
                    ->and($this->selector->resolveNestedSelector('.icon', ''))->toBe('.icon');
            },
        );

        it('replaces & with parent selector', function () {
            expect($this->selector->resolveNestedSelector('&:hover', '.button'))
                ->toBe('.button:hover');
        });

        it('returns child unchanged when no & present', function () {
            expect($this->selector->resolveNestedSelector('.icon', '.button'))
                ->toBe('.icon');
        });

        it('handles multiple & references', function () {
            expect($this->selector->resolveNestedSelector('&.active, &:focus', '.btn'))
                ->toContain('.btn.active');
        });
    });

    describe('splitTopLevelSelectorList()', function () {
        it('splits comma-separated selectors', function () {
            expect($this->selector->splitTopLevelSelectorList('.a, .b, .c'))
                ->toBe(['.a', '.b', '.c']);
        });

        it('does not split inside :not()', function () {
            expect($this->selector->splitTopLevelSelectorList('.a, :not(.b, .c), .d'))
                ->toBe(['.a', ':not(.b, .c)', '.d']);
        });

        it('returns single selector as one-element array', function () {
            expect($this->selector->splitTopLevelSelectorList('.only'))
                ->toBe(['.only']);
        });
    });

    describe('optimizeRuleBlock()', function () {
        it('returns short rule blocks unchanged', function () {
            $input = ".a {\n}";

            expect($this->selector->optimizeRuleBlock($input))->toBe($input);
        });

        it(
            'returns two-line rule blocks unchanged even when they contain multiple declarations on one line',
            function () {
                $input = ".a {\n  color: red; margin: 0;";

                expect($this->selector->optimizeRuleBlock($input))->toBe($input);
            },
        );

        it('keeps repeated identical declarations', function () {
            $result = $this->selector->optimizeRuleBlock(
                ".a {\n  color: red;\n  color: red;\n}",
            );

            expect($result)->toBe(".a {\n  color: red;\n  color: red;\n}");
        });

        it('keeps both values when property repeated with different values', function () {
            $result = $this->selector->optimizeRuleBlock(
                ".a {\n  color: red;\n  color: blue;\n}",
            );

            expect($result)->toContain('color: red')
                ->and($result)->toContain('color: blue');
        });

        it('leaves block unchanged when no duplicates', function () {
            $input  = ".a {\n  color: red;\n  margin: 0;\n}";
            $result = $this->selector->optimizeRuleBlock($input);

            expect($result)->toBe($input);
        });

        it('returns blocks without declarations unchanged', function () {
            $input = ".a {\n  .b {\n  }\n}";

            expect($this->selector->optimizeRuleBlock($input))->toBe($input);
        });

        it(
            'returns nested-only blocks with inner blank lines unchanged when no declarations were collected',
            function () {
                $input = ".a {\n\n  .b {\n  }\n}";

                expect($this->selector->optimizeRuleBlock($input))->toBe($input);
            },
        );

        it('removes inner blank lines while keeping repeated declarations', function () {
            $input = ".a {\n  color: red;\n\n  color: red;\n}";

            expect($this->selector->optimizeRuleBlock($input))->toBe(
                ".a {\n  color: red;\n  color: red;\n}",
            );
        });
    });

    describe('optimizeAdjacentSiblingRuleBlocks()', function () {
        it('keeps a trailing sibling block without closing brace unchanged', function () {
            $input = ".a {\n  color: red;\n  margin: 0;";

            expect($this->selector->optimizeAdjacentSiblingRuleBlocks($input))->toBe($input);
        });

        it('keeps adjacent sibling blocks separate when selectors do not match', function () {
            $input = ".a {\n  color: red;\n}\n\n.b {\n  color: blue;\n}";

            expect($this->selector->optimizeAdjacentSiblingRuleBlocks($input))->toBe($input);
        });
    });

    describe('getCurrentParentSelector()', function () {
        it('does not use a Sass variable as the parent selector', function () {
            $env = new Environment();
            $env->getCurrentScope()->setVariable('__parent_selector', new SassString('.fake'));

            expect($this->selector->getCurrentParentSelector($env))->toBeNull();
        });
    });

    describe('normalizeSelectorList()', function () {
        it('returns the selector unchanged when all parts are blank', function () {
            expect($this->selector->normalizeSelectorList(' , , '))->toBe(' , , ');
        });

        it(
            'joins parts with a newline when blank parts between them contain newlines',
            function () {
                expect($this->selector->normalizeSelectorList("a, \n, b"))->toBe("a,\nb");
            },
        );

        it('joins parts with a newline when the previous part ends with one', function () {
            expect($this->selector->normalizeSelectorList("a\n, b"))->toBe("a,\nb");
        });
    });
});
