=== OncePop – Country-Targeted Coupon Popup ===
Contributors: endrit1606
Tags: popup, coupon, geolocation, country, discount
Requires at least: 6.2
Tested up to: 7.2
Requires PHP: 7.4
Stable tag: 1.1.1
License: GPLv2 or later
License URI: https://www.gnu.org/licenses/gpl-2.0.html

Image popup ("You earned a coupon code") shown once per visitor, with country targeting by IP. Works on WordPress and static .html pages.

== Description ==

OncePop shows a single image popup – for example "You earned a coupon code" – to each new visitor once, and only in the countries you choose. It is built to be light: it loads nothing while the page loads and does not affect Google PageSpeed scores.

= Features =

* ON/OFF switch – while ON, every new visitor sees the popup once (or again after X days).
* Once per browser AND (optional, on by default) once per IP address: the same connection does not see it again in another browser, in incognito or after clearing cookies (remembered 30 days, configurable).
* Dark background, X button, Esc key, optional click-outside-to-close.
* Exclude (or include only) countries by visitor IP. Default excluded: North Macedonia, Kosovo, Albania.
* The image/coupon is only sent by the server after the country check, so excluded visitors never receive it, not even in the page source.
* Responsive on phones, tablets and desktops (fits the visible screen, safe areas on iPhone, rotation).
* Rendered in a Shadow DOM, so the theme's CSS cannot break it.
* Works with page caching plugins and CDNs.
* Static pages: Settings → OncePop → copy the one-line snippet before </body>.

= Performance (Google PageSpeed) =

* Nothing is loaded while the page loads. A tiny inline loader (< 1 KB) waits for the page "load" event plus 3 seconds, then fetches the popup script (6 KB gzipped).
* Visitors who already saw the popup download nothing at all (WordPress pages).
* Bots and speed testers (PageSpeed Insights / Lighthouse, GTmetrix, WebPageTest, Googlebot…) never get the popup.
* The image is drawn on a canvas, so it can never become the page's LCP element; the scroll lock changes no page styles, so there is no layout shift (CLS).
* Measured with Lighthouse (mobile): identical score, FCP, LCP, TBT, CLS and Speed Index with the plugin ON and OFF.

= Security =

* Settings only for administrators, nonces on every action, strict input sanitizing and output escaping.
* Proxy/Cloudflare headers are only trusted when the request really comes from Cloudflare or a configured proxy (country cannot be faked with headers).
* The public API only answers your own domain (plus domains you allow), is rate limited per IP and never cached.
* No raw IPs are stored (salted hashes only, in one small indexed table that is cleaned daily). Country lookups are cached 7 days.

= Developer filters =

* `gcp_pre_country( null, $ip )` – return a 2-letter code to use your own GeoIP source.
* `gcp_geo_providers`, `gcp_cloudflare_ranges`, `gcp_allowed_origins`, `gcp_load_on_page`, `gcp_is_bot`, `gcp_quiet_ms` (default 3000).

The source code is developed in the open on GitHub: https://github.com/endrit1606/oncepop

== External services ==

To decide whether a visitor is in a targeted country, the plugin needs the visitor's country. It works it out in this order and stops at the first answer:

1. The `gcp_pre_country` filter, if your site provides one.
2. The `CF-IPCountry` header, only when the request really comes from Cloudflare (no external request is made).
3. A country set by your own web server (mod_geoip or a MaxMind module: `GEOIP_COUNTRY_CODE` / `MM_COUNTRY_CODE`; no external request is made).
4. An IP geolocation service, as listed below.

A lookup is made only when the popup is switched ON (or when an administrator previews it), only for a visitor whose country is not already cached, and only from your server (never from the visitor's browser). The only data sent is the visitor's IP address, as part of the request URL, together with your site's address in the User-Agent header. The answer (a 2-letter country code) is cached for 7 days. Services are tried one after another; the next one is used only if the previous one fails.

* **IPinfo Lite** (ipinfo.io, by IPinfo Inc.) – used only if you enter your own IPinfo token in the settings. Sends the visitor's IP address and your token to `api.ipinfo.io`. [Terms of Service](https://ipinfo.io/terms-of-service), [Privacy Policy](https://ipinfo.io/privacy-policy).
* **Country** (country.is) – a free, open-source IP-to-country API. Sends the visitor's IP address to `api.country.is`. [Website](https://country.is/), [Source code](https://github.com/hakanensari/country).
* **ipapi** (ipapi.co, by Kloudend, Inc.) – sends the visitor's IP address to `ipapi.co`. [Terms of Service](https://ipapi.co/terms/), [Privacy Policy](https://ipapi.co/privacy/).
* **FreeIPAPI** (freeipapi.com) – sends the visitor's IP address to `freeipapi.com`. [Terms of Use](https://freeipapi.com/terms), [Privacy Policy](https://freeipapi.com/privacy).

You can replace or remove these services with the `gcp_geo_providers` filter, or skip them entirely by returning a country code from the `gcp_pre_country` filter (for example from a local GeoIP database or your CDN).

== Installation ==

1. Upload the `oncepop` folder to `/wp-content/plugins/`, or install the plugin from Plugins → Add New.
2. Activate the plugin through the Plugins screen.
3. Go to Settings → OncePop, choose the popup image, the countries and switch the popup ON.
4. Optional: for static .html pages, copy the one-line snippet from the same screen and paste it right before `</body>`.

== Frequently Asked Questions ==

= Will the popup slow down my site? =

No. Nothing is downloaded while the page loads; the popup script is fetched only after the page "load" event plus a quiet period (3 seconds by default), and never for bots or speed-testing tools.

= How do I show the popup to everyone again? =

Use the reset tool on the settings screen. It starts a new campaign, so every visitor sees the popup once more.

= Does the plugin store IP addresses? =

No raw IP addresses are stored. The plugin keeps salted hashes only, in one small table that is cleaned daily.

= Can I use my own GeoIP source? =

Yes. Return a 2-letter country code from the `gcp_pre_country` filter and no external service will be contacted.

== Changelog ==

= 1.1.1 =
* First public release on WordPress.org.
* Database queries now pass the table name through $wpdb->prepare() (%i placeholder).
* Requires WordPress 6.2 or later; tested up to WordPress 7.2.

= 1.1.0 =
* First public release on GitHub.
