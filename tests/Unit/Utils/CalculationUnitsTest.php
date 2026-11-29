<?php

declare(strict_types=1);

use Bugo\SCSS\Utils\UnitConverter;

describe('Calculation unit compatibility', function () {
    it(
        'separates possible calculation dimensions from numeric convertibility',
        function (?string $left, ?string $right, bool $expected) {
            expect(UnitConverter::possiblyCompatibleInCalculation($left, $right))->toBe(
                $expected,
            );
        },
    )->with([
        ['px', 'in', true], ['px', 'em', true], ['em', 'vw', true], ['px', 'PX', true],
        ['Hz', 'hz', true], ['kHz', 'hz', true], ['hz', 's', false], ['dpi', 'deg', false],
        ['px', 's', false], ['em', 's', false], ['foo', 'bar', true], ['foo', 'px', true],
        ['%', 's', true], [null, null, true], ['', null, true], [null, '', true],
        [null, 'px', false], ['px', null, false], ['', 'px', false],
        ['px*s', 'in*ms', true], ['px*s', 'em*s', false], ['px/s', 'em', false],
        ['px', 'em*s', false], ['px', 'em/s', false], ['/s', 'px', false],
    ]);

    it(
        'recognizes relative CSS lengths without inventing conversion factors',
        function (string $unit) {
            expect(UnitConverter::possiblyCompatibleInCalculation($unit, 'px'))->toBeTrue()
                ->and(UnitConverter::possiblyCompatibleInCalculation($unit, 's'))->toBeFalse()
                ->and(UnitConverter::compatible($unit, 'px'))->toBeFalse();
        },
    )->with([
        'em', 'ex', 'cap', 'ch', 'ic', 'lh', 'rem', 'rex', 'rcap', 'rch', 'ric', 'rlh',
        'vw', 'vh', 'vi', 'vb', 'vmin', 'vmax',
        'svw', 'svh', 'svi', 'svb', 'svmin', 'svmax',
        'lvw', 'lvh', 'lvi', 'lvb', 'lvmin', 'lvmax',
        'dvw', 'dvh', 'dvi', 'dvb', 'dvmin', 'dvmax',
        'cqw', 'cqh', 'cqi', 'cqb', 'cqmin', 'cqmax',
    ]);
});
