=== Kuvelo – Country-Targeted Coupon Popup ===
Contributors: endrit1606
Tags: popup, coupon, geolocation, country, discount
Requires at least: 6.2
Tested up to: 7.2
Requires PHP: 7.4
Stable tag: 1.2.0
License: GPLv2 or later
License URI: https://www.gnu.org/licenses/gpl-2.0.html

Image popup ("You earned a coupon code") shown once per visitor, with country targeting by IP. Works on WordPress and static .html pages.

== Description ==

Kuvelo shows a single image popup – for example "You earned a coupon code" – to each new visitor once, and only in the countries you choose. The popup script is loaded lazily, after the page itself has finished loading.

= How it works =

1. In Settings → Kuvelo you choose an image (and optionally a link and a coupon code), the countries, and switch the popup ON.
2. On every page a small inline loader (under 1 KB) is printed. After the page's "load" event and a quiet period (3 seconds by default), it downloads the popup script.
3. The script asks your site's REST API whether this visitor should see the popup. Your server works out the visitor's country (see "External services") and checks whether the visitor has already seen it.
4. If the answer is yes, the image is shown in a dark overlay with a close button. The visitor is then remembered in the browser and, optionally, by IP address, so the popup is not shown again.

= Features =

* ON/OFF switch – while ON, every new visitor sees the popup once (or again after X days).
* Once per browser AND (optional, on by default) once per IP address: the same connection does not see it again in another browser, in incognito or after clearing cookies (remembered 30 days, configurable).
* Dark background, X button, Esc key, optional click-outside-to-close.
* Exclude (or include only) countries by visitor IP. Default excluded: North Macedonia, Kosovo, Albania.
* The image/coupon is only sent by the server after the country check, so excluded visitors never receive it, not even in the page source.
* Responsive on phones, tablets and desktops (fits the visible screen, safe areas on iPhone, rotation).
* Rendered in a Shadow DOM, so the theme's CSS cannot break it.
* Works with page caching plugins and CDNs.
* Static pages: Settings → Kuvelo → copy the one-line snippet before </body>.

= Loading behaviour =

* While the page loads, only the small inline loader (under 1 KB) runs. The popup script (about 6 KB gzipped) is downloaded after the page's "load" event plus the quiet period (3 seconds by default, adjustable with the `kuvelo_quiet_ms` filter).
* On WordPress pages, visitors who already saw the popup do not download the popup script at all.
* Search-engine, social-preview and SEO crawlers (user agents containing "bot", "crawl", "spider" or "slurp", and a few named crawlers) do not get the popup. All other visitors, including page-speed testing tools, are treated like normal visitors.
* While the popup is open, scrolling of the page behind it is blocked without changing the page's styles.

= Security =

* Settings only for administrators, nonces on every action, strict input sanitizing and output escaping.
* Proxy/Cloudflare headers are only trusted when the request really comes from Cloudflare or a configured proxy (country cannot be faked with headers).
* The public API only answers your own domain (plus domains you allow), is rate limited per IP and never cached.
* No raw IPs are stored (salted hashes only, in one small indexed table that is cleaned daily). Country lookups are cached 7 days.

= Developer filters =

* `kuvelo_pre_country( null, $ip )` – return a 2-letter code to use your own GeoIP source.
* `kuvelo_geo_providers`, `kuvelo_cloudflare_ranges`, `kuvelo_allowed_origins`, `kuvelo_load_on_page`, `kuvelo_is_bot`, `kuvelo_quiet_ms` (default 3000).

The source code is developed in the open on GitHub: https://github.com/endrit1606/kuvelo

== External services ==

To decide whether a visitor is in a targeted country, the plugin needs the visitor's country. It works it out in this order and stops at the first answer:

1. The `kuvelo_pre_country` filter, if your site provides one.
2. The `CF-IPCountry` header, only when the request really comes from Cloudflare (no external request is made).
3. A country set by your own web server (mod_geoip or a MaxMind module: `GEOIP_COUNTRY_CODE` / `MM_COUNTRY_CODE`; no external request is made).
4. An IP geolocation service, as listed below.

A lookup is made only when the popup is switched ON (or when an administrator previews it), only for a visitor whose country is not already cached, and only from your server (never from the visitor's browser). The only data sent is the visitor's IP address, as part of the request URL, together with your site's address in the User-Agent header. The answer (a 2-letter country code) is cached for 7 days. Services are tried one after another; the next one is used only if the previous one fails.

* **IPinfo Lite** (ipinfo.io, by IPinfo Inc.) – used only if you enter your own IPinfo token in the settings. Sends the visitor's IP address and your token to `api.ipinfo.io`. [Terms of Service](https://ipinfo.io/terms-of-service), [Privacy Policy](https://ipinfo.io/privacy-policy).
* **ipapi** (ipapi.co, by Kloudend, Inc.) – sends the visitor's IP address to `ipapi.co`. [Terms of Service](https://ipapi.co/terms/), [Privacy Policy](https://ipapi.co/privacy/).
* **FreeIPAPI** (freeipapi.com) – sends the visitor's IP address to `free.freeipapi.com`. [Terms of Use](https://freeipapi.com/terms), [Privacy Policy](https://freeipapi.com/privacy).

You can replace or remove these services with the `kuvelo_geo_providers` filter, or skip them entirely by returning a country code from the `kuvelo_pre_country` filter (for example from a local GeoIP database or your CDN).

== Installation ==

1. Upload the `kuvelo` folder to `/wp-content/plugins/`, or install the plugin from Plugins → Add New.
2. Activate the plugin through the Plugins screen.
3. Go to Settings → Kuvelo, choose the popup image, the countries and switch the popup ON.
4. Optional: for static .html pages, copy the one-line snippet from the same screen and paste it right before `</body>`.

== Frequently Asked Questions ==

= When is the popup script loaded? =

Only after the page has finished loading: the inline loader waits for the page's "load" event plus a quiet period (3 seconds by default) and then downloads the popup script. Visitors who already saw the popup do not download it at all.

= How do I show the popup to everyone again? =

Use the reset tool on the settings screen. It starts a new campaign, so every visitor sees the popup once more.

= Does the plugin store IP addresses? =

No raw IP addresses are stored. The plugin keeps salted hashes only, in one small table that is cleaned daily.

= Can I use my own GeoIP source? =

Yes. Return a 2-letter country code from the `kuvelo_pre_country` filter and no external service will be contacted.

== Changelog ==

= 1.2.0 =
* Renamed to Kuvelo. All functions, classes, options, hooks and the database table now use the `kuvelo_` prefix.
* Page-speed testing tools are no longer excluded; only search-engine, social and SEO crawlers are.
* Removed the country.is lookup service; fixed the FreeIPAPI endpoint.
* Clearer description of how the plugin works and when its script is loaded.

= 1.1.1 =
* Database queries now pass the table name through $wpdb->prepare() (%i placeholder).
* Requires WordPress 6.2 or later; tested up to WordPress 7.2.

= 1.1.0 =
* First public release on GitHub.
