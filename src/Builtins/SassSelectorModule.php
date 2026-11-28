<?php

declare(strict_types=1);

namespace Bugo\SCSS\Builtins;

use Bugo\SCSS\Exceptions\BuiltinArgumentException;
use Bugo\SCSS\Exceptions\SassErrorException;
use Bugo\SCSS\Exceptions\UnknownSassFunctionException;
use Bugo\SCSS\Output\ValueSerializer;
use Bugo\SCSS\Runtime\BuiltinCallContext;
use Bugo\SCSS\Selector\SelectorComponent;
use Bugo\SCSS\Selector\SelectorTokenizer;
use Bugo\SCSS\Values\AstValueDescriber;
use Bugo\SCSS\Values\SassBoolean;
use Bugo\SCSS\Values\SassList;
use Bugo\SCSS\Values\SassNull;
use Bugo\SCSS\Values\SassString;
use Bugo\SCSS\Values\SassValue;
use Bugo\SCSS\Values\SassValueType;

use function array_filter;
use function array_flip;
use function array_map;
use function array_slice;
use function array_unique;
use function array_values;
use function count;
use function explode;
use function implode;
use function in_array;
use function lcfirst;
use function str_contains;
use function str_ends_with;
use function str_replace;
use function str_starts_with;
use function strlen;
use function strpos;
use function substr;
use function trim;

/**
 * @phpstan-import-type Complex from SelectorTokenizer
 * @phpstan-type  SelectorList       array<int, Complex>
 * @phpstan-type  NestedSelectorList array<int, SelectorList>
 *
 * @psalm-import-type Complex from SelectorTokenizer
 * @psalm-type        SelectorList = array<int, Complex>
 * @psalm-type        NestedSelectorList = array<int, SelectorList>
 */
final class SassSelectorModule extends AbstractModule
{
    private const FUNCTIONS = [
        'append',
        'extend',
        'is-superselector',
        'nest',
        'parse',
        'replace',
        'simple-selectors',
        'unify',
    ];

    private const GLOBAL_FUNCTIONS = ['is-superselector', 'simple-selectors'];

    private const GLOBAL_ALIASES = [
        'selector-append'  => 'append',
        'selector-extend'  => 'extend',
        'selector-nest'    => 'nest',
        'selector-parse'   => 'parse',
        'selector-replace' => 'replace',
        'selector-unify'   => 'unify',
    ];

    /** @var array<string, array<string, bool>> */
    private const PARAMETERS = [
        'extend'           => ['selector' => true, 'extendee' => true, 'extender' => true],
        'is-superselector' => ['super' => true, 'sub' => true],
        'parse'            => ['selector' => true],
        'replace'          => ['selector' => true, 'original' => true, 'replacement' => true],
        'simple-selectors' => ['selector' => true],
        'unify'            => ['selector1' => true, 'selector2' => true],
    ];

    public function __construct(private readonly SelectorTokenizer $tokenizer = new SelectorTokenizer()) {}

    public function getName(): string
    {
        return 'selector';
    }

    public function getFunctions(): array
    {
        return self::FUNCTIONS;
    }

    public function getGlobalAliases(): array
    {
        return $this->globalAliases(self::GLOBAL_FUNCTIONS, self::GLOBAL_ALIASES);
    }

    /**
     * @param array<int, SassValue> $positional
     * @param array<array-key, SassValue> $named
     */
    public function call(
        string $name,
        array $positional,
        array $named,
        ?BuiltinCallContext $context = null,
    ): SassValue {
        $previousContext = $this->beginBuiltinCall($name, $context);

        try {
            if (in_array(
                $name,
                ['append', 'nest'],
                true,
            ) && $positional === []) {
                throw new BuiltinArgumentException(
                    '$selectors: At least one selector must be passed.',
                );
            }

            $parameters = self::PARAMETERS[$name] ?? null;
            $positional = BuiltinArgumentBinder::bind(
                $positional,
                $named,
                $parameters,
            )->validatedPositional();

            return match ($name) {
                'append'           => $this->append($positional, $context),
                'extend'           => $this->extend($positional, $context),
                'is-superselector' => $this->isSuperselector($positional, $context),
                'nest'             => $this->nest($positional, $context),
                'parse'            => $this->parse($positional, $context),
                'replace'          => $this->replace($positional, $context),
                'simple-selectors' => $this->simpleSelectors($positional, $context),
                'unify'            => $this->unify($positional, $context),
                default            => throw new UnknownSassFunctionException('selector', $name),
            };
        } finally {
            $this->endBuiltinCall($previousContext);
        }
    }

    /**
     * @param array<int, SassValue> $positional
     */
    private function append(array $positional, ?BuiltinCallContext $context): SassValue
    {
        $this->warnAboutDeprecatedSelectorFunction($context, 'append', $positional);

        $parent = $this->assertSelector($positional[0]);

        for ($i = 1; $i < count($positional); $i++) {
            $child  = $this->assertSelector($positional[$i]);
            $parent = $this->appendSelectors($parent, $child);
        }

        return $this->selectorListNode($parent);
    }

    /**
     * @param array<int, SassValue> $positional
     */
    private function extend(array $positional, ?BuiltinCallContext $context): SassValue
    {
        $this->warnAboutDeprecatedSelectorFunction($context, 'extend', $positional);

        $selector = $this->selectorTextArgument($positional[0]);
        $target   = $this->selectorTextArgument($positional[1]);
        $source   = $this->selectorTextArgument($positional[2]);

        $this->assertNoParentSelector($selector);
        $this->assertNoParentSelector($target);
        $this->assertNoParentSelector($source);

        foreach ($this->tokenizer->splitAtTopLevel(
            $target,
            [','],
            true,
        ) as $targetPart) {
            if ($this->hasUnsupportedTopLevelCombinator($targetPart)) {
                throw new SassErrorException(
                    'Complex selectors may not be extended. Use a simple selector target in @extend.',
                );
            }

            $compounds = $this->splitSelectorCompounds($targetPart);

            if (count($compounds) > 1) {
                throw new SassErrorException(
                    'Complex selectors may not be extended. Use a simple selector target in @extend.',
                );
            }
        }

        $result         = [];
        $variantsByPart = [];
        $targets        = $this->tokenizer->splitAtTopLevel(
            $target,
            [','],
            true,
        );
        $extenders      = $this->tokenizer->splitAtTopLevel(
            $source,
            [','],
            true,
        );
        $parts          = $this->tokenizer->splitAtTopLevel(
            $selector,
            [','],
            true,
        );

        foreach ($parts as $partIndex => $part) {
            foreach ($this->tokenizer->extendSelectorPartByTargets(
                $part,
                $targets,
                $extenders,
            ) as $extendedPart) {
                if (! in_array(
                    $extendedPart,
                    $variantsByPart[$partIndex] ?? [],
                    true,
                )) {
                    $variantsByPart[$partIndex][] = $extendedPart;
                }
            }
        }

        $allVariants = [];

        foreach ($variantsByPart as $partVariants) {
            foreach ($partVariants as $variant) {
                $allVariants[] = $variant;
            }
        }

        $survivors = array_flip($this->tokenizer->trimExtendedVariants($allVariants));

        foreach ($parts as $partIndex => $part) {
            $hasOutput = false;

            foreach ($variantsByPart[$partIndex] ?? [] as $variant) {
                if (isset($survivors[$variant])) {
                    $result[] = $variant;
                    $hasOutput = true;
                }
            }

            if (! $hasOutput) {
                $result[] = $this->tokenizer->normalizeExtendPart($part);
            }
        }

        return $this->selectorListNode(
            $this->tokenizer->parseSelectorList(
                implode(', ', array_values(array_unique($result))),
            ),
        );
    }

    /**
     * @param array<int, SassValue> $positional
     */
    private function isSuperselector(
        array $positional,
        ?BuiltinCallContext $context,
    ): SassValue {
        $this->warnAboutDeprecatedSelectorFunction($context, 'is-superselector', $positional);

        $super = $this->assertSelector($positional[0]);
        $sub   = $this->assertSelector($positional[1]);

        return SassBoolean::fromBool($this->tokenizer->listsAreSuperselectors($super, $sub));
    }

    /**
     * @param array<int, SassValue> $positional
     */
    private function nest(array $positional, ?BuiltinCallContext $context): SassValue
    {
        $this->warnAboutDeprecatedSelectorFunction($context, 'nest', $positional);

        $parent = $this->assertSelector($positional[0], true);

        if (count($positional) === 1) {
            return $this->selectorListNode($parent);
        }

        for ($i = 1; $i < count($positional); $i++) {
            $child  = $this->assertSelector($positional[$i], true);
            $parent = $this->nestWithin($parent, $child);
        }

        return $this->selectorListNode($parent);
    }

    /**
     * @param array<int, SassValue> $positional
     */
    private function parse(array $positional, ?BuiltinCallContext $context): SassValue
    {
        $this->warnAboutDeprecatedSelectorFunction($context, 'parse', $positional);

        return $this->selectorListNode($this->assertSelector($positional[0]));
    }

    /**
     * @param array<int, SassValue> $positional
     */
    private function replace(array $positional, ?BuiltinCallContext $context): SassValue
    {
        $this->warnAboutDeprecatedSelectorFunction($context, 'replace', $positional);

        $selector    = $this->selectorTextArgument($positional[0]);
        $original    = $this->selectorTextArgument($positional[1]);
        $replacement = $this->selectorTextArgument($positional[2]);

        $this->assertNoParentSelector($selector);
        $this->assertNoParentSelector($original);
        $this->assertNoParentSelector($replacement);

        $complexes = $this->tokenizer->splitAtTopLevel($selector, [',']);

        foreach ($this->tokenizer->splitAtTopLevel($original, [',']) as $target) {
            if ($this->hasUnsupportedTopLevelCombinator($target)) {
                throw new SassErrorException("Can't extend complex selector $target.");
            }

            if (count($this->splitSelectorCompounds($target)) > 1) {
                throw new SassErrorException("Can't extend complex selector $target.");
            }

            $complexes = $this->tokenizer->replaceSelectorTargetInComplexes(
                $complexes,
                $target,
                $replacement,
            );
        }

        return $this->selectorListNode(
            $this->tokenizer->parseSelectorList(
                implode(', ', array_values(array_unique($complexes))),
            ),
        );
    }

    /**
     * @param array<int, SassValue> $positional
     */
    private function simpleSelectors(
        array $positional,
        ?BuiltinCallContext $context,
    ): SassValue {
        $this->warnAboutDeprecatedSelectorFunction($context, 'simple-selectors', $positional);

        $complexes = $this->assertSelector($positional[0]);

        if (
            count($complexes) !== 1
            || count($complexes[0]) !== 1
            || ($complexes[0][0]->lead ?? '') !== ''
            || $complexes[0][0]->comb !== ''
        ) {
            throw new SassErrorException('expected selector.');
        }

        $tokens = $this->tokenizer->tokenizeCompound($complexes[0][0]->sel);

        if ($tokens === []) {
            throw new SassErrorException('expected selector.');
        }

        return new SassList(
            array_map(
                fn(string $token): SassValue => new SassString($token),
                array_values($tokens),
            ),
            'comma',
        );
    }

    /**
     * @param array<int, SassValue> $positional
     */
    private function unify(array $positional, ?BuiltinCallContext $context): SassValue
    {
        $this->warnAboutDeprecatedSelectorFunction($context, 'unify', $positional);

        $first  = $this->assertSelector($positional[0]);
        $second = $this->assertSelector($positional[1]);

        $result = [];

        foreach ($first as $firstComplex) {
            foreach ($second as $secondComplex) {
                $unified = $this->tokenizer->unifyComplexes($firstComplex, $secondComplex);

                if ($unified !== null) {
                    $result = [...$result, ...$unified];
                }
            }
        }

        if ($result === []) {
            return SassNull::instance();
        }

        return $this->selectorListNode($this->uniqueComplexes($result));
    }

    /**
     * @param array<int, SassValue> $positional
     */
    private function warnAboutDeprecatedSelectorFunction(
        ?BuiltinCallContext $context,
        string $name,
        array $positional,
    ): void {
        if (! ($this->activeBuiltinContext?->isGlobalBuiltinCall() ?? true)) {
            return;
        }

        $suggestions = $this->deprecatedSelectorSuggestion($name, $positional);

        $context?->warnAboutDeprecatedBuiltinFunction(
            $this->activeBuiltinContext->builtinDisplayName ?? 'selector.' . $name,
            $suggestions,
        );
    }

    /**
     * @param array<int, SassValue> $positional
     */
    private function deprecatedSelectorSuggestion(string $name, array $positional): string
    {
        $rawArguments = $this->activeBuiltinContext?->rawPositionalArguments();

        $arguments = $rawArguments === null
            ? array_map((new ValueSerializer())->serialize(...), $positional)
            : AstValueDescriber::describeArguments($rawArguments);

        return 'selector.' . $name . '(' . implode(', ', $arguments) . ')';
    }

    /**
     * @return SelectorList
     */
    private function assertSelector(SassValue $value, bool $allowParent = false): array
    {
        $text = $this->selectorTextArgument($value);

        if (! $allowParent && $this->tokenizer->textContainsParentSelector($text)) {
            throw new SassErrorException("Parent selectors aren't allowed here.");
        }

        if (! $this->isBalancedSelectorSyntax($text)) {
            throw new SassErrorException('expected more input.');
        }

        return $this->tokenizer->parseSelectorList(
            $this->tokenizer->normalizeAdjacentSelectorCompounds($text),
        );
    }

    private function selectorTextArgument(SassValue $value): string
    {
        return $this->normalizeSelector($this->selectorValueToText($value));
    }

    private function assertNoParentSelector(string $text): void
    {
        if ($this->tokenizer->textContainsParentSelector($text)) {
            throw new SassErrorException("Parent selectors aren't allowed here.");
        }
    }

    private function selectorValueToText(SassValue $value): string
    {
        if ($value instanceof SassString) {
            return $value->value;
        }

        if ($value instanceof SassList && ! $value->bracketed) {
            $separator = $value->separator === 'comma' ? ', ' : ' ';
            $parts     = [];

            foreach ($value->items as $item) {
                $parts[] = $this->selectorValueToText($item);
            }

            return implode($separator, $parts);
        }

        throw new SassErrorException(
            $this->displayValue($value)
            . " is not a valid selector: it must be a string,\na list of strings, or a list of lists of strings.",
        );
    }

    private function displayValue(SassValue $value): string
    {
        if ($value instanceof SassList) {
            $parts = [];

            foreach ($value->items as $item) {
                $parts[] = $this->displayValue($item);
            }

            return implode($value->separator === 'comma' ? ', ' : ' ', $parts);
        }

        if ($value instanceof SassString) {
            return (new ValueSerializer())->serialize($value);
        }

        $classParts = explode('\\', SassValueType::diagnosticName($value));

        return lcfirst($classParts[count($classParts) - 1]);
    }

    /**
     * @param SelectorList $complexes
     */
    private function selectorListNode(array $complexes): SassList
    {
        $items = [];

        foreach ($complexes as $components) {
            $parts = [];
            $lead  = $components[0]->lead ?? '';

            if ($lead !== '') {
                foreach (explode(' ', $lead) as $piece) {
                    if ($piece !== '') {
                        $parts[] = new SassString($piece);
                    }
                }
            }

            foreach ($components as $component) {
                if ($component->sel !== '') {
                    $parts[] = new SassString($component->sel);
                }

                if ($component->comb !== '') {
                    foreach (explode(' ', $component->comb) as $piece) {
                        if ($piece !== '') {
                            $parts[] = new SassString($piece);
                        }
                    }
                }
            }

            $inner = new SassList($parts, 'space');

            $items[] = $inner;
        }

        $listNode = new SassList($items, 'comma');

        return $listNode;
    }

    /**
     * @param SelectorList $parent
     * @param SelectorList $child
     * @return SelectorList
     */
    private function appendSelectors(array $parent, array $child): array
    {
        $rewrittenChildren = [];

        foreach ($child as $childComplex) {
            $firstChildComponent = $childComplex[0];

            $childLead = $firstChildComponent->lead ?? '';

            if ($childLead !== '') {
                throw new SassErrorException(
                    "Can't append {$this->tokenizer->complexComponentsToString($childComplex)}"
                    . " to {$this->tokenizer->complexesToString($parent)}.",
                );
            }

            $prepared = $this->prependParentToCompound($childComplex[0]->sel);

            if ($prepared === null) {
                throw new SassErrorException(
                    "Can't append {$this->tokenizer->complexComponentsToString($childComplex)}"
                    . " to {$this->tokenizer->complexesToString($parent)}.",
                );
            }

            $rewritten = [new SelectorComponent($prepared, $childComplex[0]->comb)];

            foreach (array_slice($childComplex, 1) as $extra) {
                $rewritten[] = $extra;
            }

            $rewrittenChildren[] = $rewritten;
        }

        return $this->uniqueComplexes($this->nestWithin($parent, $rewrittenChildren));
    }

    private function prependParentToCompound(string $sel): ?string
    {
        if (in_array(
            $sel[0],
            ['.', '#', '%', ':', '['],
            true,
        )) {
            return '&' . $sel;
        }

        if (str_contains($sel, '|') || $sel === '*') {
            return null;
        }

        return '&' . $sel;
    }

    /**
     * @param SelectorList $parent
     * @param SelectorList $child
     * @return SelectorList
     */
    private function nestWithin(array $parent, array $child): array
    {
        $groups = [];

        foreach ($child as $childComplex) {
            if (! $this->complexContainsParentSelector($childComplex)) {
                $group = [];

                foreach ($parent as $parentComplex) {
                    $group[] = $this->concatenateComplexes($parentComplex, $childComplex);
                }

                $groups[] = $group;

                continue;
            }

            $newComplexes = [];

            foreach ($childComplex as $component) {
                $resolvedSelectors = $this->nestWithinCompound($component->sel, $parent);

                if ($resolvedSelectors === null) {
                    if ($newComplexes === []) {
                        $newComplexes = [
                            [new SelectorComponent($component->sel, $component->comb)],
                        ];
                    } else {
                        $newComplexes = $this->appendComponentToGroups(
                            $newComplexes,
                            $component,
                        );
                    }

                    continue;
                }

                $withCombinators = $this->applyCombinatorToVariants(
                    $resolvedSelectors,
                    $component->comb,
                );

                if ($newComplexes === []) {
                    $newComplexes = $withCombinators;
                } else {
                    $newComplexes = $this->combineComplexGroups(
                        $newComplexes,
                        $withCombinators,
                    );
                }
            }

            $lead = $childComplex[0]->lead ?? '';

            if ($lead !== '') {
                $newComplexes = $this->applyLeadingCombinator($newComplexes, $lead);
            }

            $groups[] = $newComplexes;
        }

        return $this->uniqueComplexes($this->flattenVertically($groups));
    }

    /**
     * @param SelectorList $groups
     * @param SelectorComponent $component
     * @return SelectorList
     */
    private function appendComponentToGroups(
        array $groups,
        SelectorComponent $component,
    ): array {
        foreach ($groups as $index => $group) {
            $groups[$index] = [...$group, $component];
        }

        return $groups;
    }

    /**
     * @param SelectorList $variants
     * @return SelectorList
     */
    private function applyCombinatorToVariants(array $variants, string $combinator): array
    {
        $result = [];

        foreach ($variants as $variant) {
            $last = $variant[count($variant) - 1];

            $result[] = [
                ...array_slice($variant, 0, -1),
                new SelectorComponent($last->sel, $combinator, $last->lead),
            ];
        }

        return $result;
    }

    /**
     * @param SelectorList $bases
     * @param SelectorList $extensions
     * @return SelectorList
     */
    private function combineComplexGroups(array $bases, array $extensions): array
    {
        $combined = [];

        foreach ($bases as $base) {
            foreach ($extensions as $extension) {
                $combined[] = $this->concatenateComplexes($base, $extension);
            }
        }

        return $combined;
    }

    /**
     * @param SelectorList $complexes
     * @return SelectorList
     */
    private function applyLeadingCombinator(array $complexes, string $lead): array
    {
        foreach ($complexes as $index => $complex) {
            $first = $complex[0];

            if (($first->lead ?? '') !== '') {
                continue;
            }

            $complexes[$index] = [
                new SelectorComponent($first->sel, $first->comb, $lead),
                ...array_slice($complex, 1),
            ];
        }

        return $complexes;
    }

    /**
     * @param NestedSelectorList $groups
     * @return SelectorList
     */
    private function flattenVertically(array $groups): array
    {
        $queues = array_values(array_filter($groups, fn(array $group): bool => $group !== []));

        if (count($queues) <= 1) {
            return $queues[0] ?? [];
        }

        $result = [];

        while ($queues !== []) {
            $remaining = [];

            foreach ($queues as $queue) {
                $result[] = $queue[0];

                if (count($queue) > 1) {
                    $remaining[] = array_slice($queue, 1);
                }
            }

            $queues = $remaining;
        }

        return $result;
    }

    /**
     * @param SelectorList $parent
     * @return SelectorList|null
     */
    private function nestWithinCompound(string $sel, array $parent): ?array
    {
        if ($sel === '' || ! $this->stringContainsParent($sel)) {
            return null;
        }

        if (! str_starts_with($sel, '&')) {
            $variants = $this->resolveCompoundRemainder($sel, $parent);

            if ($variants === []) {
                return null;
            }

            $results = [];

            foreach ($variants as $variantTokens) {
                $results[] = [new SelectorComponent(implode('', $variantTokens), '')];
            }

            return $results;
        }

        $rest   = substr($sel, 1);
        $suffix = '';
        $length = strlen($rest);
        $pos    = 0;

        while ($pos < $length && $this->isSuffixCharacter($rest[$pos])) {
            $suffix .= $rest[$pos];

            $pos++;
        }

        $rest = substr($rest, $pos);

        if ($suffix === '' && $rest === '') {
            return $parent;
        }

        $variants = $this->resolveCompoundRemainder($rest, $parent);
        $results  = [];

        foreach ($parent as $parentComplex) {
            $lastIndex = count($parentComplex) - 1;

            if ($parentComplex[$lastIndex]->comb !== '') {
                throw new SassErrorException(
                    "Selector \"{$this->tokenizer->complexComponentsToString($parentComplex)}\""
                    . " can't be used as a parent in a compound selector.",
                );
            }

            $tokens = $this->tokenizer->tokenizeCompound($parentComplex[$lastIndex]->sel);

            if ($tokens === []) {
                continue;
            }

            $lastToken    = $tokens[count($tokens) - 1];
            $prefixTokens = array_slice($tokens, 0, -1);

            if ($suffix !== '') {
                $lastToken .= $suffix;
            }

            foreach ($variants as $variantTokens) {
                $resolved = [
                    ...array_slice($parentComplex, 0, -1),
                    new SelectorComponent(
                        implode('', [...$prefixTokens, $lastToken, ...$variantTokens]),
                        '',
                    ),
                ];

                $parentLead = $parentComplex[0]->lead ?? '';

                if ($parentLead !== '') {
                    $resolved[0] = new SelectorComponent(
                        $resolved[0]->sel,
                        $resolved[0]->comb,
                        $parentLead,
                    );
                }

                $results[] = $resolved;
            }
        }

        return $results === [] ? null : $results;
    }

    /**
     * @param SelectorList $parent
     * @return array<int, array<int, string>>
     */
    private function resolveCompoundRemainder(string $text, array $parent): array
    {
        if ($text === '') {
            return [[]];
        }

        $replacements = [];

        foreach ($parent as $parentComplex) {
            $replacements[] = $this->tokenizer->complexComponentsToString($parentComplex);
        }

        $variants = [[]];

        foreach ($this->tokenizer->tokenizeCompound($text) as $token) {
            if (! $this->stringContainsParent($token)) {
                foreach ($variants as $index => $variant) {
                    $variants[$index][] = $token;
                }

                continue;
            }

            $pseudoReplacement = $this->resolveParentInPseudoToken($token, $replacements);

            if ($pseudoReplacement !== null) {
                foreach ($variants as $index => $variant) {
                    $variants[$index][] = $pseudoReplacement;
                }

                continue;
            }

            $nextVariants = [];

            foreach ($variants as $variant) {
                foreach ($replacements as $replacement) {
                    $nextVariants[] = [...$variant, $replacement];
                }
            }

            $variants = $nextVariants;
        }

        return $variants;
    }

    /**
     * @param array<int, string> $replacements
     */
    private function resolveParentInPseudoToken(string $token, array $replacements): ?string
    {
        if ($token === '' || $token[0] !== ':' || ! str_ends_with($token, ')')) {
            return null;
        }

        $parenStart = strpos($token, '(');

        if ($parenStart === false) {
            return null;
        }

        $argument = substr($token, $parenStart + 1, -1);

        if (! $this->stringContainsParent($argument)) {
            return null;
        }

        $name = substr($token, 0, $parenStart);
        $list = implode(', ', $replacements);

        return $name . '(' . str_replace('&', $list, $argument) . ')';
    }

    /**
     * @param Complex $parent
     * @param Complex $child
     * @return Complex
     */
    private function concatenateComplexes(array $parent, array $child): array
    {
        $childLead = $child[0]->lead ?? '';

        if ($childLead === '') {
            return [...$parent, ...$child];
        }

        $count = count($parent);

        $last = $parent[$count - 1];
        $last = new SelectorComponent(
            $last->sel,
            $last->comb === '' ? $childLead : $last->comb . ' ' . $childLead,
            $last->lead,
        );

        $stripped = [
            new SelectorComponent($child[0]->sel, $child[0]->comb),
            ...array_slice($child, 1),
        ];

        return [...array_slice($parent, 0, -1), $last, ...$stripped];
    }

    /**
     * @param SelectorList $complexes
     * @return SelectorList
     */
    private function uniqueComplexes(array $complexes): array
    {
        $seen   = [];
        $result = [];

        foreach ($complexes as $complex) {
            $key = $this->tokenizer->complexesToString([$complex]);

            if (isset($seen[$key])) {
                continue;
            }

            $seen[$key] = true;

            $result[] = $complex;
        }

        return $result;
    }

    /**
     * @param Complex $complex
     */
    private function complexContainsParentSelector(array $complex): bool
    {
        foreach ($complex as $component) {
            if ($this->stringContainsParent($component->sel)) {
                return true;
            }
        }

        return false;
    }

    private function stringContainsParent(string $text): bool
    {
        $length = strlen($text);
        $quote  = '';

        for ($i = 0; $i < $length; $i++) {
            $char = $text[$i];

            if ($quote !== '') {
                if ($char === $quote) {
                    $quote = '';
                }

                continue;
            }

            if ($char === '"' || $char === "'") {
                $quote = $char;

                continue;
            }

            if ($char === '[') {
                $innerQuote = '';
                $depth      = 1;

                while ($i + 1 < $length && $depth > 0) {
                    $i++;

                    $inner = $text[$i];

                    if ($innerQuote !== '') {
                        if ($inner === $innerQuote) {
                            $innerQuote = '';
                        }

                        continue;
                    }

                    if ($inner === '"' || $inner === "'") {
                        $innerQuote = $inner;

                        continue;
                    }

                    if ($inner === '[') {
                        $depth++;
                    } elseif ($inner === ']') {
                        $depth--;
                    }
                }

                continue;
            }

            if ($char === '&') {
                return true;
            }
        }

        return false;
    }

    private function isSuffixCharacter(string $char): bool
    {
        return in_array(
            $char,
            ['-', '_'],
            true,
        )
            || ($char >= 'a' && $char <= 'z')
            || ($char >= 'A' && $char <= 'Z')
            || ($char >= '0' && $char <= '9')
            || $char === '\\';
    }

    private function isBalancedSelectorSyntax(string $text): bool
    {
        $length       = strlen($text);
        $quote        = '';
        $parenDepth   = 0;
        $bracketDepth = 0;

        for ($i = 0; $i < $length; $i++) {
            $char = $text[$i];

            if ($quote !== '') {
                if ($char === $quote) {
                    $quote = '';
                }

                continue;
            }

            if ($char === '"' || $char === "'") {
                $quote = $char;

                continue;
            }

            if ($char === '(') {
                $parenDepth++;

                continue;
            }

            if ($char === ')') {
                if ($parenDepth === 0) {
                    return false;
                }

                $parenDepth--;

                continue;
            }

            if ($char === '[') {
                $bracketDepth++;

                continue;
            }

            if ($char === ']') {
                if ($bracketDepth === 0) {
                    return false;
                }

                $bracketDepth--;
            }
        }

        return $parenDepth === 0 && $bracketDepth === 0 && $quote === '';
    }

    private function normalizeSelector(string $selector): string
    {
        $selector = trim($selector);
        $result   = '';
        $length   = strlen($selector);

        $inWhitespace = false;
        for ($i = 0; $i < $length; $i++) {
            $char = $selector[$i];

            if (in_array(
                $char,
                [' ', "\t", "\n", "\r", "\f"],
                true,
            )) {
                if (! $inWhitespace) {
                    $result .= ' ';

                    $inWhitespace = true;
                }

                continue;
            }

            $result .= $char;

            $inWhitespace = false;
        }

        return trim($result);
    }

    private function hasUnsupportedTopLevelCombinator(string $selector): bool
    {
        return $this->tokenizer->hasUnsupportedTopLevelCombinator($selector);
    }

    /**
     * @return array<int, string>
     */
    private function splitSelectorCompounds(string $selector): array
    {
        return $this->tokenizer->splitAtTopLevel($selector, [' ', '>', '+', '~']);
    }
}
