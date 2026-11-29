<?php

declare(strict_types=1);

use Bugo\SCSS\Handlers\Rule\RuleCompilationContext;
use Bugo\SCSS\Handlers\Rule\SelectorResolutionStep;
use Bugo\SCSS\Nodes\DeclarationNode;
use Bugo\SCSS\Nodes\RuleNode;
use Bugo\SCSS\Nodes\StringNode;
use Bugo\SCSS\Values\SassBoolean;
use Bugo\SCSS\Values\SassString;
use Tests\Support\RuntimeFactory;

describe('SelectorResolutionStep', function () {
    it('does not let a Sass variable enable keyframe selector handling', function () {
        $runtime = RuntimeFactory::createRuntime();
        $ctx     = RuntimeFactory::context();

        $ctx->env->getCurrentScope()->setVariable('__at_rule_stack', new SassString('oops'));

        $step = new SelectorResolutionStep(
            RuntimeFactory::createInterpolation($runtime),
            $runtime->selector(),
            $runtime->render(),
            $runtime->diagnostics(),
        );

        $ruleCtx = new RuleCompilationContext(
            new RuleNode('.a', [new DeclarationNode('color', new StringNode('red'))]),
            $ctx,
            '',
            $ctx,
        );

        expect($step->execute($ruleCtx))->toBeNull()
            ->and($ruleCtx->selector)->toBe('.a')
            ->and($ruleCtx->parentSelector)->toBe('.a')
            ->and($ruleCtx->omitOwnRuleOutput)->toBeFalse();
    });

    it(
        'uses the typed at-root flag independently of Sass variables',
        function (bool $atRoot, string $expected) {
            $runtime = RuntimeFactory::createRuntime();
            $ctx     = RuntimeFactory::context();

            $scope = $ctx->env->getCurrentScope();
            $scope->ruleExecutionState()->setParentSelector('.host');
            $scope->ruleExecutionState()->setAtRootContext($atRoot);
            $scope->setVariableLocal('__at_root_context', SassBoolean::fromBool(! $atRoot));

            $step = new SelectorResolutionStep(
                RuntimeFactory::createInterpolation($runtime),
                $runtime->selector(),
                $runtime->render(),
                $runtime->diagnostics(),
            );

            $ruleCtx = new RuleCompilationContext(
                new RuleNode('&.active', []),
                $ctx,
                '',
                $ctx,
            );

            expect($step->execute($ruleCtx))->toBeNull()
                ->and($ruleCtx->selector)->toBe($expected)
                ->and($ruleCtx->parentSelector)->toBe($expected);
        },
    )->with([
        'at-root enabled'  => [true, '.host.active'],
        'at-root disabled' => [false, '&.active'],
    ]);
});
