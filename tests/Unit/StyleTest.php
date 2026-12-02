<?php

declare(strict_types=1);

use Bugo\SCSS\Style;

describe('Style', function () {
    it('cases() returns both styles', function () {
        $cases = Style::cases();
        expect($cases)->toHaveCount(2);

        $names = array_map(fn(Style $s) => $s->name, $cases);
        expect($names)->toContain('EXPANDED')
            ->and($names)->toContain('COMPRESSED');
    });
});
