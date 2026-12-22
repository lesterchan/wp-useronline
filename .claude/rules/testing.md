---
paths:
  - "tests/**"
  - "bin/test*.sh"
  - "phpstan*"
  - "uninstall.php"
  - "includes/class-wp-useronline-install.php"
  - "includes/class-wp-useronline-options.php"
---

# Migrations and tests

## Migrations, and why they are tested through a browser

`maybe_upgrade()` runs from `add_hooks()` on `plugins_loaded`, so every request
reaches it — activation hooks do not fire on a plugin update, which is the usual
reason a migration never runs at all. Three rows move and each fails
differently, which is what `tests/e2e/upgrade.spec.js` is organised around:

* `useronline` becomes `wp_useronline_options`, re-sanitised on the way, with
  the `versions` key 3.0.0 kept inside the settings dropped;
* `useronline_most` becomes `wp_useronline_most` **by rename and never by
  rebuild** — it is the site's highest ever count and there is nowhere else to
  recover it from, so losing it is silent and permanent. The test reads the
  renamed row raw *and* checks the figure reaches the Users Online screen;
* `stats_display` folds in as `CLAUDE.md` describes, in both directions.

Two things its fixtures rely on: **a `wp eval` call is itself an upgrade
request**, because WP-CLI reaches `plugins_loaded` like any other — so seed the
fixture and read it back inside one call — and **read rows raw**, because
`WP_UserOnline_Options::get()` merges over the defaults and cannot tell a
written row from an absent one.

## Tests

`bin/test.sh` runs PHPUnit, `bin/test-multisite.sh` the network pass, and
`bin/test-e2e.sh` the Playwright suite. **Run them rather than trusting a note
about their last result** — CI is the authority, and this file cannot be.

**Static analysis.** `composer analyse` runs PHPStan at level 8 over the main
file, `uninstall.php` and `includes/`, and CI fails on anything it reports.
`phpstan-baseline.neon` holds the errors that already existed when the analysis
was switched on — a new one fails the build, and a fixed one leaves a stale
entry that PHPStan names and that gets deleted rather than regenerated around.
Regenerating the whole baseline to make a run green is the one thing the file
exists to prevent. `phpstan-stubs/constants.stub` declares only the constants
the main file computes with a function call, which PHPStan will not call to
find out; never a literal it already defines, because that is a second copy of
the version string.

`test-recorder.php` covers the delete-then-insert and the bot identification;
`test-install.php` the table creation and the marker writes; `test-wpstats.php`
the sections contract.
