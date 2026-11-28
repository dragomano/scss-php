<?php

declare(strict_types=1);

use Bugo\SCSS\Exceptions\MissingFunctionArgumentsException;

describe('Missing function arguments', function () {
    it(
        'formats the required argument count',
        function (int $count, bool $atLeast, string $expected) {
            expect(MissingFunctionArgumentsException::count(
                'saturate',
                $count,
                $atLeast,
            )->getMessage(), )
                ->toBe($expected);
        },
    )->with([
        [1, false, 'saturate() expects 1 argument.'],
        [2, false, 'saturate() expects 2 arguments.'],
        [1, true, 'saturate() expects at least 1 argument.'],
        [2, true, 'saturate() expects at least 2 arguments.'],
    ]);
});
