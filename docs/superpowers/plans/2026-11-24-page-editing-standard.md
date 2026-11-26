# Bring WSO onto the page editing standard

**Card:** wrk_0660918d9111ee077b7b7213d2 (issue #59). **Rule:** Foundation's page editing standard (foundation PR #117).

**Goal:** A client login can edit words, photos and lists but not the layout, and the live pages look unchanged.

## What was done

1. **Page lock.** `blueworx-page-lock/` is the foundation's `page-lock/` folder, copied whole (version 1.0.0, the foundation's `v1` tag, which is what CI checks it against) and loaded with one `require_once`. Nothing in it is edited here; a Foundation check fails the pull request if it ever differs. `BlueWorx_Page_Lock_Setup` adds two things the copy cannot know: the `wso` block namespace (so a client is offered only this plugin's sections), and a one-time lock of pages already built from the sections, run the first time an administrator opens wp-admin after the update. A page an administrator has deliberately unlocked is left alone, and pages with no sections are not touched.
2. **Theme names.** The colours, fonts and text sizes moved out of `blocks/tokens.css` into `assets/theme-names.css`, the one file that defines them (outside `blocks/`, as the section styles check expects). `blocks/tokens.css` keeps only spacing and widths. Both are scoped to the sections exactly as before, so nothing on the page changes.
3. **List fields.** Tags, ticked items (programme and steps), catalogue details, option steps and option prices are lists in the block's attributes (`["a","b"]`, `[{label,value}]`, `[{label,amount}]`), edited with add / move / remove buttons and a most-items limit. `BlueWorx_Blocks::text_list()` and `pair_list()` still read the old one-item-per-line text, so pages already built draw the same and open in the editor as a list. The three ready-made pages save lists as lists.
4. **Hide.** WordPress's own Hide (omit from published content, or hide on desktop / tablet / mobile) works on every section. It is tested through the editor and on the live page. A hero hidden everywhere, or on some screen sizes, gives the theme's page title back on those sizes (every hero counts, those inside a group too). Hiding needs WordPress 6.9 (everywhere) or 7.0 (by screen size); older WordPress shows every section.
5. **SureRank.** SureRank reads the saved block comments for its focus keyword check, which carry no words for a server-drawn section, so every keyword came back "not found". `analyser_content()` hands it the rendered sections (hidden ones left out).
6. **Trash.** The one-time lock covers section pages in the bin too, so a restored page is locked.

## Left to the foundation

- Codex noted that the shared lock lets a client change a locked section's Additional CSS classes and accepts any first layout on the server. Both are inside the foundation's `page-lock/`, which is never edited here, so they need a foundation card.

## Not done / left for Luke

- The theme's own list of names is not in this checkout. WSO's file defines every colour, font and size name the sections use, including WSO-only ones (`--color-ink`, `--color-plus`, `--text-stat`...). Any name the theme does not have needs adding to the theme (and the design file) before this file is deleted on a move to the theme.
- Words are still typed in the sidebar on the sections that use the server preview (intro, catalogue, programme and others), not onto the page itself.
