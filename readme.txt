=== Siteflix Cookie Consent ===
Contributors: siteflixch
Tags: cookies, consent, privacy, consent mode, cookie banner
Requires at least: 6.9
Tested up to: 7.2
Requires PHP: 7.4
Stable tag: 1.0.15
License: GPLv2 or later
License URI: https://www.gnu.org/licenses/gpl-2.0.html

Let visitors choose analytics, marketing and external media. Check known resources and customise a German or English banner with no account required.

== Description ==

Siteflix Cookie Consent lets people accept all available optional categories, keep necessary functions only or save individual choices. The settings button stays available for withdrawal. There are no visitor limits, paid feature gates or required Siteflix services.

* Set language, region, duration, categories, colours, position and privacy links. Branding is off by default.
* Hold recognised scripts and embeds in processed HTML and filter selected dynamic requests. Add external host rules.
* Send local Google Consent Mode v2 defaults and updates for existing integrations. No tracking tag is installed.
* Inspect daily samples of public pages, selected local stylesheets and response cookie patterns. Run an optional browser comparison from the administrator toolbar.
* Review findings, save bilingual descriptions and insert [siteflix_cookie_policy] into a page.
* Keep optional aggregate counts on your own site. Export CSV files or erase the counts.

= Scope and limitations =

The plugin uses pattern matching. It cannot determine legal requirements or guarantee compliance. Unknown trackers, resources loaded before the guard, third-party frames, proxies, workers, preloads and optimised bundles require independent testing. A scan finding is not proof of a request. A clean scan is not proof of absence. Review the site in a browser before enabling any tracking.

== Installation ==

1. Back up files and database. Install and activate Siteflix Cookie Consent. The banner starts off on a new installation.
2. Open Siteflix Cookie Consent in the main admin menu, run the service scan and review unknown hosts. Open Quick setup and select language, region, duration, services, categories, design and privacy page.
3. Check the configuration, enable the banner and save. Do not run two consent managers together. Complianz detection places the banner on standby.
4. Purge page and CDN caches. Test rejection, each category, acceptance, withdrawal, reload and checkout in a private browser. Exclude the early guard and consent scripts from delay, reordering and combination.

== Frequently Asked Questions ==

= Does selecting a service enable tracking? =

No. Selection adds the service to the policy inventory. Known patterns stay protected regardless of selection. A disabled optional category remains blocked.

= What happens to my existing analytics setup? =

The plugin does not disconnect Site Kit or create tracking accounts. Check tag order, mixed-purpose containers and your own configuration. A generic tag manager container may require marketing consent.

= Can visitors change their minds? =

Yes. Open Cookie settings, change the selection and save. Withdrawal reloads the page. Some first-party cookies are cleared on a best-effort basis. Previously transferred data cannot be recalled.

= How do I update from a preview? =

Requires WordPress 6.9 or later. Clear all page caches. Visitors will be asked again because the browser storage key changed. Back up first. Deactivate the separate preview add-on and leave it inactive. Reports are included. Do not delete the old add-on before backing up its shared data. Verify page mappings, policies and settings after upgrading.

== Privacy ==

The browser stores the choice, configuration hash, revision and time in local storage under siteflixcc_consent. Choices are honoured for 1 to 365 days, 180 by default. Expired entries may remain until overwritten or cleared. A new revision triggers a fresh choice. Browser storage may be unavailable.

Daily scans request public pages and selected local CSS from the site. Findings include URLs, service names, hosts, response cookie families and counts. The local administrator test compares script-readable cookie names. It does not save or transmit their values. Optional counts are off by default. When enabled, a same-origin REST request sends a category bit mask. The site stores aggregate totals by UTC day for 1 to 90 days. Server or proxy logs may retain metadata. These counts are not individual consent records.

Pre-directory upgrades retain old settings and aggregate tables as a local backup. Review and remove these legacy copies separately. Uninstall removes current plugin options, scheduled scans and the local counts table on the current site. Published pages, drafts, browser storage and files in uploads are not deleted. Remove any unused shortcode manually.

== External services ==

The scanner and guard compare URLs locally. Domain names such as doubleclick.net, googleadservices.com and connect.facebook.net in guard.js are matching rules. They do not initiate requests. Scans fetch pages and CSS from the website itself. The consent commands update a local data layer and do not install Google tags.

If a site already embeds third-party code, releasing it can cause the visitor's browser to send the IP address, request headers, referring page and, depending on that integration, cookies, identifiers and events to the provider. This can occur after a category is accepted or outside the plugin's coverage. Review your own integrations separately.

* Google tags provided by the site may send analytics, consent or advertising events to Google for measurement and ad delivery, including via DoubleClick and Google Ads. [Google terms](https://policies.google.com/terms) and [privacy](https://policies.google.com/privacy).
* A site-provided Meta Pixel may send page views, event data and identifiers to Meta for advertising and conversion measurement. [Meta Business Tools Terms](https://www.facebook.com/legal/technology_terms) and [privacy](https://www.facebook.com/privacy/policy/).
* Optional Siteflix links open product information or the newsletter signup in the administrator's browser. Siteflix receives normal web request data such as IP address, browser headers and requested path when visited. Newsletter links include language and product topic. Only submitting the separate form supplies the email address, topics and agreement for confirmation and newsletter delivery. [Siteflix terms](https://www.siteflix.ch/agb/) and [privacy](https://www.siteflix.ch/datenschutz/).


No Siteflix registration, licence server or telemetry is used. Selecting the optional Google Fonts import sends font requests from your server to fonts.googleapis.com and fonts.gstatic.com. Google receives the server IP, requested paths and headers. Review font licences before import. Existing integrations may contact external providers when released or when not covered by a rule.

* [Google privacy policy](https://policies.google.com/privacy)
* [Google terms](https://policies.google.com/terms)


The dashboard links to the optional [Siteflix newsletter](https://www.siteflix.ch/en/newsletter/?interest=cookie-consent). Following the link opens Siteflix.ch with an editable topic selection. No site identifier or email address is included. Enter your email on Siteflix.ch and confirm by email to subscribe. [Privacy](https://www.siteflix.ch/datenschutz/)

== Screenshots ==

1. English banner showing statistics and external media, with marketing disabled.
2. German banner with equally sized choices and a link to the privacy policy.
3. The admin workspace with setup checks, scan statistics and diagnostic links.

== Changelog ==

= 1.0.15 =
* Use the WordPress 6.9 template enhancement filter and enqueued assets. Migrate pre-directory settings and clarify external services.


= 1.0.14 =
* Separate current scan findings from history and flag incomplete or stale comparisons.

= 1.0.13 =
* Add an optional administrator newsletter link in English and German.

= 1.0.12 =
* Prefill empty service fields with editable bilingual suggestions. No automatic approval.

= 1.0.11 =
* Highlight missing service profile fields before approval while allowing incomplete drafts.

= 1.0.10 =
* Suppress optional Google tag preconnect and DNS hints in filtered HTML and report them separately.

= 1.0.9 =
* Show distinct unknown hosts, page-level findings and HTML element types. Rescan to refresh details.

= 1.0.8 =
* Improve setup dropdown spacing and remove the unavailable newsletter link.

= 1.0.7 =
* Add the Siteflix author link and a collapsed product overview in the plugin dashboard. No referral tracking.

= 1.0.6 =
* Respect page query filters, defer banner and administrator audit scripts, and cache local report reads.
* Set the contributor to siteflixch.

= 1.0.5 =
* Align the admin workspace with Siteflix Admin Clean, including responsive navigation, status and setup progress.

= 1.0.4 =
* Add an optional, administrator-only newsletter link. No automatic install reporting.

= 1.0.3 =
* Show the full Siteflix Cookie Consent name and cookie icon in the main admin menu before Appearance.

= 1.0.2 =
* Match explicit ports and trailing DNS dots in path-based service rules.
* Use equal-sized buttons for all three choices, including long labels.

= 1.0.1 =
* Clear expired decisions and attempt to remove recognised optional cookies on expiry or rejection.

= 1.0.0 =
* Consolidated free release with setup assistant, language and region settings, duration, category controls, custom host rules, optional branding, diagnostics and local reporting.
* Includes banner designer, script and media controls, Google consent signals, withdrawal, policy descriptions and recovery points.

== Upgrade Notice ==

= 1.0.15 =
Requires WordPress 6.9+. Back up settings, deactivate the preview add-on and clear caches. Visitors choose again after this upgrade.
