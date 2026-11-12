# Product Page Section Blocks Implementation Plan

> **For agentic workers:** REQUIRED SUB-SKILL: Use superpowers:subagent-driven-development (recommended) or superpowers:executing-plans to implement this plan task-by-task. Steps use checkbox (`- [ ]`) syntax for tracking.

**Goal:** The Event Management and Appraisals product pages exist as block-editor pages whose wording WSO can change and whose layout they cannot break.

**Architecture:** Each designed section is a "section block" shipped by this plugin, in the shape the BlueWorx theme defines (`blueworx_labs_wordpress_theme/.claude/skills/blueworx-admin-design/readme.md`, "Section blocks"; worked example `bluegroup_core_foundation/.wp-test/example-plugin/blocks/section-hero/`). Attributes hold content only; `render.php` draws the section on every request; nothing is saved but the block comment. Because WSO does not run the theme, the plugin ships its own copy of the theme's named styles, scoped to these blocks. Each whole page is a block pattern carrying the Figma wording.

**Tech Stack:** PHP 7.4+, WordPress block API v3 (no build step, plain JS on `wp.element`), CSS, Playwright against the local WordPress harness.

**Spec:** blueworx_client_wso#50. Design: Figma file `IaM3evRwHu0FvMJJq6J4OI`, Event Management `319:2409`, Appraisals `319:2693`.

## Global Constraints

- Block names `wso/section-<name>`; folder `blocks/section-<name>/` holding `block.json`, `render.php`, `edit.js`, `edit.asset.php`, `style.css`.
- `block.json`: `apiVersion` 3, `textdomain` `blueworx-client-wso`, `category` `design`, `supports` = `{ "html": false, "align": ["full"], "color": false, "typography": false, "spacing": false }`, default `align` `full`.
- Attributes are content, never layout. `save` returns `null`.
- `render.php` escapes everything (`esc_html`, `esc_url`, `esc_attr`; `wp_kses_post` only for rich-text attributes) and wraps in `get_block_wrapper_attributes()`. An empty attribute draws no element. A block with every attribute empty draws nothing on the page.
- `style.css` uses only named styles (`var(--color-primary)` …), never a hard-coded colour, size or font.
- CSS class prefix `wso-<name>__`. Text domain `blueworx-client-wso` (hyphenated).
- One `h1` per page: the hero's heading. Every other section heading is `h2`, sub-headings `h3`.
- Images carry alt text from an `imageAlt` attribute; decorative shapes are CSS, not images.
- Version 1.19.0 in the plugin header, `BLUEWORX_CLIENT_WSO_VERSION`, `package.json`, `readme.txt` Stable tag; changelog entry in `CHANGELOG.md` and `readme.txt` in plain words. Leave `package-lock.json` alone.
- No new dependencies.
- Tests run with the harness started in the same shell call: `npm run wp:up && PLAYWRIGHT_BASE_URL=http://127.0.0.1:8881 WP_ADMIN_USER=admin WP_ADMIN_PASS=wptest-admin-pw npx playwright test <file> --workers=1`.
- Lint once at the end (`composer lint`); report findings, do not fix without approval.

## Review Focus

- A section narrower than the screen: the live site's page container limits width, so a full-width section must break out of it. Pinned in Task 1 (`section spans the viewport inside a narrow container`).
- A phone: no sideways scrolling at 375px on either page. Pinned in Task 6.
- Markup typed into a field (`<script>`, `"><img onerror>`): shown as text, never run. Pinned in Task 2 and repeated per block.
- A list emptied in the editor (no steps, no cards, no prices): the list's wrapper is not drawn and nothing errors. Pinned per block in Tasks 3–5.
- The shipped zip: `blocks/` must be in it or every page built from these blocks goes blank on the live site. Pinned in Task 1.

## File Structure

```
blocks/
  tokens.css                       named styles, scoped to .wp-block-wso-*
  shared/section.css               shell width, full-width breakout, eyebrow, button, shared type
  shared/editor.js                 window.wsoBlocks: list editor, image picker, link fields
  section-hero/                    page hero
  section-statement/               large statement + two text columns + optional cards
  section-proof/                   claim + big number + photo            (Event Management)
  section-steps/                   numbered steps on dark, with photo    (Event Management)
  section-framework/               yellow band: heading, number, notes   (Appraisals)
  section-options/                 two options compared side by side     (Appraisals)
  section-cta/                     closing call to action, optional factors
  section-related/                 "Also from WSO" links
  patterns/event-management.php    whole-page pattern
  patterns/appraisals.php          whole-page pattern
includes/class-blueworx-blocks.php registers styles, editor script, blocks, patterns
assets/images/products/            photos exported from Figma
tests/blocks-*.spec.js
```

---

### Task 1: Block foundation

**Files:**
- Create: `includes/class-blueworx-blocks.php`, `blocks/tokens.css`, `blocks/shared/section.css`, `blocks/shared/editor.js`
- Modify: `blueworx-client-wso.php` (require + `new BlueWorx_Blocks();`), `bin/build-zip.sh` (`INCLUDE` gains `"blocks"`), `tests/helpers.js`
- Test: `tests/blocks-foundation.spec.js`

**Interfaces:**
- Produces: `BlueWorx_Blocks::SECTIONS` — `string[]` of folder names, registered on `init` with `register_block_type( BLUEWORX_CLIENT_WSO_DIR . 'blocks/' . $name )`; a folder that does not exist yet is skipped.
- Produces: style handles `wso-block-tokens` and `wso-block-section` (depends on tokens), registered before the blocks; every block's `style.css` is enqueued after them. Editor script handle `wso-blocks-editor`.
- Produces: `window.wsoBlocks.listControl( { label, items, fields, onChange, addLabel } )` where `fields` is `[{ key, label, multiline }]` and `items` is an array of objects — returns a sidebar panel with add, remove, move up, move down. `window.wsoBlocks.imageControl( { label, url, alt, onChange } )` — `onChange( { imageId, imageUrl, imageAlt } )`. `window.wsoBlocks.linkControl( { label, text, url, onChange } )`.
- Produces: named styles in `tokens.css` on `:where([class*="wp-block-wso-section-"])`: `--color-primary`, `--color-accent`, `--color-text`, `--color-muted`, `--color-background`, `--color-surface`, `--color-dark`, `--color-on-dark`, `--font-heading`, `--font-body`, `--space-1` … `--space-9`, `--shell` (content width), `--radius-pill`. Values read from the Figma nodes with `get_design_context` (blue, yellow, navy, off-white; the design's heading and body faces). Use the site's already-loaded fonts by family name; do not add font files.
- Produces: `.wso-section` (full-viewport breakout, same technique as `assets/strategy-page.css:55-74`), `.wso-section__inner` (max-width `--shell`), `.wso-eyebrow`, `.wso-button`.
- Produces test helpers in `tests/helpers.js`: `createPageWithBlocks( slug, title, blockMarkup )` (same body as `createPageWithShortcode`), `blockMarkup( name, attributes )` returning `<!-- wp:${name} ${JSON} /-->`.

- [ ] **Step 1: Write the failing tests**

```js
test('section spans the viewport inside a narrow container', async ({ page }) => {
  // page holds one wso/section-hero; default harness theme constrains content width
  await page.setViewportSize({ width: 1440, height: 900 });
  await page.goto(`/${SLUG}/`);
  const box = await page.locator('.wp-block-wso-section-hero').boundingBox();
  expect(Math.round(box.x)).toBe(0);
  expect(Math.round(box.width)).toBe(await page.evaluate(() => document.documentElement.clientWidth));
});

test('named styles reach the block and nothing else', async ({ page }) => {
  await page.goto(`/${SLUG}/`);
  const inBlock = await page.locator('.wp-block-wso-section-hero').evaluate(
    (el) => getComputedStyle(el).getPropertyValue('--color-primary').trim());
  const onBody = await page.evaluate(
    () => getComputedStyle(document.body).getPropertyValue('--color-primary').trim());
  expect(inBlock).not.toBe('');
  expect(onBody).toBe('');
});

test('the built zip carries the blocks folder', async () => {
  // run `bash bin/build-zip.sh <tmpdir>`, list the archive
  expect(entries).toContain('blueworx-client-wso/blocks/tokens.css');
});
```

- [ ] **Step 2:** Run `tests/blocks-foundation.spec.js`; expect all three to fail (block not registered, folder not in zip).
- [ ] **Step 3:** Implement the class, the two stylesheets, the editor helper and the zip allowlist line. The first two tests go green in Task 2 once the hero exists; the zip test goes green now.
- [ ] **Step 4:** Run the zip test; expect PASS.
- [ ] **Step 5:** Commit — "Add the groundwork for page section blocks".

### Task 2: Hero block

**Files:**
- Create: `blocks/section-hero/*`, `assets/images/products/hero.jpg` (exported from Figma `319:2436` with `download_assets`)
- Test: `tests/blocks-hero.spec.js`

**Interfaces:**
- Attributes: `eyebrow`, `heading`, `text`, `buttonLabel`, `buttonUrl`, `imageUrl`, `imageAlt` (strings, default `""`), `imageId` (number, default `0`).
- Breadcrumb is not an attribute: `render.php` builds Home › each ancestor page › current title from the page being viewed, inside `<nav aria-label="Breadcrumb">`. No breadcrumb when there is no current page (editor preview shows a placeholder).
- Markup: `<section class="wso-section wso-hero">`, heading is `<h1 class="wso-hero__heading">`, button `<a class="wso-button">`. The slanted blue and yellow edge is CSS.

- [ ] **Step 1: Write the failing tests** — `renders the words it is given` (eyebrow, `h1`, text, link `href`); `draws no button without both label and address`; `shows typed markup as text` (heading `<script>window.x=1</script>` → `window.x` undefined, text visible); `breadcrumb lists the parent page` (child of a page titled "Products" → nav contains "Home", "Products", the title, in order); `appears in the editor without an error` (open the page in the editor as admin, expect `.wp-block-wso-section-hero` in the canvas and no `.block-editor-warning`).
- [ ] **Step 2:** Run; expect FAIL (block not registered).
- [ ] **Step 3:** Implement the five files, following the foundation example for `edit.js` (in-place `RichText` for eyebrow, heading, text; sidebar `linkControl` and `imageControl`).
- [ ] **Step 4:** Run `tests/blocks-hero.spec.js` and `tests/blocks-foundation.spec.js`; expect all PASS.
- [ ] **Step 5:** Commit — "Add the hero section block".

### Task 3: Shared sections — statement, call to action, related links

**Files:**
- Create: `blocks/section-statement/*`, `blocks/section-cta/*`, `blocks/section-related/*`
- Test: `tests/blocks-shared.spec.js`

**Interfaces:**
- `wso/section-statement`: `eyebrow`, `heading` (rich: bold marks the blue highlighted words, drawn as `<strong class="wso-statement__highlight">`), `textOne`, `textTwo`, `cards` (array of `{ label, text }`, default `[]`).
- `wso/section-cta`: `eyebrow`, `heading`, `text`, `factors` (array of `{ label }`, default `[]`, drawn separated by `/`), `sideText`, `buttonLabel`, `buttonUrl`.
- `wso/section-related`: `label`, `items` (array of `{ title, text, url }`, default `[]`); each item is one link wrapping title and text, arrow is CSS.

- [ ] **Step 1: Write the failing tests** — per block: `renders the words it is given`; `shows typed markup as text`; `draws no list when the list is empty` (`.wso-statement__cards`, `.wso-cta__factors`, `.wso-related__list` have count 0); `draws nothing when every field is empty`. Statement only: `bold words in the heading are highlighted`. Related only: `an item without an address is drawn as text, not a link`.
- [ ] **Step 2:** Run; expect FAIL.
- [ ] **Step 3:** Implement the three blocks. Lists are edited in the sidebar through `wsoBlocks.listControl`; the canvas draws them read-only with the same class names as `render.php`.
- [ ] **Step 4:** Run; expect PASS.
- [ ] **Step 5:** Commit — "Add the statement, call to action and related links sections".

### Task 4: Event Management sections — proof, steps

**Files:**
- Create: `blocks/section-proof/*`, `blocks/section-steps/*`, `assets/images/products/event-proof.jpg` (Figma `319:2470`), `assets/images/products/event-steps.jpg` (Figma `319:2532`)
- Test: `tests/blocks-event-management.spec.js`

**Interfaces:**
- `wso/section-proof`: `eyebrow`, `heading`, `statValue`, `statLabel`, `imageUrl`, `imageAlt`, `imageId`.
- `wso/section-steps`: `eyebrow`, `heading`, `text`, `steps` (array of `{ title, text, ticks }` where `ticks` is one string, one tick per line), `imageUrl`, `imageAlt`, `imageId`. Steps are an `<ol>`; the 01, 02 numbers come from a CSS counter, not from content. Ticks are a nested `<ul>`.

- [ ] **Step 1: Write the failing tests** — per block: `renders the words it is given`; `shows typed markup as text`; `draws nothing when every field is empty`. Steps only: `numbers follow the order of the steps` (three steps → `ol > li` count 3); `a step's ticks become a list, one per line` (`"A\nB\nC"` → 3 `li`); `a step with no ticks has no tick list`; `draws no list when there are no steps`.
- [ ] **Step 2:** Run; expect FAIL.
- [ ] **Step 3:** Implement both blocks.
- [ ] **Step 4:** Run; expect PASS.
- [ ] **Step 5:** Commit — "Add the Event Management sections".

### Task 5: Appraisals sections — framework, options

**Files:**
- Create: `blocks/section-framework/*`, `blocks/section-options/*`, `assets/images/products/appraisal-options.jpg` (Figma `319:2818`)
- Test: `tests/blocks-appraisals.spec.js`

**Interfaces:**
- `wso/section-framework`: `eyebrow`, `headingOne`, `headingTwo` (drawn joined by a `+`), `statValue`, `statLabel`, `text`, `notes` (array of `{ label, text }`).
- `wso/section-options`: `eyebrow`, `heading`, `imageUrl`, `imageAlt`, `imageId`, and two fixed option groups `optionOne` and `optionTwo`, each an object `{ title, intro, detail, stepsHeading, steps, costLabel, costNote, prices, costText, asideHeading, asideText }` where `steps` is one string (one step per line), `prices` is one string (one price per line, `Label | Amount`, label optional) and `asideText` is rich text (links allowed). Two columns on desktop, stacked on mobile; each option's steps are an `<ol>`.

- [ ] **Step 1: Write the failing tests** — per block: `renders the words it is given`; `shows typed markup as text`; `draws nothing when every field is empty`. Framework only: `draws no notes list when there are no notes`. Options only: `one price line draws one price with no tier label` (`"$300"`); `three "Tier | amount" lines draw three labelled prices` (`"Tier 1 | $100\nTier 2 | $80\nTier 3 | $50"` → 3 items, first label "Tier 1", first amount "$100"); `an option with no title is not drawn, and the other takes the full width`; `a link in the aside text is kept` (`<a href="/products/workshops/">Workshops</a>` → link present with that `href`).
- [ ] **Step 2:** Run; expect FAIL.
- [ ] **Step 3:** Implement both blocks. Parse `prices` and `steps` in `render.php` with a small private function per file; trim lines and skip blank ones.
- [ ] **Step 4:** Run; expect PASS.
- [ ] **Step 5:** Commit — "Add the Appraisals sections".

### Task 6: The two pages as patterns, mobile, release notes

**Files:**
- Create: `blocks/patterns/event-management.php`, `blocks/patterns/appraisals.php`
- Modify: `includes/class-blueworx-blocks.php` (register category `wso-pages` and both patterns on `init`), `blueworx-client-wso.php`, `package.json`, `readme.txt`, `CHANGELOG.md`
- Test: `tests/blocks-pages.spec.js`

**Interfaces:**
- Consumes: every block above.
- Patterns `wso/page-event-management` and `wso/page-appraisals`; each file returns the block markup string, wording copied exactly from Figma `319:2409` / `319:2693` (header, newsletter and footer excluded — the site supplies them). Image attributes point at `BLUEWORX_CLIENT_WSO_URL . 'assets/images/products/…'`.
- Section order — Event Management: hero, statement, proof, steps, cta (factors Referees / Duration / Courts), related (Workshops, Appraisals). Appraisals: hero, statement (two cards), framework, options, cta (no factors), related (Event Management, Workshops).
- Button and related addresses: `buttonUrl` left empty on the two hero and two cta buttons (set on the live page once the destination is chosen); related links `/products/event-management/`, `/products/appraisals/`, `/products/workshops/`.
- The line "Tier definitions to be confirmed." is carried as designed, in `optionTwo.costText`.

- [ ] **Step 1: Write the failing tests** — for each pattern, create a page from the registered pattern's content (read it with `wpEval` from `WP_Block_Patterns_Registry`): `every section of the design is drawn, in order` (assert the ordered list of `.wp-block-wso-section-*` class names above); `one h1, and no heading level is skipped`; `no sideways scrolling on a phone` (viewport 375×800: `document.documentElement.scrollWidth <= 375`); `two-column sections stack on a phone` (the two `.wso-options__option` boxes share the same `x`); `every image has alt text`; `the pattern is offered in the editor` (inserter search for "Event Management" / "Appraisals" finds it).
- [ ] **Step 2:** Run; expect FAIL (patterns not registered).
- [ ] **Step 3:** Write the two patterns and register them. Add the mobile rules the tests show are missing to the owning block's `style.css` (single breakpoint at 782px; tablet inherits desktop until it does not fit).
- [ ] **Step 4:** Run the whole suite (`npx playwright test --workers=1`); expect PASS with no skipped tests.
- [ ] **Step 5:** Bump to 1.19.0 in the four places; add the changelog entry: "New page sections for the block editor, and ready-made Event Management and Appraisals pages built from them. The wording on each section can be changed in the editor; the layout stays fixed."
- [ ] **Step 6:** Run `composer lint` once and `npm run build:zip` once; note any lint findings for Luke.
- [ ] **Step 7:** Commit — "Add the Event Management and Appraisals pages".

## After merge and release (needs Luke, not part of the PR)

1. On the live site, create both pages as drafts from their patterns under the Products parent, and confirm the sections sit correctly between the site's own header and footer.
2. Confirm the newsletter sign-up still appears above the footer on these pages.
3. Set the four button addresses.
4. Client reviews the wording; then publish and add to the Products menu.

## Open questions

- The Event Management design file holds a list that is not visible in the design ("PSA World Tour events — WSO Level 3 theory officials", "PSA Challenger events — Minimum of WSO Level 2"). It is left out, as the visible design leaves it out.
- Final page addresses are assumed to be `/products/event-management/` and `/products/appraisals/`.
