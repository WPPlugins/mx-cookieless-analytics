=== MX Cookieless Analytics ===
Contributors: davidmetrixs
Tags: analytics, privacy, gdpr, cookieless, woocommerce
Requires at least: 6.0
Tested up to: 7.1
Requires PHP: 7.4
Stable tag: 1.2.5
License: GPLv2 or later
License URI: https://www.gnu.org/licenses/gpl-2.0.html

Cookieless, privacy-friendly web analytics. EU-hosted, GDPR-friendly, no consent banner needed. Tracking is strictly opt-in.

== Description ==

Cookieless, privacy-friendly web analytics for WordPress. No consent banner, GDPR-friendly, EU-hosted. WooCommerce revenue, AI referrals, GEO audits.

MetriXs (https://metrixs.eu) is simple, privacy-friendly web analytics that sets no cookies and needs no consent banner in the EU. Visitor IPs are never stored; identifiers rotate daily, so MetriXs can't track visitors across days.

This plugin adds the MetriXs tracker to your pages and can verify your site automatically (no DNS records needed), straight from your WordPress admin.

**Tracking is opt-in and off by default.** Activating the plugin loads nothing and sends nothing. The easiest setup: click "Connect with MetriXs" in the plugin settings, create (or open) your account, and the plugin connects and verifies your site automatically. Prefer manual setup? Paste your site API key, click "Connect & verify site", and enable tracking in the settings. You can pause it at any time with one click.

Features:

* Pageviews, visitors, visits, bounce rate, visit duration, pages per visit
* Sources (referrer, UTM, paid-ad click attribution), locations, devices
* AI referrals panel: see visitors arriving from ChatGPT, Perplexity, Gemini, Copilot and other AI assistants
* Visibility audits (Team, Pro, and Agency plans): a GEO-readiness scan (can AI crawlers and assistants read your site?) and a classic SEO scan
* Security tab: an audit of your site's HTTPS, security-header and cookie posture, plus a live blocked-bots feed
* MetriXs MCP server: query your analytics read-only from Claude, ChatGPT, Gemini or Copilot
* Custom conversion funnels (Basic, Team, Pro, and Agency plans): build any funnel from pages and events, sequential, flexible or strict, with per-step drop-off and previous-period comparison
* Custom events, outbound link clicks, file downloads, 404s
* WooCommerce revenue tracking (Revenue, AOV, conversion rate, funnel, top products), fired server-side so redirect-based payment methods such as iDEAL are captured
* Light + dark dashboard, installable as a PWA
* EU-hosted (Germany), data never leaves the EU
* Exclude logged-in users or specific roles from tracking

Full step-by-step documentation: https://docs.metrixs.eu/features/wordpress/

To get started, install the plugin and click "Connect with MetriXs" under Settings → MX Cookieless Analytics, or create a free account at https://app.metrixs.eu first and connect manually with a site API key (Settings → Sites → API keys).

== External service ==

This is the first-party plugin for the MetriXs Analytics service (https://metrixs.eu) and requires a MetriXs account. The plugin communicates with metrixs.eu only, and only after you explicitly enable tracking and connect the site:

* Loads the tracker script (tracker.js) from app.metrixs.eu so pageviews and events are collected by MetriXs
* Sends analytics events for this site to app.metrixs.eu (including server-side WooCommerce order events, if enabled)
* Talks to the MetriXs API (app.metrixs.eu/api/…) with the site API key you provide, for site verification and connection status

No executable code is downloaded beyond the MetriXs tracker script itself. The plugin collects no data of its own and sends nothing to any third party. Before you connect, the plugin makes no requests to metrixs.eu at all. What MetriXs collects, and what it deliberately does not (cookies, visitor IPs, cross-day identifiers), is documented at https://metrixs.eu/data-policy.

== Installation ==

1. Install and activate the plugin. Nothing is loaded or sent yet.
2. Create a free MetriXs account at https://app.metrixs.eu and add your site.
3. Create a site API key in the MetriXs dashboard (Settings → Sites → API keys) and copy it.
4. In WordPress, go to Settings → MX Cookieless Analytics, paste the API key, enable tracking, and save.
5. Click "Connect & verify site". Your site is verified automatically, no DNS records needed, and tracking starts.

== Frequently Asked Questions ==

= When does tracking start? =

Only after you opt in. Activating the plugin does nothing on its own: no script is loaded and no data is sent. Tracking starts when you paste your API key, click "Connect & verify site", and tracking is enabled in the settings. Disconnecting or unticking "Enable tracking" pauses it immediately.

= Do I need a consent banner? =

No. MetriXs sets no cookies and stores no personal data or persistent identifiers, so no consent is required under the ePrivacy Directive/GDPR cookie rules. See the MetriXs data policy at https://metrixs.eu/data-policy for details.

= Does it work with WooCommerce? =

Yes. Enable the WooCommerce option in the plugin settings. Checkout, payment and order events are sent server-side (so redirect-based payment methods are captured), and the MetriXs dashboard shows Revenue, Average Order Value, conversion rate, a checkout funnel and top products.

= Can I exclude my own visits? =

Yes. Exclude all logged-in visitors, or pick specific roles (administrators are excluded by default).

= Where is my data stored? =

On MetriXs servers in Germany. No data leaves the EU. MetriXs stores no visitor IPs and no persistent identifiers; see https://metrixs.eu/security and https://metrixs.eu/data-policy.

== Screenshots ==

1. Dashboard overview: visitors, pageviews, revenue and conversion rate with previous-period comparison
2. WooCommerce commerce tab: conversion funnel, top products and revenue
3. AI referrals panel: visitors from ChatGPT, Copilot, Gemini and other AI assistants
4. Security tab: HTTPS/security-header audit and a live blocked-bots feed

== Changelog ==

= 1.2.5 =
* Updated the bundled tracker script (v1.2.1): sites with heavy VPN/proxy or in-app browser traffic now resolve more visitor countries. No plugin-code changes beyond the tracker cache-bust.

= 1.2.4 =
* Listing-copy update: user-defined conversion funnels joined the dashboard (Funnels tab): any sequence of pages and events, sequential, flexible or strict, with per-step drop-off and previous-period comparison (Basic, Team, Pro, and Agency plans). No plugin-code changes.

= 1.2.3 =
* Listing update: removed an FAQ that implied self-hosting is available (it is not). No plugin-code changes.

= 1.2.2 =
* Listing update: new banner, icon and dashboard screenshots on WordPress.org, refreshed description. No plugin-code changes.

= 1.2.1 =
* Updated the bundled tracker script (v1.2.0): custom-event properties that look like personal data (PII) are now removed automatically before they are stored, and property limits (max 30 props, key <= 300 chars, value <= 2000 chars) are enforced. Privacy: MetriXs still stores no personal data.

= 1.2.0 =
* One-click connect: click "Connect with MetriXs" in the plugin settings to create (or open) your MetriXs account and connect + verify your site automatically. No snippet and no API key copying; works on your phone. The manual API-key flow still works unchanged.
* The dashboard's WordPress onboarding now asks what runs your site and skips the snippet steps for plugin users.

= 1.1.2 =
* Listing-copy update: the visibility and security audits are now available on the Agency plans as well (Team, Pro, and Agency). No plugin-code changes.

= 1.1.1 =
* Updated the plugin description with the new dashboard features: AI referrals panel, GEO/SEO visibility audits and the security tab (Team, Pro, and Agency plans), and the read-only MetriXs MCP server for AI assistants. No plugin-code changes.

= 1.1.0 =
* Renamed internal prefixes, namespaces, options, and REST routes from `mxs` to `mxcoan` (longer, more unique prefix) at the request of the plugin review team.
* The challenge REST route is now /wp-json/mxcoan/v1/challenge.

= 1.0.0 =
* Initial release: opt-in tracker injection (off until you connect), one-click site verification, role-based exclusions, WooCommerce commerce tracking (server-side), uninstall sync.
