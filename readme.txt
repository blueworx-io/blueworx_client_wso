=== BlueWorx Labs | World Squash Officiating ===
Contributors: blueworx
Tags: blueworx, users, api
Requires at least: 6.3
Tested up to: 7.0
Requires PHP: 7.4
Stable tag: 1.31.2
License: GPLv2 or later
License URI: https://www.gnu.org/licenses/gpl-2.0.html

Custom Blueworx WordPress functions, including DataTalks sync and WSO enhancements.

== Description ==

Blueworx - WSO Enhancements adds custom site features for Blueworx.

The plugin sends user data to the DataTalks profiles API, keeps required WSO user roles in place, and can create WordPress profiles after paid SureCart checkouts.

== Installation ==

1. Upload the plugin folder to `/wp-content/plugins/`.
2. Activate **Blueworx - WSO Enhancements** in WordPress.
3. Open **DataTalks Sync** in the main admin menu to manage API sync.
4. Open **BlueWorx Labs** in the main admin menu to view WSO role protections and toggle features.

== Changelog ==

= 1.31.2 =
* Course purchases sent to DataTalks now carry the buyer's website user ID as sso_id, which DataTalks requires. The account SureCart has linked to the purchase is used, or else the one with the buyer's email. A buyer whose account is not made yet is looked for again for a few minutes, then skipped with a line in the sync log. The "Send a test purchase" button now uses a real test user (made once, wso-test-buyer@example.com). The purchases switch stays off.

= 1.31.1 =
* The Appraisals page shows each visitor only the online appraisal price for their own country, with a button straight to the checkout. WSO can change the prices, the checkout links and the button words on the page.
* Country prices are now right for every visitor, including on the pricing pages. The server keeps one copy of each page, so some visitors could be shown another country's prices.
* New and switched off: the end of course popup. Once, after someone finishes a course, it shows their certificate and the next level or certificate, with the price for their country. Switch on "End of course popup" in BlueWorx Labs.
* WSO can look at the level upgrades and the popup before they are switched on: add ?wso-preview=choose to the Referee Pricing address.
* Draft pages have a "Private link" under their name on the Pages screen. WSO can open it without signing in, to check a page before it is published.
* The DataTalks Sync screen can send one made-up buyer, to see whether DataTalks accepts the purchase details before real buyers are sent.
* The shared page lock is updated to 1.2.2: WSO can change words, photos, links and lists, but not the design of a section.

= 1.30.0 =
New and switched off: DataTalks can be told when someone buys Level 1 or above, or a player certificate: their name, email, what they bought and when. Nothing is said about marketing consent. Switch on "Send course purchases to DataTalks" on the DataTalks Sync screen once DataTalks has confirmed the field names.

= 1.29.0 =
New and switched off: members who finish a referee level can move to the next one in one step. Referee Pricing shows their own levels and prices, the Subscriptions screen shows an upgrade banner, and a review screen explains the swap before they pay. Switch on "Level upgrades" in BlueWorx Labs, after a test payment.

= 1.28.5 =
The Appraisals page now matches the design's spacing, columns and shapes on desktop, tablet and phone. The breadcrumb sits with the hero words, and the face to face photo is plain.

= 1.28.4 =
The Workshops page now matches the design on desktop, tablet and phone: the hero words sit at the bottom with both buttons the designed size, the workshop cards, add-ons, booking steps and testimonials use the designed widths, spacing and text sizes, and the custom programme photo is square-cut. A page already made from the layout keeps its old hero.

= 1.28.3 =
- The Courses page now matches the approved design on desktop, tablet and phone: the hero words sit at the bottom and line up with the logo, each card's facts follow its summary, each benefit is on its own line (type " / " between them), the buttons are the designed size, and the arrows only show when there are more cards than fit. The small blue labels and the Register Interest button stay a darker blue than the design, so they are readable.

= 1.28.2 =
The Courses page layout: every VIEW COURSE button now goes to its course. Level 1 went to a page that does not exist, and Level 0 and the Tournament certificate had no button. The Event Management, Appraisals and Workshops layouts now link to each other at the addresses the pages really have. Pages already made from a layout keep the links saved in them. The "Ready to referee at national level?" banner, when the plugin creates it, now sends people to the Level 1 course. A banner already on the site keeps its saved link.

= 1.28.1 =
People who buy a course or certificate while signed out, using the email of an account they already have, now get their course. SureCart 4.14.0 (26 November) stopped connecting those purchases to the account, so buyers paid and the course never appeared. The plugin now adds the course they paid for to the account with their email. It does not connect the account to the shop's customer record, so nobody can see another person's orders or cards. If the purchase is refunded or cancelled, the course is taken back. Purchases made before this update are not changed.

= 1.28.0 =
The request section on the Workshops page (and any other page that uses it) now has a dropdown in its settings that lists the SureForms forms by name, plus "No form: show the button instead", so you no longer type a form ID. Pages that already have an ID typed in keep showing their form, and the dropdown lists that ID as "Form N (not in the list)" if it is not one of the site's forms. If SureForms is switched off, the settings show a short note instead of the dropdown, and the button is shown on the page.

= 1.27.0 =
New Courses page layout ("Courses page" in the WSO pages patterns, and "Create a page" on the Content screen): a Find Your Course hero, a sticky jump links bar (For Referees, For Players, For Fans), a course slider for referees and another for players, and a For Fans band with a coming-soon card. Each course card shows its level, an optional tag, title, summary, format, price and (for referee levels 1 to 4/5) benefits, with a View Course button. The sliders swipe on a phone and have previous and next arrows. WSO can change every word, the photo, and each card's tag, facts, link, and whether it shows, but not the layout. Three new sections (Jump links bar, Course slider and Spotlight) and a larger hero size make this up. Level 0 and the Tournament player certificate have no View Course link yet: WSO sets those. The newsletter band is left to the site's footer. The page is made from the layout as a draft.

= 1.26.0 =
Pages built from the WSO page sections (Appraisals, Event Management, Workshops) now say "WSO page" in the Source column of the Pages list. As with the other plugins' pages, they can no longer be binned or deleted.

= 1.25.0 =
The support chat now shows to admins only by default. A new setting on the BlueWorx Labs screen, "Who sees the support chat" (beside the Support chat switch), lets you choose Admins only (signed-in users who can manage the site) or Everyone. Sites updating from 1.24.x start on Admins only, so visitors stop seeing the chat straight away; choose Everyone to show it to all again. The Support chat switch still hides the chat from everyone when it is off. If a caching plugin stores whole pages, clear the cache after changing this.

= 1.24.5 =
The Event Management page saved by the first layout (1.19.1) now draws as the design has it, with WSO's words unchanged: the intro's blue highlight is the closing line, "— to make the process as seamless as possible.", on a new line. The saved page is not rewritten, and an intro WSO has reworded is left as written. The steps and proof photographs load at once instead of staying blank until scrolled to.

= 1.24.4 =
Updated the page lock to the shared version 1.0.9. Pages lock the same way; the lock now reads hand-written HTML, SVG pictures and maths the way a browser does, so text beside them stays editable and nothing extra can slip into a locked section.

= 1.24.3 =
Appraisals page text sizes now follow the Figma type scale: the intro heading is 36px (at most 1000px wide), eyebrow labels are 14px semibold, small text is 14px, body text is 16px, and on a phone the hero heading is 40px, the framework and call to action headings 32px and the option titles 22px. Other pages are unchanged.

= 1.24.2 =
The old per-form consent pick is dropped when the DataTalks settings are read (this applies to sites updating from 1.24.0 or earlier). The Active list stays exactly as saved: forms on it send, forms off it do not, and the update itself does not change the list. After updating from 1.24.0 or earlier, check the Active list on the DataTalks Sync screen: a form that showed Inactive under the old consent rules but was still on the saved list now shows Active and sends, so switch off any form that has no compulsory marketing consent box.

= 1.24.1 =
Sign-up forms sent to DataTalks no longer read or judge any consent wording. Every form marked Active on the DataTalks Sync screen sends its sign-ups to DataTalks, and an Inactive form sends nothing. The client owns the compulsory marketing consent box on their forms, so the settings page no longer asks for a consent box per form: it shows one plain line, "Only switch on forms that have a compulsory marketing consent box. Everyone who submits an active form is added to WSO marketing." This replaces the consent-box rules described in 1.23.0 to 1.23.5. Email and name reading (including inside repeaters) is unchanged. An email nested under another block is no longer read as the form's Email field.

= 1.24.0 =
The Handover support chat button now shows on every page of the site, with an on/off switch on the BlueWorx Labs screen (Support chat). New Support chat block for the embedded chat window.

= 1.23.5 =
Sign-up forms sent to DataTalks are stricter and fairer about consent: a form's consent box must name WSO and ask to hear from WSO, clear wordings such as "WSO may email me about events" now qualify, an email field inside a repeater is read again, and a custom consent box with no block ID can still be picked.

= 1.23.4 =
Appraisals page, round 2 check against Figma: on a phone the hero photo now shows through at the top instead of being almost black, and the words stay readable at the bottom. Everything else on the page matched the design and is unchanged; the other pages are unchanged. The small yellow label above the headline stays readable over a bright photo, and the dark fades behind it and the breadcrumb no longer dim the headline.

= 1.23.3 =
Event Management page: a preview now draws the page you are previewing, not the last saved copy, and the editor checks the layout once per change instead of once per section.

= 1.23.2 =
The Appraisals page now follows the Figma design more closely: text sizes nearer the design, the hero words at the bottom (and a lighter photo on phones), the blue phrase of the opening statement on its own line on desktop, and no yellow stripe on the face to face photo. Other pages are unchanged.

= 1.23.1 =
The Event Management page now follows its Figma design more closely: smaller text, the intro's closing line in blue on its own line, the hero headline at the bottom, the proof text centred with stripes on its phone photo, and the steps photo unfaded with its yellow stripe and above the steps on phones.

= 1.23.0 =
Sign-up forms: on the DataTalks Sync screen you can now pick which SureForms forms send their sign-ups to DataTalks. Active forms send the person to WSO marketing; Inactive forms send nothing. Each Active form needs its marketing consent checkbox chosen.

= 1.22.0 =
The plugin now finds and installs its own updates from its GitHub releases, with nobody pressing Update. This first version has to be installed by hand.

= 1.21.0 =
Every page is now locked with the shared page lock: a client login can change words, photos, links and lists, and show or hide a section, but cannot add, move or remove a section. Lists in the sections are proper list fields instead of "one per line" boxes, Hide on a section also hides it on the live page (hiding everywhere needs WordPress 6.9 or later, hiding on particular screen sizes needs 7.0 or later), SureRank's focus keyword check reads the words the sections draw, and the sections' colours, fonts and text sizes sit in one file using the theme's names.

= 1.20.0 =
A ready-made Workshops page, built to the approved design: the five workshops with their details and prices, optional add-ons, a custom programme, how booking works, testimonials, and a request form. Start it from the Content screen. The request form is a SureForms form: put its ID in the request section, and until then the section shows a button to the contact page. The hero can now show a second button.

= 1.19.1 =
The photos on the page sections now carry the same shading as the designs: the hero fades so the photo shows on the right, the steps photo fades into the dark band, and the Appraisals photo has its yellow stripe.

= 1.19.0 =
New page sections for the block editor, and ready-made Event Management and Appraisals pages built from them. The wording on each section can be changed in the editor; the layout stays fixed.
The Content screen now lists the Event Management and Appraisals layouts, with a button to start a new page from either, and shows every page already built from the sections.

= 1.18.0 =
Referees can now reset a course they have passed, so they can take it again and get a certificate with the new date. Add [wso_course_reset] to the Referee Profile page to show the panel.

= 1.17.3 =
The Level 4 Approved box is now gone from the profile form for everyone, admins included. It is only on the user's page in wp-admin.

= 1.17.2 =
Referees no longer see the Level 4 Approved box on their profile, and can no longer approve themselves. Only admins can set it, on the user's page in wp-admin.

= 1.17.1 =
The WSO Hero heading now keeps the capitals it was typed in, instead of the theme turning it all into capitals.

= 1.17.0 =
The WSO Hero widget can now play its background video from YouTube: choose YouTube as the video source and paste the link. It plays muted, on a loop, with YouTube's controls switched off.

= 1.16.0 =
New "WSO Hero" Elementor widget for the home page: a looping background video with no play button, a heading, two buttons and the founding partners' logos, all set in the Elementor panel.

= 1.15.0 =
Each button on the strategy page now has a "Show this button on the page" tick box under Content → Edit content. Untick it to take the button off the page while keeping its wording and link for later.

= 1.12.0 =
The strategy page's words, photographs and buttons can now be edited in wp-admin, under Content → Edit content. Leave a field empty to keep the wording the plugin shipped with.

= 1.11.0 =
New page: WSO Strategy 2025–2028, at /wso-strategy/ — the vision, the four strategic priorities, what WSO delivers and the closing call to action, built in code from the design rather than in the page builder. It is a full-screen page with no site header or navigation.

New Content screen in the main admin menu, listing the pages the plugin serves. Each can be switched off or given a different address. A page switched off stops existing rather than showing an empty shell, and a changed address works straight away. An address already used by a WordPress page is refused with a message.

The two "download the strategy" buttons are inactive until the PDF is supplied — they show greyed out rather than linking nowhere.

= 1.10.3 =
Housekeeping only — nothing changes on the site. The plugin now follows the shared BlueWorx project standard for linting, testing and packaging. The main plugin file is renamed to match the plugin folder, so WordPress switches the plugin off on update — reactivate it once under Plugins. Settings, banners and user data are untouched.

= 1.10.2 =
Banners floating in the top centre, bottom centre or middle of the screen are now much wider, with larger text and buttons, so they read as a proper banner rather than a small pop-up. Banners in the four corners are unchanged.

= 1.10.1 =
Banners now has its own item in the main admin menu instead of sitting inside BlueWorx Labs.

= 1.10.0 =
Banners: a new Banners screen lets you create promotional banners and choose who sees them. Pick the roles that can see each one, write the headline, hero text and sub text, add up to two buttons, and choose one of four looks. Banners can appear automatically on the portal, be dropped anywhere with a shortcode, or float over the page in one of seven positions. You can also set start and end dates, restrict a banner to certain pages, and let visitors dismiss it.

The built-in Level 4 banner has moved into this screen, so you can now edit its wording yourself. A ready-made banner offering Level 0 referees the Level 1 course is included and switched on.

= 1.9.0 =
User Database (/wso-user-database/) — new "WSO User Export" button for administrators. It downloads a fixed report with no options to set: name, email and country, then a pass/incomplete status and completion date for each of the seven courses, and the Level 3 status. WSO Reps do not see the button and cannot download the report. Can be switched off under BlueWorx Labs → Reporting.

= 1.8.5 =
User Database (/wso-user-database/) — fix: the Export CSV download left out the course completion columns, so the file never matched what Report Settings had been changed to show. The download now contains exactly the columns on screen.

= 1.8.4 =
User Database (/wso-user-database/): the "← Dashboard" link in the page header is now administrator-only. It points at wp-admin, which is not a destination WSO Reps should be sent to, so it is no longer rendered for them. Administrators are unaffected.

= 1.8.3 =
Referee Profile (/portal/referee-profile/) — fix: the Date Of Birth field rendered as a plain text box with no date picker, and the whole profile form appeared unstyled. `acf_form_head()` was only called when the [my_acf_user_form] shortcode could be found in the queried post's `post_content`, but the Referee Profile page is a SureDash "portal" Space whose `post_content` is empty — its layout lives in the page builder. The check therefore never matched, ACF enqueued none of its input assets, and the date picker had no JavaScript to initialise it. Builder-driven post types now qualify on post type, so ACF's assets load on those pages while ordinary pages still only load them when the shortcode is actually present. Saving was never affected (ACF processes submissions independently of `acf_form_head()`).

= 1.8.2 =
User Database (/wso-user-database/) — security: WSO Reps are now restricted to an allowlist of report fields (Country, Federation, Level 3 Status, Level 4 Approved, Tournament Accreditation, Latest WSO Course). Previously only PSA Group Communications was withheld, which left other user-profile fields — including personal data such as date of birth, gender, phone, and home address, plus internal identifiers — reachable by a Rep as table columns or via a crafted request. The restriction is enforced server-side at a single boundary, so it covers columns, filter chips, value dropdowns, sorting and the CSV export, and it fails closed: any field added in future is administrator-only until explicitly allowed for Reps. Administrators are unaffected and still see every field.

= 1.8.1 =
User Database (/wso-user-database/): the **Report Settings** column-configuration control is now administrator-only. WSO Reps get a fixed report view and no longer see the Report Settings button — their columns and filter chips are unchanged (they render from the same defaults), they simply can't reconfigure them.

= 1.8.0 =
Admin menu: **DataTalks Sync** and **BlueWorx Labs** are now top-level items in the main admin sidebar instead of sitting under Settings, each with its own icon. Their URLs (page slugs) are unchanged, so existing bookmarks still work.

User Database (/wso-user-database/): the per-course LearnDash completion data from the Course Report is now shown in the on-screen table as well as the CSV. Each course adds its Status (Passed / Incomplete / blank), Completion Date, and — for the courses that expire — Expiry Date, giving 19 course columns. They appear after the existing columns and can be toggled individually from a new "Course completion columns" group in Report Settings (all on by default). The columns are display-only (no sorting or filtering) and are country-scoped like the rest of the table, so a WSO Rep sees only their own country's users. The Course Report CSV and the table now share one column definition, so they cannot drift apart.

Report buttons: tidied the page-header button row — it now wraps cleanly instead of overflowing, and the Dashboard and Export CSV buttons no longer break onto two lines. The Pan-American regions read as "Pan-Am North" and "Pan-Am Central & South" in the report buttons and pickers instead of the raw "Panam_North" / "Panam_CS" keys (export filenames are unchanged).

Report downloads: the export rate limit is now per report instead of one shared 60-second lock per user, so downloading one report no longer blocks a different one. Previously a WSO Rep (or admin) who downloaded, say, their Country Report and then clicked Course Report within a minute was sent to a "Please wait a moment before downloading another report" page. Each report type (country, continent, tournament, course) now has its own throttle slot, and the window is shortened to 15 seconds so only repeated hits on the *same* report are held off.

= 1.7.1 =
Version bump to refresh the User Database page assets. The 1.7.0 JavaScript and CSS were served under an unchanged asset version, so caching layers could keep serving an earlier copy of user-database.js against the updated page markup — which left the table stuck on "Loading…" for WSO Reps (the stale script tried to bind to the Role filter the current page no longer renders for them). No functional code change from 1.7.0; the new version string forces browsers and CDNs to fetch the current script and styles.

= 1.7.0 =
User Database (/wso-user-database/): the page is now open to WSO Reps as well as administrators. Reps see only users in their own country — in the table, in the filter dropdowns, in the Site users total and in the CSV export — while administrators continue to see everyone. Added one-click report download buttons to the page header: Reps get their own country and continent reports, administrators get country, continent and (when the tournament export feature is enabled) tournament reports with a dropdown to pick the country, region or accreditation. The buttons ignore the table's filters, so a standard export never needs the table configured first. The tournament report is administrator-only because its data has no country dimension to scope by. A Rep whose profile has no country set now sees an explanatory notice instead of a silently empty table. Reps do not see the Role or PSA Group Communications columns — in the table, the filter bar, the Report Settings picker or their CSV — while administrators still see everything. The Latest Course column is labelled "Latest WSO Course". Added a Course Report download: a CSV of every user's LearnDash course completions — Passed/Incomplete status, completion date, and expiry date for the courses that expire (Level 1/2/3 after two years, Introductory and Tournament after three) — plus Federation, Country and Level 3 Status. Country-scoped like the other reports; administrators pick a country or all, Reps get their own.

= 1.6.3 =
Level 4 banner: the notice now appears on every portal page (any URL containing /portal/ — Subscription, Referee Profile, My Courses, etc.), not only the portal home. Restyled to sit centred within the portal content grid (max-width tied to --portal-home-grid-width, top margin only) with a tighter all-round 2% margin on mobile.

= 1.6.2 =
Level 4 banner: enrolled referees who haven't completed the Level 4 – Continental course now see the notice even when they are administrators. Previously the banner was suppressed for anyone with admin capabilities, so an enrolled-but-incomplete admin saw nothing (only the ?wso_level4_preview=1 override rendered it). Admin status now only drives the preview override and the console diagnostics, not whether the real banner shows. Non-enrolled and course-complete users still see nothing, as before.

= 1.6.1 =
Level 4 banner: added an admin-only preview override — append ?wso_level4_preview=1 to the /portal/ URL as a logged-in admin to force-render the banner regardless of enrolment/completion, for placement and styling checks. Also added admin-only browser-console diagnostics: the console reports whether the banner was inserted (and where in the portal), or, when it is hidden, the viewer's Level 4 state (logged in, admin, enrolled, completed). Regular referees see no console output.

= 1.6.0 =
Portal (/portal/): referees enrolled in the Level 4 – Continental course who haven't completed it now see an amber notice at the top of the portal explaining they are not yet a Level 4 referee until they finish the course and receive their certificate, with a button through to the course. It hides automatically on completion, is never shown to admins, and can be toggled off under Courses / LearnDash in the Labs settings.

= 1.5.1 =
User Database page (/wso-user-database/) filter-bar tweaks: the search box, Role dropdown and Rows selector now stay together on the first row, with the variable filter buttons (Country, Federation, Level 3 Status, Level 4 Approved, PSA Group Communications, Tournament Accreditation, WSO Level) wrapped onto their own second row. The "Config Report" dropdown now layers above the sticky filter bar and table header instead of being clipped behind them.

= 1.5.0 =
User Database page (/wso-user-database/): ACF value filters moved into the filter bar as dropdowns next to Role — for the fields that support filtering (Country, Federation, Level 3 Status, Level 4 Approved, PSA Group Communications, Tournament Accreditation, WSO Level), shown one per visible column. The column picker moved into the header between "Dashboard" and "Export CSV" and is renamed "Config Report"; the seven filterable fields now show as columns by default. Every column is now sortable (ascending/descending) except Role, including all ACF data columns (numeric fields sort numerically). Filtering behaviour and CSV parity are unchanged.

= 1.4.0 =
User Database page (/wso-user-database/): each ACF field you enable as a column now offers an inline value selector so you can filter the table and CSV export to specific values for that field. Choice fields list their defined options; text fields list the distinct values found in the data (cached, capped at 200 with in-list search). Selecting values in one field matches any of them (OR); selecting across fields requires all (AND). The table and export always reflect the same filtered set.

= 1.3.1 =
User Database page (/wso-user-database/) presentation tweaks: the Weglot language switcher injected into the standalone front-end page is now hidden (the page is admin-only), and the search/filter bar is now pinned to the top of the page while scrolling the user table.

= 1.3.0 =
Removed the SureCart integration from the User Database page (/wso-user-database/). The standalone table and CSV export now show WordPress and ACF user data only — the Subscription, Plan and Renews columns, the subscription status filter, the "Active subscriptions" and "SureCart updated" stat cards, and the "Refresh SureCart" button have all been removed, along with the on-demand SureCart customer/subscription fetch, its 15-minute snapshot cache and the matching uninstall cleanup. The site-wide SureCart features (the sc_customer customer role, paid-checkout WordPress profile creation, the Level 4/5 upgrade guard and the portal login redirects) are unchanged.

= 1.2.4 =
Resolved the Plugin Check text-domain findings at their root. The deployment package now ships under the hyphenated slug folder "blueworx-client-wso/", so the install folder, plugin slug and Text Domain header all match. This satisfies both Plugin Check rules at once — the Text Domain must be lowercase and hyphenated (an underscore trips the invalid-format error), and it must equal the slug (otherwise every translatable string reports a mismatch) — which the previous underscore install folder made mutually exclusive. The build script now packages from an explicit "blueworx-client-wso" slug, independent of the repository folder name, and the duplicate-folder admin notice now names the hyphenated folder.

= 1.2.3 =
Plugin Check compliance pass. Restored the valid text domain "blueworx-client-wso" (lowercase and hyphenated) in the plugin header and across all translatable strings; the 1.2.2 change to the underscore form "blueworx_client_wso" reintroduced the invalid-text-domain-format error, because the Text Domain header must be lowercase letters, numbers, and hyphens regardless of the install-folder name. Fixed the deployment package so it ships only production files (main plugin file, uninstall routine, includes/, assets/, readme) — the previous archive bundled the entire development workspace (.superpowers/, .claude/, .agents/, docs/, and dotfiles), which was the source of the bulk of the Plugin Check findings. Added a repeatable build script that packages from an explicit allowlist to prevent development files from being shipped again.

= 1.2.2 =
Plugin Check compliance pass. Aligned the text domain to the plugin slug "blueworx_client_wso" across the plugin header and every translatable string (the previous hyphenated "blueworx-client-wso" did not match the install folder). Hardened superglobal handling: the login/profile redirect logic now runs `$_SERVER['REQUEST_URI']` through `sanitize_text_field()`, and the Federation API now unslashes and sanitises the inbound `HTTP_AUTHORIZATION` header before use. Documented and scoped the remaining sniff exceptions — the trusted-constant report VIEW name in the CSV streamer and the bounded, transient-cached user lookup by federation id in the Federation API — to precise phpcs:ignore directives, and prefixed the uninstall routine's local variables with the plugin namespace.

= 1.2.1 =
Security hardening for the front-end ACF profile form (snippet 09). Non-privileged submissions are now clamped to the submitter's own user object via an `acf/pre_save_post` filter, so a logged-in user cannot post a different user ID to overwrite another member's profile regardless of the installed ACF version. The `country` field — which the region-scoped report export authorises against — is now set-once for non-admins: a blank value can still be set during onboarding, but an established country is preserved, preventing a user from pivoting their export scope to another region by editing their profile. Administrators (`edit_users`) are unaffected and can still correct a member's country.

= 1.2.0 =
Imported the 24 legacy WSO "Code Snippets" into the plugin as individually toggle-able features, tracked on the renamed "BlueWorx Labs" settings page. Each snippet is now gated by a single `blueworx_labs_features` option so site owners can enable or disable individual behaviours without touching code. Security hardening across the board: the tournament bracket export and Federation API are no longer publicly accessible endpoints; the reporting CSV exports enforce real capability checks (`export_wso_reports`) and nonce verification, with per-user rate-limiting to prevent abuse; ACF field reads are guarded against missing fields; CSV-injection protection is extended to cover whitespace- and tab-prefixed formulas; and all debug output has been removed from production code.

= 1.1.2 =
Plugin Check compliance pass. Renamed the text domain to the valid "blueworx-client-wso" slug (lowercase and hyphenated) across the plugin headers and all translatable strings. The standalone User Database page now registers and enqueues its CSS/JS through wp_enqueue_style()/wp_enqueue_script() (with the config passed via wp_add_inline_script) instead of hardcoded tags, and prints only its own handles. Bumped the "Tested up to" header to the current WordPress version, and scoped the remaining sniff exceptions (set_time_limit on the streaming CSV export, the WP_User_Query exclude argument, and the fully-prepared dynamic IN() user-email lookup) to precise, documented phpcs:ignore directives.

= 1.1.1 =
Code-review hardening of the 1.1.0 work. DataTalks sync no longer double-sends or blocks the request: when an identical push is already queued (via Action Scheduler or WP-Cron) it is treated as scheduled instead of falling through to a second schedule or a synchronous send. User Database fixes: the "No subscription" filter no longer lists every user when the SureCart snapshot fails to load; the SureCart snapshot now warns when a very large store is truncated instead of silently capping; the "Site users" total uses a cached, site-scoped count (correct on multisite); subscription plan de-duplication no longer drops a plan whose name is a substring of another; and the CSV export pages by ascending ID so large downloads stay complete. Also strengthened the CSV-injection guard against whitespace/tab/CR-prefixed formulas, cached the active-subscription count with the snapshot, added a save-failure notice to staff drag ordering, and de-duplicated shared admin code.

= 1.1.0 =
Reworked the User Database for large sites: it now opens as a standalone, admin-only full-screen page at /wso-user-database/ instead of inside wp-admin, and loads users through real server-side pagination so only the rows on screen are queried (previously every user was loaded into memory at once, which timed out on large sites). SureCart data is now fetched on demand — only when refreshing, applying the subscription filter, or exporting — instead of on every load, and the CSV export streams in batches so it no longer exhausts memory. Hardened the rest of the plugin: fixed a fatal error when saving the WSO Enhancements settings with the checkout toggle off, stopped resolving the SureCart dashboard page and ACF approval field on every front-end request, made the Level 4/5 guard script scan the page far more cheaply, improved SureCart value extraction so subscription status is read correctly, and centralised the plugin version.

= 1.0.20 =
Renamed the plugin to "BlueWorx Labs | World Squash Officiating" on the WordPress plugins screen and bumped enqueued asset versions.

= 1.0.19 =
Resolved Plugin Check findings: matched the text domain to the plugin slug, moved the staff ordering and Level 4/5 guard scripts and styles into enqueued asset files (removing heredoc and inline-output usage), escaped a thrown SureCart error message, documented the CSV download output stream, and updated the supported WordPress version.

= 1.0.18 =
Added a "Plugin functions" panel to the WSO Enhancements settings page that records every feature the plugin introduces across DataTalks Sync, WSO Enhancements and the User Database, with live on/off status for toggle-controlled features.

= 1.0.17 =
Hardened and optimised the plugin: the user database now loads users in memory-bounded batches, the DataTalks secret key is no longer rendered back to the browser, the customer-role backfill runs once in the background instead of on every settings load, shared admin styles moved to a stylesheet, translations now load, and an uninstall routine removes stored options and the cached API history.

= 1.0.16 =
Updated the plugin package to use the blueworx_client_wso folder name.

= 1.0.15 =
Prevented duplicate plugin folders from causing a fatal class error.

= 1.0.14 =
Added a searchable, sortable and exportable user database for WordPress, SureCart and ACF data.

= 1.0.13 =
Improved staff ordering permissions, protected filtered staff views, limited Level 4 scanning to the SureCart dashboard, and moved DataTalks sync to the background.

= 1.0.12 =
Fixed WSO staff drag sorting starting before the admin list had loaded.

= 1.0.11 =
Added drag-and-drop menu order sorting for WSO staff.

= 1.0.10 =
Improved Level 4/5 upgrade hiding for delayed SureCart rendering.

= 1.0.9 =
Added pagination to the DataTalks API history table.

= 1.0.8 =
Added browser console proof logs for Level 4/5 upgrade hiding.

= 1.0.7 =
Added Level 4/5 upgrade approval checks for SureCart subscriptions.

= 1.0.6 =
Added paid SureCart checkout profile creation and separated DataTalks and WSO functions.

= 1.0.5 =
Simplified the WSO Enhancements role panel layout.

= 1.0.4 =
Added the WSO Enhancements settings page and SureCart customer role protection.

= 1.0.3 =
Renamed the plugin and added a separate live toggle for LearnDash course completion sync.

= 1.0.2 =
Added LearnDash course completion sync for latest course.

= 1.0.1 =
Updated DataTalks settings layout, live integration toggle, API history, and ACF profile sync.

= 1.0.0 =
Initial version.
