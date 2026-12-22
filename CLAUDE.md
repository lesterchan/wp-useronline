# CLAUDE.md

This file provides guidance to Claude Code (claude.ai/code) when working with code in this repository.

## What it is

Records who is on the site right now — logged-in users, guests and bots, with
the page each is viewing — and renders that as template tags, a
`[page_useronline]` shortcode, a widget and an admin screen. Keeps a
"most ever online" high-water mark. One menu, three flat tabs: **Users Online**,
**Settings**, **Templates**.

## Data

* **A custom table**, `$wpdb->useronline`, registered on the `$wpdb` object.
  Every visitor's row is deleted and rewritten on each request;
  `WP_UserOnline_Recorder::record()` does the delete-then-insert in one
  statement that also purges timed-out rows.
* `wp_useronline_options` (from `useronline`) and `wp_useronline_version`, which
  holds the `plugin` and `db` upgrade markers and nothing else.
* `wp_useronline_most` (from `useronline_most`) — the highest ever count.
  **Migrated by rename, never rebuilt**: there is nowhere else to recover it
  from. No longer autoloaded.
* It contributes a section to **WP-Stats**, a separate plugin, by answering the
  `wp_stats_sections` filter.

**Never put an upgrade marker back inside the settings array.** 3.0.0 did, and
every save had to manually rescue it from the stored value — fourteen lines of
plumbing — because a sanitize callback is a function from what the form posted
to what gets stored, and the settings form never posts a marker. Worse, the
marker could not be saved once the settings screen had been loaded, so the
sanitise step and the table check re-ran on every request.

## Version

**The major skipped a number.** The earlier 3.0.0 shipped a changelog
entry promising "Template tags, the `[page_useronline]` shortcode and all four
filters are unchanged", and 4.0.0 renames all four filters plus
`USERONLINE_TRUST_PROXY` — a promise a patch number cannot break.

4.0.1 is the patch on top of it: the address lookup goes to ipinfo.io rather
than to a whois service that answers "Malformed Domain or IP" for every IPv6
visitor, and `wp_useronline_ip_lookup_url` lets a site pick its own. **Adding a
filter is a patch; renaming one is not** — the new name is an addition beside
the six, and none of them moved.

## Traps

* **A page the public cannot see is recorded without its title or address.**
  `is_private_location()` decides while recording, as the visitor on the page,
  because `url_to_postid()` queries as the current user: asked later by whoever
  reads the listing, a private post would not resolve and would be shown. The
  cost is that the admin screen cannot say where such a member is.
* **A timeout of zero would purge every row on the next request**, so
  `sanitize()` replaces it with the default rather than storing it.
* **Capabilities are filtered per context, and one of them was a real
  multisite bug.** `wp_useronline_capability` takes a context —
  `useronline`, `settings`, `templates`, `details`. The visitor-detail gate was a
  hardcoded `edit_users` outside the filter; under multisite core's
  `map_meta_cap()` adds `manage_network_users` to that, so a site administrator
  could not see the visitors to their own site and no site could correct it. Now
  `capability( 'details' )` (commit `23bcac1`).
* **Three flat tabs, never nested.** A Settings tab containing its own
  Settings/Templates strip is worse than the sprawl either was meant to fix. And
  because the tabs are gated differently, the *page* takes the lower capability
  and **each tab checks its own** — skip the second half and filtering the report
  down to `list_users` silently opens the settings form to that role.
* **`[page_useronline]` escapes at the source.** The admin screen, the AJAX
  endpoint and the shortcode each used to decide escaping separately, and the
  shortcode registration passed `users_online_page` directly and got the markup
  raw — a stored XSS the e2e sweep found. Three call sites each deciding is the
  defect; a fourth wrapper would be a fourth place to forget (commit `e49b290`).
* **`users_online_page()` encodes every square bracket in what it returns.**
  WordPress runs `do_shortcode()` over a dynamic block's output after
  `do_blocks()`, and `esc_html()` keeps brackets, so a guest's page title of
  `[gallery ...]`, posted anonymously to the AJAX or REST heartbeat, ran for
  everyone viewing the block. Encode on the way out, not on the way in: a
  stored `&#91;` would be double-escaped into visible text.
* **Hooks are registered unconditionally and the setting is read inside the
  callback.** `add_hooks()` runs on `plugins_loaded`, before `after_setup_theme`;
  reading a setting there merges the defaults, which carry `__()` strings, and
  core's `_load_textdomain_just_in_time()` complains about a translation
  requested that early.
* **`USERONLINE_TRUST_PROXY` became `WP_USERONLINE_TRUST_PROXY`.** Left unrenamed
  in `wp-config.php` the plugin stops trusting the proxy and every visitor
  reports the same IP.
* All four public filters were renamed with **no shims**. They fail silently:
  nothing errors, the plugin just stops asking the site's code what it thinks.
* **Three of the four refresh modes answer with content; `details` answers with
  its own container.** `users_online_page()` bakes `#useronline-details` into
  what it returns and the `wp_useronline_page` filter is applied to the whole
  element, because `[page_useronline]` has no theme markup to sit inside. So the
  script replaces that element rather than filling it (`WRAPPED_MODES` in
  `js/wp-useronline.js`), and it re-reads the element on every poll, since the
  one it replaced is no longer in the page. Filling it is what nested a second
  `#useronline-details` inside the first on every timeout.
* `useronline.js` → `js/wp-useronline.js`, `useronlineL10n` → `wpUserOnlineL10n`,
  AJAX action `useronline` → `wp_useronline`. The element ids
  (`useronline-count`, `useronline-browsing-site`, `useronline-browsing-page`,
  `useronline-details`) are **unchanged** — themes style them.
* `WP_UserOnline_Install` holds both install and uninstall side by side so the
  two cannot drift, and so the suite can drive either directly.
  `uninstall.php` is four lines calling into it.

## WP-Stats coupling

`stats_display` was an unprefixed row that WP-Stats and several companion
plugins all wrote into; none of them owned it. `migrate_stats_display()` reads
it honouring both in-the-wild array shapes and defaults to **on** when the row
is absent — absent means "a sibling migrated it away first", never "the site
opted out". Reading absence as an opt-out would make this plugin's block vanish
from the stats page of any site that updated a sibling first, silently.

The migration deletes the shared row once it has folded it in. **Uninstall must
not**, because a sibling that has not upgraded is still reading it — which is
why the row is deliberately absent from `all_option_names()`.

## Checks

`bin/test.sh` runs PHPUnit, `bin/test-multisite.sh` the network pass, `bin/test-e2e.sh`
the Playwright suite and `composer analyse` PHPStan at level 8. CI runs them all. A
failure is never cleared by regenerating `phpstan-baseline.neon`.

## More detail

Each file below loads by itself when Claude Code opens a file it covers. Anyone else
should read the matching one before changing that part.

| Working on | Read |
|---|---|
| Tests, PHPStan, the upgrade routine, option rows | `.claude/rules/testing.md` |
| The block, `wp useronline`, `useronline/v1` | `.claude/rules/blocks-cli-rest.md` |
