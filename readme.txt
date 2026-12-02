=== Demech Consent — Cookie Banner & Scanner ===
Tags: gdpr, cookie consent, privacy, cookie scanner, consent management
Requires at least: 6.2
Requires PHP: 7.4
Tested up to: 7.1
Stable tag: 1.7.9
License: GPLv2 or later
License URI: https://www.gnu.org/licenses/gpl-2.0.html

A privacy-focused cookie banner, consent controls, tracking rules, cookie scanner, built-in translations, and styling options.

== Description ==

Demech Consent is developed by Demech Tech (https://demechtech.com). It helps site owners manage cookie choices and inspect known tracking technologies. It provides a visitor consent banner, known-service script/iframe blocking, Google Consent Mode v2 Basic, WP Consent API signals, cookie inventory and descriptions, optional consent-history export/erasure, and WordPress privacy tooling.

The scanner checks public HTML and Set-Cookie headers using same-site requests. Administrators can explicitly opt in to an additional manual scan that visits up to eight public pages in their current browser tab. This browser check uses the administrator's current session and is not a fresh anonymous browser audit. Demech Consent does not send scan data to Demech Tech or to a third-party scanning service.

The visitor interface includes built-in wording for English, Greek, French, German, Spanish, Italian, Portuguese, Dutch, Polish, Romanian, Turkish and Ukrainian. It uses the page locale, with integrations for WPML and Polylang when installed. An editor can customize wording for the site's main language; such custom wording is not automatically machine-translated into other languages.

Appearance settings include three presets, editable colors, banner location, text size, corner roundness, and floating privacy button position. The banner is isolated from theme CSS using Shadow DOM in supported browsers.

A configurable admin reminder asks administrators to run another manual cookie scan every 7, 14, 30, 60 or 90 days (or Off). It does not run unattended browser tests.

Demech Consent does not certify a website as GDPR-compliant. Website owners must assess legal bases, third-party processing, privacy notices and local laws, and must validate tracking before going live.

== Installation ==

1. Back up the WordPress database and files.
2. Upload the ZIP through Plugins > Add New > Upload Plugin and activate it.
3. Open Demech Consent > Home for the setup guide, then run Cookie scan.
4. Review detected cookies and tracking rules; test the banner in an anonymous browser session.
5. Open Cookie banner to choose an appearance preset and review the live preview.
6. Under Cookie scan > Scan settings, choose a reminder interval. Clear site and CDN caches after configuration changes.

== Privacy and external services ==

Demech Consent saves a necessary first-party consent cookie, and, if enabled, a pseudonymous consent history in the site's WordPress database. It does not store visitor IP addresses or actual cookie values in the consent-history table. The site owner controls retention under the plugin's settings. The manual browser check records cookie names and redacted resource URLs; it uses the administrator's current session.

Demech Consent does not send telemetry, usage statistics, license checks or scan data to Demech Tech or another third-party service. Its server-side scanner is restricted to the website's own scheme, host and port. The optional browser check visits the same website and submits findings only to that site's WordPress installation.

The built-in catalog contains local signatures for services such as Google Analytics, Google Tag Manager, Google Ads, Meta Pixel, YouTube and Google Maps. These local definitions help identify or block code already added by the website; their presence does not make a network request. If the website owner has installed one of those services, the visitor's browser may connect to that provider after the relevant consent category is allowed. The website owner is responsible for configuring and disclosing those services. Relevant provider information includes Google Privacy and Terms (https://policies.google.com/privacy and https://policies.google.com/terms), YouTube Terms (https://www.youtube.com/static?template=terms), Google Maps Platform Terms (https://cloud.google.com/maps-platform/terms), and Meta Privacy and Terms (https://www.facebook.com/privacy/policy/ and https://www.facebook.com/legal/terms).

== Frequently Asked Questions ==

= Does the plugin make a site GDPR-compliant automatically? =
No. It supplies technical controls and documentation support, but legal obligations and site-specific verification remain.

= Does the manual scan run a clean anonymous Chromium browser? =
No. It uses PHP to inspect same-site pages, plus an optional current-session browser sample initiated by the administrator. For an independent verification, test the website in a separate fresh browser profile.

= How are other languages handled? =
The plugin reads the current visitor language from WordPress, Polylang or WPML. Included consent-interface strings use built-in translations; unsupported languages fall back to English.

= Can I hide the scanner reminder? =
Yes, select Off in Cookie scan settings.

== Changelog ==

= 1.7.9 =
* Removed active legacy short-prefix cron, AJAX, nonce, browser-scan query and transient compatibility paths; passive migration and cleanup of stored legacy data remain.
* Moved the browser-check toolbar styles to a registered external stylesheet, including its Shadow DOM styles.
* Replaced remaining runtime iframe `style.cssText` assignments with an external stylesheet class.

= 1.7.8 =
* Prepared translations for the WordPress.org language-pack system instead of bundling PO/MO files in the directory package.
* Kept the 12 built-in visitor-facing consent languages; this functional copy is separate from WordPress administrator gettext translations.
* A separate direct-use package can include the existing Greek translation files for installations outside WordPress.org.

= 1.7.7 =
* Removed the separately hosted Chromium-worker integration and its external callback endpoint.
* Kept saved legacy worker settings as dormant migration data; they are no longer used or displayed.
* Retained same-site PHP scanning and the administrator-approved current-browser check.
* Documented that provider catalog entries are local detection/blocking definitions and do not create network requests.
* Confirmed that the plugin sends no telemetry, license requests or scan data to Demech Tech.

= 1.7.3 =
* Rebranded to Demech Consent under the new plugin slug; existing consent settings and records remain compatible.

= 1.7.0 =
* Added automatic visitor-interface translations in 12 languages and WPML/Polylang locale detection.
* Removed per-language custom text editing from the administration screens.
* Added consent-banner theming presets, color controls, positions, corner radius and text size, with live preview.
* Added color-contrast validation and administrator manual scan reminders.
* Kept existing scanning and optional worker behavior unchanged.

= 1.6.4 =
* Improved WordPress admin sidebar cookie icon contrast.
