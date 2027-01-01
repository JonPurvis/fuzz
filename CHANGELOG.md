# Changelog

All notable changes to this project will be documented in this file.

The format is based on [Keep a Changelog](http://keepachangelog.com/)
and this project adheres to [Semantic Versioning](http://semver.org/).

## [Unreleased]

### Fixed

- On PHP 8.6, seeds and dictionary entries containing null bytes no longer throw a `ValueError`.

## [2.1.1] - 2026-12-27

### Fixed

- On PHP 8.5, runs no longer fail with "Fuzz worker failed" when php-fuzzer overflows an integer while mutating an input.

## [2.1.0] - 2026-12-23

### Added

- `bootstrap()` loads a PHP file before the first input, so you can fuzz code that needs a booted framework.

## [2.0.1] - 2026-12-23

### Fixed

- When a run fails, Pest highlights the test that started it instead of this package's code.

## [2.0.0] - 2026-12-22

This release fixes crash detection and coverage. Fuzz tests written the way the README recommends now get real coverage guidance, so they find more.

### Upgrading from 1.x

1. Change the version constraint: `composer require jonpurvis/fuzz:^2.0 --dev`.
2. Run your tests and look at any that now fail:
    - **A new crash** is probably real. Coverage now works inside class methods, so the fuzzer reaches code it couldn't before.
    - **"Every input threw ..."** means the target may never have been tested. Set up what it needs inside the target, or pass the exception to `allow()` if it should reject every input.
    - **A timeout** without the `pcntl` extension, for example on Windows, means an input took longer than `timeout()`, which wasn't enforced there before. Raise it if the target is slow.
3. Delete the old `.pest/fuzz-library` and `.pest/fuzz-crashes` directories if you like. Tests that don't pass a name to `run()` now use new ones.

Most projects need nothing else. The remaining breaking changes only affect code that uses the package's internals:

- `FuzzTargetInterface` and `Plugin` are gone.
- `vendor/bin/fuzz-worker.php` is no longer installed.
- `FuzzConfiguration` is readonly, and its `description` is `null` by default.
- `ProcessRunner` no longer accepts a PHP binary.
- A target that ends the process, for example with `exit()`, throws `FuzzCrashException` instead of `FuzzException`.

### Changed

- Default library and crash directories are named after the test's file and name, so tests no longer share them.
- A run fails if every input throws the same exception, unless you've called `allow()`.
- The worker always uses the PHP binary that is running the tests.
- Requires `pestphp/pest` directly instead of `pestphp/pest-plugin`.

### Fixed

Finding crashes:

- Coverage is tracked inside class methods used as targets, such as `fuzz(Parser::parse(...))`. Before, the fuzzer got no guidance from them.
- Closures written inside a test can be used as targets.
- Targets work when the app under test has set a signing key for `laravel/serializable-closure`, as Laravel does.
- `timeout()` works without the `pcntl` extension, and stops targets that catch the timeout error.
- Seeds that are not valid UTF-8 no longer break the run.
- Inline dictionary words may contain newlines and other control characters.

Telling crashes apart from everything else:

- Crash files from earlier runs no longer fail later runs.
- Failed assertions such as `Assert::fail()` inside a target are reported as crashes.
- Fatal errors, `exit()` and `ParseError`s are reported as crashes, with the input that caused them.
- Passing negated expectations, output containing "CRASH" and deprecations are no longer reported as crashes.

Crash reports:

- Reports point at the code that caused a warning, and stack traces leave out the fuzzer's own code.
- Crashes on empty input include the payload.
- Exception messages that are not valid UTF-8 no longer hide the crash.
- Temporary job directories are always removed.

### Removed

- The unused `FuzzTargetInterface` and `Plugin` classes.
- The internal worker script from `vendor/bin`.

## 1.x and earlier

See the [releases on GitHub](https://github.com/JonPurvis/fuzz/releases).

[Unreleased]: https://github.com/JonPurvis/fuzz/compare/v2.1.1...HEAD
[2.1.1]: https://github.com/JonPurvis/fuzz/compare/v2.1.0...v2.1.1
[2.1.0]: https://github.com/JonPurvis/fuzz/compare/v2.0.1...v2.1.0
[2.0.1]: https://github.com/JonPurvis/fuzz/compare/v2.0.0...v2.0.1
[2.0.0]: https://github.com/JonPurvis/fuzz/compare/v1.1.1...v2.0.0
