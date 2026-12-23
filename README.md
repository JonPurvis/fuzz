<p align="center">
    <img src="art/banner.png" alt="Fuzz">
    <p align="center">
        <a href="https://github.com/JonPurvis/fuzz/actions"><img alt="GitHub Workflow Status (main)" src="https://github.com/JonPurvis/fuzz/actions/workflows/tests.yml/badge.svg"></a>
        <a href="https://packagist.org/packages/jonpurvis/fuzz"><img alt="Total Downloads" src="https://img.shields.io/packagist/dt/jonpurvis/fuzz"></a>
        <a href="https://packagist.org/packages/jonpurvis/fuzz"><img alt="Latest Version" src="https://img.shields.io/packagist/v/jonpurvis/fuzz"></a>
        <a href="https://packagist.org/packages/jonpurvis/fuzz"><img alt="License" src="https://img.shields.io/packagist/l/jonpurvis/fuzz"></a>
    </p>
</p>

------
# Fuzz - Coverage-guided fuzzing for Pest

A PestPHP plugin that wraps [nikic/php-fuzzer](https://github.com/nikic/PHP-Fuzzer) so you can write coverage-guided fuzz tests in the Pest style you already know and love: drop a `fuzz(...)->run()` call inside a normal `test()`, and it sits alongside the rest of your suite. Under the hood, the fuzzer is steered by which lines of your code each input actually runs. Meaning: if a mutated input only revisits the same happy-path lines the seed already hit, it gets discarded; if it suddenly takes a different `if` / null / error path, that input is kept and mutated further. That is what “coverage-guided” is.

## Introduction

Fuzz is a PestPHP plugin for coverage-guided fuzz testing. It searches for inputs that crash your code (or break invariants), using the familiar Pest syntax so fuzz cases read like any other test in your suite.

Pest [datasets](https://pestphp.com/docs/datasets) are great for confirming cases you already thought of. Fuzz mutates seeds, keeps the ones that run new lines of your code, and hunts for the cases you forgot - `TypeError`s, non-finite math, leaky sanitizers, hostile JSON shapes, and more.

Requires PHP 8.3+ and Pest 4 or 5:

```bash
composer require jonpurvis/fuzz --dev
```

Fuzz tests save the inputs they find in your project's `.pest` directory. Add these to your `.gitignore`:

```gitignore
/.pest/fuzz-library/
/.pest/fuzz-crashes/
```

Upgrading from 1.x? See the [changelog](https://github.com/JonPurvis/fuzz/blob/main/CHANGELOG.md).

## Examples

Let's say your app handles Stripe-style webhooks and trusts the decoded JSON a little too much:

```php
namespace App\Webhooks;

final class PayloadParser
{
    public static function eventName(string $json): string
    {
        $data = json_decode($json, true);

        // Assumes an object with a string "event" - fine for happy paths…
        return $data['event'];
    }
}
```

That helper is open to hostile shapes you probably never typed by hand: `null`, `[]`, `{}`, `{"type":"ping"}`, truncated JSON, nested junk, and whatever else arrives on the wire.

You *could* cover it with a Pest dataset - a predetermined list of values you already thought of:

```php
it('parses known webhook payloads', function (string $json, string $expected): void {
    expect(PayloadParser::eventName($json))->toBe($expected);
})->with([
    'checkout' => ['{"event":"checkout.session.completed"}', 'checkout.session.completed'],
    'invoice' => ['{"event":"invoice.paid"}', 'invoice.paid'],
]);

it('rejects known bad webhook payloads', function (string $json): void {
    expect(fn () => PayloadParser::eventName($json))->toThrow(TypeError::class);
})->with([
    'empty object' => ['{}'],
    'null json' => ['null'],
]);
```

Datasets are great for **regressions** and examples you care about by name. They only ever send what you listed.

Or you *could* use fuzz testing - because the input space is huge, and the fuzzer keeps mutating around your seeds (preferring inputs that hit new lines) until something crashes:

```php
use function Fuzz\fuzz;

test('webhook parser never fatals on hostile JSON', function (): void {
    fuzz(Closure::fromCallable([PayloadParser::class, 'eventName']))
        ->seed([
            '{"event":"checkout.session.completed"}',
            '{"event":"invoice.paid","id":"in_123"}',
        ])
        ->withDictionary(['{', '}', '[', ']', 'null', 'event', ':', ','])
        ->runs(2000)
        ->maxLen(64)
        ->saveCrashes()
        ->run();
});
```

It doesn't take long to find an input that `eventName` can't handle. The test fails with the error, where it happened, and the exact bytes that caused it:

<img src="art/crash-report.png" alt="Pest output for a failed fuzz test. The error is 'Trying to access array offset on null' in PayloadParser.php line 12, followed by where the crash was saved and a hex dump of the 38-byte payload, a slightly corrupted version of the first seed." width="980">

The target can be a class method, as above, or a closure written inside the test:

```php
fuzz(function (string $json): void {
    expect(PayloadParser::eventName($json))->not->toBeEmpty();
})->run();
```

Coverage is tracked in your classes, not in the closure itself, so keep closures small and put the logic you're testing in a class.

The target runs in a separate process, so it can't use `$this`. Start the closure on a different line from the test's own closure, otherwise the wrong one may be picked up.

Only Composer's autoloader is loaded in that process. Anything your test suite or framework sets up, such as a container, configuration or database connection, isn't there. If your code needs it, put the setup in a file and pass it to `bootstrap()`:

```php
fuzz(Closure::fromCallable([PayloadParser::class, 'eventName']))
    ->bootstrap('tests/fuzz-bootstrap.php')
    ->run();
```

For example, to boot a Laravel app:

```php
// tests/fuzz-bootstrap.php
$app = require __DIR__.'/../bootstrap/app.php';
$app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();
```

The file is loaded once, before the first input, so anything your code changes in the app carries over from one input to the next. Its loading time doesn't count towards `timeout()`.

If every input throws the same exception, the test fails rather than passing without having tested anything. Pass the exception to `allow()` if that's what you expect.

Unlike a dataset, this does **not** check a fixed list of JSON strings. It **searches**:

1. Starts from `seed(...)` - your known-good examples become the initial library.
2. Mutates those bytes repeatedly (flip/delete/insert, splice in dictionary tokens).
3. Watches which lines of your PHP ran for that input (coverage).
4. If the input hit something new, keeps it and mutates it further. If it only revisited the same lines as before, throws it away.
5. Fails the Pest test if the target throws an uncaught `Error` / `TypeError` / times out - and, with `saveCrashes()` (default), writes the payload to `.pest/fuzz-crashes/{hash}/crash-*.txt`.

That loop is what **coverage-guided** means. Imagine your seed only walks the happy path. A mutation that still only walks that path teaches the fuzzer nothing, so it moves on. A mutation that suddenly takes a different `if` / `switch` / error branch is interesting: the fuzzer keeps that input and breeds more variants from it. Over thousands of runs, that pushes the search toward the weird shapes that actually stress your code, instead of wasting the budget on noise that never leaves the happy path.

So a dataset answers “do these cases I thought of behave?” This fuzz test answers “can we find a case I did not list that still breaks `eventName`?”

Starting from a seed like `{"event":"invoice.paid","id":"in_123"}`, mutations might wander into inputs such as:

- `{}` / `[]` / `null` - valid JSON, wrong shape (no string `event`)
- `{"type":"invoice.paid"}` - object, but the key you assumed is missing
- `{"event":null}` / `{"event":[]}` - key present, value not a string
- `{"event":"invoice.paid"` - truncated / unbalanced braces
- `{event:"invoice.paid"}` - almost-JSON after dictionary splice
- `{"event":"invoice.paid","event":1}` - duplicate keys, odd types
- binary junk under 64 bytes that still reaches `json_decode`

You would rarely hand-author all of those into a dataset. The fuzzer is there to stumble into them (and similar) within the `runs` budget.

What the chain is doing:

- **`seed([...])`** - starting examples. Without seeds the fuzzer begins from empty/random input and spends longer reaching interesting JSON.
- **`withDictionary([...])`** - fragments the mutator is allowed to insert (here: JSON punctuation and `null` / `event`). That biases mutations toward structurally relevant junk instead of pure noise. You can also pass a path to a `.dict` file.
- **`runs(2000)`** - budget: at most 2000 target executions this test. Higher = more searching, slower CI. Keep this small in the default suite; raise it for overnight/soak runs.
- **`maxLen(64)`** - hard cap on input size in bytes. Stops the fuzzer from growing huge payloads when a small crash is enough.
- **`saveCrashes()`** - when a crash is found, persist the payload as `.pest/fuzz-crashes/{hash}/crash-*.txt` (override with `crashDir()`). Saving does not suppress the failure - Pest still fails so you can replay the input or promote it into a dataset.

Use **both**: datasets lock in known good/bad cases; fuzz hunts for the ones you forgot. When fuzz finds a crash, paste that payload into a named dataset so it never slips back in.

### When a fuzz test starts failing

Inputs are random, so a fuzz test can pass today and fail tomorrow without any code changing. That isn't a flaky test: it found an input that was always broken. To deal with it:

1. Keep the input. It's in the crash report, and in the file next to "Crash saved". Add it to a dataset, or copy the file into your tests and pass its path to `seed()`, so it's tried on every run.
2. Fix the code, or if the target is right to reject the input, throw an exception instead of letting it fail with an `Error`.

### Options

| Method | Meaning |
|--|--|
| `runs(int)` | Max target executions (default 1000) |
| `maxLen(int)` | Max input byte length |
| `timeout(int)` | Max seconds per input (default 3, `0` for no limit). Without the `pcntl` extension, as on Windows, it takes 2 seconds longer to act |
| `withDictionary(array)` | `.dict` paths and/or keyword strings |
| `seed(array)` | Starting example inputs (strings or files) |
| `libraryDir(string)` | Where interesting inputs are kept (default `.pest/fuzz-library/{hash}`, unique to each test) |
| `crashDir(string)` | Where crashes are saved (default `.pest/fuzz-crashes/{hash}`, unique to each test) |
| `saveCrashes(bool)` | Persist crashing inputs to `crashDir` as `crash-*.txt` (default `true`; does not suppress the failure) |
| `allow(array)` | Exception classes that don't count as crashes. Replaces the default of `[Exception::class]`, so any exception you don't list becomes a crash |
| `bootstrap(string)` | PHP file to load before the first input, such as one that boots your framework. Relative paths start from the project root |
| `run(?string)` | Execute in an isolated worker. `{hash}` comes from the test's file and name; pass a name to use that instead, so the directories survive renaming the test |

- **Seed** - starting example you provide
- **Library** - growing set of interesting inputs (kept because they found new code paths)
- **Dictionary** - fragments the mutator may insert (`null`, `{`, `<script>`, …)
- **Crash** - uncaught `Error` / fatal error / `exit()` / timeout / failed assertion or Pest expectation inside the target
- **Features** - shown in crash reports: roughly, how many different paths through your code the fuzzer has reached. It's `0` if a seed crashed straight away, or if no coverage could be tracked

## Contributing

Contributions to the package are more than welcome - open an Issue or submit a Pull Request. Please see [CONTRIBUTING.md](CONTRIBUTING.md).

To report a security vulnerability, please see [SECURITY.md](SECURITY.md).

## Useful Links

- [PestPHP](https://pestphp.com/)
- [Pest datasets](https://pestphp.com/docs/datasets)
- [nikic/php-fuzzer](https://github.com/nikic/PHP-Fuzzer)
- [Packagist - jonpurvis/fuzz](https://packagist.org/packages/jonpurvis/fuzz)
