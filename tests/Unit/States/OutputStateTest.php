<?php

declare(strict_types=1);

use Bugo\SCSS\CompilerContext;
use Bugo\SCSS\Output\DeferredAtRuleChunk;
use Bugo\SCSS\Runtime\CompilationSession;
use Bugo\SCSS\States\OutputState;

describe('OutputState', function () {
    it('initializes with empty collections', function () {
        $state = new OutputState();

        expect($state->extends->extendMap)->toBe([])
            ->and($state->deferral->atRootStack)->toBe([])
            ->and($state->deferral->bubblingStack)->toBe([])
            ->and($state->deferral->atRuleStack)->toBe([])
            ->and($state->extends->selectorContexts)->toBe([])
            ->and($state->extends->pendingExtends)->toBe([]);
    });

    it(
        'starts clean output collections and restores them after a nested compilation',
        function () {
            $state = new OutputState();

            $state->extends->extendMap['selector'] = ['replaced'];
            $state->extends->pendingExtends[] = ['target' => 'a', 'source' => 'b', 'context' => 'c'];
            $state->deferral->atRootStack[] = ['chunk'];
            $state->deferral->bubblingStack[] = ['chunk'];
            $state->deferral->atRuleStack[] = [new DeferredAtRuleChunk(1, 'x')];
            $state->extends->selectorContexts['sel'] = ['ctx' => true];

            $ctx = new CompilerContext(currentSession: new CompilationSession(
                outputState: $state,
            ), );

            $previous = $ctx->enterCompilation('next.scss');
            $state    = $ctx->session()->outputState;

            expect($state->extends->extendMap)->toBe([])
                ->and($state->deferral->atRootStack)->toBe([])
                ->and($state->deferral->bubblingStack)->toBe([])
                ->and($state->deferral->atRuleStack)->toBe([])
                ->and($state->extends->selectorContexts)->toBe([])
                ->and($state->extends->pendingExtends)->toBe([]);

            $ctx->leaveCompilation($previous);

            expect($ctx->session()->outputState)->toBe($previous->outputState)
                ->and($ctx->session()->outputState->extends->extendMap)->toBe(
                    ['selector' => ['replaced']],
                );
        },
    );

    it('can store and retrieve extend map entries', function () {
        $state = new OutputState();
        $state->extends->extendMap['.foo'] = ['.bar'];

        expect($state->extends->extendMap['.foo'])->toBe(['.bar']);
    });

    it('can accumulate pending extends', function () {
        $state = new OutputState();
        $state->extends->pendingExtends[] = ['target' => '.placeholder', 'source' => '.component', 'context' => ''];
        $state->extends->pendingExtends[] = ['target' => '.other', 'source' => '.thing', 'context' => ''];

        expect($state->extends->pendingExtends)->toHaveCount(2);
    });
});
