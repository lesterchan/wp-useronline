# WP-UserOnline
Contributors: GamerZ  
Donate link: https://lesterchan.net/site/donation/  
Tags: useronline, usersonline, wp-useronline, online, widget  
Requires at least: 6.8  
Tested up to: 7.2  
Stable tag: 4.0.5  
Requires PHP: 8.2  
License: GPLv2 or later  
License URI: https://www.gnu.org/licenses/gpl-2.0.html

Enables you to display how many users are online on your WordPress site, with detailed statistics.

## Description

WP-UserOnline shows how many people are on your site right now, and where they are. Members are named, guests and search bots are counted, and the whole thing refreshes itself in the background without a page reload.

### Features

* A counter, a "who is browsing this page" line and a "who is browsing the site" line, each usable on its own.
* A full users online page, listing every visitor with the page they are on, where they came from and when they arrived.
* A sidebar widget offering any of those five combinations.
* Every string is a template you can edit, so the wording is yours rather than the plugin's.
* Around three hundred search bots recognised by user agent, and a filter for adding your own.
* One admin screen with three tabs — who is online now, the settings, the templates — plus a line in the Dashboard's At a Glance panel.
* A section on the WP-Stats page when that plugin is installed.

### Donations
I spent most of my free time creating, updating, maintaining and supporting these plugins, if you really love my plugins and could spare me a couple of bucks, I will really appreciate it. If not feel free to use it without any obligations.

## Installation

1. Install and activate the plugin. Counting starts immediately.
1. Show it where you want it: add the **UserOnline** widget to a sidebar, add the block, put `[page_useronline]` on a page, or call the template tags from your theme.
1. Go to `WP-Admin -> WP-UserOnline` for the timeout, the naming and the rest of the options.

## Usage

The simplest way is the widget. Go to `WP-Admin -> Appearance -> Widgets`, add the **UserOnline** widget to a sidebar, and pick which of the five statistics types it should show.

A classic theme can call the template tags directly instead, anywhere in `sidebar.php`, `header.php` or a template part:

```php
<?php if ( function_exists( 'users_online' ) ) : ?>
	<p>Users online: <span id="useronline-count"><?php users_online(); ?></span></p>
<?php endif; ?>
```

The element ids matter: `useronline-count`, `useronline-browsing-site`, `useronline-browsing-page` and `useronline-details` are what the refresh script looks for. A figure printed outside one of them is correct when the page loads and then stays where it is.

To give visitors a page of their own listing everyone online, create a page and put the shortcode in it:

```
[page_useronline]
```

Everything the plugin has is at **WP-Admin -> WP-UserOnline**, on three tabs: **Users Online** for who is here right now, **Settings**, and **Templates** for the wording of everything the plugin prints.

### Showing Users Online In A Block

One block is available in the editor, under **Widgets**:

* **Users Online** — everyone on the site right now, grouped into members, guests and bots, with the page each of them is reading and the most-ever-online record underneath. The same listing `[page_useronline]` produces.

It renders on the server, so the preview in the editor is the real listing rather than an approximation, and the page updates itself while a visitor is reading it exactly as the shortcode's does. Only one goes in a post: the listing carries its own `useronline-details` element and the refresh script finds it by that name.

**Rendering it records nobody.** Previewing the block in the editor does not add you to the figures you are previewing, however many times the preview refreshes — visitors are recorded when a page is loaded, not when the listing is drawn.

**The shortcode still works and is not going anywhere.** `[page_useronline]` behaves exactly as it always has, and a page already containing it needs no change. The block calls the same code the shortcode calls, so the two render identically — use whichever suits the page.

### WP-CLI
```
wp useronline list
wp useronline list --format=count
wp useronline count
```

The command reads and never writes. The table maintains itself — every visit purges rows that have timed out — and the admin screen offers no destructive action, so neither does the command.

### REST API
```
GET  /wp-json/useronline/v1/count
POST /wp-json/useronline/v1/visit
```

`count` reports how many are online now, the record and its date, and records nobody — so a monitoring script polling it does not appear in the figure it is reading. `visit` is the heartbeat: it records the caller and answers with one of the four views, given a `mode` of `count`, `browsing-site`, `browsing-page` or `details`, plus the `page_url` they are on.

**Neither route takes a nonce, and that is deliberate.** A nonce cannot authenticate a logged-out visitor: anonymous nonces come from one session every such caller shares, so requiring one would prove nothing while breaking every visitor who is not signed in. A `page_url` that does not resolve to this site is ignored, and a heartbeat writes nothing but the caller's own row.

**These routes are an addition.** The `admin-ajax.php` `wp_useronline` action is unchanged and still supported.

## Frequently Asked Questions

### Creating A UserOnline Page
1. Go to `WP-Admin -> Pages -> Add New`
1. Type any title you like in the post's title area
1. If you ARE using nice permalinks, after typing the title, WordPress will generate the permalink to the page. You will see an 'Edit' link just beside the permalink.
1. Click 'Edit' and type in `useronline` in the text field and click 'Save'.
1. Type `[page_useronline]` in the post's content area
1. Click 'Publish'

If you ARE NOT using nice permalinks, you need to go to `WP-Admin -> WP-UserOnline -> Settings` (the Settings tab) and under 'UserOnline URL', you need to fill in the URL to the UserOnline Page you created above.

### To Display Most Number Of Users Online
* Use:
```php
<?php if ( function_exists( 'get_most_users_online' ) ) : ?>
	<p>Most Users Ever Online Is <?php echo get_most_users_online(); ?> On <?php echo get_most_users_online_date(); ?></p>
<?php endif; ?>
```

### To Display Users Browsing Site
* Use:
```php
<?php if ( function_exists( 'get_users_browsing_site' ) ) : ?>
	<div id="useronline-browsing-site"><?php echo get_users_browsing_site(); ?></div>
<?php endif; ?>
```

### To Display Users Browsing A Page
* Use:
```php
<?php if ( function_exists( 'get_users_browsing_page' ) ) : ?>
	<div id="useronline-browsing-page"><?php echo get_users_browsing_page(); ?></div>
<?php endif; ?>
```

### Every visitor shows the same IP address

Your site is behind a reverse proxy or CDN — Cloudflare, a load balancer, nginx in
front of Apache — so the address PHP sees is the proxy's, not the visitor's.

The real address is in the `X-Forwarded-For` header, but WP-UserOnline ignores that
header by default: any client can send it with any value, so trusting it blindly lets
a visitor forge their address. Opt in only if a proxy you control actually sets it, by
adding this to `wp-config.php` above the `/* That's all, stop editing! */` line:

```php
define( 'WP_USERONLINE_TRUST_PROXY', true );
```

If you need to decide at runtime — say, only trust it for requests arriving from your
load balancer — use the filter instead:

```php
add_filter( 'wp_useronline_trust_proxy', function () {
	return isset( $_SERVER['REMOTE_ADDR'] ) && '10.0.0.1' === $_SERVER['REMOTE_ADDR'];
} );
```

With neither set, the plugin records `REMOTE_ADDR` — correct on a plain host, and the
proxy's address behind one.

Both the constant and the filter were renamed in 4.0.0, from `USERONLINE_TRUST_PROXY`
and `useronline_trust_proxy`. The old names do nothing at all now, so if your site was
already opted in, rename them or every visitor will start showing the proxy's address.

### Who can see the users online screen?

Anyone with `manage_options`, which in practice means administrators. Before 4.0.0 the
screen was open to anyone who could `list_users`, which on many sites included editors.
To put it back that way, filter the capability — the context tells the Users Online tab
from the other two, and each tab checks its own, so this does not open the settings at
the same time:

```php
add_filter( 'wp_useronline_capability', function ( $capability, $context ) {
	return 'useronline' === $context ? 'list_users' : $capability;
}, 10, 2 );
```

### Can I change where an IP address links to?

Yes. Each address in the detailed listing links to a lookup at
[ipinfo.io](https://ipinfo.io/), which answers for IPv4 and IPv6 alike. Before 4.0.1 it
went to a service that could not read an IPv6 address at all. To send it somewhere else,
filter the URL — the address arrives raw as the second argument, so encode it however
the service you pick wants it:

```php
add_filter( 'wp_useronline_ip_lookup_url', function ( $url, $ip ) {
	return 'https://who.is/whois-ip/ip-address/' . rawurlencode( $ip );
}, 10, 2 );
```

Return an empty string to drop the link entirely and show the address as plain text,
which is what to do if you would rather not hand a visitor's address to a third party:

```php
add_filter( 'wp_useronline_ip_lookup_url', '__return_empty_string' );
```

### Can I change the list of search bots?

Yes. `wp_useronline_bots` filters the whole list, whose keys are the names shown in the
users online list and whose values are the case-insensitive fragment looked for in the
user agent:

```php
add_filter( 'wp_useronline_bots', function ( $bots ) {
	$bots['My Crawler'] = 'mycrawler';

	return $bots;
} );
```

### My own code renders the counters and they never refresh

The refresh script loads only when something on the page has already rendered a counter
or a listing, and it is enqueued from `wp_footer` — the one pass. Markup fetched over
`admin-ajax.php` or the REST API into a page that shows none of its own reaches neither:
the fetch has no footer to enqueue into, and the page rendered nothing to ask. The
numbers then sit at whatever they were when the markup was built.

Say so from the page that will hold them:

```php
add_filter( 'wp_useronline_needs_scripts', '__return_true' );
```

Code that runs during the page itself can call `WP_UserOnline_Template::request_scripts()`
instead, which is the same request every built-in render path makes.

### The plugin will not activate

WP-UserOnline 4.0 and later requires WordPress 6.8 and PHP 8.2. WordPress checks both and
refuses to activate the plugin on anything older, telling you which one is short.

To see what your host is running, look at `Tools -> Site Health -> Info -> Server`, or
install [WP-ServerInfo](https://wordpress.org/plugins/wp-serverinfo/).

If you cannot upgrade, WP-UserOnline 3.0.0 is the last release supporting WordPress 6.0
and PHP 7.4.

## Screenshots

1. WP-UserOnline, who is on the site now, split into members, guests and bots
2. The Settings tab: the timeout, what is counted, and how a visitor is named
3. The Templates tab, holding the wording of every line the plugin prints
4. The users-online page a visitor sees, from the shortcode

## Changelog
### 4.0.5
* FIXED: `wp useronline list` answered "Nobody is online." in every `--format` when there was nothing to list, so a script asking for JSON or a count got a sentence. JSON is now `[]`, a count is `0`, and CSV is its header row. The table still says it in words. Props trailwww-cell

### 4.0.4
* FIXED: Security. The users online page, which anyone can read, showed the title and address of the page each member was on, including a draft an editor was previewing and a private post. A page the public cannot see is now recorded without its title or address, and so is a referral from one. The member is still counted as online.
* NOTE: The Users Online admin screen no longer shows where a member is when that page is a preview or a private post either, because the location is not recorded at all.

### 4.0.3
* FIXED: A visitor who was not logged in could run any shortcode on a page holding the Users Online block, by sending it as the title of the page they were viewing. WordPress runs shortcodes over a block's output, and the title was escaped in a way that kept the square brackets. Brackets in the users online page are now encoded, so a title shows as the visitor sent it and nothing in it runs. Props khanhdlq for reporting it through Patchstack

### 4.0.2
* NEW: A `wp_useronline_needs_scripts` filter, for code that renders the counters where WP-UserOnline cannot see it coming. The refresh script loads only when something on the page has rendered a counter or a listing, and it is enqueued from `wp_footer` — the one pass. Markup fetched over `admin-ajax.php` or the REST API into a page that shows none of its own reaches neither, so its numbers never refreshed. Returning true from the filter is how such a page asks for the script.

* CHANGED: `WP_UserOnline_Template::needs_script()` and `request_script()` are now `needs_scripts()` and `request_scripts()`, plural, matching every other name the plugin uses for its front end assets. Neither was ever documented, but they are public, so a theme or plugin calling one by name needs the `s`.

### 4.0.1
* NEW: A Settings link on the plugin's row of the Plugins screen, opening the Users Online screen's Settings tab.
* FIXED: The address of a visitor arriving over IPv6 linked to a lookup that cannot read one. Every such visitor's link answered "Malformed Domain or IP", which is most of the detailed listing on a site whose host has IPv6 switched on. The lookups now go to ipinfo.io, which answers for IPv4 and IPv6 alike
* NEW: `wp_useronline_ip_lookup_url` filters where an address is looked up, so a site can send it somewhere else — or return an empty string and keep the address as plain text with no link at all. See the FAQ
* FIXED: Every page view read the whole table twice — dropping the visitor's previous row and counting what their address holds both filter on columns the table's only key does not start with. Keys on `user_ip` and `user_id` cover both now, and an existing install gains them on upgrade, so the per-request bookkeeping stops scanning the table as a busy site's list grows

### 4.0.0
* FIXED: A recorded location could be a protocol-relative URL, which is an absolute one wearing a path's clothes. `https://example.com//evil.com/` parses with this site's host, passed the host check, was stored as `//evil.com/`, and came out of `esc_url()` untouched — so the public listing carried a link to somebody else's site. Leading slashes now collapse to one, on the submitted URL and on `REQUEST_URI` alike
* FIXED: The listing withheld the location of a visitor who was in the dashboard, but published their *referrer* from inside the same branch without ever looking at it. Anyone who clicked a front-end link from an admin screen therefore published the whole admin URL — screen, post ID and `_wpnonce` — to anonymous readers, because a same-origin navigation carries the full URL under WordPress's referrer policy. The referrer is now tested in its own right, and both tests compare against the site's own admin path rather than the literal string `wp-admin`, which never matched on a site that had moved it
* FIXED: A single address could fill the table and permanently inflate "most users ever online" — a figure with no reset anywhere — by varying its user agent on each request, which defeated the de-duplication and left one row per second standing for the whole timeout. At most twenty rows per address are kept now; `wp_useronline_max_per_address` raises the ceiling, or zero removes it
* FIXED: The refresh endpoint authenticates by cookie, so a cross-site form post ran it as whoever was signed in and replaced their row with a page and title of the attacker's choosing, published under their name. A signed-in caller now needs a nonce; a logged-out one still does not, because an anonymous nonce is shared by every anonymous visitor and proves nothing
* NEW: A `wp useronline` WP-CLI command — `list` and `count`. It reads and never writes.
* NEW: A `useronline/v1` REST API for reading the counts and for the visitor heartbeat. The `admin-ajax.php` `wp_useronline` action is unchanged and still supported.
* NEW: A **Users Online** block, under Widgets in the editor, showing the same listing as `[page_useronline]`. The shortcode is unchanged and still supported; the block is an addition beside it, calls the same code, and records nobody when it renders.
* BREAKING: Requires WordPress 6.8 and PHP 8.2.
* BREAKING: Every filter the plugin fires is renamed and the old names are dropped, with no deprecation shims: `useronline_bots`, `useronline_buckets`, `useronline_custom_template`, `useronline_page`, `useronline_display_user` and `useronline_trust_proxy` all become `wp_useronline_*`. This voids the promise made in the 3.0.0 changelog that the filters were unchanged, and is why this release is 4.0.0 rather than 3.0.1.
* BREAKING: `USERONLINE_TRUST_PROXY` is now `WP_USERONLINE_TRUST_PROXY`. A site still defining the old name silently stops trusting its proxy and starts recording the proxy's address for every visitor. See the FAQ.
* BREAKING: The plugin has one screen, at `admin.php?page=wp-useronline` under a top-level WP-UserOnline menu, with three tabs: Users Online, Settings and Templates. The report used to be under Dashboard and the settings under Settings.
* BREAKING: Every tab now requires `manage_options`. The users online listing previously needed only `list_users`. The new `wp_useronline_capability` filter puts it back, for that tab alone.
* BREAKING: The option rows are renamed. `useronline` becomes `wp_useronline_options` and `useronline_most` becomes `wp_useronline_most`, which is no longer autoloaded. Your settings are migrated automatically on the first load after the update.
* BREAKING: The shared, unprefixed `stats_display` option row is no longer read. WP-Stats integration is now a setting of this plugin's own, and WP-Stats asks each plugin for its section through the `wp_stats_sections` filter rather than reading anybody's options. Update all seven WP-Stats-aware plugins together; see the Upgrade Notice.
* BREAKING: Every class is renamed to `WP_UserOnline_*`. `UserOnline`, `UserOnline_Template`, `UserOnline_Options` and the rest no longer exist under those names.
* BREAKING: The refresh script is at `js/wp-useronline.js` rather than `useronline.js`, its localised object is `wpUserOnlineL10n` rather than `useronlineL10n`, and the admin-ajax action it posts is `wp_useronline` rather than `useronline`.
* NEW: The upgrade markers live in their own `wp_useronline_version` option row, holding exactly `plugin` and `db`, and are written together in one update at the end of the upgrade.
* NEW: WP-Stats integration is a setting of the plugin's own, on the Settings tab under WP-Stats, instead of a checkbox added to the WP-Stats options page.
* NEW: `wp_useronline_capability` filters the capability each tab requires, with a context saying which one is asking. The page itself is registered under the report's capability and every tab checks its own, so widening the listing cannot hand over the settings form.
* NEW: The templates are on a Templates tab of their own rather than below the settings. Both tabs post one setting into one option row, and the sanitiser merges what a tab submitted over what is stored, so saving one cannot blank the other.
* NEW: The Restore Defaults behaviour is a proper enqueued script, `js/wp-useronline-admin.js`, rather than markup printed inside the page.
* NEW: The JavaScript is covered by vitest and jsdom, and the PHP suite runs on the network as well as on a single site.
* CHANGED: `WP_UserOnline_Install` owns the table, the migration and the markers, so install and uninstall sit beside each other and neither can drift.
* FIXED: The upgrade markers no longer live inside the settings array. They were kept under a reserved `versions` key that the settings form never posted, so every save had to rescue them from the stored value by hand — which is the arrangement behind the 3.0.0 bug where the marker could not be saved at all once the settings screen had been loaded. They have a row of their own now, and the settings sanitiser has no business with them.
* FIXED: The settings screen no longer emits an inline `style` attribute or an inline `<script>` block.
* FIXED: The WP-Stats checkbox posts an explicit off. An unticked box posts nothing at all, and the sanitiser keeps whatever a tab did not submit, so without it the section could be switched on and never off again.
* FIXED: The periodic refresh no longer nests the `useronline-details` container inside itself. The detailed report is answered as a whole container, and the refresh wrote that answer inside the container it was already in — so a page left open gained another copy of the same element id every timeout, growing a level deeper each time. Nothing errored and the figures kept updating, but the markup was invalid and any theme CSS or JavaScript keyed to `#useronline-details` was looking at a different element after the first refresh. The refresh replaces that container now instead of filling it.
* NOTE: The template tags, the `[page_useronline]` shortcode and the `useronline-count`, `useronline-browsing-site`, `useronline-browsing-page` and `useronline-details` element ids are unchanged. Everything else that was public has moved; see the Upgrade Notice.
* NOTE: The "on", "url" and "referral" labels in the detailed listing carry translator context now, because a single word out of context is not enough to translate from. Those three msgids changed, so existing translations of them fall back to English until they are retranslated

## Upgrade Notice

### 4.0.4

Security fix: the public users online page showed the titles of drafts being previewed and of private posts.

### 4.0.0

Requires WordPress 6.8 and PHP 8.2.

**Every filter is renamed, with no deprecation shims.** Code hooking an old name stops running, silently:

* `useronline_bots` is now `wp_useronline_bots`
* `useronline_buckets` is now `wp_useronline_buckets`
* `useronline_custom_template` is now `wp_useronline_custom_template`
* `useronline_page` is now `wp_useronline_page`
* `useronline_display_user` is now `wp_useronline_display_user`
* `useronline_trust_proxy` is now `wp_useronline_trust_proxy`

**`USERONLINE_TRUST_PROXY` is now `WP_USERONLINE_TRUST_PROXY`.** Left unrenamed in `wp-config.php`, the plugin stops trusting the proxy and every visitor reports the same IP address. See the FAQ.

**One screen, three tabs, under a WP-UserOnline menu of its own.** `index.php?page=useronline` and `options-general.php?page=useronline-settings` are both gone. Everything is at `admin.php?page=wp-useronline`, which opens on Users Online; the settings are at `&tab=settings` and the templates at `&tab=templates`. Bookmarks and any code linking to the old addresses need updating.

**Every tab now requires `manage_options`.** Users Online previously needed only `list_users`, which included editors on many sites. To restore that:

```php
add_filter( 'wp_useronline_capability', function ( $capability, $context ) {
	return 'useronline' === $context ? 'list_users' : $capability;
}, 10, 2 );
```

**Settings migrate on the first admin page load.** `useronline` becomes `wp_useronline_options`, `useronline_most` becomes `wp_useronline_most`, and the two upgrade markers move into `wp_useronline_version`. Code reading the old rows directly will find them gone. `wp_useronline_most` is no longer autoloaded.

**Update all seven WP-Stats plugins together.** WP-Stats, WP-UserOnline, WP-Polls, WP-PostRatings, WP-EMail, WP-PostViews and WP-DownloadManager shared one unprefixed `stats_display` row. Each now keeps its own copy and deletes the shared row once it has read it, so whichever you update first takes it from the rest. A missing row means "show", so a block you had switched off may reappear — switch it off again under **WP-UserOnline -> Settings -> WP-Stats**, on the Settings tab.

**Classes are renamed to `WP_UserOnline_*`**: `UserOnline` is `WP_UserOnline`, `UserOnline_Template` is `WP_UserOnline_Template`, and so on. The template tags — `users_online()`, `get_users_online()`, `get_users_browsing_site()`, `get_most_users_online()` and the rest — the `[page_useronline]` shortcode, and the `useronline-count`, `useronline-browsing-site`, `useronline-browsing-page` and `useronline-details` element ids are unchanged.

**Custom JavaScript.** `useronline.js` is now `js/wp-useronline.js`, its localised object is `wpUserOnlineL10n` rather than `useronlineL10n`, and the admin-ajax action is `wp_useronline` rather than `useronline`.
