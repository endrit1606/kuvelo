# Kuvelo – Country-Targeted Coupon Popup

A lightweight WordPress plugin that shows an image popup (for example *"You earned a coupon code"*) **once per visitor**, with **country targeting by IP**. It also works on static `.html` pages through a one-line embed snippet.

The popup script is loaded lazily: only a small inline loader runs while the page loads, and the script itself is downloaded after the page's `load` event plus a short quiet period.

- **Author:** Endrit Zejneli
- **License:** [GPL-2.0-or-later](LICENSE)
- **Requires:** WordPress 6.2+, PHP 7.4+

## Features

- ON/OFF switch – while ON, every new visitor sees the popup once (or again after X days).
- Once per browser **and** (optionally) once per IP address – the same connection does not see it again in another browser, in incognito or after clearing cookies.
- Include-only or exclude countries by visitor IP.
- The image/coupon is sent by the server **only after** the country check, so excluded visitors never receive it, not even in the page source.
- Responsive (phones, tablets, desktops, iPhone safe areas, rotation).
- Rendered in a Shadow DOM, so the theme's CSS cannot break it.
- Works with page caching plugins and CDNs.
- Embed snippet for static pages (Settings → Kuvelo).

## Loading behaviour

- A small inline loader (under 1 KB) waits for the page `load` event plus 3 seconds (adjustable with `kuvelo_quiet_ms`), then fetches the popup script (about 6 KB gzipped).
- Visitors who already saw the popup do not download the script.
- Search-engine, social-preview and SEO crawlers don't get the popup; everyone else, including page-speed testing tools, is treated as a normal visitor.

## Security & privacy

- Settings only for administrators, nonces on every action, strict sanitizing and escaping.
- Proxy/Cloudflare headers are trusted only when the request really comes from Cloudflare or a configured proxy.
- The public REST endpoint only answers your own domain (plus domains you allow), is rate limited per IP and never cached.
- No raw IPs are stored – salted hashes only, cleaned daily.

### External services

When the country is not available from Cloudflare, your web server or the `kuvelo_pre_country` filter, the plugin asks an IP geolocation service **from your server**, sending only the visitor's IP address. Results are cached for 7 days. Services, in order: IPinfo Lite (only with your own token), ipapi.co, FreeIPAPI. See `readme.txt` → *External services* for details and links to their terms and privacy policies.

## Installation

1. Download the latest release ZIP (or clone this repository into `wp-content/plugins/kuvelo`).
2. Activate **Kuvelo** in WordPress → Plugins.
3. Open **Settings → Kuvelo**, choose the image and countries, and switch it ON.

## Developer filters

| Filter | Purpose |
| --- | --- |
| `kuvelo_pre_country( null, $ip )` | Return a 2-letter code to use your own GeoIP source |
| `kuvelo_geo_providers` | Add, remove or reorder geolocation services |
| `kuvelo_cloudflare_ranges` | Override the trusted Cloudflare IP ranges |
| `kuvelo_allowed_origins` | Extra origins allowed to call the REST API |
| `kuvelo_load_on_page` | Decide per page whether the loader is printed |
| `kuvelo_is_bot` | Custom bot detection |
| `kuvelo_quiet_ms` | Delay after `load` before fetching the script (default 3000) |

## Contributing

Issues and pull requests are welcome. Please follow the [WordPress Coding Standards](https://developer.wordpress.org/coding-standards/wordpress-coding-standards/php/).

## License

Copyright (C) 2026 Endrit Zejneli

This program is free software; you can redistribute it and/or modify it under the terms of the GNU General Public License as published by the Free Software Foundation; either version 2 of the License, or (at your option) any later version. See [LICENSE](LICENSE).
