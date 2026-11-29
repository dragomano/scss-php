<?php

declare(strict_types=1);

use Bugo\SCSS\Output\CssFunctionResultBuilder;
use Bugo\SCSS\Values\SassColor;

describe('Non-finite canonical color precision origins', function () {
    it(
        'uses native channels without changing non-finite origin metadata',
        function (SassColor $color, string $expected) {
            $before = serialize($color);
            $result = (new CssFunctionResultBuilder())->build('foo', [$color]);

            expect($result->value)->toBe($expected)
                ->and($result->quoted)->toBeFalse()
                ->and(serialize($color))->toBe($before);
        },
    )->with([
        '1278: rgb'   => [fn() => new SassColor(
            'rgb',
            [INF, 51, 76.5],
            1,
            originSrgbChannels: [
                INF,
                .2,
                .3,
            ],
        ), 'foo(hsl(0, 0%, calc(infinity * 1%)))'],
        '1279: rgb'   => [fn() => new SassColor(
            'rgb',
            [
                INF,
                51,
                76.5,
            ],
            0.5,
            originSrgbChannels: [
                INF,
                .2,
                .3,
            ],
        ), 'foo(hsla(0, 0%, calc(infinity * 1%), 0.5))'],
        '1280: rgb'   => [fn() => new SassColor(
            'rgb',
            [INF, 51, 76.5],
            0,
            originSrgbChannels: [
                INF,
                .2,
                .3,
            ],
        ), 'foo(hsla(0, 0%, calc(infinity * 1%), 0))'],
        '1281: rgb'   => [fn() => new SassColor(
            'rgb',
            [
                -INF,
                51,
                76.5,
            ],
            1,
            originSrgbChannels: [
                -INF,
                .2,
                .3,
            ],
        ), 'foo(hsl(0, 0%, calc(-infinity * 1%)))'],
        '1282: rgb'   => [fn() => new SassColor(
            'rgb',
            [
                -INF,
                51,
                76.5,
            ],
            0.5,
            originSrgbChannels: [
                -INF,
                .2,
                .3,
            ],
        ), 'foo(hsla(0, 0%, calc(-infinity * 1%), 0.5))'],
        '1283: rgb'   => [fn() => new SassColor(
            'rgb',
            [
                -INF,
                51,
                76.5,
            ],
            0,
            originSrgbChannels: [
                -INF,
                .2,
                .3,
            ],
        ), 'foo(hsla(0, 0%, calc(-infinity * 1%), 0))'],
        '1284: rgb'   => [fn() => new SassColor(
            'rgb',
            [INF, INF, INF],
            1,
            originSrgbChannels: [
                INF,
                INF,
                INF,
            ],
        ), 'foo(hsl(0, 0%, calc(infinity * 1%)))'],
        '1285: rgb'   => [fn() => new SassColor(
            'rgb',
            [
                INF,
                INF,
                INF,
            ],
            0.5,
            originSrgbChannels: [
                INF,
                INF,
                INF,
            ],
        ), 'foo(hsla(0, 0%, calc(infinity * 1%), 0.5))'],
        '1286: rgb'   => [fn() => new SassColor(
            'rgb',
            [INF, INF, INF],
            0,
            originSrgbChannels: [
                INF,
                INF,
                INF,
            ],
        ), 'foo(hsla(0, 0%, calc(infinity * 1%), 0))'],
        '1290: hsl'   => [fn() => new SassColor(
            'hsl',
            [0, 0, INF],
            1,
            originSrgbChannels: [
                INF,
                .2,
                .3,
            ],
        ), 'foo(hsl(0, 0%, calc(infinity * 1%)))'],
        '1291: hsl'   => [fn() => new SassColor(
            'hsl',
            [0, 0, INF],
            0.5,
            originSrgbChannels: [
                INF,
                .2,
                .3,
            ],
        ), 'foo(hsla(0, 0%, calc(infinity * 1%), 0.5))'],
        '1292: hsl'   => [fn() => new SassColor(
            'hsl',
            [0, 0, INF],
            0,
            originSrgbChannels: [
                INF,
                .2,
                .3,
            ],
        ), 'foo(hsla(0, 0%, calc(infinity * 1%), 0))'],
        '1293: hsl'   => [fn() => new SassColor(
            'hsl',
            [0, 0, -INF],
            1,
            originSrgbChannels: [
                -INF,
                .2,
                .3,
            ],
        ), 'foo(hsl(0, 0%, calc(-infinity * 1%)))'],
        '1294: hsl'   => [fn() => new SassColor(
            'hsl',
            [0, 0, -INF],
            0.5,
            originSrgbChannels: [
                -INF,
                .2,
                .3,
            ],
        ), 'foo(hsla(0, 0%, calc(-infinity * 1%), 0.5))'],
        '1295: hsl'   => [fn() => new SassColor(
            'hsl',
            [0, 0, -INF],
            0,
            originSrgbChannels: [
                -INF,
                .2,
                .3,
            ],
        ), 'foo(hsla(0, 0%, calc(-infinity * 1%), 0))'],
        '1296: hsl'   => [fn() => new SassColor(
            'hsl',
            [0, 0, INF],
            1,
            originSrgbChannels: [
                INF,
                INF,
                INF,
            ],
        ), 'foo(hsl(0, 0%, calc(infinity * 1%)))'],
        '1297: hsl'   => [fn() => new SassColor(
            'hsl',
            [0, 0, INF],
            0.5,
            originSrgbChannels: [
                INF,
                INF,
                INF,
            ],
        ), 'foo(hsla(0, 0%, calc(infinity * 1%), 0.5))'],
        '1298: hsl'   => [fn() => new SassColor(
            'hsl',
            [0, 0, INF],
            0,
            originSrgbChannels: [
                INF,
                INF,
                INF,
            ],
        ), 'foo(hsla(0, 0%, calc(infinity * 1%), 0))'],
        '1302: hwb'   => [fn() => new SassColor(
            'hwb',
            [0, 20, -INF],
            1,
            originSrgbChannels: [
                INF,
                .2,
                .3,
            ],
        ), 'foo(hsl(0, 0%, 0%))'],
        '1303: hwb'   => [fn() => new SassColor(
            'hwb',
            [0, 20, -INF],
            0.5,
            originSrgbChannels: [
                INF,
                .2,
                .3,
            ],
        ), 'foo(hsla(0, 0%, 0%, 0.5))'],
        '1304: hwb'   => [fn() => new SassColor(
            'hwb',
            [0, 20, -INF],
            0,
            originSrgbChannels: [
                INF,
                .2,
                .3,
            ],
        ), 'foo(hsla(0, 0%, 0%, 0))'],
        '1305: hwb'   => [fn() => new SassColor(
            'hwb',
            [0, -INF, 70],
            1,
            originSrgbChannels: [
                -INF,
                .2,
                .3,
            ],
        ), 'foo(hsl(0, 0%, 0%))'],
        '1306: hwb'   => [fn() => new SassColor(
            'hwb',
            [0, -INF, 70],
            0.5,
            originSrgbChannels: [
                -INF,
                .2,
                .3,
            ],
        ), 'foo(hsla(0, 0%, 0%, 0.5))'],
        '1307: hwb'   => [fn() => new SassColor(
            'hwb',
            [0, -INF, 70],
            0,
            originSrgbChannels: [
                -INF,
                .2,
                .3,
            ],
        ), 'foo(hsla(0, 0%, 0%, 0))'],
        '1308: hwb'   => [fn() => new SassColor(
            'hwb',
            [0, INF, -INF],
            1,
            originSrgbChannels: [
                INF,
                INF,
                INF,
            ],
        ), 'foo(hsl(0, 0%, 0%))'],
        '1309: hwb'   => [fn() => new SassColor(
            'hwb',
            [
                0,
                INF,
                -INF,
            ],
            0.5,
            originSrgbChannels: [INF, INF, INF],
        ), 'foo(hsla(0, 0%, 0%, 0.5))'],
        '1310: hwb'   => [fn() => new SassColor(
            'hwb',
            [0, INF, -INF],
            0,
            originSrgbChannels: [
                INF,
                INF,
                INF,
            ],
        ), 'foo(hsla(0, 0%, 0%, 0))'],
        '1314: lab'   => [fn() => new SassColor(
            'lab',
            [INF, NAN, NAN],
            1,
            originSrgbChannels: [
                INF,
                .2,
                .3,
            ],
        ), 'foo(color-mix(in lab, color(xyz 0 0 0) 100%, black))'],
        '1315: lab'   => [fn() => new SassColor(
            'lab',
            [
                INF,
                NAN,
                NAN,
            ],
            0.5,
            originSrgbChannels: [
                INF,
                .2,
                .3,
            ],
        ), 'foo(color-mix(in lab, color(xyz 0 0 0 / 0.5) 100%, black))'],
        '1316: lab'   => [fn() => new SassColor(
            'lab',
            [INF, NAN, NAN],
            0,
            originSrgbChannels: [
                INF,
                .2,
                .3,
            ],
        ), 'foo(color-mix(in lab, color(xyz 0 0 0 / 0) 100%, black))'],
        '1317: lab'   => [fn() => new SassColor(
            'lab',
            [
                -INF,
                NAN,
                NAN,
            ],
            1,
            originSrgbChannels: [
                -INF,
                .2,
                .3,
            ],
        ), 'foo(color-mix(in lab, color(xyz 0 0 0) 100%, black))'],
        '1318: lab'   => [fn() => new SassColor(
            'lab',
            [
                -INF,
                NAN,
                NAN,
            ],
            0.5,
            originSrgbChannels: [
                -INF,
                .2,
                .3,
            ],
        ), 'foo(color-mix(in lab, color(xyz 0 0 0 / 0.5) 100%, black))'],
        '1319: lab'   => [fn() => new SassColor(
            'lab',
            [
                -INF,
                NAN,
                NAN,
            ],
            0,
            originSrgbChannels: [
                -INF,
                .2,
                .3,
            ],
        ), 'foo(color-mix(in lab, color(xyz 0 0 0 / 0) 100%, black))'],
        '1320: lab'   => [fn() => new SassColor(
            'lab',
            [INF, NAN, NAN],
            1,
            originSrgbChannels: [
                INF,
                INF,
                INF,
            ],
        ), 'foo(color-mix(in lab, color(xyz 0 0 0) 100%, black))'],
        '1321: lab'   => [fn() => new SassColor(
            'lab',
            [
                INF,
                NAN,
                NAN,
            ],
            0.5,
            originSrgbChannels: [
                INF,
                INF,
                INF,
            ],
        ), 'foo(color-mix(in lab, color(xyz 0 0 0 / 0.5) 100%, black))'],
        '1322: lab'   => [fn() => new SassColor(
            'lab',
            [INF, NAN, NAN],
            0,
            originSrgbChannels: [
                INF,
                INF,
                INF,
            ],
        ), 'foo(color-mix(in lab, color(xyz 0 0 0 / 0) 100%, black))'],
        '1326: lch'   => [fn() => new SassColor(
            'lch',
            [INF, 0, 0],
            1,
            originSrgbChannels: [
                INF,
                .2,
                .3,
            ],
        ), 'foo(color-mix(in lch, color(xyz 0 0 0) 100%, black))'],
        '1327: lch'   => [fn() => new SassColor(
            'lch',
            [INF, 0, 0],
            0.5,
            originSrgbChannels: [
                INF,
                .2,
                .3,
            ],
        ), 'foo(color-mix(in lch, color(xyz 0 0 0 / 0.5) 100%, black))'],
        '1328: lch'   => [fn() => new SassColor(
            'lch',
            [INF, 0, 0],
            0,
            originSrgbChannels: [
                INF,
                .2,
                .3,
            ],
        ), 'foo(color-mix(in lch, color(xyz 0 0 0 / 0) 100%, black))'],
        '1329: lch'   => [fn() => new SassColor(
            'lch',
            [-INF, 0, 0],
            1,
            originSrgbChannels: [
                -INF,
                .2,
                .3,
            ],
        ), 'foo(color-mix(in lch, color(xyz 0 0 0) 100%, black))'],
        '1330: lch'   => [fn() => new SassColor(
            'lch',
            [-INF, 0, 0],
            0.5,
            originSrgbChannels: [
                -INF,
                .2,
                .3,
            ],
        ), 'foo(color-mix(in lch, color(xyz 0 0 0 / 0.5) 100%, black))'],
        '1331: lch'   => [fn() => new SassColor(
            'lch',
            [-INF, 0, 0],
            0,
            originSrgbChannels: [
                -INF,
                .2,
                .3,
            ],
        ), 'foo(color-mix(in lch, color(xyz 0 0 0 / 0) 100%, black))'],
        '1332: lch'   => [fn() => new SassColor(
            'lch',
            [INF, 0, 0],
            1,
            originSrgbChannels: [
                INF,
                INF,
                INF,
            ],
        ), 'foo(color-mix(in lch, color(xyz 0 0 0) 100%, black))'],
        '1333: lch'   => [fn() => new SassColor(
            'lch',
            [INF, 0, 0],
            0.5,
            originSrgbChannels: [
                INF,
                INF,
                INF,
            ],
        ), 'foo(color-mix(in lch, color(xyz 0 0 0 / 0.5) 100%, black))'],
        '1334: lch'   => [fn() => new SassColor(
            'lch',
            [INF, 0, 0],
            0,
            originSrgbChannels: [
                INF,
                INF,
                INF,
            ],
        ), 'foo(color-mix(in lch, color(xyz 0 0 0 / 0) 100%, black))'],
        '1338: oklab' => [fn() => new SassColor(
            'oklab',
            [
                NAN,
                NAN,
                NAN,
            ],
            1,
            originSrgbChannels: [
                INF,
                .2,
                .3,
            ],
        ), 'foo(color-mix(in oklab, color(xyz 0 0 0) 100%, black))'],
        '1339: oklab' => [fn() => new SassColor(
            'oklab',
            [
                NAN,
                NAN,
                NAN,
            ],
            0.5,
            originSrgbChannels: [
                INF,
                .2,
                .3,
            ],
        ), 'foo(color-mix(in oklab, color(xyz 0 0 0 / 0.5) 100%, black))'],
        '1340: oklab' => [fn() => new SassColor(
            'oklab',
            [
                NAN,
                NAN,
                NAN,
            ],
            0,
            originSrgbChannels: [
                INF,
                .2,
                .3,
            ],
        ), 'foo(color-mix(in oklab, color(xyz 0 0 0 / 0) 100%, black))'],
        '1341: oklab' => [fn() => new SassColor(
            'oklab',
            [
                NAN,
                NAN,
                NAN,
            ],
            1,
            originSrgbChannels: [
                -INF,
                .2,
                .3,
            ],
        ), 'foo(color-mix(in oklab, color(xyz 0 0 0) 100%, black))'],
        '1342: oklab' => [fn() => new SassColor(
            'oklab',
            [
                NAN,
                NAN,
                NAN,
            ],
            0.5,
            originSrgbChannels: [
                -INF,
                .2,
                .3,
            ],
        ), 'foo(color-mix(in oklab, color(xyz 0 0 0 / 0.5) 100%, black))'],
        '1343: oklab' => [fn() => new SassColor(
            'oklab',
            [
                NAN,
                NAN,
                NAN,
            ],
            0,
            originSrgbChannels: [
                -INF,
                .2,
                .3,
            ],
        ), 'foo(color-mix(in oklab, color(xyz 0 0 0 / 0) 100%, black))'],
        '1344: oklab' => [fn() => new SassColor(
            'oklab',
            [
                NAN,
                NAN,
                NAN,
            ],
            1,
            originSrgbChannels: [
                INF,
                INF,
                INF,
            ],
        ), 'foo(color-mix(in oklab, color(xyz 0 0 0) 100%, black))'],
        '1345: oklab' => [fn() => new SassColor(
            'oklab',
            [
                NAN,
                NAN,
                NAN,
            ],
            0.5,
            originSrgbChannels: [
                INF,
                INF,
                INF,
            ],
        ), 'foo(color-mix(in oklab, color(xyz 0 0 0 / 0.5) 100%, black))'],
        '1346: oklab' => [fn() => new SassColor(
            'oklab',
            [
                NAN,
                NAN,
                NAN,
            ],
            0,
            originSrgbChannels: [
                INF,
                INF,
                INF,
            ],
        ), 'foo(color-mix(in oklab, color(xyz 0 0 0 / 0) 100%, black))'],
        '1350: oklch' => [fn() => new SassColor(
            'oklch',
            [0, 0, 0],
            1,
            originSrgbChannels: [
                INF,
                .2,
                .3,
            ],
        ), 'foo(oklch(0% 0 0deg))'],
        '1351: oklch' => [fn() => new SassColor(
            'oklch',
            [0, 0, 0],
            0.5,
            originSrgbChannels: [
                INF,
                .2,
                .3,
            ],
        ), 'foo(oklch(0% 0 0deg / 0.5))'],
        '1352: oklch' => [fn() => new SassColor(
            'oklch',
            [0, 0, 0],
            0,
            originSrgbChannels: [
                INF,
                .2,
                .3,
            ],
        ), 'foo(oklch(0% 0 0deg / 0))'],
        '1353: oklch' => [fn() => new SassColor(
            'oklch',
            [0, 0, 0],
            1,
            originSrgbChannels: [
                -INF,
                .2,
                .3,
            ],
        ), 'foo(oklch(0% 0 0deg))'],
        '1354: oklch' => [fn() => new SassColor(
            'oklch',
            [0, 0, 0],
            0.5,
            originSrgbChannels: [
                -INF,
                .2,
                .3,
            ],
        ), 'foo(oklch(0% 0 0deg / 0.5))'],
        '1355: oklch' => [fn() => new SassColor(
            'oklch',
            [0, 0, 0],
            0,
            originSrgbChannels: [
                -INF,
                .2,
                .3,
            ],
        ), 'foo(oklch(0% 0 0deg / 0))'],
        '1356: oklch' => [fn() => new SassColor(
            'oklch',
            [0, 0, 0],
            1,
            originSrgbChannels: [
                INF,
                INF,
                INF,
            ],
        ), 'foo(oklch(0% 0 0deg))'],
        '1357: oklch' => [fn() => new SassColor(
            'oklch',
            [0, 0, 0],
            0.5,
            originSrgbChannels: [
                INF,
                INF,
                INF,
            ],
        ), 'foo(oklch(0% 0 0deg / 0.5))'],
        '1358: oklch' => [fn() => new SassColor(
            'oklch',
            [0, 0, 0],
            0,
            originSrgbChannels: [
                INF,
                INF,
                INF,
            ],
        ), 'foo(oklch(0% 0 0deg / 0))'],
        '1362: xyz'   => [fn() => new SassColor(
            'xyz',
            [INF, INF, INF],
            1,
            originSrgbChannels: [
                INF,
                .2,
                .3,
            ],
        ), 'foo(color(xyz calc(infinity) calc(infinity) calc(infinity)))'],
        '1363: xyz'   => [fn() => new SassColor(
            'xyz',
            [
                INF,
                INF,
                INF,
            ],
            0.5,
            originSrgbChannels: [
                INF,
                .2,
                .3,
            ],
        ), 'foo(color(xyz calc(infinity) calc(infinity) calc(infinity) / 0.5))'],
        '1364: xyz'   => [fn() => new SassColor(
            'xyz',
            [INF, INF, INF],
            0,
            originSrgbChannels: [
                INF,
                .2,
                .3,
            ],
        ), 'foo(color(xyz calc(infinity) calc(infinity) calc(infinity) / 0))'],
        '1365: xyz'   => [fn() => new SassColor(
            'xyz',
            [
                -INF,
                -INF,
                -INF,
            ],
            1,
            originSrgbChannels: [
                -INF,
                .2,
                .3,
            ],
        ), 'foo(color(xyz calc(-infinity) calc(-infinity) calc(-infinity)))'],
        '1366: xyz'   => [fn() => new SassColor(
            'xyz',
            [
                -INF,
                -INF,
                -INF,
            ],
            0.5,
            originSrgbChannels: [
                -INF,
                .2,
                .3,
            ],
        ), 'foo(color(xyz calc(-infinity) calc(-infinity) calc(-infinity) / 0.5))'],
        '1367: xyz'   => [fn() => new SassColor(
            'xyz',
            [
                -INF,
                -INF,
                -INF,
            ],
            0,
            originSrgbChannels: [
                -INF,
                .2,
                .3,
            ],
        ), 'foo(color(xyz calc(-infinity) calc(-infinity) calc(-infinity) / 0))'],
        '1368: xyz'   => [fn() => new SassColor(
            'xyz',
            [INF, INF, INF],
            1,
            originSrgbChannels: [
                INF,
                INF,
                INF,
            ],
        ), 'foo(color(xyz calc(infinity) calc(infinity) calc(infinity)))'],
        '1369: xyz'   => [fn() => new SassColor(
            'xyz',
            [
                INF,
                INF,
                INF,
            ],
            0.5,
            originSrgbChannels: [
                INF,
                INF,
                INF,
            ],
        ), 'foo(color(xyz calc(infinity) calc(infinity) calc(infinity) / 0.5))'],
        '1370: xyz'   => [fn() => new SassColor(
            'xyz',
            [INF, INF, INF],
            0,
            originSrgbChannels: [
                INF,
                INF,
                INF,
            ],
        ), 'foo(color(xyz calc(infinity) calc(infinity) calc(infinity) / 0))'],
    ]);
});
