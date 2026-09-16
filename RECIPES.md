# Recipes — etl

Copy-paste-literal commands. Every command runs from the repo root unless noted.
If a command here fails, that's a P1 bug on this file.

Every command is tagged **[verified 2026-09-16]** (actually executed while writing this file) or
**[unverified — …]** (read off a manifest, with the check that would confirm it). Nothing here is
presented as verified that wasn't run.

## Prerequisites — read this before trying the setup recipe

**Composer is not installed in the `layline-sbx` sandbox** (`which composer` → not found), and
`vendor/` does not exist in this repo. That is why most recipes below are unverified: the install
and test paths could not be executed. PHP itself *is* available — **PHP 8.3.6**
`[verified 2026-09-16: php --version]`.

Note that PHP 8.3 is far newer than anything this code was written for (`.travis.yml` targets 7.1
and 7.2) and **parts of the library fatal on PHP 8** — see CLAUDE.md landmines 4 and 8. Running the
suite on 8.3 may produce failures that are real bugs rather than environment problems.

## Local setup

```bash
composer install
```

`[unverified — composer is not on PATH in this sandbox. Confirmed by: which composer]`

**This will not give you a working library.** `composer.json` declares only `league/csv`, but
`src/` also needs `illuminate/support`, `illuminate/validation`, Laravel's global `Validator`
facade, and Carbon at runtime (CLAUDE.md landmines 2 and 3). Expect the Extractor layer to work
standalone and the Transform/Validate/Load layers to fatal. To exercise the full pipeline you need
a booted Laravel app, i.e. work inside one of the consumers, not here.

## Test

```bash
vendor/bin/phpunit
```

`[unverified — requires composer install; vendor/ absent. Confirmed by: ls vendor → No such file or directory]`

Config is `phpunit.xml.dist` (bootstrap `vendor/autoload.php`, suite = everything under `tests/`).
The suite is **two test methods in two files** — `tests/Extractor/CsvTest.php` (asserts CSV
headers) and `tests/Extractor/FactoryTest.php` (asserts the factory returns a `Csv`). It covers the
CSV extractor only. `Transformer`, `Entity`, `Loader`, `EntityValidator`, `Inflector`, `Json`,
`Xml` and `Arr` have **no tests at all**.

The JSON assertion in `FactoryTest.php:19-22` is commented out. Do not uncomment it expecting a
pass — it fails against the committed fixture (CLAUDE.md landmine 7).

Single file / single method:

```bash
vendor/bin/phpunit tests/Extractor/CsvTest.php
vendor/bin/phpunit --filter test_get_headers
```

`[unverified — same reason]`

## Lint (no dependencies needed — this one works today)

Syntax-check every tracked PHP file:

```bash
for f in $(git ls-files '*.php'); do php -l "$f"; done
```

`[verified 2026-09-16 — all 16 tracked PHP files report "No syntax errors detected"]`

**A clean lint here proves less than it looks like it does.** `php -l` checks syntax only. The
`nul` typo in `src/Extractor/Xml.php:13` is syntactically valid (it parses as a constant
reference) and lints clean while fataling at runtime on PHP 8. Use the runtime probe below
instead.

## Static analysis

```bash
vendor/bin/phpstan analyse src
```

`[unverified — requires composer install. phpstan/phpstan ^0.10 is in require-dev (composer.json:10); that version is from 2018 and predates PHP 8 support, so it may not install or run on PHP 8.3 at all.]`

Commit `5cdf266` ("Removed code errors, thanks to phpstan, more work is required") shows phpstan
was used once in 2018 and the work was left unfinished. There is no `phpstan.neon` in the repo, so
there is no committed rule level.

## Reproduce the known runtime defects without installing anything

These probes need no dependencies and confirm three of the CLAUDE.md landmines directly. All three
were run while writing this file.

**Landmine 4 — the `nul` typo fatals on PHP 8:**

```bash
php -r 'class X { public function __construct(string $f = nul) {} } try { new X; } catch (\Throwable $e) { echo get_class($e), ": ", $e->getMessage(), "\n"; }'
```

`[verified 2026-09-16 — prints: Error: Undefined constant "nul"]`

**Landmine 8 — `Entity`'s dynamic properties are deprecated on PHP 8.2+:**

```bash
php -d error_reporting=E_ALL -d display_errors=1 -r 'class E { public function setProperty($p, $v) { $this->$p["key"] = $p; $this->$p["value"] = $v; } } $e = new E; $e->setProperty("email", "x@example.test");'
```

`[verified 2026-09-16 — prints: Deprecated: Creation of dynamic property E::$email is deprecated]`

The `-d error_reporting=E_ALL -d display_errors=1` flags are load-bearing: the CLI defaults
suppress `E_DEPRECATED`, so without them this probe prints nothing and looks like a pass. The same
trap applies to the real library — **a consumer with default error reporting will not see these
deprecations until PHP 9 turns them into fatals.**

**Landmine 6 — `Json::validateJson()` is truthy for valid AND invalid input, so its guard never fires:**

```bash
php -r '$m = [JSON_ERROR_NONE => "No error has occurred", JSON_ERROR_SYNTAX => "Syntax error"]; foreach (["{\"a\":1}", "{bad"] as $in) { json_decode($in); $r = $m[json_last_error()]; printf("%-10s => %-24s truthy=%s\n", $in, $r, var_export((bool) $r, true)); }'
```

`[verified 2026-09-16 — both inputs return a truthy string; the RuntimeException at src/Extractor/Json.php:46 is unreachable]`

**Landmine 7 — the JSON fixture breaks the JSON extractor:**

```bash
php -r '$d = json_decode(file_get_contents("tests/examples/foobar.json"), true); try { foreach ($d as $row) { array_keys($row); } } catch (\Throwable $e) { echo get_class($e), ": ", $e->getMessage(), "\n"; }'
```

`[verified 2026-09-16 — prints: TypeError: array_keys(): Argument #1 ($array) must be of type array, string given]`

## The check that would settle landmine 10 (CSV reports zero keys)

Needs `league/csv` installed, so it could not be run here:

```bash
php -r 'require "vendor/autoload.php"; $c = new Xamplifier\Etl\Extractor\Csv("tests/examples/foobar.csv"); var_dump($c->getData()->keys);'
```

`[unverified — requires composer install]`

If this prints `array(0) {}`, landmine 10 is confirmed: `Csv::setData()` reads the header before
`getRows()` sets the header offset, and `Initiator::status()['keys']` is always `0`.

## Build (production artifact)

None. This is a Composer library — there is no build step, no compilation, no bundle, no
container. The "artifact" is the git tree itself.

## Deploy

**There is no deploy command in this repo, and that is the dangerous part.**

This library reaches production by being resolved from `master` at *consumer* build time.
`dp.xamplifier.com`, `insights.xamplifier.com` and `utilities.xamplifier.com` each declare
`"xamplifier/etl": "dev-master"` — a branch ref, not a version. So:

> **Merging a PR to `master` is the deploy.** It ships to three production Laravel apps on their
> next `composer update`, with no tag, no changelog, no CI and no approval gate.

There is nothing to run and nothing to roll back from this side. To undo a bad change you would
revert on `master` here and then re-run `composer update xamplifier/etl` in each consumer.

**Before merging anything that touches `src/`:**

1. State the blast radius in the PR description — name all three consumers explicitly.
2. Run the lint loop and the probes above; there is no CI to do it for you (landmine 13).
3. Get a human to confirm the change is wanted in all three consumers, not just the one that
   prompted it. No mechanism exists to ship it to only one.

**Checking what a consumer would actually resolve** (run from a consumer repo, not this one — none
are mounted in this sandbox):

```bash
composer show xamplifier/etl
composer update xamplifier/etl --dry-run
```

`[unverified — consumer repos are out of scope here; recorded so the next session knows where to look]`

## Common workflows

### Add a new extractor format

1. Create `src/Extractor/<Format>.php` implementing
   `Xamplifier\Etl\Extractor\Contracts\Extractor` — **do this explicitly**; three of the four
   existing extractors don't, so the interface won't remind you (CLAUDE.md landmine 5).
2. Produce a `stdClass` with `->keys` (array of column names) and `->data` (list of assoc rows).
   That shape is the real contract and it is not expressed in the interface.
3. Add the `case` to `src/Extractor/Factory.php:18-34`. Return directly; do not add `break` after
   `return` — commit `66e9fbe` removed those deliberately.
4. Add a fixture under `tests/examples/` and a test under `tests/Extractor/`. Check your fixture
   against your extractor's expected shape — the existing JSON pair disagree (landmine 7).

### Add a new field type

Add it to `$typeRules` in `src/Utilities/DefaultRulesTrait.php:6-12` (type → default Laravel
validation rule) **and** to the `switch` in `src/Transformer/Transformer.php:96-108` (type → cast).
Both, or the field validates without casting, or casts without validating. Current types:
`string`, `date`, `email`, `integer`, `array`.

### Trace why a row landed in `models['fail']`

The routing decision is one boolean: `$entity->hasErrors()` at `src/Loader/Loader.php:31`. Errors
are set only by `EntityValidator::validate()` (`src/Utilities/EntityValidator.php:63-65`) from
Laravel's validator. To see them, call `$entity->getErrors()` inside your `fail` model's `etl()`
method — **nothing in this library logs them**, despite `Log` being imported in two files
(landmine 9).

## When things break

- **`Error: Undefined constant "nul"`** — you routed an `.xml` source into `Initiator`.
  `src/Extractor/Xml.php` is a stub and has never worked; on PHP 8 it fatals on construction.
  CLAUDE.md landmine 4.
- **`Class "Validator" not found`** or **`Class "Illuminate\Support\Facades\Log" not found`** —
  you are running outside a booted Laravel app. Expected: those dependencies are undeclared and
  cannot be satisfied by `composer install` here. CLAUDE.md landmine 2.
- **`Class "Carbon\Carbon" not found`** on a `date` field — Carbon is declared in `require-dev`,
  so a consumer installing with `--no-dev` and without Laravel won't have it. CLAUDE.md
  landmine 3.
- **`Deprecated: Creation of dynamic property …`**, possibly thousands of lines of it — that is
  `Entity::setProperty()` on PHP 8.2+, one per field per row. Not a misconfiguration; it is the
  design. CLAUDE.md landmine 8.
- **`TypeError: array_keys(): Argument #1 ($array) must be of type array, string given`** — your
  JSON source is a single flat object; the extractor expects a list of row objects. Also the exact
  failure the commented-out test in `FactoryTest.php:19-22` would produce. CLAUDE.md landmine 7.
- **Malformed JSON produces a confusing `TypeError` instead of "Syntax error"** — the validation
  guard in `Json::setData()` is unreachable. CLAUDE.md landmine 6.
- **`Initiator::status()['keys']` is `0` for a CSV that clearly has headers** — CLAUDE.md
  landmine 10, plus the check above that would confirm it.
- **`RuntimeException: Please create 'etl' config to proceed`** — `$config['fields']` is missing or
  empty (`src/Transformer/Transformer.php:181`).
- **`RuntimeException: Please enter models in the 'etl' config to proceed`** — `$config['models']`
  is missing (`src/Loader/Loader.php:54`).
- **`InvalidArgumentException: … does not implement Xamplifier\Etl\Contract\EtlModel`** — a class
  in `models['pass']` or `models['fail']` is missing the `etl(Entity $entity)` method
  (`src/Initiator.php:64-66`).
- **`InvalidArgumentException: The word "…" has no variations`** — `Inflector::variationsOf()`
  (`src/Utilities/Inflector.php:24`) throws when a field name isn't a key in `$config['fields']`.
  Reached whenever a field's value is falsy and the code falls through to variation lookup.
- **The Travis badge / build status is meaningless** — travis-ci.org shut down in 2021 and there is
  no `.github/workflows/`. Nothing has run CI on this repo in years. CLAUDE.md landmine 13.
