<?php

declare(strict_types=1);

use Bugo\SCSS\Runtime\Environment;
use Bugo\SCSS\Services\EachLoopBinder;
use Bugo\SCSS\Services\Evaluation\ValueEvaluatorInterface;
use Bugo\SCSS\Services\SlashDivisionEvaluator;
use Bugo\SCSS\Values\SassArgumentList;
use Bugo\SCSS\Values\SassBoolean;
use Bugo\SCSS\Values\SassList;
use Bugo\SCSS\Values\SassMap;
use Bugo\SCSS\Values\SassNull;
use Bugo\SCSS\Values\SassNumber;
use Bugo\SCSS\Values\SassString;
use Bugo\SCSS\Values\SassValue;

describe('EachLoopBinder', function () {
    beforeEach(function () {
        $recursive = mock(ValueEvaluatorInterface::class);
        $recursive->shouldNotReceive('evaluate');
        $this->binder = new EachLoopBinder(new SlashDivisionEvaluator($recursive));
    });

    it('returns iterable items for lists argument lists maps and scalars', function () {
        $scalar    = new SassString('single');
        $listItems = [new SassString('a'), new SassString('b')];
        $mapItems  = $this->binder->items(new SassMap([
            ['key' => new SassString('key'), 'value' => new SassNumber(1)],
        ]));

        expect($this->binder->items(new SassList($listItems)))->toBe($listItems)
            ->and($this->binder->items(new SassArgumentList($listItems)))->toBe($listItems)
            ->and($this->binder->items($scalar))->toBe([$scalar])
            ->and($mapItems)->toHaveCount(1)
            ->and($mapItems[0])->toBeInstanceOf(SassList::class);
    });

    it('assigns each variables and fills missing values with null', function () {
        $env = new Environment();

        $this->binder->assign(
            ['item'],
            new SassString('value'),
            $env,
        );
        $this->binder->assign(
            ['first', 'second', 'third'],
            new SassList([new SassNumber(1), new SassNumber(2)]),
            $env,
        );

        expect($env->getCurrentScope()->getVariable('item'))->toBeInstanceOf(SassString::class)
            ->and($env->getCurrentScope()->getVariable('first'))->toBeInstanceOf(
                SassNumber::class,
            )
            ->and($env->getCurrentScope()->getVariable('second'))->toBeInstanceOf(
                SassNumber::class,
            )
            ->and($env->getCurrentScope()->getVariable('third'))->toBeInstanceOf(
                SassNull::class,
            );
    });

    it('binds ready values without evaluating or copying them', function (Closure $create) {
        $value = $create();
        $env = new Environment();

        $this->binder->assign(
            ['value'],
            $value,
            $env,
        );

        expect($env->getCurrentScope()->getVariable('value'))->toBe($value);
        $this->binder->assign(
            ['first', 'second'],
            new SassList([$value]),
            $env,
        );
        expect($env->getCurrentScope()->getVariable('first'))->toBe($value);
        expect($env->getCurrentScope()->getVariable('second'))->toBeInstanceOf(SassNull::class);
    })->with([
        [fn(): SassValue => SassNull::instance()],
        [fn(): SassValue => SassBoolean::fromBool(false)],
        [fn(): SassValue => new SassNumber(0)],
        [fn(): SassValue => new SassString('', true)],
        [fn(): SassValue => new SassString('#{$not_evaluated_again}', true)],
        [fn(): SassValue => new SassList(
            [new SassNumber(2)],
            'comma',
            true,
        )],
        [fn(): SassValue => new SassArgumentList(
            [
                new SassNumber(2),
            ],
            'space',
            true,
            ['raw_name' => SassNull::instance()],
        )],
        [fn(): SassValue => new SassMap([['key' => new SassString(
            'key',
        ), 'value' => new SassNumber(
            2,
        )]])],
    ]);

    it(
        'prepares numeric slash values before destructuring without recursive evaluation',
        function () {
            $env = new Environment();
            $slash = new SassList([
                new SassNumber(1),
                new SassString('/'),
                new SassNumber(2),
            ], 'space');

            $this->binder->assign(
                ['first', 'second'],
                $slash,
                $env,
            );

            expect($env->getCurrentScope()->getVariable('first'))->toEqual(
                new SassNumber(0.5, isLiteral: false),
            );
            expect($env->getCurrentScope()->getVariable('second'))->toBeInstanceOf(
                SassNull::class,
            );
            expect($slash->items[0])->toEqual(new SassNumber(1));
        },
    );
});
