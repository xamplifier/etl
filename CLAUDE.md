# Project Handbook — etl

Cold-boot for any Claude session working here. Written 2026-09-16 against `master` @ `aca17d6`.

## Purpose

`xamplifier/etl` is a small **Composer library** (not a service, not an app) that implements a
four-stage Extract → Transform → Validate → Load pipeline for ingesting flat data files into
Eloquent models. A consumer hands it a source (a CSV/JSON/XML path, or a PHP array) plus a config
array describing the target fields; the library extracts rows, maps source columns onto canonical
field names (tolerating case and spelling variations), typecasts, validates with Laravel's
validator, and then hands each row to a consumer-supplied "pass" or "fail" model.

It is **designed to run inside a Laravel host application** and cannot run outside one — see
landmine 2. Its business role at Layline is as a shared ingestion primitive for the Laravel data
platforms: it is a declared dependency of `dp.xamplifier.com`, `insights.xamplifier.com` and
`utilities.xamplifier.com`.

## Production status

**Load-bearing, unmaintained, and unpinned — all three at once.** This is the single most
important fact about this repo.

- **Last commit `aca17d6`, 2019-06-28.** Zero commits in ~7 years. 25 commits total, two authors,
  both long gone from the history.
- **Not archived.** GitHub `isArchived: false`, default branch `master`, `pushedAt`
  2019-06-29, `diskUsage` 27 KB, **`visibility: PUBLIC`** (verified 2026-09-16 via
  `gh repo view xamplifier/etl`).
- **Three production consumers require it as a *branch* ref**, not a version:
  `"xamplifier/etl": "dev-master"` in `dp.xamplifier.com`, `insights.xamplifier.com` and
  `utilities.xamplifier.com` (source: `repo-triage-2026-09-03.md`). `dp.xamplifier.com` was
  deployed to production 2026-09-02; `insights.xamplifier.com` is the busiest repo in the fleet.
- **Therefore: a merge to `master` here ships to three production Laravel apps on their next
  `composer update`, with no version gate, no changelog and no CI.** See landmine 1.

The triage's classification of this repo is **"ACTIVE by the referenced-by-active rule, not by its
own activity"** and explicitly **"Do not archive."**

**Open question:** nothing available here establishes which parts of the library the consumers
actually *call*. The triage confirms the `composer.json` dependency edge, not usage. See
"What is not known" below.

## Stack

- **PHP.** No `platform` constraint and no `php` requirement in `composer.json` — the library
  declares no PHP version at all. `.travis.yml` tested 7.1 and 7.2; the sandbox box here runs
  8.3.6. Several files do not survive PHP 8 (landmines 4, 8).
- **PSR-4:** `Xamplifier\Etl\` → `src/`, `Xamplifier\Etl\Test\` → `tests/`.
- **Declared runtime dependency: `league/csv: ^9.1`. That is the only one.**
- **Declared dev dependencies:** `phpunit/phpunit ^7.0`, `phpstan/phpstan ^0.10`,
  `nesbot/carbon ^2.0.0` — Carbon is in the wrong block, see landmine 3.
- **Undeclared runtime dependencies:** `illuminate/support`, `illuminate/validation`, and
  Laravel's `Validator` facade alias. See landmine 2.
- **License:** MIT (`LICENSE`, © 2018 xAmplifier).

## Entry points

There is exactly one public entry point. The entire API is the constructor:

```php
new \Xamplifier\Etl\Initiator($source, $config);
```

`src/Initiator.php:22-43` does all the work in the constructor — extract, transform, load — and
returns nothing useful. `Initiator::status()` (`:72`) afterwards returns
`['rows' => int, 'keys' => int, 'entities' => int]`.

**`$source`** is either a PHP `array`, or a path whose *file extension* selects the extractor
(`src/Initiator.php:25-28` → `pathinfo($source, PATHINFO_EXTENSION)`). Dispatch is
`src/Extractor/Factory.php:16-35`: `csv` | `json` | `xml` | `array`, anything else throws
`InvalidArgumentException('Unknown format given')`.

**`$config`** is an array with three keys, reconstructed from the code (there is no documentation
or example config anywhere in the repo):

```php
[
    // REQUIRED. Consumed by Transformer + EntityValidator.
    'fields' => [
        'email' => [
            'type'       => 'email',            // string|date|email|integer|array  (Utilities/DefaultRulesTrait.php:6-12)
            'rules'      => 'required|email',   // optional; overrides the type-derived default rule
            'variations' => ['e_mail', 'Email Address'],  // optional; alternative source column names
        ],
    ],
    // REQUIRED. Checked first, before any I/O (Initiator.php:24, :50-70).
    'models' => [
        'pass' => [\App\Models\GoodRow::class],  // each MUST implement Xamplifier\Etl\Contract\EtlModel
        'fail' => [\App\Models\BadRow::class],
    ],
    // OPTIONAL. Constant values merged into every row (Transformer.php:43-45, :143-145).
    'enrichData' => ['client_id' => 42],
]
```

Each model class must implement `Xamplifier\Etl\Contract\EtlModel` — a one-method interface,
`etl(Entity $entity)` (`src/Contract/EtlModel.php:9`). `Loader` instantiates each model with
`new $m` (no constructor args) and calls `->etl($entity)` per row
(`src/Loader/Loader.php:32-40`).

## Pipeline, stage by stage

1. **`Initiator::checkModels()`** (`src/Initiator.php:50-70`) — validates every model implements
   `EtlModel` *before* touching the source file. Fails fast, which is the one genuinely defensive
   thing in the codebase.
2. **`Extractor\Factory::factory()`** → one of `Csv` / `Json` / `Xml` / `Arr`. Each is expected to
   produce a `stdClass` with `->keys` (column names) and `->data` (list of assoc rows).
3. **`Transformer::transform()`** (`src/Transformer/Transformer.php:55-76`) — per row, per
   configured field: resolve the value, typecast it, set it on a fresh `Entity`. Value resolution
   order is `enrichData` → exact row key → case-insensitive row key
   (`getFieldValue()`, `:139-159`); only if all three miss does it try the configured `variations`
   (`getVariationAndValue()`, `:187-203`).
4. **`Utilities\EntityValidator::validate()`** (`src/Utilities/EntityValidator.php:58-68`) — builds
   rules from each field's explicit `rules` or the type default, runs Laravel `Validator::make()`,
   and attaches errors to the Entity. It does not throw; a failed row is simply routed differently.
5. **`Loader::process()`** (`src/Loader/Loader.php:23-44`) — `$entity->hasErrors()` decides
   `models['pass']` vs `models['fail']`. That boolean is the library's entire error-handling model.

## External dependencies

| Dependency | How it is declared | Reality |
|---|---|---|
| `league/csv` ^9.1 | `require` | Correct. Used at `src/Extractor/Csv.php:5,26`. |
| `nesbot/carbon` ^2.0.0 | **`require-dev`** | **Wrong block.** Used at runtime, `src/Transformer/Transformer.php:4,104`. Landmine 3. |
| `illuminate/support` | **not declared** | `src/Transformer/Entity.php:4`, `src/Utilities/Inflector.php:4` (`Illuminate\Support\Facades\Log`). Landmine 2. |
| `illuminate/validation` | **not declared** | `src/Transformer/Entity.php:5,267` (type hint on `setErrors`). Landmine 2. |
| Laravel `Validator` facade alias | **not declared, not declarable** | `src/Utilities/EntityValidator.php:4,61` — a *global* `Validator`, resolvable only from a booted Laravel container. Landmine 2. |

No network calls, no database access, no credentials, no environment variables. The library never
opens a connection — persistence is entirely the consumer's `EtlModel::etl()` implementation.

**Verified 2026-09-16: there are no secrets in this repo.** A pattern scan across all 24 tracked
files for password / secret / api-key / token / bearer / AWS / private-key / connection-string
forms returned zero matches.

## Runtime

Not deployed. Not run. There is no binary, no CLI, no HTTP surface, no cron entry, no
`.github/` directory, no Dockerfile, no deploy script — the repo contains only `src/`, `tests/`,
four config/meta files and a one-line README. It reaches production by being pulled into a
consumer's `vendor/` at `composer install` / `composer update` time.

## Coding conventions

- `src/<Layer>/<Class>.php`, one class per file, namespace mirrors the path. Layers:
  `Extractor/`, `Transformer/`, `Loader/`, `Utilities/`, `Contract/`.
- Interfaces live in a `Contracts/` subdirectory (`src/Extractor/Contracts/Extractor.php`) except
  `src/Contract/EtlModel.php`, which is singular. Both spellings exist; don't "fix" one without
  checking consumers, since `EtlModel` is the interface consumers implement.
- Tests mirror `src/` under `tests/` (`tests/Extractor/CsvTest.php`), snake_case test method names
  (`test_get_headers`), fixtures in `tests/examples/`.
- 4-space indent, `protected` properties with docblocks, PSR-2-ish. No linter config is committed.
- Error handling is exceptions on *configuration* errors (`InvalidArgumentException`,
  `RuntimeException`) and the pass/fail model split on *data* errors. There is no logging, despite
  `Log` being imported in two files — see landmine 9.

## Landmines — read this section before changing anything

**1. `dev-master` + a gitignored `composer.lock` means `master` IS the release channel.**
Three production Laravel apps declare `"xamplifier/etl": "dev-master"`. Composer resolves a
`dev-<branch>` constraint to the branch tip at install time. `.gitignore:2` ignores
`composer.lock`, so this repo publishes no lockfile of its own either. There is no tag, no
release, no `v*` branch — `git tag` is empty. **A merge to `master` is a production deploy to
three apps**, delayed only until whenever each next runs `composer update`. There is no CI here to
catch a mistake and no consumer-side version gate to stop it. Treat every change to `src/` as a
production change, and say so in the PR.

**2. The library cannot run outside a booted Laravel app, and `composer.json` does not say so.**
`composer.json` requires only `league/csv`, but `src/` hard-depends on Laravel:
- `src/Utilities/EntityValidator.php:4` — `use Validator;` is the **facade alias**, a global class
  that only exists once Laravel's alias loader has run. It is not a package, not autoloadable, and
  cannot be satisfied by any `composer require`.
- `src/Transformer/Entity.php:4-5` and `src/Utilities/Inflector.php:4` — `Illuminate\Support` and
  `Illuminate\Validation`, neither declared.

So `composer install` in *this* repo produces a tree that fatals the moment you touch the
Transform stage. It works in production only because the consumers are Laravel apps that happen to
provide `illuminate/*` and the facade themselves — an accident of the host, not a contract. **A
standalone reproduction of any Transform/Validate bug is not possible without stubbing Laravel.**
Commit `ff79453` ("Decouple code from laravel array helpers", 2018-09-21) shows someone started
this decoupling and stopped partway.

**3. Carbon is a runtime dependency sitting in `require-dev`.**
`src/Transformer/Transformer.php:104` calls `Carbon::parse($value)` for any field typed `date` —
that is production code on the hot path. But `nesbot/carbon` is declared in `require-dev`
(`composer.json:11`). Consumers get away with it because Laravel depends on Carbon anyway. If a
consumer ever drops Laravel, or Laravel's Carbon major diverges, every `date`-typed field fatals
with a class-not-found. The last commit in the entire repo (`aca17d6`, "Upgrade carbon to 2.0")
touched exactly this line and left it in the wrong block.

**4. `src/Extractor/Xml.php` is a non-functional stub that fatals on PHP 8. [verified 2026-09-16]**
Three separate defects in 29 lines:
- `:13` — `__construct(string $filename = nul)`. **`nul` is a typo for `null`** and is parsed as an
  undefined constant. Verified by running it on PHP 8.3.6: `Error: Undefined constant "nul"`.
  (On PHP 5/7 this was a warning that degraded to the string `"nul"`; PHP 8 made it fatal.)
- `:15-17` — calls `$this->setData()` *before* assigning `$this->result`, then throws away the
  `file_get_contents()` result into a local.
- `:20-28` — both `setData()` and `getData()` have empty bodies marked `//code omitted`, but
  `getData()` declares `:stdClass`, so it would `TypeError` even if construction succeeded.

`Factory::factory('xml', …)` therefore cannot work. Do not assume the `xml` case is supported
because the Factory lists it. Any `.xml` source reaching `Initiator` is a fatal.

**5. Only `Csv` implements the `Extractor` interface.**
`src/Extractor/Csv.php:11` is `class Csv implements Extractor`. `Json` (`:10`), `Xml` (`:9`) and
`Arr` (`:10`) are bare classes. The `Extractor` contract
(`src/Extractor/Contracts/Extractor.php`) is therefore unenforced for three of the four
extractors, and nothing would catch a signature drift. If you add an extractor, the interface will
not remind you.

**6. `Json::validateJson()` can never report a failure. [verified 2026-09-16]**
`src/Extractor/Json.php:35-39` returns `static::$_messages[json_last_error()]` — always a
**non-empty string**, including the success case `'No error has occurred'`. `setData()` at `:43`
guards with `if (!$this->validateJson($filename))`, which is therefore **never true**. Verified by
execution: valid input returns `"No error has occurred"` (truthy), malformed input returns
`"Syntax error"` (also truthy) — the `RuntimeException` at `:46` is unreachable. Malformed JSON
falls through to `json_decode(...)` returning `null`, and dies deeper in with a `TypeError` on
`getKeys(array $data)`. The friendly error message this class was built to produce has never once
been shown.

**7. The JSON extractor and its own test fixture disagree. [verified 2026-09-16]**
`Json::getKeys()` / `getRowsWithKeys()` (`:65-90`) iterate `$data` expecting a **list of row
objects**. `tests/examples/foobar.json` is a **single flat object** (`{"email":…, "name":…,
"username":…}`). Running the real fixture through the real method raises
`TypeError: array_keys(): Argument #1 ($array) must be of type array, string given`. **This is why
the JSON assertion in `tests/Extractor/FactoryTest.php:19-22` is commented out.** That commented
block is not laziness; it is a disabled failing test. Either the fixture or the extractor is
wrong, and nobody decided which.

**8. `Entity` is built entirely on dynamic properties — deprecated in PHP 8.2, fatal in PHP 9.
[verified 2026-09-16]**
`src/Transformer/Entity.php:136-142` writes `$this->$prop[...]` for arbitrary configured field
names, and `isValid()`/`getProperties()` (`:181-208`) read them back via `get_object_vars()` +
`array_column()`. The class declares no `#[AllowDynamicProperties]`. Verified on PHP 8.3.6: each
`setProperty()` emits `Deprecated: Creation of dynamic property …`. On a high-volume import that
is one deprecation per field per row.

**The reason nobody has noticed:** `E_DEPRECATED` is suppressed under default error reporting, so
a consumer sees nothing at all today — right up until it reaches PHP 9, where dynamic property
creation becomes a hard `Error` and every import fatals at once. The absence of complaints is not
evidence this is fine. **This is the library's largest forward-compatibility liability and it
cannot be fixed without redesigning `Entity`'s storage** (`$this->$prop` would become a single
declared `array $properties`, which changes nothing in the public API but touches every method on
the class).

**9. Two imports and one property that aren't what they look like.**
- `Illuminate\Support\Facades\Log` is imported in `src/Transformer/Entity.php:4` and
  `src/Utilities/Inflector.php:4` but **`Log::` is never called anywhere in `src/`** (verified by
  grep). The docblocks at `Entity.php:147` and `:161` promise "also logs a warning". They don't.
  Nothing in this library logs.
- `src/Transformer/Transformer.php:46` assigns `$this->validator` but the class declares no
  `$validator` property — another dynamic property, same PHP 8.2 deprecation as landmine 8.
  Commit `ea98451` is titled "Fixed property not being declared before used"; it missed this one.

**10. `Csv` almost certainly reports zero keys. [unverified — see the check below]**
`Csv::setData()` (`:47-51`) calls `getHeaders()` *then* `getRows()`. But it is `getRows()` at
`:72` that calls `setHeaderOffset(0)`. In league/csv v9, `Reader::getHeader()` returns `[]` while
the header offset is still null — so `getData()->keys` is populated **before** the offset is set
and should come back empty, which would make `Initiator::status()['keys']` always `0`
(`src/Initiator.php:39`). `tests/Extractor/CsvTest.php` does not catch this because it calls
`getHeaders()` *after* construction, by which point `getRows()` has already set the offset as a
side effect — the test passes for the wrong reason.
**The check that settles it:** with `league/csv` installed, run
`php -r 'require "vendor/autoload.php"; $c = new Xamplifier\Etl\Extractor\Csv("tests/examples/foobar.csv"); var_dump($c->getData()->keys);'`
and see whether `keys` is `[]`. I could not run this — see RECIPES "Prerequisites".

**11. `tests/examples/foobar.csv` has its values in the wrong columns.**
Header row is `email,name,username`; the single data row puts a person's name under `email`, a
username under `name`, and an email address under `username`. `tests/examples/foobar.json` has the
same three fields mapped *correctly*. `CsvTest` only asserts the header, so the scrambling is
invisible. Do not use this fixture to reason about value handling, and do not "confirm" a mapping
bug against it.

**12. `origin/flangofas-patch-1` is a trap, not a fix waiting to be merged.**
It has one commit (`afbc2d9`, "Update Json.php") and is **3 commits behind `master`**, forked at
`2ddf642` (2018-09-25). It has no PR — it is not one of the five PRs this repo has ever had. It
does contain a plausible rewrite of the `Json` extractor, **but merging or rebasing it naively
would also:**
- **downgrade Carbon from `^2.0.0` back to `1.25.*`** — reverting `aca17d6`, the newest commit in
  the repo, and shipping that downgrade to three production apps (landmine 1); and
- re-add the unreachable `break` statements after `return` in `Factory.php` that `66e9fbe`
  deliberately removed.

If you want its `Json` changes, **cherry-pick the `src/Extractor/Json.php` hunk only** and review
it against landmines 6 and 7 — note that the rewrite still does not fix the
`validateJson()` truthiness bug.

**13. There is no CI. The `.travis.yml` is a tombstone.**
It targets `dist: trusty` and PHP 7.1/7.2 on travis-ci.org, which shut down in 2021. There is no
`.github/workflows/`. **Nothing has automatically checked this repo in years**, and nothing will
check your PR. The `phpunit.xml.dist` logging block writes TAP/JUnit/clover into `build/`, which
`.gitignore:1` ignores — wired for a CI that no longer exists.

**14. `etl` (this library) is NOT `etl.xamplifier.com` (the GoCD server).**
`etl.xamplifier.com` is the hostname of Layline's **GoCD** continuous-delivery server — see
`campaignInterfacebackend`'s handbook, which documents POSTing to `etl.xamplifier.com/go` with a
`GOCD_API_BEAREAR_TOKEN`. That host has nothing to do with this Composer package. A search for
"etl" across the estate will surface both; they are unrelated systems that share a name. Do not
go looking for a GoCD pipeline belonging to this repo — there isn't one.

**15. `README.md` is one line, and `phpunit.xml.dist` is borrowed.**
`README.md` is literally `# Extract Transform Load library` — no install, no usage, no config
example. It is not wrong, just empty; this handbook is now the documentation. Separately, the test
suite in `phpunit.xml.dist:15` is named **"League Test Suite"** — copied from a `league/*` package
skeleton. It says nothing about this project.

## What is not known

Recorded so the next session knows where the floor is rather than re-deriving it:

- **Whether the consumers actually call this library, and which parts.** The
  `"xamplifier/etl": "dev-master"` edge is a `composer.json` declaration reported by
  `repo-triage-2026-09-03.md`. `dp.xamplifier.com`, `insights.xamplifier.com` and
  `utilities.xamplifier.com` are not mounted here, so nothing verifies that any of them
  instantiates `Initiator`, nor which extractors/field types are exercised in production. **This
  matters most for landmines 4, 6, 7 and 10**: a defect on a code path nobody calls is a cleanup;
  the same defect on a live path is an incident. The check is
  `grep -rn 'Xamplifier\\Etl' <consumer>/app <consumer>/config` in each consumer.
- **What PHP version the consumers run.** Decides whether landmine 8's deprecation is noise or an
  imminent fatal, and whether landmine 4's `nul` is already fataling. Check each consumer's
  `composer.json` `require.php` and its deployed runtime.
- **Whether the test suite passes.** Composer is not installed in this sandbox and `vendor/` does
  not exist, so the suite was never run. See RECIPES.
- **Whether `dev-master` resolution is pinned downstream after all.** Each consumer commits its
  own `composer.lock` (this repo's is gitignored, but a consumer's would not be). If those
  lockfiles are committed and deploys use `composer install` rather than `composer update`, the
  blast radius of landmine 1 is *delayed* rather than immediate. **Open question — this is worth
  settling before anyone relies on either reading.**
- **Why the repo is public.** `visibility: PUBLIC` on an internal ingestion library is probably
  historical (MIT-licensed, written as if for release). No secrets are exposed, so this is a
  question rather than a fire.

No artifact pools were skipped: the repo has 24 tracked files totalling ~1,164 lines of PHP, and
every one of them was read. `vendor/` and `build/` are gitignored and absent from disk.

## What's forbidden here

- Workers **do not** commit to `master` or `flangofas-patch-1`. Fresh `layline-worker/<slug>`
  branch + a PR against `master`.
- Workers **do not** change `src/` without stating the three-consumer blast radius in the PR
  description. There is no CI and no version gate between this branch and production — landmine 1.
- Workers **do not** merge `flangofas-patch-1` wholesale — landmine 12.
- Do not add a `composer.lock`; `.gitignore` excludes it deliberately for a library. Fixing the
  *unpinned* problem belongs at the consumer end (tags + a version constraint), not by committing a
  lockfile here.
- Workers **do** run inside `layline-sbx`. If a required host isn't on the baseline allowlist,
  surface a `context-request` rather than working around it.

## Related

- [`LEDGER.md`](./LEDGER.md) — outcome log
- [`RECIPES.md`](./RECIPES.md) — build / test commands, and what could not be verified
