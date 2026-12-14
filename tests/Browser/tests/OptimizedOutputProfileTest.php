<?php

declare(strict_types=1);

use Bugo\SCSS\Compiler;
use Bugo\SCSS\CompilerOptions;
use Bugo\SCSS\Output\OptimizedOutputProfile;
use Bugo\SCSS\Output\OutputProfiles;
use Bugo\SCSS\Style;
use Symfony\Component\Process\Process;

it('preserves computed styles for :dataset', function (
    string $source,
    string $defaultFragment,
    string $optimizedFragment,
    array $stylesByWidth,
    Style $style = Style::COMPRESSED,
) {
    $default   = new Compiler(new CompilerOptions(style: $style));
    $optimized = new Compiler(new CompilerOptions(
        style: $style,
        profiles: OutputProfiles::both(new OptimizedOutputProfile()),
    ));

    $defaultCss   = $default->compileString($source);
    $optimizedCss = $optimized->compileString($source);

    expect($defaultCss)->toContain($defaultFragment)
        ->and($optimizedCss)->toContain($optimizedFragment)->not->toContain($defaultFragment);

    $readStyles = <<<'JS'
    ([css, properties]) => {
        document.querySelector('#fixture-styles').textContent = css;
        const style = getComputedStyle(document.querySelector('.probe'));

        return Object.fromEntries(properties.map(property => [property, style.getPropertyValue(property)]));
    }
    JS;

    $server = new Process(['node', dirname(__DIR__) . '/fixture-server.mjs']);
    $server->start();

    try {
        if (! $server->waitUntil(
            static fn(string $type, string $output): bool => $type === Process::OUT
                && str_contains($output, "\n"),
        )) {
            throw new RuntimeException(
                'Fixture server failed to start: ' . $server->getErrorOutput(),
            );
        }

        $page = visit('http://127.0.0.1:' . trim($server->getOutput()));

        $measure = static function (
            string $css,
            array $properties,
        ) use ($page, $readStyles): mixed {
            $arguments = json_encode([$css, $properties], JSON_THROW_ON_ERROR);

            return $page->script("($readStyles)($arguments)");
        };

        foreach ($stylesByWidth as $width => $expected) {
            $page->resize($width, 720);
            $properties = array_keys($expected);
            $baseline   = $measure($defaultCss, $properties);

            expect($baseline)->toBe($expected)
                ->and($measure($optimizedCss, $properties))->toBe($baseline);
        }
    } finally {
        $server->stop();
    }
})->with([
    'redundant declarations and fallbacks' => [
        <<<'SCSS'
        .probe {
          border-radius: 7px;
          border-radius: 3px;
          display: block;
          display: grid;
          display: grid;
        }
        SCSS,
        'border-radius:7px;border-radius:3px;display:block;display:grid;display:grid',
        'border-radius:3px;display:block;display:grid}',
        [1000 => ['border-radius' => '3px', 'display' => 'grid']],
    ],
    'adjacent selectors in expanded output' => [
        '.probe { width: 30px; } .probe { height: 20px; }',
        <<<'CSS'
        .probe {
          width: 30px;
        }

        .probe {
          height: 20px;
        }
        CSS,
        <<<'CSS'
        .probe {
          width: 30px;
          height: 20px;
        }
        CSS,
        [1000 => ['width' => '30px', 'height' => '20px']],
        Style::EXPANDED,
    ],
    'selectors separated by an independent property' => [
        '.probe { color: red; } .active { background-color: yellow; } .probe { color: blue; }',
        '.probe{color:red}.active{background-color:#ff0}.probe{color:blue}',
        '.probe{color:blue}.active{background-color:#ff0}',
        [1000 => ['color' => 'rgb(0, 0, 255)', 'background-color' => 'rgb(255, 255, 0)']],
    ],
    'overlapping shorthand and longhand' => [
        <<<'SCSS'
        .probe { border-radius: 7px; }
        .active { border-top-left-radius: 1px; }
        .probe { border-radius: 9px; border-radius: 3px; }
        SCSS,
        '.active{border-top-left-radius:1px}.probe{border-radius:9px;border-radius:3px}',
        '.active{border-top-left-radius:1px}.probe{border-radius:3px}',
        [1000 => ['border-top-left-radius' => '3px', 'border-bottom-right-radius' => '3px']],
    ],
    'rules inside a media query and cascade layer' => [
        <<<'SCSS'
        @layer base { .probe { color: red; padding: 0; } }
        @media (min-width: 800px) {
          @layer responsive {
            .probe { color: blue; }
            .probe { padding: 8px 12px 8px 12px; }
          }
        }
        SCSS,
        '@layer responsive{.probe{color:blue}.probe{padding:8px 12px 8px 12px}}',
        '@layer responsive{.probe{color:blue;padding:8px 12px}}',
        [
            600  => ['color' => 'rgb(255, 0, 0)', 'padding' => '0px'],
            1000 => ['color' => 'rgb(0, 0, 255)', 'padding' => '8px 12px'],
        ],
    ],
    'hex colors shortened to a name or three digits' => [
        <<<'SCSS'
        .probe {
          color: #{"#FF0000"};
          background-color: #{"#AABBCC"};
        }
        SCSS,
        'color:#FF0000;background-color:#AABBCC',
        'color:red;background-color:#abc',
        [1000 => ['color' => 'rgb(255, 0, 0)', 'background-color' => 'rgb(170, 187, 204)']],
    ],
    'exact colors and fractional channel values' => [
        <<<'SCSS'
        @use "sass:color";

        .probe {
          background-color: rgb(170 187 204 / .8);
          border-color: color.mix(#036, #d2e1dd, $method: rgb);
          color: rgba(1, 2, 3, .5);
        }
        SCSS,
        'background-color:rgba(170,187,204,.8);border-color:rgb(41.1764705882%,54.1176470588%,63.3333333333%);'
        . 'color:rgba(1,2,3,.5)',
        'background-color:#abcc;border-color:rgb(41.1764705882%,54.1176470588%,63.3333333333%);'
        . 'color:rgba(1,2,3,.5)',
        [1000 => [
            'background-color' => 'rgba(170, 187, 204, 0.8)',
            'border-top-color' => 'rgb(105, 138, 162)',
            'color'            => 'rgba(1, 2, 3, 0.5)',
        ]],
    ],
    'zero lengths beside a variable calculation' => [
        <<<'SCSS'
        .probe { --gap: 2px; }
        .probe { width: 0px; min-height: 0em; height: calc(var(--gap) + 0px); }
        SCSS,
        'width:0px;min-height:0em;height:calc(var(--gap) + 0px)',
        'width:0;min-height:0;height:calc(var(--gap) + 0px)',
        [1000 => ['width' => '0px', 'min-height' => '0px', 'height' => '2px']],
    ],
    'box shorthands with an important declaration' => [
        <<<'SCSS'
        .probe { margin: 1px 2px 1px 2px; padding: 0px 0px 0px 0px !important; }
        .probe.active { padding: 9px; }
        SCSS,
        'margin:1px 2px 1px 2px;padding:0px 0px 0px 0px !important',
        'margin:1px 2px;padding:0 !important',
        [1000 => ['margin' => '1px 2px', 'padding' => '0px']],
    ],
    'logical shorthands in vertical writing mode' => [
        '.probe { writing-mode: vertical-rl; padding-block: 4px 4px; margin-inline: 5px 5px; }',
        'padding-block:4px 4px;margin-inline:5px 5px',
        'padding-block:4px;margin-inline:5px',
        [1000 => [
            'padding-left'  => '4px',
            'padding-right' => '4px',
            'margin-top'    => '5px',
            'margin-bottom' => '5px',
        ]],
    ],
    'border width, style, and color shorthands' => [
        <<<'SCSS'
        .probe {
          border-width: 1px 2px 1px 2px;
          border-style: solid dotted solid dotted;
          border-color: red blue red blue;
        }
        SCSS,
        'border-width:1px 2px 1px 2px;border-style:solid dotted solid dotted;'
        . 'border-color:red blue red blue',
        'border-width:1px 2px;border-style:solid dotted;border-color:red blue',
        [1000 => [
            'border-width' => '1px 2px',
            'border-style' => 'solid dotted',
            'border-color' => 'rgb(255, 0, 0) rgb(0, 0, 255)',
        ]],
    ],
    'filter and backdrop-filter chains' => [
        '.probe { filter: hue-rotate(0deg) saturate(100%); backdrop-filter: blur(1px) grayscale(.25); }',
        'filter:hue-rotate(0deg) saturate(100%);backdrop-filter:blur(1px) grayscale(0.25)',
        'filter:hue-rotate(0)saturate(100%);backdrop-filter:blur(1px)grayscale(0.25)',
        [1000 => [
            'filter'          => 'hue-rotate(0deg) saturate(1)',
            'backdrop-filter' => 'blur(1px) grayscale(0.25)',
        ]],
    ],
]);
