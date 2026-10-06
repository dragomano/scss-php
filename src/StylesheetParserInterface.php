<?php

declare(strict_types=1);

namespace Bugo\SCSS;

use Bugo\SCSS\Nodes\RootNode;
use Bugo\SCSS\Parser\ParseOptions;

interface StylesheetParserInterface
{
    public function parse(string $source, ParseOptions $options = new ParseOptions()): RootNode;
}
