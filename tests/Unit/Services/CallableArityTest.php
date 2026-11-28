<?php

declare(strict_types=1);

use Bugo\SCSS\Exceptions\DuplicateArgumentException;
use Bugo\SCSS\Exceptions\SassArgumentException;
use Bugo\SCSS\Exceptions\TooManyArgumentsException;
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

describe('Callable positional argument limits', function () {
    it('rejects excess values independently of their truthiness', function (Closure $create) {
        $value = $create();

        expect(fn() => (new CallableParameterBinder())->bind(
            [new ArgumentNode('value')],
            [$value, $value],
            [],
            new Scope(),
            static function (): never {
                throw new LogicException('Unexpected default evaluation.');
            },
        ))->toThrow(
            TooManyArgumentsException::class,
            'Only 1 argument allowed, but 2 were passed.',
        );
    })->with([
        'null'         => [fn(): SassValue => SassNull::instance()],
        'false'        => [fn(): SassValue => SassBoolean::fromBool(false)],
        'zero'         => [fn(): SassValue => new SassNumber(0)],
        'empty string' => [fn(): SassValue => new SassString('')],
    ]);

    it('includes optional parameters in the fixed maximum', function (int $count) {
        $parameters = [];

        for ($index = 0; $index < $count; $index++) {
            $parameters[] = new ArgumentNode('value' . $index, new NumberNode(0));
        }

        $values   = array_fill(
            0,
            $count + 1,
            new SassNumber(1),
        );
        $expected = $count === 1 ? 'argument' : 'arguments';
        $verb     = $count === 0 ? 'was' : 'were';

        expect(fn() => (new CallableParameterBinder())->bind(
            $parameters,
            $values,
            [],
            new Scope(),
            static function (): never {
                throw new LogicException('Unexpected default evaluation.');
            },
        ))->toThrow(
            TooManyArgumentsException::class,
            "Only $count $expected allowed, but " . ($count + 1) . " $verb passed.",
        );
    })->with([0, 1, 2]);

    it('preserves positional and named conflict priority', function () {
        expect(fn() => (new CallableParameterBinder())->bind(
            [new ArgumentNode('value')],
            [new SassNumber(1), new SassNumber(2)],
            ['value' => new SassNumber(3)],
            new Scope(),
            static function (): never {
                throw new LogicException('Unexpected default evaluation.');
            },
        ))->toThrow(DuplicateArgumentException::class);
    });

    it('describes the positional limit when keywords accompany excess arguments', function () {
        expect(fn() => (new CallableParameterBinder())->bind(
            [],
            [new SassNumber(1)],
            ['extra' => new SassNumber(2)],
            new Scope(),
            static function (): never {
                throw new LogicException('Unexpected default evaluation.');
            },
        ))->toThrow(
            TooManyArgumentsException::class,
            'Only 0 positional arguments allowed, but 1 was passed.',
        );
        expect(new TooManyArgumentsException(0, 1))->toBeInstanceOf(
            SassArgumentException::class,
        );
    });

    it('preserves unlimited rest arguments and their value identity', function () {
        $first = new SassNumber(1);
        $tail  = new SassString('tail');
        $scope = new Scope();

        (new CallableParameterBinder())->bind(
            [new ArgumentNode('first'), new ArgumentNode('rest', rest: true)],
            [$first, $tail, $tail],
            ['extra' => $tail],
            $scope,
            static function (): never {
                throw new LogicException('Unexpected default evaluation.');
            },
            'space',
        );

        $rest = $scope->findVariableEntry('rest')?->value;

        expect($rest)->toBeInstanceOf(SassArgumentList::class);
        /** @var SassArgumentList $rest */
        expect($scope->findVariableEntry('first')?->value)->toBe($first)
            ->and($rest->items)->toBe([$tail, $tail])
            ->and($rest->keywords)->toBe(['extra' => $tail])
            ->and($rest->separator)->toBe('space');
    });
    it(
        'builds rest argument lists using only unmatched named arguments',
        function (bool $namedFirst) {
            $scope = new Scope();
            $first = new SassString('first');
            $named = ['extra' => new SassString('named-extra')];

            if ($namedFirst) {
                $named['first'] = $first;
            }

            (new CallableParameterBinder())->bind(
                [new ArgumentNode('first'), new ArgumentNode('rest', rest: true)],
                $namedFirst ? [] : [$first, new SassString('tail')],
                $named,
                $scope,
                static function (): never {
                    throw new LogicException('Unexpected default evaluation.');
                },
            );

            $rest = $scope->findVariableEntry('rest')?->value;

            expect($rest)->toBeInstanceOf(SassArgumentList::class);

            /** @var SassArgumentList $rest */

            expect($rest->items)->toHaveCount($namedFirst ? 0 : 1)
                ->and($rest->keywords)->toHaveKey('extra')
                ->and($rest->keywords)->not->toHaveKey('first')
                ->and($scope->findVariableEntry('first')?->value)->toBe($first);
        },
    )->with([true, false]);
});
