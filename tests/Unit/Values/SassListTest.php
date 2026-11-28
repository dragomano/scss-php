<?php

declare(strict_types=1);

use Bugo\SCSS\Output\ValueSerializer;
use Bugo\SCSS\Values\SassArgumentList;
use Bugo\SCSS\Values\SassList;
use Bugo\SCSS\Values\SassNull;
use Bugo\SCSS\Values\SassString;

describe(SassList::class, function () {
    it('distinguishes empty list shapes by their brackets and separators', function () {
        $space = new SassList();
        $bracketed = new SassList(bracketed: true);
        $keywordsOnly = new SassArgumentList(keywords: ['name' => new SassString('value')]);

        expect($space->isEmptyAndUnbracketed())->toBeTrue()
            ->and($space->isUnbracketedSpaceSeparated())->toBeTrue()
            ->and($bracketed->isEmpty())->toBeTrue()
            ->and($bracketed->isEmptyAndUnbracketed())->toBeFalse()
            ->and($bracketed->isUnbracketedSpaceSeparated())->toBeFalse()
            ->and($keywordsOnly->isEmptyAndUnbracketed())->toBeTrue()
            ->and($keywordsOnly->isUnbracketedSpaceSeparated())->toBeFalse();
    });

    it('extracts the sole item of a parenthesized list without square brackets', function () {
        $item = SassNull::instance();

        expect((new SassList(
            [$item],
            'comma',
            parenthesized: 1,
        ))->singleParenthesizedItem(), )->toBe($item)
            ->and((new SassList(
                [
                    $item,
                ],
                bracketed: true,
                parenthesized: 1,
            ))->singleParenthesizedItem(), )->toBeNull()
            ->and((new SassList([$item]))->singleParenthesizedItem())->toBeNull()
            ->and(
                (new SassList([$item, $item], parenthesized: 1))->singleParenthesizedItem(),
            )->toBeNull();
    });

    it('renders space separated list', function () {
        $list = new SassList([new SassString('10px'), new SassString('20px')], 'space');

        expect((new ValueSerializer())->serialize($list))->toBe('10px 20px');
    });

    it('keeps separator after hyphenated fragments like the reference compiler', function () {
        $list = new SassList([new SassString('foo-'), new SassString('bar')], 'space');

        expect((new ValueSerializer())->serialize($list))->toBe('foo- bar');
    });

    it('keeps equal items instead of collapsing box shorthand', function () {
        $list = new SassList([new SassString('4px'), new SassString('4px')], 'space');

        expect((new ValueSerializer())->serialize($list))->toBe('4px 4px');
    });

    it('keeps four items unchanged', function () {
        $list = new SassList([
            new SassString('1px'),
            new SassString('2px'),
            new SassString('3px'),
            new SassString('2px'),
        ], 'space');

        expect((new ValueSerializer())->serialize($list))->toBe('1px 2px 3px 2px');
    });

    it('keeps non-space lists unchanged', function () {
        $list = new SassList([new SassString('4px'), new SassString('4px')], 'comma');

        expect((new ValueSerializer())->serialize($list))->toBe('4px, 4px');
    });

    it('renders bracketed list', function () {
        $list = new SassList(
            [new SassString('1px'), new SassString('2px')],
            'space',
            true,
        );

        expect((new ValueSerializer())->serialize($list))->toBe('[1px 2px]');
    });

    it('renders slash separated list', function () {
        $list = new SassList([new SassString('1px'), new SassString('2px')], 'slash');

        expect((new ValueSerializer())->serialize($list))->toBe('1px / 2px');
    });

    it('filters null items before rendering the list', function () {
        $list = new SassList([
            SassNull::instance(),
            new SassString('10px'),
            SassNull::instance(),
            new SassString('20px'),
        ], 'space');

        expect((new ValueSerializer())->serialize($list))->toBe('10px 20px');
    });

    it('drops separator between interpolation block and hyphenated fragment', function () {
        $list = new SassList([new SassString('.#{foo}'), new SassString('-bar')], 'space');

        expect((new ValueSerializer())->serialize($list))->toBe('.#{foo}-bar');
    });
});
