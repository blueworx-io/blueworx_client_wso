# Design: Import & Audit WSO Code Snippets

**Date:** 2026-06-24
**Branch:** `import-wso-code-snippets`
**Source:** `world-squash-officiating.code-snippets.json` (24 active snippets, exported from the "Code Snippets" plugin)
**Target plugin:** `blueworx-client-wso` (currently v1.1.2)

## 1. Goal

Move all 24 active WSO "Code Snippets" into the structured plugin so the Code Snippets plugin can eventually be retired. Each snippet must:

1. **Work as originally intended** — observable behaviour and every site-specific value (ACF field names, page IDs/URLs, SureCart price IDs, role slugs, WP Data Tables view names, country/region lists, PSA OAuth params, course-ID maps) preserved exactly.
2. **Be optimised for the site** — improved security, performance, and WordPress best-practice **without** changing observable behaviour, *except* where original behaviour is an outright security hole (see §6), which we fix under the agreed **secure-by-default** decision.

Two additional requirements from the user:

- Every snippet is **added and tracked** on the existing settings page (`Settings → …`, slug `blueworx-wso-enhancements`), as a **per-snippet on/off toggle** with a status indicator.
- The settings page is **renamed to "BlueWorx Labs"** (menu label + page `<h1>`); the slug `blueworx-wso-enhancements` is kept so the existing bookmarked URL keeps working.

## 2. Decisions (agreed)

- **Tracking/control:** per-snippet toggles (persisted), grouped by module, surfaced in the renamed page.
- **Overlaps:** fold into existing code — one implementation, no duplicate hooks.
- **Delivery:** phased by domain, with a review checkpoint after each phase.
- **Insecure originals:** **secure-by-default** — fix auth on export endpoints, scope continent export to the caller's region, fix role-as-capability checks, ship the riskiest features OFF by default. This intentionally changes who can access those endpoints.
- **Federation API (snippet 41):** admin-only for now (real capability check), shipped OFF; no external/NGB API-key access in this import.

## 3. Architecture

The plugin uses plain (non-namespaced) `final` classes, each instantiated once in `blueworx-datatalks-registration.php`, hooks wired in the constructor, settings stored as a single option array per feature, settings UI built with the `BlueWorx_Admin_Settings_Style` trait, and a "Plugin functions" inventory in `BlueWorx_WSO_Enhancements`. The import follows these conventions.

### 3.1 New files

| File | Responsibility |
|---|---|
| `includes/class-blueworx-learndash.php` | Cert-expiry shortcode (06), assignment uploads on profile (40) |
| `includes/class-blueworx-user-screen.php` | Admin user-list/profile tweaks (15, 16, 21, 22, 29) + front-end ACF profile form (09) |
| `includes/class-blueworx-frontend.php` | Front-end redirects, shortcodes & display tweaks (27, 30, 31, 48, 52, 53, 59, 61, 62, 63) |
| `includes/class-blueworx-reporting.php` | Unified CSV export endpoints + dashboard buttons (32, 33, 36, 56) |
| `includes/class-blueworx-federation-api.php` | `wso/v1/user-by-id` REST endpoint (41) |
| `includes/trait-blueworx-csv-export.php` | Shared CSV streaming + `protect_csv_value()` (extracted from User Database) |
| `includes/class-blueworx-config.php` (or constants block) | Centralised site-specific config (URLs, OAuth, ACF field names, role slugs, course map, region map, country tiers) |
| `assets/*.css` / `assets/*.js` | Extracted inline styles/scripts (user-screen CSS, Role→Level relabel, SSO button text, country debug removed) |

### 3.2 Changed files

| File | Change |
|---|---|
| `class-blueworx-wso-enhancements.php` | Rename page → "BlueWorx Labs"; convert "Plugin functions" panel into a per-snippet toggle registry; add password-email suppression (57); register the new feature toggles; expand `get_function_inventory()` to include all imported snippets. |
| `class-blueworx-user-database.php` | Extract `protect_csv_value()` + the guarded ACF read (`get_acf_value()`) into shared trait/helper so reporting, columns, and the federation API reuse them. |
| `blueworx-datatalks-registration.php` | `require_once` + instantiate the new classes; bump version. |
| `readme.txt` | Changelog entry; version bump. |
| `uninstall.php` | Remove new option keys + transients. |

### 3.3 Shared helpers (DRY)

- **Guarded ACF read** — lift the pattern from `class-blueworx-user-database.php:1169` (`function_exists('get_field')` → fallback `get_user_meta`). Reused by 09, 16, 29, 36, 41, 53, 62.
- **CSV hardening** — `protect_csv_value()` (`class-blueworx-user-database.php:1207`) + streaming preamble (`nocache_headers`, BOM, `nosniff`, `noindex`, batched output). Reused by 32, 33, 56.
- **Cached `count_users()`** — pattern from `count_total_users()` (`class-blueworx-user-database.php:756`). Reused by 29.
- **Per-request memoised ACF access** — pattern from `resolve_level_4_access()` (`class-blueworx-wso-enhancements.php:624`). Reused by 53, 62.

### 3.4 Toggle storage

Each module owns one option array (e.g. `blueworx_frontend_settings`) keyed by snippet slug → `'1'`/`'0'`. Hooks/shortcodes/endpoints register only when their toggle is enabled. Defaults preserve current site behaviour (everything the snippets do today stays on), except the three OFF defaults in §5.

## 4. Per-snippet specification

For each: **preserve** (load-bearing values), **toggle default**, **fold/overlap**, **changes** (security/perf, behaviour-preserving unless flagged ⚠ behaviour-change).

### Phase 1 — Courses / LearnDash

- **06 Certificate expiry** — `[cert_expire]` wraps an inner `[courseinfo show="completed_on" format="Y-m-d"]`; computes completion + `offset` via `strtotime`, reformats with `format`. Preserve: defaults `offset="+2 years"`, `format="M j, Y"`. Default ON. No overlap. Changes: named callback; `shortcode_atts()` defaults; guard inner result (`strtotime` false → return `''`) so inactive LearnDash can't emit a 1970 date; keep PHP `date()` (not `wp_date()`) to stay byte-identical.
- **40 Assignment uploads on profile** — `show_user_profile`/`edit_user_profile`, `manage_options`-gated, lists `sfwd-assignment` posts authored by the user, linking to each post's **edit** screen. Preserve: post type `sfwd-assignment`, `manage_options`, link = `get_edit_post_link()`. Default ON. No overlap (could be a method on this class). Changes: class method; add `no_found_rows`/skip term+meta cache; rename misleading `$file_url`→`$edit_link`; add `rel="noopener noreferrer"` (⚠ tiny HTML change — acceptable hardening). Keep `posts_per_page => -1` (behaviour) but flag for optional cap.

### Phase 2 — User profile & admin

- **09 Front-end ACF profile form** — `[my_acf_user_form field_group="<id>"]`, `acf_form_head()` on `init`, `acf_form()` bound to `user_<id>`. Preserve: shortcode tag, `field_group` int attr, submit label "Update Profile", `?updated=true` redirect, JS required-field alert. Default ON. Overlap: front-end save already triggers DataTalks sync via `acf/save_post` — leave that wiring intact (desirable). Changes: guard `acf_form_head`/`acf_form` with `function_exists`; only call `acf_form_head()` when the queried page actually contains the shortcode (`has_shortcode`); enqueue the JS via `wp_add_inline_script` against a handle; drop the two empty `acf.addAction` no-ops.
- **15 User-page CSS** — `admin_head` `<style>` on `users.php` only. Preserve verbatim: column widths (`.column-categories/.column-rel/.column-response/.column-role/.column-tags` 40%), hidden selectors (`#suremembers_access_group_top/bottom`, bulk-action submit/select, `#show-settings-link`), disabled ACF field keys `#acf-field_65475d4b10a77`, `#acf-field_64b53587e6efd`, `#acf-field_6498891f05c4d`, `#acf-field_6498892905c4e`. Default ON. Changes: move CSS to `assets/`, enqueue on `$hook === 'users.php'`; namespace; comment that the ACF `field_*` keys are brittle.
- **16 ACF columns on Users list** — `manage_users_columns` + `manage_users_custom_column` adding **Federation** (`federation`) and **Latest Course** (`latest_course`). Default ON. **Fold:** both fields already in User-Database known-fields map; reuse the shared guarded+escaped ACF read. Changes (security): **escape output** with `esc_html()` (current code is a stored-XSS vector in admin); add `function_exists('get_field')` guard.
- **21 Hide unused profile elements** — two `admin_head` CSS blocks. Preserve verbatim: profile `:nth-child` selectors (tables 6/12/27/31, h2 5/11/30, `#e-notes`) and role-nav selectors (`.subsubsub .sc_shop_manager/.sc_shop_accountant/.sc_shop_worker/.group_leader`). Default ON. Changes: move to enqueued CSS gated to `profile.php`/`user-edit.php` (profile rules) and `users.php` (nav rules) instead of every admin page; keep selectors verbatim; comment the `:nth-child` brittleness.
- **22 Role→Level relabel** — `gettext` filter `'Role'`→`'Level'` + `admin_footer` jQuery `setInterval` relabel of profile Roles label. Preserve: mapping, selector `#your-profile > table:nth-child(8) > tbody > tr.user-role-wrap > th > label`. Default ON. Overlap: same "Level" vocabulary as `translate_user_role()`. Changes (perf/correctness): scope the `gettext` callback to admin + core text domain so it doesn't clobber unrelated "Role" strings site-wide; replace the 1s `setInterval` with a one-shot `DOMContentLoaded`/`MutationObserver` that disconnects after relabel, gated to profile/user-edit; enqueue as a file.
- **29 Role totals on Users list** — `views_users` adds count links for 14 roles + synthetic `non_sc_customer`. Preserve verbatim: full role→label map (administrator, author→"WSO Rep", sc_customer→"New Referee", wso_level_0..3, wso_appraiser, wso_level_45→"WSO Level 4+", wso_tournament, wso_introductory, wso_admin, squash57_-_fast_track, non_sc_customer→"Non User"), link param `sc_customer_exclude=1`. Default ON. **Fold:** reuse cached `count_users()`. Changes (perf/security): hoist `count_users()` out of the loop (called 13× today); `$wpdb->prepare()` + WPCS caching annotation for the `non_sc_customer` query (or derive from `count_users()` totals); `esc_url()`/`esc_html()`. Keep the `sc_customer_exclude=1` link target as-is (no handler exists today — preserve current behaviour; note as known dead link).

### Phase 3 — Frontend display & redirects

Centralise these constants once (used across the module): host `https://worldsquashofficiating.com`; paths `/portal/`, `/customer-dashboard/`, `/portal-login/`, `/portal/referee-profile/`, `/customer-dashboard/register-success/`; PSA OAuth base `https://account.psasquashtour.com/oauth/authorize`, `client_id=M04EkdsDkt0IziiG9B7qRcULR-gev1HkTQAob3ggLY8`; SSO selector `.mo_oauth_login_button_text_widget`; ACF fields `federation/country/date_of_birth/gender`.

- **27 Author→301** — `template_redirect`, `is_author()` → `wp_redirect(home_url(), 301)`. Default ON. Changes: named method; keep 301; optional `wp_safe_redirect` (internal target, identical behaviour).
- **30 Hide Weglot switcher (admin)** — `admin_head` CSS `#weglot-switcher-1{display:none!important}`. Default ON. Changes: drop redundant `is_admin()`; move rule into enqueued admin CSS; keep `#weglot-switcher-1` exactly (don't broaden).
- **31 Country tiers** — `body_class` adds `tier-1/2/3` from `HTTP_X_FORWARDED_COUNTRY`; default/unknown → `tier-1`. Preserve **byte-for-byte** the three country lists (incl. the dead `'isle of man'` spacing quirk) and the tier-1 fallback. Default ON (**structural** — theme CSS depends on `tier-*`). Changes: lists → class constant declared once; drop the pointless `array_map('strtolower')` on already-lowercase literals; **remove** the `wp_head` `console.log` of the geo header (debug); note the header is client-spoofable (acceptable for cosmetic tiering only).
- **48 Hide "Category:" prefix** — `get_the_archive_title` filter → `single_cat_title('', false)` on `is_category()`. Default ON. Changes: named method only.
- **52 Login redirects** — `template_redirect`: `/portal-login/`→`/customer-dashboard/`; logged-in `/customer-dashboard/`→`/portal/`. Default ON (**structural**). Changes (security): **delete** the `<script>console.log(...)</script>` blocks that echo the logged-in user's roles into every page; `wp_unslash` + `strtok($uri,'?')` URI normalisation; `wp_safe_redirect`; URLs from centralised config.
- **53 Level-3 banner** — `[acf_show_user field="..."]…[/acf_show_user]`: shows enclosed content only when logged in, role `wso_level_3`, and ACF field `!== 'Passed'`. Preserve: tag, role slug `wso_level_3`, sentinel `'Passed'` (case-sensitive), `do_shortcode` on inner content. Default ON (**structural** — live pages contain the tag). **Fold:** reuse Level-4 ACF read pattern. Changes (security): add `function_exists('get_field')` + `get_user_meta` fallback (fixes fatal when ACF off); constants for role/field/sentinel; optional `sanitize_key()` on `field`.
- **59 Register link** — `[wso_register_link]`, logged-out only, PSA OAuth signup URL. Preserve verbatim: OAuth base, `client_id`, `redirect_uri=https://worldsquashofficiating.com/customer-dashboard/register-success/`, `response_type=code&prompt=signup`, `esc_url()`. Default ON. Changes: constants; class method.
- **61 Dashboard button** — `[wso_dashboard_button]`, logged-in only, links `/portal/`. Preserve verbatim markup/classes (`uicore-cta-wrapper`, `uicore-btn uicore-inverted`, `elementor-button-text`). Default ON. Changes: `/portal/` from config; keep classes exactly.
- **62 Redirect incomplete users** — `template_redirect`: logged-in non-admin with incomplete profile → `/portal/referee-profile/`; "complete" = `federation/country/date_of_birth/gender` all non-empty; `[profile_completion_banner]` shortcode. Preserve: required field list, target URL. **Default OFF** (gates the whole site; opt-in). Changes (security/perf): add `function_exists('get_field')` guard + `get_user_meta` fallback (fixes front-end fatal when ACF off); ⚠ replace `current_user_can('administrator')` bypass with `current_user_can('manage_options')` (secure-by-default — changes who is exempt); per-request memoised completeness; `wp_unslash` URI.
- **63 SSO button text** — head JS strips `"SSO"` from `.mo_oauth_login_button_text_widget`, `MutationObserver` until found. Preserve: selector, `'SSO'` literal. Default ON. Changes: port as enqueued/printed head asset (front-end only); **strip** `console.*` debug; add observer disconnect/timeout so it can't observe the whole document indefinitely.

### Phase 4 — Reporting (unify on snippet 56's hardened pattern)

All three exports become one service using the secure template: login + capability check, nonce, per-user rate limit (transient `wso_export_rl_<id>`, 60s), output-buffer clear, `nocache_headers()`, UTF-8 BOM, `X-Content-Type-Options: nosniff`, `X-Robots-Tag: noindex`, batched DB streaming, and **`protect_csv_value()` on every cell** (the one gap in all three originals). Registered via `admin-post`/rewrite, not `wp_loaded` global.

**Export capability:** define a dedicated `export_wso_reports` capability granted on activation to the roles that can export today (administrator + the national-rep `author` role) and check that, instead of the broken role-as-capability strings. This preserves the intended audience while removing the bug. (Continent export additionally scopes to the caller's own region.)

- **32 Course export** — view `WSO_Course_Reporting`, filter col `Country`, flag `export_courses=1`, filename `data_export_<country|all>_F_Y.csv`. Default ON. ⚠ Replace `current_user_can('administrator'|'author')` with a real capability (secure-by-default).
- **33 Tournament export** — view `WSO_Tournament_Reporting`, filter col `` `Tournament Accreditation` ``, flag `export_tournament=1`, filename `tournament_export…_F_Y.csv`. **Default OFF.** ⚠ Currently **fully public** — add login + capability gate (secure-by-default; anonymous users lose access).
- **56 Continent export** — view `WSO_Course_Reporting`, `export_region=<key>`, nonce `wso_export`. Preserve **byte-for-byte** the region map (`africa/asia/europe/oceania/panam_north/panam_cs` + labels, incl. `Panam_North`/`Panam_CS` casing and the **`Nederlands`** misspelling and comma-containing country names). Default ON. ⚠ Scope `export_region` to the caller's own resolved region (or capability) — currently any logged-in user can export any region (secure-by-default). Add `protect_csv_value()`.
- **36 National-rep button** — `[user_reporting_shortcode]`, logged-in admin/author, links snippet 32 with `country` prefilled. Preserve: tag, `country` ACF field, link text "Download User Report", Elementor classes. Default ON. **Fold** with 56's button shortcode. Changes: `function_exists('get_field')` guard; `home_url()`+`add_query_arg` (so staging doesn't point at prod) ⚠ emitted URL differs off-prod; add `_wpnonce` to match the now-nonce-protected endpoint; align capability with the endpoint.

### Phase 5 — Federation API

- **41 `wso/v1/user-by-id`** — GET, looks up one user by `ngb_id` (`national_governing_body_id`) → `psa_membership_id` → `psa_membership_id_2025`; returns display name + ACF (`spin_code`, `federation`, `country`, `latest_course`, `level_3_status`, the IDs) + LearnDash course-progress (remote `ldlms/v2` call, course-ID→name map), transient-cached 300s. Preserve verbatim: namespace `wso/v1`, route `/user-by-id`, all meta keys, course-ID map (2271/4886/3468/3282/2039/1802/1085 → names), 300s TTL. **Default OFF.** Changes (security): ⚠ replace `current_user_can('administrator')` permission_callback with `current_user_can('manage_options')`; guard ACF (reuse `get_acf_value()` pattern); move the external LearnDash host to a constant/option and **replace the caller `Authorization`-header passthrough with a server-held credential** (default to current behaviour only if none configured); validate ID input format; don't cache the course-progress error branch. No external API-key access in this import.

### Phase 6 — Email

- **57 Suppress password emails** — `send_password_change_email`/`send_email_change_email`/`retrieve_password_notification_email` → false; `remove_action('after_password_reset','wp_password_change_notification')`. Default ON. Fold into `BlueWorx_WSO_Enhancements`. Changes: register behind a setting (default '1' = current behaviour); register the `remove_action` on a late hook (`init`) for load-order safety; keep `__return_false` (preserves behaviour).

## 5. Toggle defaults summary

ON (21): 06, 09, 15, 16, 21, 22, 27, 29, 30, 31, 32, 36, 40, 48, 52, 53, 56, 57, 59, 61, 63.
OFF (3, opt-in): **33** (was public), **41** (PII endpoint), **62** (site-wide gate).
Total: 24.

## 6. Settings page ("BlueWorx Labs")

- Rename `add_options_page()` title + menu label + `<h1>` to "BlueWorx Labs"; keep slug `blueworx-wso-enhancements`.
- Replace the static "Plugin functions" inventory with a grouped **toggle registry**: one section per module, each row a snippet with name, description, an on/off `blueworx-switch`, and a live status (Active / Disabled / Always-on). Existing always-on structural features (role enforcement, staff ordering, Level-4 guard, user database, signed API history) remain listed as "Always on".
- Persist toggles via `register_setting` + sanitisers per module option array; default values reproduce §5.

## 7. Phasing & checkpoints

Implement in the six phases above, each a reviewable unit. After each phase: lint (once, presented not auto-fixed), and a checkpoint for staging verification. Behaviour-changing items (⚠) are concentrated in Phases 3–5 and are all the agreed secure-by-default fixes.

## 8. Verification

No WordPress runtime is available locally, so per-phase verification is: (a) PHP lint (`php -l`) on every changed file; (b) static review against this spec (values preserved, hooks gated by toggle, ACF guarded, output escaped, exports hardened); (c) WordPress Plugin Check / PHPCS parity with the existing codebase; (d) user smoke-tests on staging at each checkpoint (toggles flip features; exports require auth; redirects work; shortcodes render). Live behaviour confirmation is the user's staging step.

## 9. Out of scope

- External NGB API-key access for the federation endpoint (deferred).
- Re-architecting existing always-on features.
- Removing/disabling the original Code Snippets entries on the live site (operational step for the user once parity is confirmed).
- Fixing the snippet-29 `sc_customer_exclude=1` dead link (preserve current behaviour).

## 10. Deployment

Per WordPress-plugin convention: bump version (minor — this is a large feature import, target **1.2.0**), keep `BLUEWORX_CLIENT_WSO_VERSION` and `readme.txt` in sync, update the changelog, extend `uninstall.php` for new options/transients, and produce the deployment zip at session end.
