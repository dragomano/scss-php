<?php

declare(strict_types=1);

use Bugo\SCSS\Output\SlashOperatorCompactor;

describe(SlashOperatorCompactor::class, function () {
    it('leaves short sequences and sequences without an operator unchanged', function () {
        expect(SlashOperatorCompactor::compact([], []))->toBe([])
            ->and(SlashOperatorCompactor::compact([true], ['/']))->toBe(['/'])
            ->and(
                SlashOperatorCompactor::compact([false, false, false], ['1', '/', '2']),
            )->toBe(
                ['1', '/', '2'],
            );
    });

    it('joins only fragments next to an operator and preserves dense item order', function () {
        expect(SlashOperatorCompactor::compact(
            [false, true, false, false, true, false],
            ['1', '/', '2', '3', '/', '4'],
        ))->toBe(['1/2', '3/4']);
    });

    it('preserves leading and trailing operator fragments', function () {
        expect(SlashOperatorCompactor::compact([true, false, true], ['/', '2', '/']))->toBe(
            ['/2/'],
        )
            ->and(SlashOperatorCompactor::compact([false, true], ['1', '/']))->toBe(['1/'])
            ->and(SlashOperatorCompactor::compact([true, false], ['/', '2']))->toBe(['/2']);
    });
});
