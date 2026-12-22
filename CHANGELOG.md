# Changelog

All notable changes to this project will be documented in this file.

The format is based on [Keep a Changelog](http://keepachangelog.com/)
and this project adheres to [Semantic Versioning](http://semver.org/).

## [Unreleased]

- Adds first version

### Changed

- Default library and crash directories are named after the test's file and name, so tests no longer share them. Existing `.pest/fuzz-library` directories are no longer used unless you pass a name to `run()`.
- The worker always uses the PHP binary that is running the tests.
- Requires `pestphp/pest` directly instead of `pestphp/pest-plugin`.
- A run fails if every input throws the same exception, unless you've called `allow()`, because the target may not have been tested.

### Fixed

- Targets work when the app under test has set a signing key for `laravel/serializable-closure`.
- `timeout()` works without the `pcntl` extension, and stops targets that catch the timeout error.
- Coverage is tracked inside class methods used as targets, such as `fuzz(Parser::parse(...))`. Before, the fuzzer got no guidance from them.
- Closures written inside a test can be used as targets.
- Crash files from earlier runs no longer fail later runs.
- Failed assertions such as `Assert::fail()` inside a target are reported as crashes.
- Passing negated expectations inside a target are no longer reported as crashes.
- Output containing "CRASH" is no longer mistaken for a crash.
- Seeds and exception messages that are not valid UTF-8 no longer break the run.
- Crashes on empty input include the payload.
- Fatal errors, `exit()` and `ParseError`s in the target are reported as crashes, with the input that caused them.
- Inline dictionary words may contain newlines and other control characters.
- Temporary job directories are always removed.
- Deprecations in the target or its dependencies are no longer reported as crashes.
- Crash reports point at the code that caused a warning, and stack traces leave out the fuzzer's own code.

### Removed

- The unused `FuzzTargetInterface` and `Plugin` classes.
- The internal worker script is no longer installed to `vendor/bin`.
