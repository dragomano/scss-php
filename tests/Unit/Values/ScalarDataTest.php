<?php

declare(strict_types=1);

use Bugo\SCSS\Nodes\BooleanNode;
use Bugo\SCSS\Nodes\NullNode;
use Bugo\SCSS\Nodes\NumberNode;
use Bugo\SCSS\Nodes\StringNode;
use Bugo\SCSS\Output\ValueSerializer;
use Bugo\SCSS\Values\SassBoolean;
use Bugo\SCSS\Values\SassNull;
use Bugo\SCSS\Values\SassNumber;
use Bugo\SCSS\Values\SassString;
use Bugo\SCSS\Values\ValueFactory;

describe('scalar data', function () {
    it('preserves distinct numbers even when their css rounds to the same text', function () {
        $node  = new NumberNode(1.123456789011, 'px');
        $value = (new ValueFactory())->fromAst($node);

        expect($value)->toBeInstanceOf(SassNumber::class);

        /** @var SassNumber $value */
        $other       = new SassNumber(1.123456789022, 'px');
        $node->value = 2;
        $node->unit  = 'em';

        expect((new ValueSerializer())->serialize($value))->toBe(
            (new ValueSerializer())->serialize($other),
        )
            ->and($value->value)->toBe(1.123456789011)
            ->and($other->value)->toBe(1.123456789022)
            ->and($value->unit)->toBe('px');
    });

    it('preserves numeric payload types and unit spelling', function () {
        $integer  = new SassNumber(1);
        $float    = new SassNumber(1.0, '');
        $compound = new SassNumber(1, 'px/s');

        expect((new ValueSerializer())->serialize($integer))->toBe(
            (new ValueSerializer())->serialize($float),
        )
            ->and($integer->value)->toBe(1)
            ->and($float->value)->toBe(1.0)
            ->and($integer->unit)->toBeNull()
            ->and($float->unit)->toBe('')
            ->and($compound->unit)->toBe('px/s');
    });

    it('keeps the sign of runtime-created zero after formatting', function () {
        $negative = new SassNumber(fdiv(0.0, -1.0));
        $positive = new SassNumber(fdiv(0.0, 1.0));

        expect((new ValueSerializer())->serialize($negative))->toBe('-0')
            ->and((new ValueSerializer())->serialize($positive))->toBe('0')
            ->and(fdiv(1.0, $negative->value))->toBe(-INF)
            ->and(fdiv(1.0, $positive->value))->toBe(INF);
    });

    it('keeps non-finite numbers as numeric data after formatting', function () {
        $nan              = new SassNumber(NAN);
        $infinity         = new SassNumber(INF, 'px');
        $negativeInfinity = new SassNumber(-INF);

        expect((new ValueSerializer())->serialize($nan))->toBe('calc(NaN)')
            ->and((new ValueSerializer())->serialize($infinity))->toBe('calc(infinity * 1px)')
            ->and((new ValueSerializer())->serialize($negativeInfinity))->toBe(
                'calc(-infinity)',
            )
            ->and(is_nan($nan->value))->toBeTrue()
            ->and($infinity->value)->toBe(INF)
            ->and($negativeInfinity->value)->toBe(-INF)
            ->and($infinity->unit)->toBe('px');
    });

    it(
        'keeps decoded string content and quoting independent of css escaping',
        function (bool $quoted) {
            $text  = "Привет \"café\" and it's done\nnext";
            $node  = new StringNode($text, quoted: $quoted);
            $value = (new ValueFactory())->fromAst($node);

            expect($value)->toBeInstanceOf(SassString::class);

            /** @var SassString $value */
            $node->value  = 'changed';
            $node->quoted = ! $quoted;

            expect((new ValueSerializer())->serialize($value))->not->toBe($text)
                ->and($value->value)->toBe($text)
                ->and($value->quoted)->toBe($quoted);
        },
    )->with([true, false]);

    it('keeps boolean payloads distinct from strings with the same css', function () {
        $factory = new ValueFactory();
        $value   = $factory->fromAst(new BooleanNode(false));

        expect($value)->toBeInstanceOf(SassBoolean::class);

        /** @var SassBoolean $value */
        $string = new SassString('false');

        expect($value->value)->toBeFalse()
            ->and(SassBoolean::fromBool(true)->value)->toBeTrue()
            ->and($value)->toBe(SassBoolean::fromBool(false))
            ->and($string->value)->toBe('false')
            ->and((new ValueSerializer())->serialize($string))->toBe(
                (new ValueSerializer())->serialize($value),
            );
    });

    it('represents null by its type separately from null text and empty strings', function () {
        $value = (new ValueFactory())->fromAst(new NullNode());
        $text  = new SassString('null');
        $empty = new SassString('');

        expect($value)->toBeInstanceOf(SassNull::class)
            ->and($value)->toBe(SassNull::instance())
            ->and($text->value)->toBe('null')
            ->and($empty->value)->toBe('')
            ->and((new ValueSerializer())->serialize($text))->toBe(
                (new ValueSerializer())->serialize($value),
            );
    });
});
