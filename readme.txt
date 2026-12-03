=== XeraF7 SEO Tools ===
Contributors: xeraf7
Tags: 404, 410, seo, security headers, 404 page
Requires at least: 6.2
Tested up to: 7.1
Requires PHP: 7.4
Stable tag: 1.0.6
License: GPLv2 or later
License URI: https://www.gnu.org/licenses/gpl-2.0.html

A custom 404 page, a plain 410 Gone manager and a privacy-friendly 404 monitor, plus optional HTTP security headers.

== Description ==

XeraF7 SEO Tools is a small toolbox for handling pages that no longer exist.

**404 page**

* Design your own 404 page with a headline, a message and an accent colour taken from your active theme.
* The page is empty by default. Optionally add links to pages you pick, your newest posts, a homepage link, a search box and "did you mean" suggestions.
* It always returns a real 404 status code, never a "soft 404".
* A live preview updates while you type. A button opens the real page at `/404` in a new tab.

**410 Gone manager**

* Mark URLs as permanently gone (HTTP 410): add them one by one, with a regular expression, or in bulk from a CSV file. Export your rules at any time.
* Optionally set the URL of deleted posts, pages, categories and tags to 410 automatically.
* A 410 response is a tiny plain-text body (`410 - Gone`) with `X-Robots-Tag: noindex, follow`. No page is designed or generated for it.
* Regex rules are checked for patterns that could slow your server down. System paths such as `/wp-admin` and the homepage can never be set to 410.

**404 monitor**

* See which missing URLs are requested, how often, and from which referrer host.
* Turn a broken URL into a 410 with one click.
* A small chart shows the last 14 days.

**Security headers (optional, all off by default)**

HSTS, X-Frame-Options, X-Content-Type-Options, Referrer-Policy, Permissions-Policy, X-XSS-Protection and two Content-Security-Policy presets. Switch on only what you have tested on your site.

**Other**

* A light and a dark admin theme.
* No tracking, no ads, no upsells, no external requests.

== Privacy ==

The 404 monitor stores, per missing URL: the path (without the query string), a hit counter, first and last seen time, and the hostname of the referring site (for example `example.com`). It does **not** store IP addresses, user agents, cookies, user names or full referrer URLs. At most 5,000 URLs are kept, and entries are deleted after the number of days you choose (30 by default). You can turn logging off in Settings.

The plugin does not send any data to external servers.

== External services ==

XeraF7 SEO Tools does not call any external service on its own. The "Security Headers" screen contains an optional link to the third-party website securityheaders.com. The link only opens if you click it, and your site's address is then sent to that website by your browser so it can grade your headers. See the privacy policy of securityheaders.com at https://securityheaders.com/ before using it.

== Installation ==

1. Upload the `xeraf7-seo-tools` folder to `/wp-content/plugins/`, or install the plugin from the Plugins screen.
2. Activate the plugin.
3. Open **XeraF7 SEO Tools** in the admin menu.

== Frequently Asked Questions ==

= Why is my 404 page empty? =

It is empty on purpose. Open **404 Page** and tick the pages, posts, search box or suggestions you want to show.

= Can I customise the 410 page? =

No. A 410 response is intentionally a plain-text message that costs almost no bandwidth. Only the 404 page can be styled.

= Does a caching plugin affect 410 or 404? =

Yes, it can. If a URL was already cached as a normal page or as a 404, purge your cache after adding it to the 410 Manager.

= Which headers should I turn on? =

Start with X-Content-Type-Options, X-Frame-Options and Referrer-Policy. Test your site after enabling HSTS (the preset includes `preload`) or the strict Content-Security-Policy, because they can break sites that rely on inline scripts or mixed content.

= How are trailing slashes and capital letters handled? =

URLs are compared case-insensitively and with or without a trailing slash. Query strings are ignored.

= Does the plugin delete its data when removed? =

Only if you tick "Remove all data on uninstall" in Settings.

== Screenshots ==

1. Dashboard: 404 and 410 counts, a 14-day chart and the most requested missing URLs.
2. The 404 page editor with a live preview.
3. The 410 Gone manager: add URLs or a regex, import and export CSV.
4. Optional HTTP security headers, all off by default.

== Changelog ==

= 1.0.6 =
* Plugin renamed to XeraF7 SEO Tools (slug xeraf7-seo-tools).

= 1.0.5 =
* Code-quality fixes reported by Plugin Check (no behaviour change).

= 1.0.4 =
* 404 page: recent posts and chosen pages are shown in separate boxes; the footer site name can link to the homepage.
* Admin: the light/dark choice is remembered per user, so pages no longer flash the wrong theme.

= 1.0.3 =
* Database queries use prepared identifiers; stricter handling of input.
* Admin and 404 page styles are loaded through the WordPress style API; no inline scripts.

= 1.0.2 =
* 410 Gone returns a plain-text response. Only the 404 page is customisable.

= 1.0.1 =
* The 404 page is empty by default; links, recent posts, search and homepage are opt-in.

= 1.0.0 =
* First release.

=== Upgrade Notice ==

= 1.0.6 =
Requires WordPress 6.2 or newer.
