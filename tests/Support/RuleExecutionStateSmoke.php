<?php

declare(strict_types=1);

use Bugo\SCSS\Runtime\AtRuleContextEntry;
use Bugo\SCSS\Runtime\RuleExecutionState;

set_error_handler(static function (int $severity, string $message): never {
    throw new ErrorException(
        $message,
        0,
        $severity,
    );
});

$root = dirname(__DIR__, 2);

$files = [
    AtRuleContextEntry::class => 'Runtime/AtRuleContextEntry.php',
    RuleExecutionState::class => 'Runtime/RuleExecutionState.php',
];

spl_autoload_register(static function (string $class) use ($root, $files): void {
    if (! isset($files[$class])) {
        throw new LogicException('Unexpected rule state dependency: ' . $class);
    }

    require $root . '/src/' . $files[$class];
});

$checks = 0;

$check = static function (bool $condition) use (&$checks): void {
    ++$checks;

    if (! $condition) {
        throw new LogicException('Rule execution state check failed: ' . $checks);
    }
};

$parent = new RuleExecutionState();
$middle = new RuleExecutionState($parent);
$child  = new RuleExecutionState($middle);
$other  = new RuleExecutionState();
$check($child->parentSelector() === null);
$check($child->atRuleStack() === null);

$text = "  .привет, [data-x=\"a,b\"]\n> .child  ";
$parent->setParentSelector($text);
$check($child->parentSelector() === $text);
$text .= '.local';
$check($child->parentSelector() !== $text);
$check($other->parentSelector() === null);

$parent->setParentSelector('0');
$check($child->parentSelector() === '0');
$parent->setParentSelector('.changed');
$check($child->parentSelector() === '.changed');
$middle->setParentSelector('');
$parent->setParentSelector('.later');
$check($child->parentSelector() === '');
$check($parent->parentSelector() === '.later');

$parent->setAtRuleStack([AtRuleContextEntry::directive('-webkit-keyframes', 'pulse')]);
$check($child->isInsideKeyframes());
$middle->setAtRuleStack([]);
$check(! $child->isInsideKeyframes());
$check($parent->isInsideKeyframes());

$rootState = new RuleExecutionState();
$rootState->markAtRootWithoutRule();
$rule = new RuleExecutionState($rootState);
$leaf = new RuleExecutionState($rule);
$check($leaf->isInsideAtRootWithoutRule());
$rule->setParentSelector('');
$check(! $leaf->isInsideAtRootWithoutRule());
$check($leaf->atRootExcludesRule());
$rule->markAtRootWithoutRule();
$check($leaf->isInsideAtRootWithoutRule());

$media = new RuleExecutionState($parent);
$media->setAtRuleStack([AtRuleContextEntry::directive('media', 'screen')]);
$inner = new RuleExecutionState($media);
$check(! $inner->isEnclosingRuleCloserThanAtRule());
$inner->setParentSelector('');
$check($inner->isEnclosingRuleCloserThanAtRule());
$supports = new RuleExecutionState($inner);
$supports->setAtRuleStack([AtRuleContextEntry::supports('(display: grid)')]);
$check(! $supports->isEnclosingRuleCloserThanAtRule());
$supports->setParentSelector('.local');
$check($supports->isEnclosingRuleCloserThanAtRule());

$parent->setAtRootContext(true);
$check($child->atRootContext() === true);
$middle->setAtRootContext(false);
$check($child->atRootContext() === false);

$loaded = [];
foreach (get_included_files() as $file) {
    $file = str_replace('\\', '/', $file);
    $check(! str_contains($file, '/vendor/'));
    $prefix = str_replace('\\', '/', $root) . '/src/';

    if (str_starts_with($file, $prefix)) {
        $name = substr($file, strlen($prefix));
        $check(in_array($name, $files, true));
        $loaded[] = $name;
    }
}

sort($loaded);

echo json_encode(['checks' => $checks, 'files' => $loaded], JSON_THROW_ON_ERROR);
