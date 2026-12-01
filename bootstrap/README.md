# Bootstrap compilation test setups (4 / 5 / 6)

Use these setups to check the compiler against Bootstrap's Sass sources. The
repository includes this README, the runner, and the Composer manifests.
Installed dependencies, local lock files, generated CSS, and temporary files
are ignored.

Each setup (`v4`, `v5`, `v6`) is a separate Composer project. It loads
`bugo/scss-php` from the local checkout and installs its `bugo/scss-parser`
dependency and `twbs/bootstrap` from Packagist.

- v4 → `twbs/bootstrap` `^4.6` (tested with 4.6.2)
- v5 → `twbs/bootstrap` `^5.3` (tested with 5.3.9)
- v6 → `twbs/bootstrap` `^6.0@alpha` (tested with 6.0.0-alpha.2)

## Installation

Run these commands from the repository root. The first `composer install`
installs the root project's development dependencies, including Dart Sass for
the reference builds.

```bash
composer install
composer install --working-dir bootstrap/v4
composer install --working-dir bootstrap/v5
composer install --working-dir bootstrap/v6
```

Composer usually links local packages to their source directories using
junctions on Windows. After changing dependencies or autoload settings, update
the packages in the relevant setup.

```bash
composer update bugo/scss-php --with-dependencies --working-dir bootstrap/v4
```

## Running the checks

Run all three setups from the repository root.

```bash
php bootstrap/compile.php all
```

Pass a major version to run one setup.

```bash
php bootstrap/compile.php 4
php bootstrap/compile.php 5
php bootstrap/compile.php 6
```

The script loads the setup's autoloader and the root project's autoloader. The
latter provides `Bugo\Sass\EmbeddedCompiler` from the root development
dependencies. Each build uses the same `vendor/twbs/bootstrap/scss/bootstrap.scss`
entry point without source maps. Output files go to `bootstrap/vN/out/`.

| File | Profile or compiler | Style |
| --- | --- | --- |
| `bootstrap.css` | `DefaultOutputProfile` | `EXPANDED` |
| `bootstrap.min.css` | `DefaultOutputProfile` | `COMPRESSED` |
| `bootstrap.optimized.css` | `OptimizedOutputProfile` | `EXPANDED` |
| `bootstrap.optimized.min.css` | `OptimizedOutputProfile` | `COMPRESSED` |
| `original.css` | Dart Sass via `vendor/bugo/sass-embedded-php` | `EXPANDED` |

The runner prints the CSS size and build time for each file. With PHP's zlib
extension, it also measures gzip at level 9 in memory. For each style it
subtracts the Optimized size from the Default size and prints the savings.
Sass diagnostics go to standard error, so standard output can be saved as a
size report.

The runner continues after a reported build failure and returns a nonzero exit
status if any build fails. The script sets `memory_limit` to 1 GB because
Bootstrap 6 needs more than the default 128 MB.

## Profile size comparison

These are the sizes reported by `php bootstrap/compile.php all` for the
installed releases below.

| Bootstrap | Style | Default bytes | Optimized bytes | Saved bytes | Saved gzip bytes |
| --- | --- | ---: | ---: | ---: | ---: |
| 4.6.2 | `EXPANDED` | 191,028 | 190,936 | 92 | 5 |
| 4.6.2 | `COMPRESSED` | 157,022 | 156,630 | 392 | 2 |
| 5.3.9 | `EXPANDED` | 277,024 | 276,985 | 39 | 3 |
| 5.3.9 | `COMPRESSED` | 225,993 | 225,753 | 240 | -13 |
| 6.0.0-alpha.2 | `EXPANDED` | 511,133 | 511,133 | 0 | 0 |
| 6.0.0-alpha.2 | `COMPRESSED` | 410,456 | 410,004 | 452 | -15 |

The Bootstrap 6 expanded builds are byte-identical across profiles.

## Known differences from expanded Dart Sass output

The table compares the expanded `DefaultOutputProfile` build with
`original.css`.

| Bootstrap | Default bytes | Dart Sass bytes | Details |
| --- | ---: | ---: | --- |
| 4.6.2 | 191,028 | 189,680 | Differences include the grouping and order of adjacent rules and blank lines between them. |
| 5.3.9 | 277,024 | 277,235 | The offcanvas section uses 21 media blocks vs 26 in Dart Sass. Other differences include rule grouping, order, and blank lines. |
| 6.0.0-alpha.2 | 511,133 | 526,107 | 5,004 CSS blocks vs 4,997 in Dart Sass. |

The following differences remain.

- Inside `@media` blocks, Dart Sass inserts blank lines between some rules,
  including `.col-*` and `.order-*` groups and badge variants. The clean-install
  output contains 612 blank lines vs 689 for 4.6.2, and 853 vs 897 for 5.3.9.
- In the v5 offcanvas section, `bugo/scss-php` merges some adjacent `@media`
  blocks that have the same condition. Dart Sass emits those rules in separate
  blocks. All 71 corresponding media-scoped offcanvas rules in 5.3.9 have
  matching declarations.
