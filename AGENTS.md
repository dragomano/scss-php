# AGENTS.md

## Working rules

- State your approach and consequential assumptions before editing. Read the relevant files and keep changes focused.
- Preserve existing user changes. Back up files before bulk or hard-to-reverse edits.
- Read-only Git inspection is allowed. Get explicit authorization before using Git to modify files, stage changes, create commits, change branches or history, modify Git configuration, or update a remote repository.
- Keep `spec/` read-only under all circumstances. Get explicit authorization before editing `packages/`.
- When moving or renaming a class, update every consumer and remove the old file. Avoid compatibility aliases, forwarding wrappers, and adapters.
- Report changed files and check results. Update this guide when the project layout, working rules, or commands change.

## Compiler boundaries

- The SCSS/Sass compiler requires PHP 8.3 or later. Compiler code is in `src/` and the Pest suite is in `tests/`.
- Keep normalization, tokenization, parsing, syntax AST, and syntax errors in the parser package. Pass raw source through `CompilerFrontend` and use the public parser API. [Parser repository](https://github.com/dragomano/scss-parser)
- Keep runtime state per `CompilationSession` and restore temporary state in `finally`. Use `SassNull` for Sass null and PHP `null` for an absent binding.
- Reuse shared argument binders, value serializers, and `NumberArithmetic`. Evaluation strategy support must depend only on the concrete node class.
- Preserve original source locations through reparsing, even with source maps disabled. Keep output rules in `OutputProfiles`. Put browser-equivalent size reductions in the opt-in `OptimizedOutputProfile`.

## PHP and tests

- Follow surrounding code and [the ECS configuration](ecs.php). Use `declare(strict_types=1);` and explicit types.
- Add `#[\Override]` to methods that override an inherited method or implement an interface method. PHPStan and Psalm target PHP 8.3.
- Use string functions or byte scans for syntax. Avoid `preg_*` and PHP `assert()`. Call `ctype_*` only on ASCII bytes and preserve complete UTF-8 sequences.
- Use exceptions from `src/Exceptions/` for compiler errors. Include Sass context and preserve the cause when wrapping an exception.
- Test public behavior with Pest and use `toEqualCss()` for CSS assertions.

## Verification

Run commands from the repository root.

| Task | Command |
| --- | --- |
| Install dependencies | `composer install` |
| Run focused tests | `composer test -- tests/Unit/CompilerOptionsTest.php` or `composer test -- --filter="test name"` |
| Run the full suite | `composer test` |
| Run the Sass spec alone | `composer test-spec` |
| Run Chromium browser tests | `composer test-browser` |
| Run coverage with the Sass spec | `composer test-coverage -- --exclude-group=performance` |
| Check style and Rector | `composer cs` and `composer check` |
| Run static analysis | `composer phpstan`, then `composer psalm` if PHPStan passes |

The Chromium suite in `tests/Browser` uses PHP with `ext-sockets` enabled. CI runs Playwright with Node.js 24.
Its `phpunit.xml` lets Pest start when PHP runs with `zend.assertions=-1`.
Playwright is pinned to 1.65.2 because its 1.66.0 server exits when Pest 4 starts it with closed stdin.
To run only the browser tests in GitHub Actions, choose **Chromium browser tests** and click **Run workflow**.

```sh
cd tests/Browser
composer install
npm ci
npx playwright install --no-remove chromium
cd ../..
composer test-browser
```

- For production changes, run focused tests, the full suite if behavior changes materially, then coverage and static analysis. Maintain 100% coverage of `src/`. For direct Pest runs with PCOV, set `-d pcov.directory=src`.
- For test-only changes, start with the affected tests. For docs-only changes, check the affected links, examples, or commands.
- Use `spec/` fixtures and the embedded Dart Sass executable for spec investigations (`vendor/bugo/sass-embedded-php/bin/sass.bat` on Windows). [Bootstrap compatibility stands](bootstrap/README.md)
