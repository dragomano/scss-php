<?php

declare(strict_types=1);

use Bugo\SCSS\Nodes\ArgumentNode;
use Bugo\SCSS\Nodes\AstNode;
use Bugo\SCSS\Nodes\NumberNode;
use Bugo\SCSS\Nodes\VariableReferenceNode;
use Bugo\SCSS\Runtime\Scope;
use Bugo\SCSS\Services\CallableParameterBinder;
use Bugo\SCSS\Values\SassBoolean;
use Bugo\SCSS\Values\SassNull;
use Bugo\SCSS\Values\SassNumber;
use Bugo\SCSS\Values\SassString;
use Bugo\SCSS\Values\SassValue;

describe('Default parameter binding', function () {
    it(
        'stores the returned default value under the canonical parameter name',
        function (Closure $create) {
            $scope = new Scope();
            $raw = new VariableReferenceNode('raw-default');
            $ready = $create();
            $seen = [];

            (new CallableParameterBinder())->bind(
                [new ArgumentNode('some_name', $raw)],
                [],
                [],
                $scope,
                function (AstNode $default) use ($ready, &$seen): SassValue {
                    $seen[] = $default;

                    return $ready;
                },
            );

            expect($seen)->toBe([$raw]);
            expect($scope->getVariable('some-name'))->toBe($ready);
            expect($raw->name)->toBe('raw-default');
        },
    )->with([
        [fn(): SassValue => SassNull::instance()],
        [fn(): SassValue => SassBoolean::fromBool(false)],
        [fn(): SassValue => new SassNumber(0)],
        [fn(): SassValue => new SassString('', true)],
    ]);

    it('stores each resolved default before evaluating the next raw expression', function () {
        $scope = new Scope();
        $first = new NumberNode(1);
        $second = new VariableReferenceNode('first');
        $ready = new SassString('computed');
        $seen = [];

        (new CallableParameterBinder())->bind(
            [new ArgumentNode('first', $first), new ArgumentNode('second', $second)],
            [],
            [],
            $scope,
            function (AstNode $raw) use ($first, $ready, $scope, &$seen): SassValue {
                $seen[] = [$raw, $scope->hasVariable('first')];

                return $raw === $first ? $ready : $scope->getVariable('first');
            },
        );

        expect($seen)->toBe([[$first, false], [$second, true]]);
        expect($scope->getVariable('first'))->toBe($ready);
        expect($scope->getVariable('second'))->toBe($ready);
    });

    it(
        'preserves the original error and completed bindings when a later default fails',
        function () {
            $scope = new Scope();
            $provided = new SassNumber(1);
            $first = new NumberNode(2);
            $second = new NumberNode(3);
            $third = new NumberNode(4);
            $ready = SassBoolean::fromBool(false);
            $original = new LogicException('default failed');
            $seen = [];
            $caught = null;

            try {
                (new CallableParameterBinder())->bind(
                    [
                        new ArgumentNode('provided'),
                        new ArgumentNode('first', $first),
                        new ArgumentNode('second', $second),
                        new ArgumentNode('third', $third),
                    ],
                    [$provided],
                    [],
                    $scope,
                    function (AstNode $raw) use ($first, $ready, $original, &$seen): SassValue {
                        $seen[] = $raw;

                        if ($raw !== $first) {
                            throw $original;
                        }

                        return $ready;
                    },
                );
            } catch (LogicException $error) {
                $caught = $error;
            }

            expect($caught)->toBe($original);
            expect($seen)->toBe([$first, $second]);
            expect($scope->getVariable('provided'))->toBe($provided);
            expect($scope->getVariable('first'))->toBe($ready);
            expect($scope->hasVariable('second'))->toBeFalse();
            expect($scope->hasVariable('third'))->toBeFalse();
        },
    );
});
