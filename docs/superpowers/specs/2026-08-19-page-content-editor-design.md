# Page content editor — Design

Date: 2026-08-19
Feature area: Content screen (`BlueWorx_Content`) and the pages it serves
Status: Approved (brainstormed 2026-08-19)

## Summary

Give the pages this plugin renders in code an editable content layer, so the
words, photographs and button links can be changed in wp-admin without a
release. Content only: no layout, no colour, no adding or removing sections.

The strategy page is the first consumer. The layer is built so the next page
is a field declaration rather than a new admin screen.

## Decisions (from brainstorming)

- **Fixed shape.** Repeating groups keep the count the design defines — four
  pillars stay four, five delivery rows stay five. Their contents are editable;
  their number is not. The design does not describe a three-pillar or
  seven-pillar layout, so nothing may produce one.
- **Editable field types:** text, textarea, image, button (label + link).
- **Images** use the WordPress media picker. Alt text comes from the
  attachment's own alt field. An unset image falls back to the photograph
  shipped in the plugin, with its hardcoded alt.
- **Buttons** expose label and link only. Colour and position stay fixed to the
  design. An empty link keeps today's behaviour: the button renders greyed out
  and unclickable rather than as a dead link.
- **The hardcoded strings stay, as defaults.** The database stores only what
  someone has actually changed.

That last decision carries most of the design's weight, so it is worth stating
why:

- The page renders correctly on a site where nothing has been edited, including
  the moment the plugin is first activated.
- "Reset to default" costs nothing — it deletes the stored value.
- Untouched copy stays a translatable string in the code.
- The geometry tests keep their meaning, because the shipped page still renders
  the exact content the design was measured against.

## Architecture

Three pieces, each with one job.

### 1. The field schema — declared by the page

Each page class gains a static `content_fields()` returning a flat, ordered
list of field definitions:

```php
array(
    'id'      => 'hero_title',        // stable key, stored in the option
    'type'    => 'text',              // text | textarea | image | button
    'section' => 'Hero',              // groups fields on the admin screen
    'label'   => 'Headline',
    'help'    => '',                  // optional one-line hint
)
```

Repeating groups are flattened with an index in the id — `pillar_2_title`,
`pillar_2_body`, `pillar_2_image`. This is deliberate: a flat list keeps
storage, sanitising and the form builder simple, and the count is fixed by
decision, so nothing needs to iterate a variable-length structure.

`section` is a display grouping only. It carries no behaviour.

### 2. The store — `BlueWorx_Page_Content`

A new class owning read, write and sanitisation.

- **Storage:** one option per page, `blueworx_page_content_<page_key>`, holding
  only non-empty overrides. Not autoloaded.
- **Read:** `BlueWorx_Page_Content::get( $page_key, $field_id, $default )`
  returns the stored override or the supplied default. The default is the
  translatable string that lives in the renderer today, passed at the call site
  — so the code still reads as the page's own content.
- **Buttons:** `button( $page_key, $field_id, $default_label, $default_url )`
  returns a label/url pair, each falling back independently.
- **Images:** `image( $page_key, $field_id, $default_file, $default_alt )`
  returns url/alt/width/height. A stored attachment id resolves through
  `wp_get_attachment_image_src()` and its alt field; anything unresolvable
  (deleted attachment) falls back to the shipped file, so a removed image
  cannot blank the page.
- **Sanitise on write, by type:** `sanitize_text_field` for text,
  `sanitize_textarea_field` for textarea, `absint` for image (an attachment id),
  `sanitize_text_field` + `esc_url_raw` for a button's label and link. Anchors
  (`#wso-strategy-priorities`) and `mailto:` must survive, so the URL
  allowlist includes them.
- Escaping stays where it is today — at output, in the renderer.

### 3. The editor screen — grown from the Content screen

The existing Content screen keeps its list of pages with their switch and
address. Each row gains an "Edit content" link to a sub-screen for that page.

The sub-screen renders the page's `content_fields()` grouped by section, in
page order, and posts to a single `admin_post_` handler that walks the schema —
so, as with the existing Content save, nothing a form invents can reach the
option; only declared fields are read.

Each field shows its default as placeholder text, so an editor can see what
they are replacing and tell an override from the shipped copy. A field left
empty means "use the default" — there is no separate reset control to build.

Permissions and nonces follow the existing Content screen exactly:
`manage_options`, `check_admin_referer`, redirect with a notice flag.

## Changes to the strategy page

`BlueWorx_Strategy_Page` declares its fields and reads every piece of content
through the store instead of emitting a literal. The literals move into the
call sites as defaults, so nothing is deleted and the shipped page is unchanged
byte for byte until someone edits it.

Editable: the breadcrumb's final label, eyebrow, headline (both lines), lede,
every section title and lede, each pillar's image, title and body, each
delivery row's title and body, the closing statement and its supporting line,
the delivers note, and every button's label and link.

Not editable: section order, colours, the divider rules, the hero's fixed
crop, the anchor id the "read the strategy" button targets.

## Testing

- The geometry suite is unchanged and keeps measuring the page as shipped —
  which is exactly what the design specifies. It now also guards the defaults
  path: if a default stopped reaching the page, the geometry would move.
- New: an override reaches the front end. Save a headline through the editor
  screen, load the page, assert the new text renders and the old does not.
- New: clearing a field restores the shipped default.
- New: an image override renders the chosen attachment, and a deleted
  attachment falls back to the shipped photograph rather than an empty `src`.
- New: an empty button link renders the greyed-out control, not a link.
- New: the save handler ignores a field id that is not in the schema.

## Consequences

- **Edited copy is not translatable.** Database content cannot carry a text
  domain. Untouched copy stays translatable. This is acceptable while the site
  is English-only, and should be revisited before any multilingual work.
- **Editors can make the page ugly** — a headline three times the intended
  length will wrap and push the section taller. The design's geometry is
  guaranteed only for the shipped content. Field hints will state the intended
  length where it matters; nothing enforces it.
- **The delivers note sits near a wrap boundary** (see
  `assets/strategy-page.css`). Edited text changes where that lands. This is
  the same exposure any editable text has, and is not specific to the note.

## Out of scope

- Adding, removing or reordering sections or repeating items.
- Choosing button colour or placement.
- Revisions, drafts, preview, or scheduling.
- Editing the pages' addresses or on/off switch — those already exist on the
  Content screen.
