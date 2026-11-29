<?php

declare(strict_types=1);

use Bugo\SCSS\Exceptions\UndefinedSymbolException;
use Bugo\SCSS\Nodes\FunctionNode;
use Bugo\SCSS\Nodes\NumberNode;
use Bugo\SCSS\Nodes\ReturnNode;
use Bugo\SCSS\Nodes\VariableReferenceNode;
use Bugo\SCSS\Runtime\Environment;
use Bugo\SCSS\Runtime\Scope;
use Bugo\SCSS\Values\SassNumber;
use Tests\Support\RuntimeFactory;

describe('Function namespace resolution', function () {
    it(
        'retains exact lexical name lookup before rejecting a missing module member',
        function (bool $knownModule) {
            $runtime = RuntimeFactory::createRuntime();
            $env = new Environment();
            $scope = $env->getCurrentScope();
            $value = new NumberNode(9);
            $scope->defineFunction(
                'legacy.call',
                [],
                [new ReturnNode($value)],
            );

            if ($knownModule) {
                $scope->addModule('legacy', new Scope());
            }

            expect(
                $runtime->evaluation()->evaluate(new FunctionNode('legacy.call'), $env),
            )->toEqual(
                new SassNumber(9),
            )
                ->and($env->getCurrentScope())->toBe($scope);
        },
    )->with([false, true]);

    it('rejects a missing exported function before evaluating its arguments', function () {
        $runtime = RuntimeFactory::createRuntime();
        $env = new Environment();
        $scope = $env->getCurrentScope();
        $scope->addModule('theme', new Scope());

        expect(fn() => $runtime->evaluation()->evaluate(
            new FunctionNode('theme.missing', [
                new VariableReferenceNode('argument-must-not-run'),
            ]),
            $env,
        ))->toThrow(UndefinedSymbolException::class, 'Undefined function: theme.missing');

        expect($env->getCurrentScope())->toBe($scope);
    });
});
