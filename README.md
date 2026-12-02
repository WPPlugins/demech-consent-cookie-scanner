# Demech Consent 1.7.9

WordPress 6.2+ / PHP 7.4+ · Author: **Demech Tech** · https://demechtech.com

## What's new

- **Visitor languages:** Built-in translations for English, Greek, French, German, Spanish, Italian, Portuguese, Dutch, Polish, Romanian, Turkish and Ukrainian. The plugin detects the page's language through WordPress and, where active, WPML/Polylang. Custom site-language text is preserved; it cannot be automatically translated to other locales.
- **Appearance:** Minimal / Soft / Dark presets, button/background/text colors, top/bottom/center banner position, left/right privacy control, corner radius and text size. The existing real-HTML preview updates live. Low-contrast color combinations cannot be saved.
- **Reminders:** Cookie scan > Scan settings > "Remind administrators to scan again": Off, 7, 14, 30, 60 or 90 days. An overdue admin reminder links to the scanner. Only a completed manual page scan updates this timestamp.
- **Scanner:** Same-site PHP scans and optional administrator-approved public-page browser checks remain available. The separately hosted Chromium-worker integration has been removed from the WordPress.org package. Saved legacy worker settings remain dormant for migration compatibility.

## Install / upgrade

Back up the site, upload the plugin ZIP and replace the older version. Do **not** reset: old consent records, classifications and settings are preserved. Clear caches. Review the new theme options under Cookie banner and choose a manual rescan reminder under Cookie scan > Scan settings.

## Translation packages

- The WordPress.org package omits bundled PO/MO files and uses WordPress.org language packs for administrator translations.
- The separate direct/custom-use package includes the existing Greek PO/MO files and registers their bundled language directory on WordPress `init`.
- The 12 built-in visitor-facing consent languages remain in both packages because they are runtime consent copy selected from the page locale, not WordPress administrator language-pack files.

The canonical plugin source lives under `plugin/demech-consent-cookie-scanner/`. The maintained Greek PO source lives under `translations/`, outside the WordPress.org distribution tree. Run `scripts/build-packages.sh` from the project root to compile and validate both distribution ZIPs. Generated staging directories are temporary and are removed automatically.

## WordPress.org publication notes

This is a **publication candidate**, not a certification or a completed WordPress.org review. Source-level checks and fixture/browser tests have passed, but WordPress core + PHP compatibility, WooCommerce, Elementor, cache/CDN, accessibility, CSP, WPML and Polylang behavior still require integration testing on a real WordPress staging installation.

Before submitting to WordPress.org: run Plugin Check and WordPress Coding Standards; verify the Contributors username and the WordPress "Tested up to" field against versions actually tested; assess same-site scanner protections and REST endpoints; test reject-before-consent and consent withdrawal with real tags; and have multilingual/privacy disclosures reviewed by fluent speakers and appropriate legal counsel. WordPress.org reviews and approves submissions separately.

Demech Consent does not guarantee legal compliance. Do not claim IAB TCF or Google CMP certification.
