<?php

declare(strict_types=1);

use Bugo\SCSS\Runtime\ArgumentListKeywordAccess;
use Bugo\SCSS\Values\SassArgumentList;
use Bugo\SCSS\Values\SassNumber;
use Bugo\SCSS\Values\SassString;

describe('Argument list keyword names', function () {
    it(
        'preserves literal names including PHP numeric array keys without renormalizing them',
        function () {
            $values = [];
            $names  = [
                '1',
                '-1',
                '01',
                '',
                'with space',
                'raw_name',
                'raw-name',
                'Case_Name',
                'λ色',
            ];

            foreach ($names as $index => $name) {
                $values[$name] = new SassNumber($index);
            }

            $args     = new SassArgumentList(keywords: $values);
            $snapshot = serialize($args);
            $access   = new ArgumentListKeywordAccess();

            expect($access->unusedKeywordNames($args))->toBe($names);

            $map = $access->keywords($args);

            foreach ($map->pairs as $index => $pair) {
                expect($pair['key'])->toEqual(new SassString($names[$index]))
                    ->and($pair['value'])->toBe($values[$names[$index]]);
            }

            expect(serialize($args))->toBe($snapshot)->and(
                $access->unusedKeywordNames($args),
            )->toBe(
                [],
            );
        },
    );
});
