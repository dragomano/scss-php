<?php

declare(strict_types=1);

use Bugo\SCSS\Nodes\ColorNode;
use Bugo\SCSS\Output\ValueSerializer;
use Bugo\SCSS\Style;
use Bugo\SCSS\Values\ValueFactory;

describe('SassColor', function () {
    it('six-digit hex color preserves original format', function () {
        $color = (new ValueFactory())->fromAst(new ColorNode('#FF0000'));

        expect((new ValueSerializer())->serialize($color))->toBe('#FF0000');
    });

    it('three-digit hex is returned as-is', function () {
        $color = (new ValueFactory())->fromAst(new ColorNode('#F00'));

        expect((new ValueSerializer())->serialize($color))->toBe('#F00');
    });

    it('named color passes through unchanged (no hash prefix)', function () {
        $color = (new ValueFactory())->fromAst(new ColorNode('red'));

        expect((new ValueSerializer())->serialize($color))->toBe('red');
    });

    it('serializes its data through the output serializer', function () {
        $color = (new ValueFactory())->fromAst(new ColorNode('blue'));

        expect((new ValueSerializer())->serialize($color))->toBe('blue');
    });

    it('lowercase six-digit hex is returned as-is', function () {
        $color = (new ValueFactory())->fromAst(new ColorNode('#aabbcc'));

        expect((new ValueSerializer())->serialize($color))->toBe('#aabbcc');
    });

    it('uppercase six-digit hex is returned as-is', function () {
        $color = (new ValueFactory())->fromAst(new ColorNode('#AABBCC'));

        expect((new ValueSerializer())->serialize($color))->toBe('#AABBCC');
    });

    it('preserves rgb colors when hex output is disabled', function () {
        $color = (new ValueFactory())->fromAst(new ColorNode('rgb(255, 0, 0)'));

        expect((new ValueSerializer())->serialize($color))->toBe('rgb(255, 0, 0)');
    });

    it('converts rgb colors to hex when compressed', function () {
        $color = (new ValueFactory())->fromAst(new ColorNode('rgb(102, 175.8, 255)'));

        expect((new ValueSerializer())->serialize($color, Style::COMPRESSED))->toBe('#66b0ff');
    });

    it('expands four-digit hex with digits to rgba', function () {
        $color = (new ValueFactory())->fromAst(new ColorNode('#0123'));

        expect((new ValueSerializer())->serialize($color))->toBe('rgba(0, 17, 34, 0.2)');
    });

    it('expands four-digit hex with letters to rgba', function () {
        $color = (new ValueFactory())->fromAst(new ColorNode('#AbCd'));

        expect((new ValueSerializer())->serialize($color))->toBe(
            'rgba(170, 187, 204, 0.8666666667)',
        );
    });

    it('expands eight-digit hex to rgba', function () {
        $color = (new ValueFactory())->fromAst(new ColorNode('#98765432'));

        expect((new ValueSerializer())->serialize($color))->toBe(
            'rgba(152, 118, 84, 0.1960784314)',
        );
    });

    it('expands eight-digit hex with mixed case to rgba', function () {
        $color = (new ValueFactory())->fromAst(new ColorNode('#aBcDeF12'));

        expect((new ValueSerializer())->serialize($color))->toBe(
            'rgba(171, 205, 239, 0.0705882353)',
        );
    });

    it('removes leading zero from alpha when compressed', function () {
        $color = (new ValueFactory())->fromAst(new ColorNode('#0123'));

        expect((new ValueSerializer())->serialize($color, Style::COMPRESSED))->toBe(
            'rgba(0, 17, 34, .2)',
        );
    });

    it('preserves four-digit hex with full alpha as rgba', function () {
        $color = (new ValueFactory())->fromAst(new ColorNode('#ff0000ff'));

        expect((new ValueSerializer())->serialize($color))->toBe('rgba(255, 0, 0, 1)');
    });

    it('returns five-digit hex with invalid characters as-is', function () {
        $color = (new ValueFactory())->fromAst(new ColorNode('#zzzz'));

        expect((new ValueSerializer())->serialize($color))->toBe('#zzzz');
    });

    it('returns nine-digit hex with invalid characters as-is', function () {
        $color = (new ValueFactory())->fromAst(new ColorNode('#zzzzzzzz'));

        expect((new ValueSerializer())->serialize($color))->toBe('#zzzzzzzz');
    });
});
