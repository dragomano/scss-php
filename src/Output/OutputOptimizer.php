<?php

declare(strict_types=1);

namespace Bugo\SCSS\Output;

use Bugo\SCSS\CompilerOptions;
use Bugo\SCSS\Services\Render;
use Bugo\SCSS\Style;

use function mb_check_encoding;
use function str_replace;

final readonly class OutputOptimizer
{
    public const string CHARSET_DECLARATION = "@charset \"UTF-8\";\n";

    public function __construct(
        private CompressedCssFormatter $compressedCssFormatter = new CompressedCssFormatter(),
        private ExpandedCssFormatter $expandedCssFormatter = new ExpandedCssFormatter(),
        private CssStyleRuleOptimizer $styleRules = new CssStyleRuleOptimizer(),
    ) {}

    public function optimizeBody(string $css, CompilerOptions $options): string
    {
        $css = $options->style === Style::COMPRESSED
            ? $this->compressedCssFormatter->format($css)
            : $this->expandedCssFormatter->format($css);

        $css = $this->stripContinuationMarks($css);

        return $options->outputRules->optimizeStyleRules && $options->sourceMapFile === null
            ? $this->styleRules->optimize($css, $options->outputRules->compressStaticValues)
            : $css;
    }

    public function charsetPrefix(string $css, bool $useUtf8Bom = false): string
    {
        if (mb_check_encoding($css, 'ASCII')) {
            return '';
        }

        return $useUtf8Bom ? "\xEF\xBB\xBF" : self::CHARSET_DECLARATION;
    }

    private function stripContinuationMarks(string $css): string
    {
        return str_replace(Render::CONTINUATION_MARK, '', $css);
    }
}
