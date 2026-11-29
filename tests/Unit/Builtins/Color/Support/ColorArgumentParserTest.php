<?php

declare(strict_types=1);

use Bugo\SCSS\Builtins\SassColorModule;
use Bugo\SCSS\Exceptions\InvalidColorChannelsException;
use Bugo\SCSS\Exceptions\SassArgumentException;
use Bugo\SCSS\Runtime\BuiltinCallContext;
use Bugo\SCSS\Values\CssValueValidator;
use Bugo\SCSS\Values\SassCalculation;
use Bugo\SCSS\Values\SassColor;
use Bugo\SCSS\Values\SassCssFunction;
use Bugo\SCSS\Values\SassList;
use Bugo\SCSS\Values\SassNull;
use Bugo\SCSS\Values\SassNumber;
use Bugo\SCSS\Values\SassSlashOperator;
use Bugo\SCSS\Values\SassString;

describe('Color constructor channel arguments', function () {
    beforeEach(function () {
        $this->module = new SassColorModule();
    });

    it('preserves calculation identities while deferring a legacy channel list', function () {
        $calculation = new SassCalculation('round', [new SassString('var(--r)')]);
        $channels = [$calculation, new SassNumber(20), new SassNumber(30)];
        $alpha = new SassNumber(0.5);
        $input = new SassList([new SassList($channels), $alpha], 'slash');
        $snapshot = serialize($input);

        $result = $this->module->call(
            'rgb',
            [$input],
            [],
        );

        expect($result)->toBeInstanceOf(SassCssFunction::class)
            ->and($result->arguments)->toBe([...$channels, $alpha])
            ->and(serialize($input))->toBe($snapshot);
    });

    it(
        'retains separate arguments instead of treating their alpha pair as division',
        function () {
            $calculation = new SassCalculation('round', [new SassString('var(--b)')]);
            $channels = [new SassNumber(210), new SassNumber(20, '%'), $calculation];
            $alpha = new SassNumber(0.5);
            $arguments = [...$channels, $alpha];
            $snapshot = serialize($arguments);

            $result = $this->module->call(
                'hwb',
                $arguments,
                [],
                new BuiltinCallContext(builtinDisplayName: 'color.hwb'),
            );

            expect($result)->toBeInstanceOf(SassCssFunction::class)
                ->and($result->arguments)->toBe($arguments)
                ->and(serialize($arguments))->toBe($snapshot);
        },
    );

    it('validates nested division operands before CSS channel emission', function () {
        $variable = new SassCssFunction('var', [new SassString('--a')]);
        $invalid = new SassList([$variable, new SassSlashOperator(), new SassList()]);
        $snapshot = serialize($invalid);
        $input = new SassList([
            new SassNumber(1),
            new SassNumber(2),
            $variable,
            new SassSlashOperator(),
            $invalid,
        ]);

        expect(fn() => CssValueValidator::validateArguments([$invalid]))
            ->toThrow(SassArgumentException::class)
            ->and(fn() => $this->module->call('rgb', [$input], []))
            ->toThrow(SassArgumentException::class)
            ->and(fn() => $this->module->call('rgb', [$invalid], []))
            ->toThrow(SassArgumentException::class)
            ->and(serialize($invalid))->toBe($snapshot);
    });

    it('preserves product operands when a channel list becomes a comma CSS call', function () {
        $channels = [new SassNumber(10), new SassNumber(20), new SassString('none')];
        $alpha = new SassNumber(
            1,
            'px*px',
            false,
        );
        $input = new SassList([new SassList($channels), $alpha], 'slash');
        $snapshot = serialize($input);

        $result = $this->module->call(
            'rgb',
            [$input],
            [],
        );

        expect($result)->toBeInstanceOf(SassCssFunction::class)
            ->and($result->arguments)->toBe([...$channels, $alpha])
            ->and(serialize($input))->toBe($snapshot);
    });

    it('validates opaque compound CSS operands before deferring', function () {
        $alpha = new SassNumber(
            1,
            'px/s',
            false,
        );
        $input = new SassList([
            new SassList([new SassNumber(10), new SassNumber(20), new SassList()]),
            $alpha,
        ], 'slash');

        expect(fn() => $this->module->call('rgb', [$input], []))
            ->toThrow(SassArgumentException::class, "() isn't a valid CSS value.");
    });

    it('rejects units for a separate hwb alpha argument before deferring to CSS', function () {
        $channels = [
            new SassNumber(210),
            new SassNumber(20, '%'),
            new SassCssFunction('var', [new SassString('--b')]),
        ];
        $context = new BuiltinCallContext(builtinDisplayName: 'color.hwb');

        expect(fn() => $this->module->call(
            'hwb',
            [
                ...$channels,
                new SassNumber(1, 'px/s'),
            ],
            [],
            $context,
        ), )
            ->toThrow(InvalidColorChannelsException::class, '$alpha: Expected');
    });

    it('uses the visible final channel before interpreting slash alpha', function () {
        $last = new SassList([new SassNumber(30), new SassList()]);
        $channels = new SassList([new SassNumber(10), new SassNumber(20), $last]);
        $input = new SassList([$channels, new SassNumber(0.5)], 'slash');
        $snapshot = serialize($input);

        $result = $this->module->call(
            'rgb',
            [$input],
            [],
        );

        expect($result)->toBeInstanceOf(SassColor::class)
            ->and($result->channels)->toEqual([10.0, 20.0, 30.0])
            ->and($result->alpha)->toBe(0.5)
            ->and(serialize($input))->toBe($snapshot);
    });


    it(
        'defers a whole attr or CSS if substitution before interpreting null as scalar alpha',
        function () {
            foreach ([
                new SassCssFunction('attr', [new SassString('data-color')]),
                new SassCssFunction('if'),
            ] as $operand) {
                $input = new SassList([
                    new SassList([$operand]),
                    SassNull::instance(),
                ], 'slash');
                $snapshot = serialize($input);

                expect($this->module->call('rgb', [$input], []))
                    ->toBeInstanceOf(SassCssFunction::class)
                    ->and(serialize($input))->toBe($snapshot);
            }
        },
    );

    it('rejects a slash token without a following alpha in ready color channels', function () {
        $channels = new SassList([
            new SassNumber(10),
            new SassNumber(20),
            new SassNumber(30),
            new SassSlashOperator(),
        ]);

        expect(fn() => $this->module->call('rgb', [$channels], []))
            ->toThrow(
                InvalidColorChannelsException::class,
                'Expected an alpha value after "/"',
            );
    });

    it(
        'reports the number of operands in malformed slash arguments',
        function (array $items, string $description) {
            $argument = new SassList($items, 'slash');

            expect(fn() => $this->module->call('lab', [$argument], []))
                ->toThrow(InvalidColorChannelsException::class, $description);
        },
    )->with([
        [[new SassNumber(1)], '1 was passed'],
        [[new SassNumber(1), new SassNumber(2), new SassNumber(3)], '3 were passed'],
    ]);

    it('quotes the slash separator when describing a nested invalid channel list', function () {
        $argument = new SassList(
            [new SassNumber(10), new SassNumber(20)],
            'slash',
            true,
        );

        expect(fn() => $this->module->call('rgb', [$argument], []))
            ->toThrow(InvalidColorChannelsException::class, '[10 / 20]');
    });
});
