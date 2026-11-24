<?php

declare(strict_types=1);

use Bugo\SCSS\Parser\Syntax;

describe('Syntax', function () {
    it('declares the three source syntaxes', function () {
        expect(Syntax::cases())->toBe([Syntax::CSS, Syntax::SASS, Syntax::SCSS])
            ->and(Syntax::CSS->value)->toBe('css')
            ->and(Syntax::SASS->value)->toBe('sass')
            ->and(Syntax::SCSS->value)->toBe('scss');
    });
});
