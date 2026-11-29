<?php

declare(strict_types=1);

use Bugo\SCSS\CompilerOptions;
use Bugo\SCSS\Output\CustomOutputProfile;
use Bugo\SCSS\Output\OutputOptimizer;
use Bugo\SCSS\Output\OutputProfiles;
use Bugo\SCSS\Style;

beforeEach(function () {
    $this->optimizer = new OutputOptimizer();
});

it(
    'removes CSS comments while preserving quoted comment markers in compressed Default',
    function () {
        $options = new CompilerOptions(style: Style::COMPRESSED);
        $source = '.a { content: "/* literal */"; } /*# sourceMappingURL=unused.css.map */';

        expect($this->optimizer->optimizeBody($source, $options))->toBe(
            '.a{content:"/* literal */"}',
        )
            ->and($this->optimizer->optimizeBody('/* ordinary comment */', $options))->toBe('')
            ->and($this->optimizer->optimizeBody('/* ordinary comment */', new CompilerOptions(
                style: Style::COMPRESSED,
                profiles: new OutputProfiles(compressed: new CustomOutputProfile()),
            )))->toBe('/* ordinary comment */');
    },
);

it('returns a charset prefix for non ascii css', function () {
    expect($this->optimizer->charsetPrefix('.test{content:"панда"}'))->toBe(
        "@charset \"UTF-8\";\n",
    );
});

it('returns no charset prefix for ascii css', function () {
    expect($this->optimizer->charsetPrefix('.test{color:red}'))->toBe('');
});

it('adds blank lines between root rules in expanded style', function () {
    $options = new CompilerOptions(style: Style::EXPANDED);
    $source  = /** @lang text */ <<<'SCSS'
    .first { width: 1px; }
    .second { width: 2px; }
    SCSS;

    $expected = /** @lang text */ <<<'CSS'
    .first { width: 1px; }

    .second { width: 2px; }
    CSS;

    $result = $this->optimizer->optimizeBody($source, $options);

    expect($result)->toBe($expected);
});

it('compresses css output when style is compressed', function () {
    $options = new CompilerOptions(style: Style::COMPRESSED, profiles: new OutputProfiles(
        compressed: new CustomOutputProfile(),
    ));
    $source  = /** @lang text */ <<<'SCSS'
    /* comment */ .test { width: 10px; opacity: 0.7; } /*# sourceMappingURL=style.css.map */
    SCSS;

    $result = $this->optimizer->optimizeBody($source, $options);

    expect($result)->toBe('.test{width:10px;opacity:0.7}');
});

it('keeps an unterminated source map comment when compressed', function () {
    $options = new CompilerOptions(style: Style::COMPRESSED, profiles: new OutputProfiles(
        compressed: new CustomOutputProfile(),
    ));
    $source  = /** @lang text */ <<<'CSS'
    .test { color: red; } /*# sourceMappingURL=a.css.map
    CSS;

    $result = $this->optimizer->optimizeBody($source, $options);

    expect($result)->toBe('.test{color:red}/*# sourceMappingURL=a.css.map');
});

it('removes spaces around multiplication in math expressions when compressed', function () {
    $options = new CompilerOptions(style: Style::COMPRESSED, profiles: new OutputProfiles(
        compressed: new CustomOutputProfile(),
    ));
    $source  = /** @lang text */ <<<'SCSS'
    .test { padding: max(8px, min(10px, 2vw) * 2); }
    SCSS;

    $result = $this->optimizer->optimizeBody($source, $options);

    expect($result)->toBe('.test{padding:max(8px,min(10px,2vw)*2)}');
});

it('keeps preserved comments without inserting extra spaces when compressed', function () {
    $options = new CompilerOptions(style: Style::COMPRESSED, profiles: new OutputProfiles(
        compressed: new CustomOutputProfile(),
    ));
    $source  = /** @lang text */ <<<'SCSS'
    /*! one */ /*! two */ .test { width: 1px; }
    SCSS;

    $result = $this->optimizer->optimizeBody($source, $options);

    expect($result)->toBe('/*! one *//*! two */.test{width:1px}');
});

it('removes spaces between adjacent function calls when compressed', function () {
    $options = new CompilerOptions(style: Style::COMPRESSED, profiles: new OutputProfiles(
        compressed: new CustomOutputProfile(),
    ));
    $source  = /** @lang text */ <<<'SCSS'
    .test { filter: hue-rotate(120deg) saturate(113%); }
    SCSS;

    $result = $this->optimizer->optimizeBody($source, $options);

    expect($result)->toBe('.test{filter:hue-rotate(120deg)saturate(113%)}');
});

it('preserves raw rgba literals in compressed output', function () {
    $options = new CompilerOptions(style: Style::COMPRESSED, profiles: new OutputProfiles(
        compressed: new CustomOutputProfile(),
    ));
    $source  = /** @lang text */ <<<'SCSS'
    .test { box-shadow: 0 2px 5px rgba(0,0,0,.3); color: rgba(255,255,255,1); }
    SCSS;

    $result = $this->optimizer->optimizeBody($source, $options);

    expect($result)->toBe(
        '.test{box-shadow:0 2px 5px rgba(0,0,0,.3);color:rgba(255,255,255,1)}',
    );
});

it('shortens hue-rotate zero angle in compressed output', function () {
    $options = new CompilerOptions(style: Style::COMPRESSED, profiles: new OutputProfiles(
        compressed: new CustomOutputProfile(),
    ));
    $source  = /** @lang text */ <<<'SCSS'
    .test { filter: hue-rotate(0deg) saturate(100%); }
    SCSS;

    $result = $this->optimizer->optimizeBody($source, $options);

    expect($result)->toBe('.test{filter:hue-rotate(0)saturate(100%)}');
});

it('keeps blank lines in input in expanded style', function () {
    $options = new CompilerOptions(style: Style::EXPANDED);
    $source  = /** @lang text */ <<<'SCSS'
    .a { width: 1px; }

    .b { width: 2px; }
    SCSS;

    $result = $this->optimizer->optimizeBody($source, $options);

    expect($result)->toBe($source);
});

it('adds blank lines inside nested blocks', function () {
    $options  = new CompilerOptions(style: Style::EXPANDED);
    $source   = /** @lang text */ <<<'SCSS'
    .a {
      .b { width: 1px; }
    }
    .c { width: 2px; }
    SCSS;

    $expected = /** @lang text */ <<<'CSS'
    .a .b { width: 1px; }

    .c { width: 2px; }
    CSS;

    $result = $this->optimizer->optimizeBody($source, $options);

    expect($result)->toBe($expected);
});

it('exposes the charset declaration as a constant', function () {
    expect(OutputOptimizer::CHARSET_DECLARATION)->toBe("@charset \"UTF-8\";\n");
});
