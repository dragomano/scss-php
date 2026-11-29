<?php

declare(strict_types=1);

use Bugo\SCSS\CompilerContext;
use Bugo\SCSS\Exceptions\MissingArgumentException;
use Bugo\SCSS\Exceptions\SassArgumentException;
use Bugo\SCSS\Nodes\ArgumentNode;
use Bugo\SCSS\Nodes\AstNode;
use Bugo\SCSS\Nodes\DeclarationNode;
use Bugo\SCSS\Nodes\FunctionNode;
use Bugo\SCSS\Nodes\IncludeNode;
use Bugo\SCSS\Nodes\NullNode;
use Bugo\SCSS\Nodes\NumberNode;
use Bugo\SCSS\Nodes\ReturnNode;
use Bugo\SCSS\Nodes\VariableReferenceNode;
use Bugo\SCSS\Runtime\Scope;
use Bugo\SCSS\Services\CallableParameterBinder;
use Bugo\SCSS\Values\SassBoolean;
use Bugo\SCSS\Values\SassNull;
use Bugo\SCSS\Values\SassNumber;
use Bugo\SCSS\Values\SassString;
use Bugo\SCSS\Values\SassValue;
use Tests\Support\RuntimeFactory;

describe('Required parameter binding', function () {
    it(
        'accepts supplied falsy values without resolving a default',
        function (Closure $create, bool $named) {
            $value = $create();
            $scope = new Scope();

            (new CallableParameterBinder())->bind(
                [new ArgumentNode('foo_bar')],
                $named ? [] : [$value],
                $named ? ['foo-bar' => $value] : [],
                $scope,
                static function (): never {
                    throw new LogicException('Unexpected default resolution.');
                },
            );

            expect($scope->findVariableEntry('foo-bar')?->value)->toBe($value);
        },
    )->with([
        'null'         => [fn(): SassValue => SassNull::instance()],
        'false'        => [fn(): SassValue => SassBoolean::fromBool(false)],
        'zero'         => [fn(): SassValue => new SassNumber(0)],
        'empty string' => [fn(): SassValue => new SassString('')],
    ])->with([false, true]);

    it(
        'rejects a missing parameter before writing bindings or evaluating defaults',
        function () {
            $scope    = new Scope();
            $original = new SassNumber(99);

            $scope->setVariableLocal('provided', $original);
            $scope->setVariableLocal('FoO-bar', new SassString('outer'));

            $defaults = 0;

            expect(fn() => (new CallableParameterBinder())->bind(
                [
                    new ArgumentNode('provided'),
                    new ArgumentNode('optional', new NullNode()),
                    new ArgumentNode('FoO_bar'),
                ],
                [new SassNumber(1)],
                [],
                $scope,
                function (AstNode $default) use (&$defaults): SassValue {
                    $defaults++;

                    return SassNull::instance();
                },
            ))->toThrow(MissingArgumentException::class, 'Missing argument $FoO_bar.')
                ->and($defaults)->toBe(0)
                ->and($scope->findVariableEntry('provided')?->value)->toBe($original)
                ->and($scope->hasVariable('optional'))->toBeFalse();
            expect(new MissingArgumentException('value'))->toBeInstanceOf(
                SassArgumentException::class,
            );
        },
    );

    it(
        'passes raw defaults in declaration order after validating required parameters',
        function () {
            $scope  = new Scope();
            $first  = new NullNode();
            $second = new VariableReferenceNode('first');
            $calls  = [];

            (new CallableParameterBinder())->bind(
                [new ArgumentNode('first', $first), new ArgumentNode('second', $second)],
                [],
                [],
                $scope,
                function (AstNode $default) use (&$calls, $scope): SassValue {
                    $calls[] = [$default, $scope->hasVariable('first')];

                    return SassNull::instance();
                },
            );

            expect($calls)->toBe([[$first, false], [$second, true]]);
        },
    );

    it(
        'restores the scope and call depth after a required parameter failure',
        function (bool $function) {
            $context  = new CompilerContext();
            $runtime  = RuntimeFactory::createRuntime(context: $context);
            $ctx      = RuntimeFactory::context();
            $entry    = $ctx->env->getCurrentScope();
            $original = new SassString('outer');

            $entry->setVariableLocal('value', $original);
            $entry->ruleExecutionState()->setParentSelector('.host');

            $parameters = [new ArgumentNode('value')];

            if ($function) {
                $entry->defineFunction(
                    'probe',
                    $parameters,
                    [new ReturnNode(new VariableReferenceNode('value'))],
                );

                $invoke = fn(array $arguments) => $runtime->evaluation()->evaluate(
                    new FunctionNode('probe', $arguments),
                    $ctx->env,
                );
            } else {
                $entry->defineMixin(
                    'probe',
                    $parameters,
                    [new DeclarationNode('value', new VariableReferenceNode('value'))],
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

            expect(fn() => $invoke([]))->toThrow(
                MissingArgumentException::class,
                'Missing argument $value.',
            )
                ->and($ctx->env->getCurrentScope())->toBe($entry)
                ->and($entry->findVariableEntry('value')?->value)->toBe($original)
                ->and($entry->ruleExecutionState()->parentSelector())->toBe('.host')
                ->and($context->callableDepth()->depth())->toBe(0);

            $result = $invoke([new NumberNode(7)]);

            if ($function) {
                expect($result)->toBeInstanceOf(SassNumber::class);
                /** @var SassNumber $result */
                expect($result->value)->toBe(7);
            } else {
                expect($result)->toBe('value: 7;');
            }

            expect($ctx->env->getCurrentScope())->toBe($entry)
                ->and($entry->findVariableEntry('value')?->value)->toBe($original)
                ->and($context->callableDepth()->depth())->toBe(0);
        },
    )->with([false, true]);
});
