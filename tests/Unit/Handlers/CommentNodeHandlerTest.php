<?php

declare(strict_types=1);

use Bugo\SCSS\CompilerOptions;
use Bugo\SCSS\Nodes\CommentNode;
use Bugo\SCSS\Style;
use Bugo\SCSS\Values\SassString;
use Tests\Support\RuntimeFactory;

it('renders preserved and interpolated comments', function () {
    $runtime = RuntimeFactory::createRuntime();

    $ctx = RuntimeFactory::context(indent: 1);
    $ctx->env->getCurrentScope()->setVariable('name', new SassString('box'));

    $comment = new CommentNode('hello #{$name}', true);

    expect($runtime->dispatcher()->compileWithContext($comment, $ctx))->toBe(
        '  /*!hello box*/',
    );
});

it('drops non preserved comments in compressed mode', function () {
    $runtime = RuntimeFactory::createRuntime(
        options: new CompilerOptions(style: Style::COMPRESSED),
    );
    $ctx     = RuntimeFactory::context();

    expect($runtime->dispatcher()->compileWithContext(new CommentNode('x'), $ctx))->toBe('');
});
