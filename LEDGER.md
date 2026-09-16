# Ledger — etl

Outcome log. Newest entries at the top. Every meaningful change to this project ships an entry.

## Entry format

```
## YYYY-MM-DD — Short title (author)
- **What changed:** files, symbols, behavior.
- **Why:** trigger — bug, feature, refactor, migration.
- **Lessons:** what you'd tell the next person who touches this area.
- **References:** PR number, ticket, related LEDGER entries.
```

Append-only. Never rewrite a past entry — correct one by adding a new entry that supersedes it and
cross-links the superseded entry's date. Keep lessons under ~six lines; longer belongs in
CLAUDE.md's Landmines section.

**Note on this repo specifically:** `src/` has not changed since 2019-06-28. Any entry below that
date line is documentation or tooling. The first entry that touches `src/` should say loudly that
it is a production change to three consumers — see CLAUDE.md landmine 1.

---

## 2026-09-16 — Handbook bootstrapped (worker hb-etl-01)

- **What changed:** added the mandatory handbook trio — `CLAUDE.md`, `RECIPES.md` and this
  `LEDGER.md` — at the repo root, off the `layline-orchestrator` handbook template. **No
  application code, config or dependency was touched**; the diff is exactly three new files. The
  repo previously had no handbook of any kind and a one-line `README.md`, so a cold-booting
  session had nothing to go on.
- **Why:** the fleet-wide handbook project. This repo is a priority case because
  `repo-triage-2026-09-03.md` flags it as load-bearing-but-unmaintained: zero commits since 2019,
  yet required by `dp.xamplifier.com`, `insights.xamplifier.com` and `utilities.xamplifier.com` as
  `"xamplifier/etl": "dev-master"` — a branch ref resolved live at build time. A merge to `master`
  here is an unpinned production deploy to three apps, and nothing in the repo said so.
- **Lessons — what was misleading during the survey, so the next worker doesn't rediscover it:**
  - **`composer.json` describes a different project than `src/` does.** It declares one runtime
    dependency (`league/csv`). The source additionally hard-depends on `illuminate/support`,
    `illuminate/validation`, Laravel's global `Validator` facade (not a package — unsatisfiable by
    Composer at all), and Carbon, which sits in `require-dev` while being called on the hot path at
    `Transformer.php:104`. **Do not reason about this library's dependencies from its manifest.**
  - **A clean `php -l` across all 16 files proves almost nothing here.** `src/Extractor/Xml.php:13`
    has `= nul` (typo for `null`), which is syntactically valid and lints clean but is a fatal
    `Error: Undefined constant "nul"` on PHP 8. Lint the syntax, then actually execute the path.
  - **The commented-out assertion in `FactoryTest.php:19-22` is a disabled *failing* test, not dead
    code.** `tests/examples/foobar.json` is a flat object while `Json::getKeys()` expects a list of
    rows; running the real fixture through the real method raises a `TypeError`. Someone commented
    it out rather than deciding whether the fixture or the extractor was wrong. That decision is
    still open.
  - **`tests/examples/foobar.csv` has its values in the wrong columns** relative to its own header
    row (the JSON fixture has them right). `CsvTest` only asserts headers, so it never surfaces.
    Do not validate value-mapping behaviour against that fixture.
  - **`origin/flangofas-patch-1` looks like a pending fix and is a trap.** One commit, no PR, 3
    behind `master`, forked before the Carbon 2.0 upgrade — merging it would silently downgrade
    Carbon to `1.25.*` and ship that to three production apps. Cherry-pick the `Json.php` hunk if
    you want it; never merge the branch.
  - **`etl` (this Composer library) is not `etl.xamplifier.com` (the GoCD server).** Unrelated
    systems, colliding names, both surface when you grep the estate for "etl".
  - **`E_DEPRECATED` is off by default**, which is why nobody has reported `Entity`'s dynamic-property
    deprecations. Reproducing them needs `php -d error_reporting=E_ALL -d display_errors=1`. An
    absence of complaints from consumers is not evidence the PHP 9 problem isn't there.
  - **Tooling limit:** Composer is not installed in `layline-sbx` and `vendor/` does not exist, so
    the PHPUnit suite was never run and most of `RECIPES.md` is tagged `[unverified]` with the
    check that would confirm it. PHP 8.3.6 *is* available, which was enough to verify four of the
    landmines by direct execution. `git fetch` needed HTTPS with
    `-c credential.helper='!gh auth git-credential'` — SSH does not work in the sandbox.
- **References:** PR against `master` (the repo's only real branch — `master` is both the GitHub
  default and the ref all three consumers resolve). Handbook templates at
  `layline-orchestrator/templates/handbook/`; estate context from `repo-triage-2026-09-03.md`.
  Open items surfaced for a human: the unpinned `dev-master` edge, the PHP 8/9 compatibility
  exposure, and the public visibility of the repo.
