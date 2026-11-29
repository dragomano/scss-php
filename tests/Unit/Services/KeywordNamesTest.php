<?php

declare(strict_types=1);

use Bugo\SCSS\Exceptions\UnknownParameterException;
use Bugo\SCSS\Nodes\ArgumentNode;
use Bugo\SCSS\Nodes\NumberNode;
use Bugo\SCSS\Runtime\Scope;
use Bugo\SCSS\Services\CallableParameterBinder;
use Bugo\SCSS\Values\SassArgumentList;
use Bugo\SCSS\Values\SassBoolean;
use Bugo\SCSS\Values\SassNull;
use Bugo\SCSS\Values\SassNumber;
use Bugo\SCSS\Values\SassString;
use Bugo\SCSS\Values\SassValue;

describe('Ready keyword names', function () {
    it(
        'does not bind a literal underscored name to a hyphenated parameter',
        function (Closure $create) {
            $value = $create();
            $scope = new Scope();

            expect(fn() => (new CallableParameterBinder())->bind(
                [new ArgumentNode('some_name', new NumberNode(9))],
                [],
                ['some_name' => $value],
                $scope,
                function (): never {
                    throw new LogicException('Unexpected default evaluation');
                },
            ))->toThrow(UnknownParameterException::class, 'No parameter named $some_name.');
            expect($scope->hasVariable('some-name'))->toBeFalse();
        },
    )->with([
        [fn(): SassValue => SassNull::instance()],
        [fn(): SassValue => SassBoolean::fromBool(false)],
        [fn(): SassValue => new SassNumber(0)],
        [fn(): SassValue => new SassString('#{$not_evaluated}', true)],
    ]);

    it(
        'preserves distinct keyword names and ready value identity in rest arguments',
        function (Closure $create) {
            $value = $create();
            $bound = new SassNumber(2);
            $scope = new Scope();
            $named = ['some_name' => $value, 'some-name' => $bound];

            (new CallableParameterBinder())->bind(
                [
                    new ArgumentNode('some_name', new NumberNode(9)),
                    new ArgumentNode('rest', rest: true),
                ],
                [],
                $named,
                $scope,
                function (): never {
                    throw new LogicException('Unexpected default evaluation');
                },
            );

            $rest = $scope->getVariable('rest');
            expect($rest)->toBeInstanceOf(SassArgumentList::class);
            /** @var SassArgumentList $rest */
            expect($rest->keywords)->toBe(['some_name' => $value]);
            expect($scope->getVariable('some-name'))->toBe($bound);
            expect($named)->toBe(['some_name' => $value, 'some-name' => $bound]);
        },
    )->with([
        [fn(): SassValue => SassNull::instance()],
        [fn(): SassValue => SassBoolean::fromBool(false)],
        [fn(): SassValue => new SassNumber(0)],
        [fn(): SassValue => new SassString('#{$not_evaluated}', true)],
    ]);
});
