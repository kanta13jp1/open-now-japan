=== Open Now Japan ===
Contributors: kanta13jp1
Tags: business-hours, japan, holidays, schema, json-ld
Requires at least: 6.5
Tested up to: 7.1
Requires PHP: 7.4
Stable tag: 0.1.0
License: GPLv2 or later
License URI: https://www.gnu.org/licenses/gpl-2.0.html

Display real-time Open/Closed status with Japanese national holidays, Nth-weekday closures, temporary overrides, and LocalBusiness JSON-LD.

== Description ==

**Open Now Japan** displays an accurate, cache-proof real-time business status badge (`Open Now`, `Last Order Passed`, `On Break`, `Holiday Closure`, `Temporary Closure`, `Closed Today`), weekly hours table, upcoming holiday/closure notice, and Schema.org `LocalBusiness` JSON-LD for Japanese shops, clinics, offices, and restaurants.

**Features:**

* **Japanese National Holidays Built In**: Embeds official Cabinet Office (`syukujitsu.csv`) holiday dates for 2025–2027 (including substitute holidays and Citizen's Holiday) plus statutory calculation for 2028+.
* **Nth-Weekday Closures**: Configure 1st–5th weekday rules (such as 1st and 3rd Wednesdays closed) with simple checkboxes.
* **Split Shifts & Last Order**: Supports two time slots per day (Lunch + Dinner) and shows a distinct warning state between Last Order and closing time.
* **Temporary Closures & Special Overrides**: Multiline override rules for single dates or date ranges (`YYYY-MM-DD..YYYY-MM-DD|closed|Year-end break` or custom hours).
* **Cache-Proof Front-End JS**: Recalculates JST status cleanly in the visitor's browser with zero external network calls or third-party dependencies.
* **Schema.org LocalBusiness JSON-LD**: Outputs `openingHoursSpecification` and 60-day `specialOpeningHoursSpecification` in `<head>` (optional toggle).
* **Gutenberg Block & Shortcode**: Use the **Open Now Japan** block or `[open_now_japan]` shortcode anywhere.

== Installation ==

1. Upload the `open-now-japan` folder to `/wp-content/plugins/` or install the plugin ZIP via **Plugins > Add New > Upload Plugin**.
2. Activate **Open Now Japan** from the **Plugins** screen.
3. Visit **Settings > Open Now Japan** to configure weekly hours, Nth-weekday closures, Japanese holiday behavior, temporary closure rules, and Schema.org JSON-LD.
4. Insert the **Open Now Japan** block or place `[open_now_japan]` in any post or page.

== Frequently Asked Questions ==

= Does this plugin make external HTTP requests to fetch Japanese holidays? =

No. Official Cabinet Office holiday data (2025–2027) and deterministic statutory holiday calculation rules are bundled locally in PHP with zero external API calls.

= Does the status badge remain accurate when using a page cache plugin or CDN? =

Yes. Alongside server-rendered initial HTML, a small configuration payload allows the lightweight vanilla JavaScript (`view.js`) to re-evaluate the configured timezone (`Asia/Tokyo` by default) directly in the browser.

= What priority order does Open Now Japan apply when rules overlap? =

Specific date rules (`Special Closures & Overrides`) take highest priority, followed by Japanese national holidays, Nth-weekday closures, and finally the regular weekly schedule.

== Screenshots ==

1. Front-end Open Now Japan status badge, upcoming closure notice, and weekly business hours table rendered on WordPress.

== Changelog ==

= 0.1.0 =
* Initial release with Japanese national holiday table (2025–2027 + statutory 2028+), Nth-weekday closures, split shifts with Last Order warning state, temporary closure ranges, `[open_now_japan]` shortcode, Gutenberg block, cache-proof client JS, and Schema.org `LocalBusiness` JSON-LD.
