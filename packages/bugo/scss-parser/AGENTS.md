# AGENTS.md

## Working rules

- Target PHP 8.2. Follow the surrounding style, use `declare(strict_types=1);`, and keep imports grouped and sorted.
- Use string functions or byte scans for syntax. Limit `ctype_*` to ASCII bytes when scanning UTF-8. The project prohibits `preg_*` and PHP `assert()`. Exercise public behavior in tests without reflection.

## Package scope

- This package owns normalization, lexing, parsing sessions, syntax errors, and the syntax AST. Keep `src/` independent of evaluation, module loading, CSS generation, and source-map output.
- Follow the public API in [README.md](README.md). Preserve the `Bugo\SCSS` namespace and update the [parser manifest](tests/Support/ParserManifest.php) and its checks when syntax types change.
- Pass syntax mode and source-span tracking through `ParseOptions`. Preserve independent parsing sessions, original Sass coordinates, and half-open token byte ranges in normalized text.
- Use `TokenStream::requireProgress()` to check that successful statement and argument parsing advances the input. Let syntax determine the lengths of blocks and argument lists.

## Verification

- Run `composer test` from the package root after installing development dependencies. Add or update parser tests when changing public behavior.
- Run the standalone smoke test documented in [README.md](README.md) when changing the manifest, autoloading, or dependency boundaries. Preserve its vendor and manifest guards. Clear only `auto_prepend_file` and `auto_append_file` in the child PHP process so its other settings and extensions still apply.
