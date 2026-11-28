# Bootstrap compilation test setups (4 / 5 / 6)

Use these setups to check the compiler against Bootstrap's Sass sources. The
repository includes this README, the runner, and the Composer manifests.
Installed dependencies, local lock files, generated CSS, and temporary files
are ignored.

Each setup (`v4`, `v5`, `v6`) is a separate Composer project. It loads
`bugo/scss-php` and `bugo/scss-parser` from local path repositories and installs
`twbs/bootstrap` from Packagist.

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
composer update bugo/scss-php bugo/scss-parser --with-dependencies --working-dir bootstrap/v4
```

## Running the checks

```bash
php bootstrap/compile.php 4     # one setup
php bootstrap/compile.php 5
php bootstrap/compile.php 6
php bootstrap/compile.php all   # all three
```

The script loads the setup's autoloader and the root project's autoloader. The
latter provides `Bugo\Sass\EmbeddedCompiler` from the root development
dependencies. The script compiles `vendor/twbs/bootstrap/scss/bootstrap.scss`
and writes two files to `bootstrap/vN/out/`.

- `bootstrap.css` contains the output from `bugo/scss-php`.
- `original.css` contains the reference output from Dart Sass via
  `vendor/bugo/sass-embedded-php`.

The `all` run continues after a reported build failure and returns a nonzero
exit status if any setup fails. The script sets `memory_limit` to 1 GB because
Bootstrap 6 needs more than the default 128 MB.

## Known CSS differences

All three builds succeeded in the clean-install check. CSS sizes below are for
expanded output, with `bugo/scss-php` first and Dart Sass second. Times are
single-run measurements for `bugo/scss-php`.

| Setup | Result | Details |
| --- | --- | --- |
| v4 (4.6.2) | OK in 3.4 s, 191,028 vs 189,680 bytes | Differences include the grouping and order of adjacent rules and blank lines between them. |
| v5 (5.3.9) | OK in 20.1 s, 277,024 vs 277,235 bytes | The offcanvas section uses 21 media blocks vs 26 in Dart Sass. Other differences include rule grouping, order, and blank lines. |
| v6 (6.0.0-alpha.2) | OK in 13.3 s, 511,133 vs 526,107 bytes | 5,004 CSS blocks vs 4,997 in Dart Sass. |

The following differences remain.

- Inside `@media` blocks, Dart Sass inserts blank lines between some rules,
  including `.col-*` and `.order-*` groups and badge variants. The clean-install
  output contains 612 blank lines vs 689 for 4.6.2, and 853 vs 897 for 5.3.9.
- In the v5 offcanvas section, `bugo/scss-php` merges some adjacent `@media`
  blocks that have the same condition. Dart Sass emits those rules in separate
  blocks. All 71 corresponding media-scoped offcanvas rules in 5.3.9 have
  matching declarations.
