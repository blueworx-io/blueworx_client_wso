# Workshops Page Implementation Plan

> **For agentic workers:** REQUIRED SUB-SKILL: Use superpowers:subagent-driven-development (recommended) or superpowers:executing-plans to implement this plan task-by-task. Steps use checkbox (`- [ ]`) syntax for tracking.

**Goal:** Replace the cloud's first-draft Workshops layout with one that matches the approved Figma design.

**Architecture:** Same approach as Event Management and Appraisals: server-drawn section blocks (`blocks/section-*/` with block.json, render.php, edit.js, edit.asset.php, style.css), put together in `blocks/patterns/workshops.php`. The hero gains an optional second button; seven new sections are added (the intro became its own section during the build: its layout differs too much from the statement section to share it). The request form is a SureForms form, embedded by its ID.

**Tech Stack:** WordPress blocks in plain PHP/JS (no build step), CSS with the tokens in `blocks/tokens.css`, Playwright against the local WordPress harness.

**Spec:** Figma file `ezeOEATd6XxX8UtPM0rQOw`, node `1:4186` ("Group 39684"), 1440px wide. Section screenshots are the visual target. Luke chose SureForms for the form on 17 Nov 2026.

## Global Constraints

- Every new field is optional: a section with nothing in it draws nothing (same rule as every existing section).
- All text escaped as the existing sections do (`esc_html`, or `BlueWorx_Blocks::inline_html` for rich text).
- Every CSS rule at least two classes strong, scoped under `.wso-section`. Colours and sizes come from tokens.
- Phones (≤782px): every multi-column layout stacks to one column, with no sideways scroll.
- No new dependency. SureForms is a site plugin, not a dependency of this plugin; the section must work without it.
- Version stays 1.20.0 (already bumped on this branch from 1.19.1). Changelog and readme entries rewritten to describe this page.

## Review Focus

1. Request section with no form ID, or SureForms switched off: shows the fallback button, never a raw `[sureforms ...]` shortcode. Test in Task 7.
2. A catalogue detail line with no `|` separator: shows as a label with an empty value, not an error. Test in Task 3.
3. Testimonial with no logo: name and role line up with no empty image box. Test in Task 6.
4. Phone width: no section scrolls sideways. Covered by adding the pattern to the scrollbar and page tests in Task 8.
5. A hostile theme (the existing "theme independence" test) cannot restyle the new sections. Covered by the pattern already being in that test's list; Task 8 runs it.

---

### Task 1: Hero second button (statement tags moved to a new intro section, built with Task 3)

**Files:**
- Modify: `blocks/section-hero/{block.json,render.php,edit.js,style.css}`
- Modify: `blocks/section-statement/{block.json,render.php,edit.js,style.css}`
- Test: `tests/blocks-hero.spec.js`, `tests/blocks-shared.spec.js`

**Interfaces:**
- Produces: hero attributes `buttonTwoLabel`, `buttonTwoUrl` (strings). Statement attributes `tagsLabel` (string), `tags` (string, one tag per line, split with `BlueWorx_Blocks::lines()`).

- [ ] Step 1: Tests. Hero with both buttons shows two links, the second with class `wso-button--outline` and the given href. Statement with `tagsLabel: 'Designed for'` and `tags: "REFEREES\nCOACHES"` shows the label and a list of two items in `.wso-statement__tags`. Neither shows when empty.
- [ ] Step 2: Run them, expect FAIL.
- [ ] Step 3: Implement. Second button is an outline pill (white 2px border, transparent fill). Tags are outlined pills (2px primary border, bold, uppercase) sitting under a dark 2px rule at the top of the right column, above `textOne`.
- [ ] Step 4: Run, expect PASS. Commit.

### Task 2: Shared bits for the new sections

**Files:**
- Modify: `includes/class-blueworx-blocks.php` (add the six folder names to `SECTIONS`; add `public static function anchor( $value ): string` returning `sanitize_title()` of a text value)
- Modify: `blocks/shared/editor.js` (listControl: a field with `type: 'image'` shows a media picker writing `imageId`, `imageUrl`, `imageAlt` on that item)
- Modify: `blocks/tokens.css` (any new design values, e.g. card rule colours)

**Interfaces:**
- Produces: `BlueWorx_Blocks::anchor( mixed $value ): string`. Each new section with an `anchor` attribute passes `array( 'id' => $anchor )` to `get_block_wrapper_attributes()` when it is not empty.

- [ ] Step 1: Fold into Task 3's tests (catalogue renders `id="workshops"`).

### Task 3: Workshop catalogue section (`wso/section-catalogue`)

**Files:** Create `blocks/section-catalogue/*`. Test: `tests/blocks-workshops.spec.js`.

**Interfaces:**
- Attributes: `anchor`, `eyebrow`, `heading`, `text`, `note`, `items` (array of `{ number, level, title, text, details, price, buttonLabel, buttonUrl }`). `details` is one row per line, `Label | Value`, the same convention as the options section's prices.

- [ ] Step 1: Tests. Five cards render with number, level, title, text, three detail rows, price and button; `id="workshops"` on the section; the note shows under the cards; a detail line `Duration` (no `|`) shows label "Duration" and an empty value; blank attributes draw nothing; script in any field is escaped.
- [ ] Step 2: Run, expect FAIL.
- [ ] Step 3: Implement. Light grey band (`--color-surface`), heading left and text right, cards in a 3-column grid (gap 24px) on white with a 4px top rule: the first card yellow (`--color-accent`), the rest blue. Number 48px bold blue, level 13px bold muted on the same line at the right, title 28px bold, detail rows 15px with 1px hairlines, price 18px bold, button dark navy pill. Two columns on tablets, one on phones.
- [ ] Step 4: Run, expect PASS. Commit.

### Task 4: Add-ons section (`wso/section-addons`)

**Files:** Create `blocks/section-addons/*`. Test: `tests/blocks-workshops.spec.js`.

**Interfaces:**
- Attributes: `eyebrow`, `heading`, `text`, `note`, `items` (array of `{ title, text }`), `moreTitle`, `moreText`.

- [ ] Step 1: Tests. Two items render with an empty square box marker; the "more" row renders with a "+" marker; blank draws nothing; script escaped.
- [ ] Step 2–4: FAIL, implement (white band; heading and text left; list on the right with hairlines between rows; markers decorative, `aria-hidden`), PASS, commit.

### Task 5: Custom programme band (`wso/section-programme`) and booking steps (`wso/section-process`)

**Files:** Create `blocks/section-programme/*`, `blocks/section-process/*`. Test: `tests/blocks-workshops.spec.js`.

**Interfaces:**
- Programme: `anchor`, `eyebrow`, `heading`, `text`, `ticks` (one per line), `buttonLabel`, `buttonUrl`, `note`, `imageId`, `imageUrl`, `imageAlt`.
- Process: `eyebrow`, `heading`, `steps` (array of `{ title, text }`), numbered 1, 2, 3 automatically.

- [ ] Step 1: Tests. Programme shows ticks as a list, an outline button, the note, the photo with its alt text, `id="custom-programme"`. Process shows an ordered list of three steps with the numbers visible. Blank draws nothing; script escaped.
- [ ] Step 2–4: FAIL, implement (programme: navy band, photo filling the left 36% with a slanted blue edge, words on the right, yellow eyebrow and ticks; process: light grey band, three columns each under a dark 2px rule, big blue number), PASS, commit.

### Task 6: Testimonials section (`wso/section-testimonials`)

**Files:** Create `blocks/section-testimonials/*`. Test: `tests/blocks-workshops.spec.js`.

**Interfaces:**
- Attributes: `eyebrow`, `quotes` (array of `{ quote, name, role, imageId, imageUrl, imageAlt }`). The first quote is the large featured one; the rest sit in two columns below, the second spanning the left column and the rest stacked on the right.

- [ ] Step 1: Tests. Four quotes render as `<blockquote>` with `<cite>`; the first has class `wso-testimonials__featured`; a quote without a logo has no `<img>`; blank draws nothing; script escaped.
- [ ] Step 2–4: FAIL, implement (big yellow quote mark beside the featured quote, 36px bold; logos as 40–48px circles; dark 2px rules above the smaller quotes), PASS, commit.

### Task 7: Request a workshop section (`wso/section-request`)

**Files:** Create `blocks/section-request/*`. Test: `tests/blocks-workshops.spec.js`.

**Interfaces:**
- Attributes: `anchor`, `eyebrow`, `heading`, `text`, `formId` (number), `buttonLabel`, `buttonUrl` (fallback).
- Render: when `formId > 0` and `shortcode_exists( 'sureforms' )`, output `do_shortcode( '[sureforms id="' . $id . '"]' )` inside `.wso-request__form`; otherwise the fallback button if it has a label and address; otherwise nothing in that column.

- [ ] Step 1: Tests. With no SureForms: fallback button shows and the page has no `[sureforms` text. With SureForms active (`activateWpOrgPlugin('sureforms', 'sureforms/sureforms.php')`) and a form post created for the test: a `<form>` appears inside `.wso-request__form`. `id="request"` on the section. Blank draws nothing; script escaped.
- [ ] Step 2: Run, expect FAIL.
- [ ] Step 3: Implement. Dark navy gradient band with a faint lighter slant on the right; words left; form column right with a yellow 4px rule on its left. Style SureForms' fields inside `.wso-request__form` only: pill inputs on a translucent fill with a faint border, white bold labels, the submit button as the blue `wso-button`. Editor: a number field "SureForms form ID" in the sidebar and a placeholder box in the preview.
- [ ] Step 4: Run, expect PASS. Commit.

### Task 8: The page itself

**Files:**
- Modify: `blocks/patterns/workshops.php`, `includes/class-blueworx-blocks.php` (layout description)
- Create: `assets/images/products/workshops-hero.jpg`, `workshops-programme.jpg`, `logo-northern-rebound.png`, `logo-bee-squash.png`, `logo-victoria-squash.png` (downloaded from the design)
- Modify: `tests/blocks-pages.spec.js` (Workshops entry: sections `hero, statement, catalogue, addons, programme, process, testimonials, request, related`, one sentence from each), `CHANGELOG.md`, `readme.txt`

- [ ] Step 1: Update the page test, run it, expect FAIL.
- [ ] Step 2: Rewrite the pattern with the design's exact wording. Links: hero buttons to `#workshops` and `#custom-programme`; every "Request this workshop" and the programme button to `#request`; related links as on the other pages. Form ID left at 0 (fallback button to `/contact/`) until the SureForms form exists on the live site.
- [ ] Step 3: Run blocks-pages, blocks-scrollbars, content-screen and blocks-workshops specs, expect PASS. Run `composer lint` once, `bin/build-zip.sh <scratchpad>` to check the zip contents.
- [ ] Step 4: Commit, push to the PR branch, update the PR description.
