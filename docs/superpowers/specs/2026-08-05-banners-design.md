# Banners — design

**Date:** 2026-08-05
**Status:** Approved for planning
**Feature slug:** `banners`

## Goal

Give WSO admins a "Banners" section in wp-admin where they can create and target
promotional banners themselves, instead of a developer hardcoding each one. The
first banner offers Level 0 referees the chance to upgrade.

Two hardcoded banners exist today (Level 3 shortcode, Level 4 portal injection).
Both are migrated into the new system and the old code is removed.

## Design source

Claude Design project `9417660c-b9fd-4215-ba5c-cbc95702aebc`, file
`templates/banners/Banners.dc.html`. It defines three hero directions plus a
dismissible in-app strip, in dark and light themes.

Design tokens taken from that file:

| Token | Dark | Light |
| --- | --- | --- |
| Surface | `#080c23` | `#ffffff` |
| Title | `#ffffff` | `#011d3e` |
| Sub text | `#a7b8d4` | `#26304a` |
| Eyebrow / accent | `#f4e725` | `#011d3e` |
| Rule | `rgba(255,255,255,.18)` | `#d8dfe9` |

Typeface is Inter (400/600/700). Headlines are uppercase, tight tracking
(`-.027em`). Yellow `#f4e725` is reserved for the primary CTA and the eyebrow —
nothing else. Hero tints are the radial/linear gradient pairs `--tA`…`--tD` in
the design file, one per direction.

Reference sizes in the design: hero 1920×480, leaderboard 728×90, mobile
390×220. These are proportions to match, not fixed dimensions — the rendered
banner is fluid and collapses to the mobile treatment at narrow widths.

## Architecture

PHP owns the decision and the markup. Three delivery paths share one resolver
and one renderer:

```
Banner posts ──▶ Visibility resolver ──▶ Renderer ──▶ ┬─ Shortcode (inline)
                 (viewer + placement)    (escaped HTML) ├─ Footer (floating)
                                                        └─ Portal (JS placement)
```

Rejected alternatives: rendering everything in JavaScript (markup leaves PHP,
shortcode breaks without JS); rendering everything server-side including the
portal (SureDash renders the portal client-side, so a content filter lands in
the wrong place — this is why the current Level 4 banner already uses JS).

## Data model

Custom post type `bw_banner`, labelled "Banners", registered as a submenu of the
existing BlueWorx Labs menu. `public => false`, `show_ui => true`,
`supports => ['title', 'page-attributes']`. The post title is the internal
admin-only name and is never rendered to visitors.

Menu order (`page-attributes`) sets display order when several banners match.

All other configuration is post meta, in a single metabox with four blocks.

### Content

| Meta key | Type | Notes |
| --- | --- | --- |
| `_bw_eyebrow` | string | Small uppercase label above the headline. Optional. |
| `_bw_headline` | string | Required. Rendered uppercase by CSS. |
| `_bw_hero_text` | string | Long supporting paragraph. |
| `_bw_sub_text` | string | Short one-line variant, used on narrow crops and on the Strip type. |
| `_bw_btn1_label` | string | Primary CTA. Button omitted entirely when blank. |
| `_bw_btn1_url` | string | Stored via `esc_url_raw`. |
| `_bw_btn2_label` | string | Secondary CTA. Button omitted when blank. |
| `_bw_btn2_url` | string | Stored via `esc_url_raw`. |

### Appearance

| Meta key | Values | Notes |
| --- | --- | --- |
| `_bw_type` | `stacked` \| `split` \| `centered` \| `strip` | Direction A / B / C / in-app strip. Default `stacked`. |
| `_bw_theme` | `dark` \| `light` | Default `dark`. |
| `_bw_align` | `left` \| `center` | Hero types only; ignored for `strip` and forced to `center` for `centered`. |
| `_bw_tone` | `notice` \| `scheduled` \| `event` | Strip type only. Default `notice`. |

### Placement

| Meta key | Values | Notes |
| --- | --- | --- |
| `_bw_placement` | `portal` \| `shortcode` \| `floating` | Default `portal`. |
| `_bw_position` | `top-left` \| `top-center` \| `top-right` \| `center` \| `bottom-left` \| `bottom-center` \| `bottom-right` | `floating` only. Default `bottom-right`. |
| `_bw_paths` | string | Newline-separated URL path fragments. Blank = no restriction. Matched with `strpos` against the request path, same technique as `is_portal_page()`. |

These are the seven slots requested: the four corners, top and bottom centre,
and dead centre. `center-left` and `center-right` are not offered.

### Visibility

| Meta key | Type | Notes |
| --- | --- | --- |
| `_bw_roles` | array of role slugs | Checkbox list. Empty = show to nobody (fails closed). |
| `_bw_dismissible` | `1` \| `0` | Default `1` for `strip` and `floating`, `0` for portal heroes. |
| `_bw_start` | `Y-m-d` or blank | Blank = no lower bound. |
| `_bw_end` | `Y-m-d` or blank | Blank = no upper bound. |

Role list offered in the picker, matching the labels already used on the Users
screen, plus one pseudo-role:

`administrator`, `author` (WSO Rep), `sc_customer` (New Referee), `wso_level_0`,
`wso_level_1`, `wso_level_2`, `wso_level_3`, `wso_appraiser`, `wso_level_45`,
`wso_tournament`, `wso_introductory`, `wso_admin`, `squash57_-_fast_track`, and
`__logged_out__` (Logged-out visitors).

## Visibility resolution

The decision is a pure function with no WordPress calls, following the existing
`BlueWorx_LearnDash::should_show()` pattern so it is unit-testable outside
WordPress. WordPress glue gathers the inputs and calls it.

A banner shows when **all** of these hold:

1. Post status is `publish`.
2. `_bw_start` is blank or today is on/after it, **and** `_bw_end` is blank or
   today is on/before it. Compared in the site's timezone via
   `wp_date('Y-m-d')`.
3. The viewer's role is ticked. A logged-in user matches if **any** of their
   roles is ticked. A logged-out visitor matches only `__logged_out__`.
4. `_bw_paths` is blank, or the request path contains one of the fragments.
5. `_bw_placement` matches the placement being rendered.
6. The banner is not dismissed for this viewer.

Matching banners are returned in ascending `menu_order`, then post date. All
matches render — there is no "one banner wins" suppression.

Failure is always toward hiding: a missing headline, an unknown type, or an
unreadable meta value drops the banner rather than rendering something broken.

## Rendering

One renderer maps a banner record to escaped HTML. Four layouts:

- **Stacked** — eyebrow, display headline, hero text, buttons; aligned per
  `_bw_align`. The default.
- **Split rule** — yellow keyline and headline on the left, a hairline divider,
  eyebrow/hero text/buttons on the right. Collapses to a single column below the
  breakpoint.
- **Centered marque** — symmetrical, eyebrow flanked by hairlines, everything
  centred.
- **Strip** — slim horizontal bar: tone pill, headline, sub text, button 1 as a
  text link, dismiss ×. Tone drives the three colourways in the design.

Buttons: button 1 is the solid yellow CTA (`#f4e725` on `#080c23`). Button 2 is
outlined — transparent fill, `--ru` border, title-coloured text — so yellow
stays reserved for a single action. Either is omitted when its label is blank.

Responsiveness: hero types use the full treatment above 900px and the mobile
crop below it (smaller headline, `_bw_sub_text` in place of `_bw_hero_text`,
stacked buttons). There is no separate mobile record to configure.

Output escaping: `esc_html` on every text field, `esc_url` on both button URLs,
`esc_attr` on type/theme/position class names. No user-supplied HTML is
accepted in any field.

### Delivery

**Shortcode** — `[wso_banner id="123"]` renders that banner inline when the
viewer passes the checks, otherwise returns `''`. `id` is required; an unknown
or non-matching id yields nothing.

**Floating** — on `wp_footer`, matching `floating` banners print into a fixed
container per position slot. Slot containers are only emitted when they have
content.

**Portal** — mirrors the current Level 4 banner exactly. PHP resolves and builds
the HTML, passes it as a JSON payload to `assets/banners.js`, which inserts it
after `.portal_header` (falling back to the top of the portal main column, then
`.portal-body-container`) and watches for late SureDash rendering with a
`MutationObserver` and a 10-second cutoff.

Admin-only diagnostics carry over from the Level 4 banner: users with
`manage_options` get a console report of what rendered or why it did not, and
`?wso_banner_preview=<id>` force-renders one banner regardless of its rules so
placement and styling can be checked on the live portal. Neither is ever exposed
to regular referees.

### Assets

`assets/banners.css` is enqueued only on requests where at least one banner
matched. `assets/banners.js` is enqueued only for portal placements (or for any
admin on the portal, so diagnostics still report). Dismissal logic ships in the
same script.

## Dismissal

Applies when `_bw_dismissible` is `1`. Clicking × hides the banner immediately
and POSTs to a REST route `blueworx/v1/banner-dismiss` with the banner id, a
nonce, and the standard REST cookie auth.

- Logged in: stored in user meta `_bw_dismissed` as an array of banner ids.
- Logged out: stored in a cookie `bw_banner_dismissed`, a comma-separated id
  list, one year expiry.

The resolver filters dismissed banners out server-side on the next request, so a
dismissed banner never flashes on reload.

## Migration of the existing banners

On upgrade the plugin runs a one-time migration, guarded by the option
`blueworx_banners_migrated`. It creates the published Banner posts and then
removes the `level4_banner` feature toggle. If a post already exists (tracked by
a `_bw_migrated_from` meta value) it is skipped, so re-activation cannot
duplicate. The guard option is set only when every seed either already existed
or inserted cleanly — a partial failure leaves it unset so the next request
retries the missing seeds, and the old toggle survives until there is a
replacement for it.

**Level 4 → Banner post.** Type `stacked`, placement `portal`, dark theme.
Headline, body copy and CTA copied verbatim from `build_banner_html()`, CTA
pointing at `BlueWorx_Config::LEVEL_4_COURSE_URL`. Not dismissible.

Its current condition is *enrolled in course 3468 and not completed* — not a
role. Role targeting alone cannot express that, so the migrated post keeps a
built-in extra condition, stored as `_bw_condition = 'level4_incomplete'`,
evaluated by the resolver alongside the role check. Because enrolment is the
real filter, every role except the logged-out pseudo-role is ticked — the old
banner showed to any enrolled logged-in user, and a narrower list would have
silently dropped WSO Reps, WSO Admins and Tournament referees.

**Level 3 — not migrated (built differently to this spec).** This spec assumed
`[acf_show_user]` was a Level 3 banner. It is not. It is a generic conditional
wrapper: `[acf_show_user field="X"]…page content…[/acf_show_user]` shows the
page-authored content when the named ACF field is not `Passed` for a logged-in
`wso_level_3` user. Turning it into a banner post would have thrown away every
page's own copy, because a banner has no way to render enclosed content.

So it stays exactly as it was, in `BlueWorx_Frontend`, behind its `level3_banner`
feature toggle, and no Level 3 banner is seeded. The `level3_unpassed` condition
was removed from the resolver with it.

`_bw_condition` is therefore a closed enum with one value, `level4_incomplete`,
plus blank. It is not editable in the UI and is not a general ACF-condition
system — that is deliberate scope control, and if more conditions are needed
later they get designed then.

The old `level4_banner` code path, its assets and its registry entry are removed
in the same change.

## Seeded example

Alongside the migration, one further Banner post is seeded — the Level 0 upgrade
upsell that prompted this work. Type `stacked`, placement `portal`, targeted at
`wso_level_0`, dismissible, with a CTA to the Level 1 course. It exists so the
admin opens the section to a working example rather than an empty list, and it
is editable and deletable like any other banner.

## Feature toggle

A `banners` entry is added to the Frontend group in `BlueWorx_Feature_Registry`,
default `1`, not locked. When off, the post type is still registered (so data is
never orphaned) but nothing renders on the front end.

## Files

| File | Responsibility |
| --- | --- |
| `includes/class-blueworx-banners.php` | Post type, metabox, save handling, migration, feature wiring. |
| `includes/class-blueworx-banner-visibility.php` | Pure resolver + the WordPress glue that feeds it. |
| `includes/class-blueworx-banner-renderer.php` | Banner record → escaped HTML, one method per type. |
| `assets/banners.css` | All four layouts, both themes, floating slots, responsive rules. |
| `assets/banners.js` | Portal placement, diagnostics, dismissal. |

Three classes rather than one keeps each under roughly 400 lines and matches the
existing module sizes. The renderer has no knowledge of visibility and the
resolver has no knowledge of markup, so each can be tested and changed alone.

## Testing

Unit-testable without WordPress, via the existing `$test_mode` constructor
pattern:

- The visibility decision across roles, date windows, path restrictions,
  dismissal state, logged-out viewers, and empty/invalid role lists.
- Each renderer type: required fields present, both buttons, one button, no
  buttons, and escaping of hostile input in every text field and both URLs.
- Migration idempotency: running it twice creates exactly two posts.

Manual verification on staging:

- A Level 0 account sees the upsell on the portal; a Level 2 account does not.
- Dismissal sticks across a reload, both logged in and logged out.
- A floating banner lands in each of the seven positions.
- The shortcode renders inline and returns nothing for a non-matching viewer.
- Both migrated banners look and behave like the originals, including the
  Level 3 passed/unpassed distinction.
- `?wso_banner_preview=<id>` renders for an admin and does nothing for a
  referee.

## Out of scope

Per-banner impression or click analytics; A/B testing; image or video banners;
banners targeted by course enrolment or ACF field beyond the two migrated
conditions; a general condition builder; import/export of banners.

## Known limitation

Role targeting only affects logged-in viewers, whose pages WordPress does not
full-page cache, so those banners are safe. Banners targeted at
`__logged_out__` render into cacheable HTML — on a site with full-page caching a
guest banner could be served after the visitor logs in, until the cache clears.
This is accepted for now rather than adding a client-side fetch. If it becomes a
real problem, the fix is to render guest banners via a cached REST call instead.
