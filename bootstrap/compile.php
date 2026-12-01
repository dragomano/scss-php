<?php

declare(strict_types=1);

use Bugo\Sass\EmbeddedCompiler;
use Bugo\Sass\Options as EmbeddedOptions;
use Bugo\SCSS\Compiler;
use Bugo\SCSS\CompilerOptions;
use Bugo\SCSS\Loader;
use Bugo\SCSS\Output\DefaultOutputProfile;
use Bugo\SCSS\Output\OptimizedOutputProfile;
use Bugo\SCSS\Output\OutputProfiles;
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

    $outDir = $standDir . '/out';
    if (! is_dir($outDir) && ! mkdir($outDir, 0777, true)) {
        fprintf(STDERR, 'Cannot create output directory %s%s', $outDir, PHP_EOL);

        return false;
    }

    $profiles = [
        'default'   => new DefaultOutputProfile(),
        'optimized' => new OptimizedOutputProfile(),
    ];

    $succeeded = true;

    foreach (Style::cases() as $style) {
        $measurements = [];
        $styleSuffix  = $style === Style::COMPRESSED ? '.min' : '';

        foreach ($profiles as $name => $profile) {
            $profileSuffix = $name === 'optimized' ? '.optimized' : '';
            $filename      = 'bootstrap' . $profileSuffix . $styleSuffix . '.css';

            $measurements[$name] = compileCss(
                $outDir . '/' . $filename,
                fn(): string => (new Compiler(
                    options: new CompilerOptions(
                        style: $style,
                        profiles: OutputProfiles::both($profile),
                    ),
                    loader: new Loader([$scssDir]),
                    logger: $logger,
                ))->compileFile($entry),
            );
        }

        $default   = $measurements['default'];
        $optimized = $measurements['optimized'];

        if ($default === null || $optimized === null) {
            $succeeded = false;

            continue;
        }

        $saved = $default['bytes'] - $optimized['bytes'];

        $gzipSavings = $default['gzip'] !== null && $optimized['gzip'] !== null
            ? sprintf(', gzip -9 %+d bytes', $default['gzip'] - $optimized['gzip'])
            : '';

        printf(
            "%s Default minus Optimized %+d bytes (%+.3f%%)%s\n",
            $style->name,
            $saved,
            100 * $saved / max(1, $default['bytes']),
            $gzipSavings,
        );
    }

    $reference = compileCss(
        $outDir . '/original.css',
        fn(): string => (new EmbeddedCompiler(
            timeout: 120.0,
            options: new EmbeddedOptions(loadPaths: [$scssDir]),
        ))->compileFile($entry),
    );

    return $succeeded && $reference !== null;
}

/**
 * @param Closure(): string $compile
 * @return array{bytes: int, gzip: int|null}|null
 */
function compileCss(string $path, Closure $compile): ?array
{
    $started = hrtime(true);

    try {
        $css       = $compile();
        $elapsedMs = (hrtime(true) - $started) / 1e6;
        $bytes     = strlen($css);

        if (file_put_contents($path, $css) !== $bytes) {
            throw new RuntimeException('Could not write complete CSS file');
        }

        $gzip      = function_exists('gzencode') ? gzencode($css, 9) : false;
        $gzipBytes = $gzip === false ? null : strlen($gzip);

        printf(
            "OK: %s, %s bytes%s, %.0f ms\n",
            $path,
            number_format($bytes),
            $gzipBytes === null ? '' : sprintf(', %s bytes gzip -9', number_format($gzipBytes)),
            $elapsedMs,
        );

        return ['bytes' => $bytes, 'gzip' => $gzipBytes];
    } catch (Throwable $e) {
        fprintf(STDERR, "FAILED: %s: %s\n", $path, $e->getMessage());

        return null;
    }
}
