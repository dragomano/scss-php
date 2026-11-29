<?php

declare(strict_types=1);

use Bugo\SCSS\Exceptions\MissingArgumentException;
use Bugo\SCSS\Exceptions\TooManyArgumentsException;
use Bugo\SCSS\Exceptions\UndefinedSymbolException;
use Bugo\SCSS\Exceptions\UnknownParameterException;
use Bugo\SCSS\Nodes\ArgumentNode;
use Bugo\SCSS\Nodes\ContentNode;
use Bugo\SCSS\Nodes\DeclarationNode;
use Bugo\SCSS\Nodes\NamedArgumentNode;
use Bugo\SCSS\Nodes\NullNode;
use Bugo\SCSS\Nodes\NumberNode;
use Bugo\SCSS\Nodes\VariableReferenceNode;
use Bugo\SCSS\Runtime\ContentBlock;
use Bugo\SCSS\Runtime\Scope;
use Bugo\SCSS\Values\SassString;
use Tests\Support\RuntimeFactory;

describe('Content argument binding failure recovery', function () {
    it('restores the execution scope after an unknown parameter error', function (bool $empty) {
        $runtime  = RuntimeFactory::createRuntime();
        $ctx      = RuntimeFactory::context();
        $entry    = $ctx->env->getCurrentScope();
        $caller   = new Scope();
        $original = new SassString('original');

        $caller->setVariableLocal('value', $original);
        $entry->ruleExecutionState()->setParentSelector('.host');

        $content = new ContentBlock(
            true,
            $empty ? [] : [new DeclarationNode('value', new VariableReferenceNode('value'))],
            [new ArgumentNode('value', new NumberNode(3))],
            $caller,
        );

        $entry->setContentBlock($content);

        expect(fn() => $runtime->dispatcher()->compileWithContext(new ContentNode([
            new NamedArgumentNode('unknown', new NullNode()),
        ]), $ctx))->toThrow(UnknownParameterException::class, 'No parameter named $unknown.')
            ->and($ctx->env->getCurrentScope())->toBe($entry)
            ->and($entry->contentBlock())->toBe($content)
            ->and($entry->ruleExecutionState()->parentSelector())->toBe('.host')
            ->and($caller->findVariableEntry('value')?->value)->toBe($original);

        expect($runtime->dispatcher()->compileWithContext(new ContentNode(), $ctx))
            ->toBe($empty ? '' : 'value: 3;');
        expect($ctx->env->getCurrentScope())->toBe($entry)
            ->and($caller->findVariableEntry('value')?->value)->toBe($original);
    })->with([true, false]);

    it('restores the execution scope after a required parameter error', function (bool $empty) {
        $runtime  = RuntimeFactory::createRuntime();
        $ctx      = RuntimeFactory::context();
        $entry    = $ctx->env->getCurrentScope();
        $caller   = new Scope();
        $original = new SassString('outer');

        $caller->setVariableLocal('value', $original);
        $entry->ruleExecutionState()->setParentSelector('.host');

        $content = new ContentBlock(
            true,
            $empty ? [] : [new DeclarationNode('value', new VariableReferenceNode('value'))],
            [new ArgumentNode('value')],
            $caller,
        );

        $entry->setContentBlock($content);

        expect(fn() => $runtime->dispatcher()->compileWithContext(new ContentNode(), $ctx))
            ->toThrow(MissingArgumentException::class, 'Missing argument $value.')
            ->and($ctx->env->getCurrentScope())->toBe($entry)
            ->and($entry->contentBlock())->toBe($content)
            ->and($caller->findVariableEntry('value')?->value)->toBe($original)
            ->and($entry->ruleExecutionState()->parentSelector())->toBe('.host');

        expect($runtime->dispatcher()->compileWithContext(new ContentNode([
            new NumberNode(3),
        ]), $ctx), )
            ->toBe($empty ? '' : 'value: 3;');
        expect($ctx->env->getCurrentScope())->toBe($entry)
            ->and($caller->findVariableEntry('value')?->value)->toBe($original);
    })->with([true, false]);

    it('restores the execution scope after a positional limit error', function (bool $empty) {
        $runtime  = RuntimeFactory::createRuntime();
        $ctx      = RuntimeFactory::context();
        $entry    = $ctx->env->getCurrentScope();
        $caller   = new Scope();
        $original = new SassString('original');

        $caller->setVariableLocal('value', $original);
        $entry->ruleExecutionState()->setParentSelector('.host');

        $content = new ContentBlock(
            true,
            $empty ? [] : [new DeclarationNode('value', new VariableReferenceNode('value'))],
            [new ArgumentNode('value')],
            $caller,
        );

        $entry->setContentBlock($content);

        expect(fn() => $runtime->dispatcher()->compileWithContext(new ContentNode([
            new NumberNode(1),
            new NumberNode(2),
        ]), $ctx), )
            ->toThrow(TooManyArgumentsException::class)
            ->and($ctx->env->getCurrentScope())->toBe($entry)
            ->and($entry->contentBlock())->toBe($content)
            ->and($entry->ruleExecutionState()->parentSelector())->toBe('.host')
            ->and($caller->findVariableEntry('value')?->value)->toBe($original);

        expect($runtime->dispatcher()->compileWithContext(new ContentNode([
            new NumberNode(3),
        ]), $ctx), )
            ->toEqualCss($empty ? '' : 'value: 3;');
        expect($ctx->env->getCurrentScope())->toBe($entry)
            ->and($caller->findVariableEntry('value')?->value)->toBe($original);
    })->with([true, false]);

    it('restores the execution scope when a parameter default fails', function () {
        $runtime = RuntimeFactory::createRuntime();
        $ctx     = RuntimeFactory::context();
        $entry   = $ctx->env->getCurrentScope();
        $content = new ContentBlock(
            true,
            [new DeclarationNode('value', new NumberNode(1))],
            [
                new ArgumentNode('value', new VariableReferenceNode('missing')),
            ],
            new Scope(),
        );

        $entry->setContentBlock($content);

        expect(fn() => $runtime->dispatcher()->compileWithContext(new ContentNode(), $ctx))
            ->toThrow(UndefinedSymbolException::class)
            ->and($ctx->env->getCurrentScope())->toBe($entry)
            ->and($entry->contentBlock())->toBe($content);
    });
});
