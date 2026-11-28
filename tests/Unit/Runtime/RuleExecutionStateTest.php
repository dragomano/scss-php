<?php

declare(strict_types=1);

use Bugo\SCSS\Runtime\AtRuleContextEntry;
use Bugo\SCSS\Runtime\RuleExecutionState;
use Bugo\SCSS\Runtime\Scope;
use Bugo\SCSS\Values\SassString;

describe('Rule execution state', function () {
    it('inherits extend context dynamically and allows an empty local override', function () {
        $parent = new Scope();
        $child  = new Scope($parent);

        expect($child->ruleExecutionState()->extendDirectiveContext())->toBe('');

        $parent->ruleExecutionState()->setExtendDirectiveContext('@media screen');
        $child->setVariableLocal('__extend_directive_context', new SassString('user-context'));

        expect($child->ruleExecutionState()->extendDirectiveContext())->toBe('@media screen')
            ->and($parent->getVariables())->toBe([]);

        $child->ruleExecutionState()->setExtendDirectiveContext('');
        $parent->ruleExecutionState()->setExtendDirectiveContext('@supports (display: grid)');

        expect((new Scope($child))->ruleExecutionState()->extendDirectiveContext())->toBe('')
            ->and($parent->ruleExecutionState()->extendDirectiveContext())->toBe(
                '@supports (display: grid)',
            )
            ->and((new Scope())->ruleExecutionState()->extendDirectiveContext())->toBe('');
    });

    it('defaults to inactive flags and keeps the same state within a scope', function () {
        $scope = new Scope();
        $state = $scope->ruleExecutionState();

        expect($state->declarationsAreGuarded())->toBeFalse()
            ->and($state->parentRuleHasRenderedChildren())->toBeFalse()
            ->and($state->includeBlockWasSplit())->toBeFalse()
            ->and($scope->ruleExecutionState())->toBe($state)
            ->and($scope->getVariables())->toBe([]);
    });

    it('reads later parent changes until a scope overrides each flag', function () {
        $parent      = new Scope();
        $child       = new Scope(new Scope($parent));
        $parentState = $parent->ruleExecutionState();
        $childState  = $child->ruleExecutionState();

        $parentState->setDeclarationGuard(true);
        $parentState->setParentRuleHasRenderedChildren(true);
        $parentState->setIncludeBlockWasSplit(true);

        expect($childState->declarationsAreGuarded())->toBeTrue()
            ->and($childState->parentRuleHasRenderedChildren())->toBeTrue()
            ->and($childState->includeBlockWasSplit())->toBeTrue();

        $childState->setDeclarationGuard(false);
        $childState->setParentRuleHasRenderedChildren(false);
        $childState->setIncludeBlockWasSplit(false);

        expect($childState->declarationsAreGuarded())->toBeFalse()
            ->and($childState->parentRuleHasRenderedChildren())->toBeFalse()
            ->and($childState->includeBlockWasSplit())->toBeFalse()
            ->and($parentState->declarationsAreGuarded())->toBeTrue()
            ->and($parentState->parentRuleHasRenderedChildren())->toBeTrue()
            ->and($parentState->includeBlockWasSplit())->toBeTrue();

        $siblingState = (new Scope($parent))->ruleExecutionState();

        $parentState->setDeclarationGuard(false);
        $parentState->setParentRuleHasRenderedChildren(false);
        $parentState->setIncludeBlockWasSplit(false);

        expect($siblingState->declarationsAreGuarded())->toBeFalse()
            ->and($siblingState->parentRuleHasRenderedChildren())->toBeFalse()
            ->and($siblingState->includeBlockWasSplit())->toBeFalse();
    });

    it('does not share rule state between independent scope trees', function () {
        $first  = new Scope();
        $second = new Scope();

        $first->ruleExecutionState()->setDeclarationGuard(true);
        $first->ruleExecutionState()->setParentRuleHasRenderedChildren(true);
        $first->ruleExecutionState()->setIncludeBlockWasSplit(true);

        expect($second->ruleExecutionState()->declarationsAreGuarded())->toBeFalse()
            ->and($second->ruleExecutionState()->parentRuleHasRenderedChildren())->toBeFalse()
            ->and($second->ruleExecutionState()->includeBlockWasSplit())->toBeFalse();
    });

    it('distinguishes absent context from local empty selectors and stacks', function () {
        $parent      = new Scope();
        $child       = new Scope($parent);
        $parentState = $parent->ruleExecutionState();
        $childState  = $child->ruleExecutionState();

        expect($childState->parentSelector())->toBeNull()
            ->and($childState->atRuleStack())->toBeNull();

        $selector = '.parent';
        $stack    = [AtRuleContextEntry::directive('media', 'screen')];

        $parentState->setParentSelector($selector);
        $parentState->setAtRuleStack($stack);

        expect($childState->parentSelector())->toBe($selector)
            ->and($childState->atRuleStack())->toBe($stack);

        $empty = '';

        $childState->setParentSelector($empty);
        $childState->setAtRuleStack([]);

        $parentState->setParentSelector('.changed');
        $parentState->setAtRuleStack([AtRuleContextEntry::supports('(display: grid)')]);

        expect($childState->parentSelector())->toBe($empty)
            ->and($childState->atRuleStack())->toBe([])
            ->and($parent->getVariables())->toBe([])
            ->and($child->getVariables())->toBe([]);
    });

    it(
        'preserves raw selector text and inherits later parent changes',
        function (string $selector) {
            $parent = new RuleExecutionState();
            $child  = new RuleExecutionState(new RuleExecutionState($parent));
            $other  = new RuleExecutionState();

            $parent->setParentSelector($selector);
            $snapshot = $child->parentSelector();

            expect($snapshot)->toBe($selector)
                ->and($other->parentSelector())->toBeNull();

            $parent->setParentSelector('.next');

            expect($child->parentSelector())->toBe('.next')
                ->and($snapshot)->toBe($selector);

            $child->setParentSelector('');
            $parent->setParentSelector('.later');

            expect($child->parentSelector())->toBe('')
                ->and($parent->parentSelector())->toBe('.later');
        },
    )->with([
        '',
        '0',
        '  .parent  ',
        ".one,\n.two",
        '.привет 😀',
        '.a\\+b',
        '[data-x="a,b"]',
        ':is(.a,.b) > .c',
        '%shared',
        '@function --custom()',
    ]);

    it('keeps the relative scope origins of rules and directives', function () {
        $root      = new Scope();
        $rule      = new Scope($root);
        $directive = new Scope($rule);
        $innerRule = new Scope($directive);

        expect($root->ruleExecutionState()->isEnclosingRuleCloserThanAtRule())->toBeFalse();

        $rule->ruleExecutionState()->setParentSelector('.rule');

        expect($rule->ruleExecutionState()->isEnclosingRuleCloserThanAtRule())->toBeFalse();

        $root->ruleExecutionState()->setAtRuleStack(
            [AtRuleContextEntry::directive('media', 'screen')],
        );

        expect($rule->ruleExecutionState()->isEnclosingRuleCloserThanAtRule())->toBeTrue();

        $directive->ruleExecutionState()->setAtRuleStack(
            [AtRuleContextEntry::supports('(display: grid)')],
        );

        expect(
            $directive->ruleExecutionState()->isEnclosingRuleCloserThanAtRule(),
        )->toBeFalse();

        $innerRule->ruleExecutionState()->setParentSelector('.rule .inner');

        expect(
            (new Scope($innerRule))->ruleExecutionState()->isEnclosingRuleCloserThanAtRule(),
        )->toBeTrue();

        $rule->ruleExecutionState()->setAtRuleStack([]);

        expect($rule->ruleExecutionState()->isEnclosingRuleCloserThanAtRule())->toBeTrue();
    });

    it(
        'stops direct at-root context at a new rule while retaining the enclosing exclusion',
        function () {
            $root      = new Scope();
            $atRoot    = new Scope($root);
            $innerRule = new Scope($atRoot);

            expect($innerRule->ruleExecutionState()->isInsideAtRootWithoutRule())->toBeFalse()
                ->and($innerRule->ruleExecutionState()->atRootExcludesRule())->toBeFalse();

            $root->ruleExecutionState()->setParentSelector('.outer');

            $atRoot->ruleExecutionState()->markAtRootWithoutRule();

            expect($innerRule->ruleExecutionState()->isInsideAtRootWithoutRule())->toBeTrue()
                ->and($innerRule->ruleExecutionState()->atRootExcludesRule())->toBeTrue();

            $innerRule->ruleExecutionState()->setParentSelector('');

            expect($innerRule->ruleExecutionState()->isInsideAtRootWithoutRule())->toBeFalse()
                ->and($innerRule->ruleExecutionState()->atRootExcludesRule())->toBeTrue();

            $innerRule->ruleExecutionState()->markAtRootWithoutRule();

            expect($innerRule->ruleExecutionState()->isInsideAtRootWithoutRule())->toBeTrue();
        },
    );

    it(
        'detects inherited vendor keyframes and allows an empty stack to shadow them',
        function () {
            $parent = new Scope();
            $child  = new Scope($parent);
            $state  = $parent->ruleExecutionState();

            expect($child->ruleExecutionState()->isInsideKeyframes())->toBeFalse();
            $state->setAtRuleStack([
                AtRuleContextEntry::supports('(display: grid)'),
                AtRuleContextEntry::directive('media', 'screen'),
            ]);

            expect($child->ruleExecutionState()->isInsideKeyframes())->toBeFalse();

            $state->setAtRuleStack(
                [AtRuleContextEntry::directive('-webkit-keyframes', 'pulse')],
            );
            expect($child->ruleExecutionState()->isInsideKeyframes())->toBeTrue();

            $child->ruleExecutionState()->setAtRuleStack([]);
            expect($child->ruleExecutionState()->isInsideKeyframes())->toBeFalse()
                ->and($state->isInsideKeyframes())->toBeTrue();
        },
    );

    it(
        'inherits at-root flags dynamically and lets local false override the parent',
        function () {
            $parent      = new Scope();
            $child       = new Scope(new Scope($parent));
            $parentState = $parent->ruleExecutionState();
            $childState  = $child->ruleExecutionState();

            expect($childState->atRootContext())->toBeNull()
                ->and($childState->stripsIncludedRuleParent())->toBeFalse();

            $parentState->setAtRootContext(true);
            $parentState->setStripIncludedRuleParent(true);

            expect($childState->atRootContext())->toBeTrue()
                ->and($childState->stripsIncludedRuleParent())->toBeTrue();

            $parentState->setAtRootContext(false);
            $parentState->setStripIncludedRuleParent(false);

            expect($childState->atRootContext())->toBeFalse()
                ->and($childState->stripsIncludedRuleParent())->toBeFalse();

            $childState->setAtRootContext(false);
            $childState->setStripIncludedRuleParent(false);

            $parentState->setAtRootContext(true);
            $parentState->setStripIncludedRuleParent(true);

            expect($childState->atRootContext())->toBeFalse()
                ->and($childState->stripsIncludedRuleParent())->toBeFalse()
                ->and($parentState->atRootContext())->toBeTrue()
                ->and($parentState->stripsIncludedRuleParent())->toBeTrue()
                ->and((new Scope())->ruleExecutionState()->atRootContext())->toBeNull()
                ->and(
                    (new Scope())->ruleExecutionState()->stripsIncludedRuleParent(),
                )->toBeFalse()
                ->and($parent->getVariables())->toBe([])
                ->and($child->getVariables())->toBe([]);
        },
    );
});
