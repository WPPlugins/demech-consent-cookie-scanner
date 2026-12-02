## 1.7.9 — Review hardening

- Remove active legacy short-prefix cron, AJAX, nonce, browser-scan query and transient compatibility paths.
- Keep legacy identifiers only where required to migrate, read or clean up stored data from earlier releases.
- Load the browser-check toolbar through WordPress' style API and link the registered stylesheet inside its Shadow DOM.
- Replace remaining runtime iframe style assignments with a class from the registered embed stylesheet.

## 1.7.8 — WordPress.org Review Issue 7

- Exclude bundled PO/MO files from the WordPress.org distribution and use the WordPress.org language-pack system.
- Keep the 12 built-in visitor-facing consent languages in both distributions.
- Provide a separate direct/custom-use ZIP containing the existing Greek translations and an `init`-time bundled text-domain registration.
- No changes to consent choices, scan results, settings or stored consent history.

## 1.7.7 — WordPress.org Review Issue 6

- Remove the separately hosted Chromium/Playwright worker, callback route, connection settings, progress polling and automated dispatch.
- Retain the same-site PHP scanner and administrator-approved current-browser check.
- Preserve legacy worker settings and historical findings as dormant migration data; they are no longer used or displayed.
- Clarify that Google, Meta, YouTube, Maps and other catalog entries are local detection/blocking definitions, not independent service connections.
- Document same-site scan requests and confirm that the plugin sends no telemetry, license checks or scan data to Demech Tech.

## 1.7.6 — WordPress.org Review Issue 5

- Replace the unclosed template_redirect output buffer with a scoped template_include wrapper.
- Close the tracking-rewrite buffer explicitly when the theme template returns, including during exceptions.
- Preserve the rewrite callback during early PHP exits and restore surrounding output buffers.
- No changes to consent records, cookies, settings, CSS/JS handling or external integrations.

## 1.7.5 — WordPress asset-loading review fix
- Use WordPress enqueue/inline APIs for early consent defaults and the dynamic guard.
- Move Shadow DOM and embed styles to managed external stylesheets.
- Serve the isolated admin preview as a signed, read-only WordPress-rendered document.
- No changes to consent records or setting identifiers.

## 1.7.4 — WordPress.org Review Issue 3 (prefixes and compatibility)
- Use `DMEC_` PHP classes/constants and `dmec_` WordPress registry identifiers, scan options, transients, and cron hooks.
- Copy legacy options into new prefixed keys once, retaining old values as rollback snapshots.
- Atomically rename the existing consent-history table to `dmec_consent_events` where database permissions allow it; fall back to the existing table if migration fails, never to an empty table.
- New browser choices use `dmec_consent`; `pg_consent` remains readable until replaced and is cleared on change/reset.
- Keep existing WordPress REST namespaces, shortcodes, old AJAX names (only for in-place upgrades) and frontend JavaScript globals as compatibility aliases.
- Keep existing CSS classes and data attributes (`pg-`) so frontend markup and integrations do not break.
- Support the old `PG_WORKER_SECRET` constant for configured external workers; use `DMEC_WORKER_SECRET` for new installations.
- Does not address review issues 4–7 (enqueue/inline assets, buffering, external services, bundled translations).

## 1.7.2 — WordPress.org publication check follow-up

- Marked `Tested up to: 7.1` based on the site owner's WordPress 7.1 test.
- Removed a query-string bypass of the early blocking layer (`?sitemap`).
- Hardened request type validation for scan inputs and browser scan navigation.
- Prepared the uninstall table-name identifier with WordPress 6.2+ `%i` placeholder.
- Documented narrow static-analysis exceptions: authorized scan JSON, harmless read-only links, and private non-cacheable SQL on the plugin-owned consent table.
- No new features; consent history, scanner workflow, and existing settings are preserved.

# Changelog

## 1.7.1 — WordPress.org publication fixes

- Added translator notes, ordered gettext placeholders and literal category translations.
- Made administrator nonce verification explicit in each write handler, retaining capability checks.
- Prepared consent-history SQL using WordPress 6.2+ table-identifier placeholders (`%i`).
- Corrected sanitization of server/request values and documented validated output.
- Updated plugin readme metadata, versioning and author information (Demech Tech).
- Removed release-only markdown from the WordPress distribution.
- Maintained the existing consent, scanning, multilingual and theming features.

# Demech Consent changelog

## 1.7.3 — Name and slug
- Renamed the plugin to Demech Consent — Cookie Banner & Scanner and adopted the `demech-consent-cookie-scanner` slug.
- Kept legacy consent records, saved settings, cookies, REST routes and shortcodes compatible.


## 1.7.0 — Languages, theming, scan reminders
- Built-in translations for 12 visitor languages; page locale integration for WordPress, WPML and Polylang.
- Removed separate language-copy editor; preserved editable main-language banner text.
- Three theme presets plus colors, positions, corners and text sizing, with live preview.
- Contrast validation for text and buttons, and a configurable admin reminder for manual scans.
- Existing PHP/browser/optional worker scanner remains unchanged.
- Added Greek admin strings, release/readme metadata and a trimmed public distribution.

## 1.6.4

- Replaced the WordPress admin sidebar icon with a hollow, high-contrast cookie outline so the active menu no longer looks like a filled white circle.
- No changes to cookie scanning, consent handling, settings or menus.

# 1.6.3
- Hide own consent cookie from scan inventories; recognize common WordPress and service cookies.
- Add WordPress admin submenus and improve sidebar icon contrast.
- Update Greek translations.

## 1.6.2
- Fix manual browser scanning by visiting public pages directly rather than through hidden wp-admin iframes.
- Add a protected site-view scanner toolbar, sequential save/retry, automatic return, and updated Greek copy.

# 1.6.1 — 2026-11-25
- Added an explicit browser-check opt-in for the first-run setup guide and manual Cookie scan page.
- Prevented the advanced hosted scanner from suppressing the administrator's opted-in current-tab inspection.
- Recorded browser-check intent per scan, with truthful results and no misleading warning when browser inspection was skipped.
- Removed unconfigured hosted-scanner warnings from the normal admin workflow; kept advanced service configuration under Developers.
- Updated Greek translations and added opt-in UI and worker compatibility regression tests.
- A browser opt-in is **not** browser-wide permission and cannot inspect other tabs, third-party cookie jars or clean consent scenarios.
- Manual browser inspection samples up to eight public same-origin pages; server-side scans cover discovered pages in batches.

# 1.6.0 — 2026-11-25
- Added separately deployable Chromium/Playwright scanner with Docker/Caddy configuration and strict site allowlist.
- Runs fresh, rejected and accepted consent scenarios by clicking real banner controls and verifying saved categories, not synthetic consent cookies.
- Sends signed batch reports with replay protection, progress and clear failure status. Supports all fetched public pages up to 2,000 configured page maximum.
- Kept one Scan website action, moved scanner connection to Developers, updated Greek translations and detected-cookie sources.
- No claim of an already-hosted service or completed real-site end-to-end validation.

# 1.5.0 — 2026-11-25
- Replaced the single-request 20-page scan with resumable page batches, WordPress/public sitemap discovery and a 1,000-page default limit.
- One scan action includes a JavaScript-enabled check of up to eight sample pages in the current admin browser.
- Configured isolated worker now automatically checks fresh/accepted scenarios and labels review findings.
- Added scan state validation, redacted resource URLs, progress UI and Greek translations.
- Real WordPress browser-worker staging integration still required.

## 1.4.2 — 2026-11-24

- Added an actual first-run admin wizard with three steps: Scan website, Review findings, Finish setup.
- The wizard opens automatically after plugin reset, and on a new installation when opening Demech Consent.
- A reset performed on v1.4.1 is recognized during upgrade to avoid requiring another destructive reset.
- Added Home → Setup guide to reopen the wizard any time without changing site data.
- Scan runs through the existing nonce-protected admin endpoint; findings use the same calculations as Home.
- Skip and Finish use capability-checked admin-post requests and preserve consent/scanner settings.
- Updated Greek translations and added isolated PHP and Chromium regression tests.
- Not an automatic legal or tracker compatibility certification. Production still requires WordPress staging verification.

## 1.4.1 — 2026-11-24

- Confirmation-protected full reset under Developers; clears plugin settings, scan reports and site-local consent records, and rotates the consent version to request a fresh choice from all visitors.
- Added in-browser history viewing and fixed browser JSON download lifecycle.
- Consent history endpoint failures are surfaced; absent or never-written records are explained instead of being claimed as existing.
- Visitor history erasure now removes matching server records, blocks delayed writes with the old receipt, clears the local consent cookie, denies optional categories and reloads the consent banner.
- Updated Greek strings and added PHP/Chromium regression tests for history and reset.

# 1.4.0 — 2026-11-24

- One primary cookie-scan action; page/browser/worker details behind expandable sections.
- Review dashboard based on observed scan problems (inactive detected rules, unknown cookie types, browser warnings, inaccessible pages).
- Known detected services link automatically to existing blocking rules; intentionally disabled rules stay disabled until a site owner explicitly enables them.
- Site-embedded maps/videos can be loaded for one page view after a genuine click, without automatically granting all Preferences/Marketing consent.
- Generic embed artwork is local and makes no third-party requests before a click. Added Greek translations and new regression tests.
- Does not replace a JavaScript-executing worker audit or prove that third-party tracking is blocked site-wide.

# 1.3.6 — 2026-11-24

- Isolated blocked map/iframe placeholders with Declarative Shadow DOM, with a JavaScript fallback.
- One accessible explanatory message and consistent privacy-settings button, unaffected by broad Elementor/theme rules.
- Restore the iframe into the placeholder after the visitor grants its category, without allowing requests beforehand.
- Added Greek strings and a Chromium regression for theme interference and map consent gating.

# 1.3.5 — 2026-11-24

- Unified admin widths: full-width hero, 1240px centered navigation, main content and footer.
- Kept WordPress notices outside the hero by using a dedicated accessible page title ahead of it.
- Updated author and portfolio metadata to Demech Tech.

# Changelog

## 1.3.4 — 2026-11-24

- Removed main Services tab, kept tracking rule configuration under Developers.
- Admin/public cookie lists now contain only observed cookies, not catalog predictions.
- Added category dropdowns for detected cookies, with secure validation and persistent categories.
- Removed purpose-override UI; classifications do not alter script blocking.
- Added Greek translations, end-to-end rendering tests and focused save-handler tests.


## 1.3.1 — 2026-11-24

- Rendered visitor banner, preferences panel and floating Privacy button inside a Shadow DOM boundary to stop normal theme CSS, including broad `!important` selectors, from changing their appearance.
- Moved the fixed UI host directly under `<body>` to prevent transformed page-builder wrappers from changing positioning.
- Kept external privacy shortcodes and the public `window.PrivacyGate` API functional across the boundary.
- Collapsed the consent-history tools under an accessible disclosure so the modal remains compact.
- Added focus-trap and page-scroll handling that works through the Shadow DOM boundary.
- Kept the admin's actual HTML/CSS/JS preview in sync with the frontend.
- Added Chromium regression checks with hostile theme CSS and mobile/desktop viewport sizes.


## 1.3.0 — 2026-11-24

- Renamed the bottom-left settings control to **Privacy**, aligning its icon and label on one centered horizontal axis.
- Reused the cookie SVG in the WordPress sidebar icon and admin header, removing the old shield branding.
- Replaced the hand-built banner preview with sandboxed output from `PG_Consent::render_banner()` and the real visitor CSS and JS; desktop/mobile, banner/preferences/floating-button controls, and instant text updates.
- Made the preview consent actions non-persistent; its cookie SVG is embedded locally to work inside the isolated frame.
- Replaced fixed English/Greek translation panels with an add/remove language selector. English is not duplicated when it is the main site language. Greek remains enabled and populated for existing English sites; on Greek sites, Greek is the main text.
- Prefilled Greek text from the bundled translation, added common and installed language choices, and preserved existing custom translations during upgrade.
- Added isolated browser regression for live admin preview and language picker, and PHP tests for language persistence, switching, removal and migration.
- Updated Greek translations for all new admin strings.

## 1.2.0
- Visitor and admin UI cleanup; new cookie icon; simpler navigation; advanced settings hidden behind disclosure; Greek translation updates.


## 1.1.0 — 2026-11-24

- Custom shield icon for the banner and floating privacy control.
- Per-cookie purpose, exact evidence URLs, evidence confidence and administrator overrides.
- Optional signed Playwright worker integration for scheduled JavaScript-enabled browser audits.
- Optional regional disclosure copy (strict opt-in preserved), read-only multisite reporting and reviewable privacy-summary shortcode.
- All new interface strings translated into Greek; expanded isolated regression tests.



## 1.0.0 — 2026-11-23

- Early optional guard for common dynamically inserted known trackers, request APIs and pixels.
- Expanded detection catalog with Matomo, Plausible, Umami, Pinterest, Snapchat and X.
- Configurable bounded same-origin scanner: site sitemap URLs, recent posts/pages/products, manually entered targets and suspected tracking warnings.
- Accessible cookie declaration shortcode and administrative preview.
- Browser-secret receipts for anonymous consent history export/erasure; WordPress verified email privacy exporter/eraser for logged-in accounts.
- Upgrade-safe database schema with account links, receipt hashes and server-side HMAC event integrity.
- Language-specific custom banner text for English/Greek, refreshed compiled Greek translations.
- New privacy-rights and deployment-diagnostics admin sections.
- Included isolated PHP regression tests, real Chromium tests and optional external Playwright audit utility.
- Retained v0.2.0 settings, records and two-method scanner reports without forcing recategorization.

## 0.2.0 — 2026-11-23

- Greek visitor/admin translations.
- Removed decorative AI-style icon from visitor banner.
- Centered dialog close SVG.
- Separated page scanner and browser-check findings in one scanner UI.

## 0.1.0 — 2026-11-23

- First consent banner, known-service blocking, scheduled/manual scans and consent logging.
