<?php

declare(strict_types=1);

namespace Bugo\SCSS;

use Bugo\SCSS\Output\OutputProfileRules;
use Bugo\SCSS\Output\OutputProfiles;

final readonly class CompilerOptions
{
    public OutputProfileRules $outputRules;

    public string $outputProfileKey;

    public function __construct(
        public Style $style = Style::EXPANDED,
        public string $sourceFile = 'input.scss',
        public string $outputFile = 'output.css',
        public ?string $sourceMapFile = null,
        public bool $includeSources = false,
        public bool $verboseLogging = false,
        public OutputProfiles $profiles = new OutputProfiles(),
    ) {
        $profile = $profiles->forStyle($style);

        $this->outputRules      = $profile->rulesFor($style);
        $this->outputProfileKey = $profile->cacheKey($style);
    }

    public function usesCanonicalCompressedSyntax(): bool
    {
        return $this->style === Style::COMPRESSED && $this->outputRules->canonicalCompressedSyntax;
    }
}
