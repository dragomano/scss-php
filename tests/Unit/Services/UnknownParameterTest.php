<?php

declare(strict_types=1);

use Bugo\SCSS\CompilerContext;
use Bugo\SCSS\Exceptions\SassArgumentException;
use Bugo\SCSS\Exceptions\TooManyArgumentsException;
use Bugo\SCSS\Exceptions\UnknownParameterException;
use Bugo\SCSS\Nodes\ArgumentNode;
use Bugo\SCSS\Nodes\AstNode;
use Bugo\SCSS\Nodes\DeclarationNode;
use Bugo\SCSS\Nodes\FunctionNode;
use Bugo\SCSS\Nodes\IncludeNode;
use Bugo\SCSS\Nodes\NamedArgumentNode;
use Bugo\SCSS\Nodes\NullNode;
use Bugo\SCSS\Nodes\ReturnNode;
use Bugo\SCSS\Nodes\StringNode;
use Bugo\SCSS\Runtime\Scope;
use Bugo\SCSS\Services\CallableParameterBinder;
use Bugo\SCSS\Values\SassArgumentList;
use Bugo\SCSS\Values\SassBoolean;
use Bugo\SCSS\Values\SassNull;
use Bugo\SCSS\Values\SassNumber;
use Bugo\SCSS\Values\SassString;
use Bugo\SCSS\Values\SassValue;
use Tests\Support\RuntimeFactory;

describe('Unknown keyword parameter binding', function () {
    it('rejects an unknown name regardless of value truthiness', function (Closure $create) {
        expect(fn() => (new CallableParameterBinder())->bind(
            [],
            [],
            ['unknown' => $create()],
            new Scope(),
            static function (): never {
                throw new LogicException('Unexpected default evaluation.');
            },
        ))->toThrow(UnknownParameterException::class, 'No parameter named $unknown.');
    })->with([
        'null'         => [fn(): SassValue => SassNull::instance()],
        'false'        => [fn(): SassValue => SassBoolean::fromBool(false)],
        'zero'         => [fn(): SassValue => new SassNumber(0)],
        'empty string' => [fn(): SassValue => new SassString('')],
    ]);

    it(
        'preserves unknown parameter order and the Sass exception hierarchy',
        function (array $names, string $message) {
            expect(new UnknownParameterException(...$names))->toBeInstanceOf(
                SassArgumentException::class,
            )
                ->and((new UnknownParameterException(...$names))->getMessage())->toBe($message);
        },
    )->with([
        [['second'], 'No parameter named $second.'],
        [['second', 'first'], 'No parameters named $second or $first.'],
        [['third', 'first', 'second'], 'No parameters named $third, $first or $second.'],
    ]);

    it(
        'validates unknown names and positional limits before binding or resolving defaults',
        function (bool $excess) {
            $scope    = new Scope();
            $original = new SassString('original');

            $scope->setVariableLocal('provided', $original);

            $defaults = 0;

            expect(fn() => (new CallableParameterBinder())->bind(
                [new ArgumentNode('provided'), new ArgumentNode('optional', new NullNode())],
                $excess ? [new SassNumber(1), new SassNumber(2), new SassNumber(3)] : [
                    new SassNumber(1),
                ],
                ['extra' => new SassNumber(4)],
                $scope,
                function (AstNode $default) use (&$defaults): SassValue {
                    $defaults++;

                    return SassNull::instance();
                },
            ))->toThrow(
                $excess ? TooManyArgumentsException::class : UnknownParameterException::class,
            )
                ->and($defaults)->toBe(0)
                ->and($scope->findVariableEntry('provided')?->value)->toBe($original)
                ->and($scope->hasVariable('optional'))->toBeFalse();
        },
    )->with([false, true]);

    it(
        'retains unmatched keywords for rest arguments with their identity and order',
        function () {
            $scope  = new Scope();
            $fixed  = SassNull::instance();
            $tail   = SassBoolean::fromBool(false);
            $first  = new SassNumber(0);
            $second = new SassString('');

            (new CallableParameterBinder())->bind(
                [new ArgumentNode('foo_bar'), new ArgumentNode('rest', rest: true)],
                [$fixed, $tail],
                ['second' => $second, 'first' => $first, 'rest' => $fixed],
                $scope,
                static function (): never {
                    throw new LogicException('Unexpected default evaluation.');
                },
                'space',
            );

            $rest = $scope->findVariableEntry('rest')?->value;

            expect($rest)->toBeInstanceOf(SassArgumentList::class);
            /** @var SassArgumentList $rest */
            expect($scope->findVariableEntry('foo-bar')?->value)->toBe($fixed)
                ->and($rest->items)->toBe([$tail])
                ->and($rest->keywords)->toBe(
                    ['second' => $second, 'first' => $first, 'rest' => $fixed],
                )
                ->and($rest->separator)->toBe('space');
        },
    );

    it(
        'preserves the scope and call depth after an unknown parameter error',
        function (bool $function) {
            $context  = new CompilerContext();
            $runtime  = RuntimeFactory::createRuntime(context: $context);
            $ctx      = RuntimeFactory::context();
            $entry    = $ctx->env->getCurrentScope();
            $original = new SassString('outer');

            $entry->setVariableLocal('saved', $original);
            $entry->ruleExecutionState()->setParentSelector('.host');

            $parameters = [new ArgumentNode('value', new NullNode())];

            if ($function) {
                $entry->defineFunction(
                    'probe',
                    $parameters,
                    [new ReturnNode(new StringNode('ok'))],
                );

                $invoke = fn(array $arguments) => $runtime->evaluation()->evaluate(
                    new FunctionNode('probe', $arguments),
                    $ctx->env,
                );
            } else {
                $entry->defineMixin(
                    'probe',
                    $parameters,
                    [new DeclarationNode('value', new StringNode('ok'))],
                );

                $invoke = fn(array $arguments) => $runtime->dispatcher()->compileWithContext(
                    new IncludeNode(
                        null,
                        'probe',
                        $arguments,
                    ),
                    $ctx,
                );
            }

            expect(fn() => $invoke([new NamedArgumentNode('unknown', new NullNode())]))
                ->toThrow(UnknownParameterException::class, 'No parameter named $unknown.')
                ->and($ctx->env->getCurrentScope())->toBe($entry)
                ->and($entry->findVariableEntry('saved')?->value)->toBe($original)
                ->and($entry->ruleExecutionState()->parentSelector())->toBe('.host')
                ->and($context->callableDepth()->depth())->toBe(0);

            $result = $invoke([]);

            if ($function) {
                expect($result)->toBeInstanceOf(SassString::class);
                /** @var SassString $result */
                expect($result->value)->toBe('ok');
            } else {
                expect($result)->toBe('value: ok;');
            }

            expect($ctx->env->getCurrentScope())->toBe($entry)
                ->and($entry->findVariableEntry('saved')?->value)->toBe($original)
                ->and($context->callableDepth()->depth())->toBe(0);
        },
    )->with([false, true]);
});
