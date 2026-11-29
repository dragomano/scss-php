<?php

declare(strict_types=1);

use Bugo\Sass\EmbeddedCompiler;
use Bugo\Sass\Options as EmbeddedOptions;
use Bugo\SCSS\Compiler;
use Bugo\SCSS\CompilerOptions;
use Bugo\SCSS\Loader;
use Bugo\SCSS\Style;
use Psr\Log\AbstractLogger;

const STANDS = ['4' => 'v4', '5' => 'v5', '6' => 'v6'];

$choice = $argv[1] ?? '';

if (! isset(STANDS[$choice]) && $choice !== 'all') {
    fprintf(STDERR, 'Usage: php bootstrap/compile.php 4|5|6|all' . PHP_EOL);

    exit(1);
}

$failures = 0;

foreach ($choice === 'all' ? array_keys(STANDS) : [$choice] as $version) {
    printf('=== Bootstrap %s ===%s', $version, PHP_EOL);

    if (! compileStand((string) $version)) {
        $failures++;
    }

    printf('%s', PHP_EOL);
}

exit($failures === 0 ? 0 : 1);

function compileStand(string $version): bool
{
    $standDir = __DIR__ . '/v' . $version;
    $autoload = $standDir . '/vendor/autoload.php';

    if (! is_file($autoload)) {
        fprintf(
            STDERR,
            'Dependencies are missing, run: composer install --working-dir %s%s',
            $standDir,
            PHP_EOL,
        );

        return false;
    }

    require $autoload;

    // EmbeddedCompiler is a dev dependency of the root project,
    // so the root autoload is needed too.
    require_once dirname(__DIR__) . '/vendor/autoload.php';

    // Bootstrap 6 conditional evaluation needs well over the 128M CLI default.
    ini_set('memory_limit', '1G');

    $scssDir = $standDir . '/vendor/twbs/bootstrap/scss';
    $entry   = $scssDir . '/bootstrap.scss';

    if (! is_file($entry)) {
        fprintf(STDERR, 'Entry file not found: %s%s', $entry, PHP_EOL);

        return false;
    }

    $logger = new class extends AbstractLogger {
        public function log(
            mixed $level,
            \Stringable|string $message,
            array $context = [],
        ): void {
            if (in_array(
                $level,
                ['warning', 'error', 'critical', 'alert', 'emergency'],
                true,
            )) {
                fwrite(STDERR, sprintf('[%s] %s%s', $level, $message, PHP_EOL));
            }
        }
    };

    $compiler = new Compiler(
        options: new CompilerOptions(style: Style::EXPANDED),
        loader: new Loader([$scssDir]),
        logger: $logger,
    );

    $outDir  = $standDir . '/out';
    $started = hrtime(true);

    try {
        $css = $compiler->compileFile($entry);
    } catch (Throwable $e) {
        fprintf(STDERR, 'FAILED: bootstrap.css: %s%s', $e->getMessage(), PHP_EOL);

        $css = null;
    }

    if ($css !== null) {
        saveCss($outDir, 'bootstrap.css', $css, (hrtime(true) - $started) / 1e6);
    }

    $embedded = new EmbeddedCompiler(
        timeout: 120.0,
        options: new EmbeddedOptions(loadPaths: [$scssDir]),
    );

    $started = hrtime(true);

    try {
        $reference = $embedded->compileFile($entry);
    } catch (Throwable $e) {
        fprintf(STDERR, 'FAILED: original.css: %s%s', $e->getMessage(), PHP_EOL);

        $reference = null;
    }

    if ($reference !== null) {
        saveCss($outDir, 'original.css', $reference, (hrtime(true) - $started) / 1e6);
    }

    return $css !== null && $reference !== null;
}

function saveCss(string $directory, string $filename, string $css, float $elapsedMs): void
{
    if (! is_dir($directory)) {
        mkdir($directory, 0777, true);
    }

    $path = $directory . '/' . $filename;

    file_put_contents($path, $css);

    printf(
        'OK: %s, %s bytes, %.0f ms%s',
        $path,
        number_format(strlen($css)),
        $elapsedMs,
        PHP_EOL,
    );
}
