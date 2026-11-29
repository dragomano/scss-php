<?php

declare(strict_types=1);

namespace Bugo\SCSS\Services;

use Bugo\SCSS\Selector\SelectorHelper;
use Bugo\SCSS\Values\SassList;
use Bugo\SCSS\Values\SassNull;
use Bugo\SCSS\Values\SassString;

final class ParentSelectorValue
{
    public static function fromSelector(?string $selector): SassList|SassNull
    {
        if ($selector === null) {
            return SassNull::instance();
        }

        $items = [];

        foreach (SelectorHelper::splitList($selector) as $complex) {
            $components = [];

            foreach (SelectorHelper::splitComponents($complex) as $component) {
                $components[] = new SassString($component);
            }

            $items[] = new SassList($components);
        }

        return new SassList($items, 'comma');
    }
}
