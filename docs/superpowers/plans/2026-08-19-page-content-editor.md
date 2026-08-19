# Page Content Editor Implementation Plan

> **For agentic workers:** REQUIRED SUB-SKILL: Use superpowers:subagent-driven-development (recommended) or superpowers:executing-plans to implement this plan task-by-task. Steps use checkbox (`- [ ]`) syntax for tracking.

**Goal:** Let an administrator edit the text, images and button links of the plugin's code-rendered pages in wp-admin, without a release.

**Architecture:** Each page class declares a flat, ordered list of editable fields. A new `BlueWorx_Page_Content` store reads a field's value, falling back to the hardcoded string the renderer passes as its default, so an unedited site renders byte-identically to today. The existing Content screen grows a per-page "Edit content" sub-screen generated from that declaration.

**Tech Stack:** PHP 7.4+ (no framework), WordPress admin APIs (`admin_post_`, `wp_nonce_field`, `wp.media`), Playwright for tests against a real WordPress provisioned by `npm run wp:up`.

**Spec:** `docs/superpowers/specs/2026-08-19-page-content-editor-design.md`

## Global Constraints

- **No new dependencies.** `approved-deps.json` governs; this plan adds none. There is no PHP unit-test runner in this repo and you must not add one — every test in this plan is a Playwright test against real WordPress.
- **Text domain is `blueworx-client-wso`** (hyphenated), never the underscored folder name.
- **PHPCS must pass:** `composer lint`. Tabs for indentation, Yoda-free comparisons as per existing files, `phpcs:ignore` comments must state their reason.
- **Escaping happens at output**, in the renderer — never store pre-escaped content.
- **Capability for every admin action is `manage_options`**, with `check_admin_referer`.
- **Version bump + changelog are required on the PR** (CI enforces). Do this once, in Task 6.
- **The shipped page must not change** until someone edits it. Any task that alters the rendered default output has gone wrong.
- **Fixed counts.** Four pillars, five delivery rows. Nothing may add or remove one.

### Running the tests

Start the harness and run the suite in a single shell invocation — the server does not survive between separate calls:

```bash
npm run wp:up && PLAYWRIGHT_BASE_URL=http://127.0.0.1:8881 \
  WP_ADMIN_USER=admin WP_ADMIN_PASS=wptest-admin-pw \
  npx playwright test --workers=1 --reporter=list
```

To run one spec, append its path.

---

### Task 1: The store, and one field editable end to end

Build the smallest complete slice: a store that reads one text field, a sub-screen that saves it, and the strategy page's headline reading through it. Everything after this task follows the same groove.

**Files:**
- Create: `includes/class-blueworx-page-content.php`
- Modify: `blueworx-client-wso.php` (require + instantiate)
- Modify: `includes/class-blueworx-content.php` (add the "Edit content" link and the sub-screen registration)
- Modify: `includes/class-blueworx-strategy-page.php` (declare `content_fields()`, read the headline through the store)
- Test: `tests/page-content-editor.spec.js`

**Interfaces:**
- Consumes: `BlueWorx_Content::page_keys()`, `BlueWorx_Content::MENU_SLUG` (existing).
- Produces:
  - `BlueWorx_Page_Content::get( string $page_key, string $field_id, string $default ): string`
  - `BlueWorx_Page_Content::option_name( string $page_key ): string`
  - `BlueWorx_Page_Content::SAVE_ACTION` (string constant `blueworx_save_page_content`)
  - `BlueWorx_Strategy_Page::content_fields(): array` — list of `array{id,type,section,label,help}`
  - Sub-screen URL: `admin.php?page=blueworx-content-edit&content_page=<page_key>`

- [ ] **Step 1: Write the failing test**

Create `tests/page-content-editor.spec.js`:

```js
const { test, expect } = require('@playwright/test');
const { loginAsAdmin } = require('./helpers');

const EDITOR = '/wp-admin/admin.php?page=blueworx-content-edit&content_page=wso_strategy';

// Leaves the field as the test found it, so a failure here cannot leak into
// the geometry suite, which measures the page as shipped.
async function setField(page, fieldId, value) {
  await page.goto(EDITOR);
  await page.fill(`#blueworx-field-${fieldId}`, value);
  await page.click('#submit');
  await expect(page.locator('.notice-success')).toBeVisible();
}

test.describe('page content editor', () => {
  test.beforeEach(async ({ page }) => {
    await loginAsAdmin(page);
  });

  test.afterEach(async ({ page }) => {
    await setField(page, 'hero_title_line_1', '');
  });

  test('an edited headline reaches the front end', async ({ page }) => {
    await setField(page, 'hero_title_line_1', 'Edited by the test.');

    await page.goto('/wso-strategy/');
    await expect(page.locator('#bwstrat-hero-title')).toContainText('Edited by the test.');
    await expect(page.locator('#bwstrat-hero-title')).not.toContainText('For referees. For players.');
  });

  test('clearing the field restores the shipped default', async ({ page }) => {
    await setField(page, 'hero_title_line_1', 'Temporary.');
    await setField(page, 'hero_title_line_1', '');

    await page.goto('/wso-strategy/');
    await expect(page.locator('#bwstrat-hero-title')).toContainText('For referees. For players.');
  });
});
```

- [ ] **Step 2: Run it and watch it fail**

Run the suite command above with `tests/page-content-editor.spec.js`.
Expected: FAIL — the editor screen 404s inside wp-admin, so `page.fill` cannot find the field.

- [ ] **Step 3: Create the store**

Create `includes/class-blueworx-page-content.php`:

```php
<?php

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * The content an administrator has edited for a page the plugin renders in
 * code.
 *
 * Only overrides live here. Every renderer passes the copy it would otherwise
 * have printed as the default, so a site where nothing has been edited renders
 * exactly what shipped — and an emptied field is a deletion, not a blank page.
 */
final class BlueWorx_Page_Content {

	public const SAVE_ACTION = 'blueworx_save_page_content';
	public const MENU_SLUG   = 'blueworx-content-edit';

	/** One option per page, holding only what has been changed. */
	public static function option_name( string $page_key ): string {
		return 'blueworx_page_content_' . $page_key;
	}

	/**
	 * Every stored override for a page.
	 *
	 * @return array<string, mixed>
	 */
	public static function all( string $page_key ): array {
		$stored = get_option( self::option_name( $page_key ), array() );

		return is_array( $stored ) ? $stored : array();
	}

	/**
	 * A single field, or the renderer's own copy when nothing is stored.
	 */
	public static function get( string $page_key, string $field_id, string $default ): string {
		$stored = self::all( $page_key );

		if ( ! isset( $stored[ $field_id ] ) ) {
			return $default;
		}

		$value = (string) $stored[ $field_id ];

		return $value === '' ? $default : $value;
	}

	/**
	 * The field definitions a page declares, or an empty list for a page that
	 * declares none.
	 *
	 * @return list<array{id: string, type: string, section: string, label: string, help: string}>
	 */
	public static function fields( string $page_key ): array {
		$classes = array( 'wso_strategy' => 'BlueWorx_Strategy_Page' );

		if ( ! isset( $classes[ $page_key ] ) || ! method_exists( $classes[ $page_key ], 'content_fields' ) ) {
			return array();
		}

		return $classes[ $page_key ]::content_fields();
	}
}
```

- [ ] **Step 4: Declare the field and read it in the renderer**

In `includes/class-blueworx-strategy-page.php`, add the declaration:

```php
	/**
	 * What an administrator may change on this page. Order is the order the
	 * editor screen shows them, which is the order they appear on the page.
	 *
	 * @return list<array{id: string, type: string, section: string, label: string, help: string}>
	 */
	public static function content_fields(): array {
		return array(
			array(
				'id'      => 'hero_title_line_1',
				'type'    => 'text',
				'section' => 'Hero',
				'label'   => 'Headline, first line',
				'help'    => 'Two short sentences read best — the design sets this very large.',
			),
		);
	}
```

Then change the first line of the headline to read through the store. Replace:

```php
					<?php esc_html_e( 'For referees. For players.', 'blueworx-client-wso' ); ?>
```

with:

```php
					<?php
					echo esc_html(
						BlueWorx_Page_Content::get(
							self::PAGE_KEY,
							'hero_title_line_1',
							__( 'For referees. For players.', 'blueworx-client-wso' )
						)
					);
					?>
```

- [ ] **Step 5: Add the sub-screen and its save handler**

In `includes/class-blueworx-content.php`, register the hidden sub-screen in `add_admin_page()`, after the existing `add_menu_page()` call:

```php
		add_submenu_page(
			self::MENU_SLUG,
			'Edit content',
			'Edit content',
			'manage_options',
			BlueWorx_Page_Content::MENU_SLUG,
			array( $this, 'render_edit_page' )
		);
```

Register the save handler in the constructor, alongside the existing one:

```php
		add_action( 'admin_post_' . BlueWorx_Page_Content::SAVE_ACTION, array( $this, 'handle_content_save' ) );
```

Add the screen and handler:

```php
	/**
	 * The page being edited, or null if the request names one this plugin does
	 * not serve.
	 */
	private function requested_page_key(): ?string {
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Read-only; the save path checks its own nonce.
		$key = isset( $_GET['content_page'] ) ? sanitize_key( wp_unslash( $_GET['content_page'] ) ) : '';

		return in_array( $key, self::page_keys(), true ) ? $key : null;
	}

	public function render_edit_page(): void {
		if ( ! current_user_can( 'manage_options' ) ) {
			return;
		}

		$key = $this->requested_page_key();
		if ( $key === null ) {
			echo '<div class="wrap"><p>' . esc_html__( 'Unknown page.', 'blueworx-client-wso' ) . '</p></div>';
			return;
		}

		$page   = self::page( $key );
		$fields = BlueWorx_Page_Content::fields( $key );
		$stored = BlueWorx_Page_Content::all( $key );

		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Read-only notice flag.
		$saved = isset( $_GET['blueworx-content'] ) && sanitize_key( wp_unslash( $_GET['blueworx-content'] ) ) === 'saved';
		?>
		<div class="wrap blueworx-settings">
			<h1><?php echo esc_html( $page ? $page['label'] : '' ); ?></h1>
			<p class="description">
				<?php esc_html_e( 'Change the words and pictures on this page. Leave a field empty to use the wording this plugin shipped with.', 'blueworx-client-wso' ); ?>
			</p>

			<?php if ( $saved ) : ?>
				<div class="notice notice-success is-dismissible"><p><?php esc_html_e( 'Content saved.', 'blueworx-client-wso' ); ?></p></div>
			<?php endif; ?>

			<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
				<input type="hidden" name="action" value="<?php echo esc_attr( BlueWorx_Page_Content::SAVE_ACTION ); ?>">
				<input type="hidden" name="content_page" value="<?php echo esc_attr( $key ); ?>">
				<?php wp_nonce_field( BlueWorx_Page_Content::SAVE_ACTION ); ?>

				<?php
				$section = '';
				foreach ( $fields as $field ) :
					if ( $field['section'] !== $section ) {
						$section = $field['section'];
						echo '<h2>' . esc_html( $section ) . '</h2>';
					}
					// A button stores an array, so this must not blindly cast —
					// the button branch added in Task 3 reads $stored itself.
					$value = isset( $stored[ $field['id'] ] ) && ! is_array( $stored[ $field['id'] ] )
						? (string) $stored[ $field['id'] ]
						: '';
					?>
					<p>
						<label for="blueworx-field-<?php echo esc_attr( $field['id'] ); ?>">
							<strong><?php echo esc_html( $field['label'] ); ?></strong>
						</label><br>
						<input
							type="text"
							class="large-text"
							id="blueworx-field-<?php echo esc_attr( $field['id'] ); ?>"
							name="blueworx_content[<?php echo esc_attr( $field['id'] ); ?>]"
							value="<?php echo esc_attr( $value ); ?>"
						>
						<?php if ( $field['help'] !== '' ) : ?>
							<span class="description"><?php echo esc_html( $field['help'] ); ?></span>
						<?php endif; ?>
					</p>
					<?php
				endforeach;
				?>

				<?php submit_button( __( 'Save content', 'blueworx-client-wso' ) ); ?>
			</form>
		</div>
		<?php
	}

	public function handle_content_save(): void {
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( esc_html__( 'You do not have permission to change content.', 'blueworx-client-wso' ) );
		}
		check_admin_referer( BlueWorx_Page_Content::SAVE_ACTION );

		// phpcs:ignore WordPress.Security.NonceVerification.Missing -- check_admin_referer() above.
		$key = isset( $_POST['content_page'] ) ? sanitize_key( wp_unslash( $_POST['content_page'] ) ) : '';
		if ( ! in_array( $key, self::page_keys(), true ) ) {
			wp_die( esc_html__( 'Unknown page.', 'blueworx-client-wso' ) );
		}

		// phpcs:ignore WordPress.Security.NonceVerification.Missing -- check_admin_referer() above.
		$submitted = isset( $_POST['blueworx_content'] ) ? (array) wp_unslash( $_POST['blueworx_content'] ) : array();

		// Rebuilt from the page's own declaration, so a field the form invented
		// is never stored — only ids this plugin declares.
		$clean = array();
		foreach ( BlueWorx_Page_Content::fields( $key ) as $field ) {
			if ( ! isset( $submitted[ $field['id'] ] ) ) {
				continue;
			}

			$value = sanitize_text_field( (string) $submitted[ $field['id'] ] );
			if ( $value !== '' ) {
				$clean[ $field['id'] ] = $value;
			}
		}

		update_option( BlueWorx_Page_Content::option_name( $key ), $clean, false );

		wp_safe_redirect(
			add_query_arg(
				array(
					'page'             => BlueWorx_Page_Content::MENU_SLUG,
					'content_page'     => $key,
					'blueworx-content' => 'saved',
				),
				admin_url( 'admin.php' )
			)
		);
		exit;
	}
```

In `render_admin_page()`, add an edit link inside the first `<td>` of each row, after the description line:

```php
								<br>
								<a href="
								<?php
								echo esc_url(
									add_query_arg(
										array(
											'page'         => BlueWorx_Page_Content::MENU_SLUG,
											'content_page' => $key,
										),
										admin_url( 'admin.php' )
									)
								);
								?>
								"><?php esc_html_e( 'Edit content', 'blueworx-client-wso' ); ?></a>
```

- [ ] **Step 6: Load the new class**

In `blueworx-client-wso.php`, add the require immediately before the Content one, so the store exists before anything reads it:

```php
require_once __DIR__ . '/includes/class-blueworx-page-content.php';
```

It is a static-only class; do not instantiate it.

- [ ] **Step 7: Run the test and watch it pass**

Run the suite command with `tests/page-content-editor.spec.js`.
Expected: PASS, both tests.

- [ ] **Step 8: Prove the shipped page is unchanged**

Run: `npx playwright test tests/strategy-geometry.spec.js tests/strategy-page.spec.js`
Expected: PASS, all of them. If any geometry test moved, a default is not reaching the page — fix that before continuing.

- [ ] **Step 9: Lint and commit**

```bash
composer lint
git add includes/class-blueworx-page-content.php includes/class-blueworx-content.php includes/class-blueworx-strategy-page.php blueworx-client-wso.php tests/page-content-editor.spec.js
git commit -m "Let the strategy page's headline be edited in wp-admin"
```

---

### Task 2: Every text field on the page

Extend the declaration to the rest of the page's words, and add the textarea type for the long ones.

**Files:**
- Modify: `includes/class-blueworx-page-content.php` (textarea sanitising)
- Modify: `includes/class-blueworx-content.php` (render a textarea for `type => textarea`)
- Modify: `includes/class-blueworx-strategy-page.php` (full text declaration, renderer wired throughout)
- Test: `tests/page-content-editor.spec.js`

**Also in this task:** every text and textarea field shows its shipped copy as
placeholder text, so an editor can see what they are replacing and tell an
override from the default. Add `'default' => __( '…' )` to each declaration —
the same string the renderer passes — and render it as the input's
`placeholder` attribute. The declaration's default is for display only; the
renderer's argument stays the one that decides what shows on the page.

**Interfaces:**
- Consumes: `BlueWorx_Page_Content::get()` from Task 1.
- Produces: field ids used by later tasks and by the tests —
  `hero_title_line_1`, `hero_title_line_2`, `hero_eyebrow`, `hero_lede`, `crumb_current`,
  `vision_eyebrow`, `vision_statement`,
  `priorities_eyebrow`, `priorities_title`, `priorities_lede`,
  `pillar_1_title`, `pillar_1_body` … `pillar_4_title`, `pillar_4_body`,
  `delivers_eyebrow`, `delivers_title`, `delivers_lede`,
  `deliverable_1_title`, `deliverable_1_body` … `deliverable_5_title`, `deliverable_5_body`,
  `delivers_note`, `closing_title`, `closing_lede`.

- [ ] **Step 1: Write the failing test**

Add to `tests/page-content-editor.spec.js`, inside the describe block:

```js
  test('a field in each section can be edited', async ({ page }) => {
    const edits = [
      ['vision_statement', 'A new vision statement.', '#bwstrat-vision-title'],
      ['pillar_3_title', 'Renamed pillar.', '.bwstrat-pillar:nth-child(3) .bwstrat-pillar__title'],
      ['deliverable_2_body', 'A new delivery line.', '.bwstrat-timeline__item:nth-child(2) .bwstrat-timeline__body'],
      ['closing_lede', 'A new closing line.', '.bwstrat-closing__lede'],
    ];

    for (const [fieldId, value] of edits) {
      await setField(page, fieldId, value);
    }

    await page.goto('/wso-strategy/');
    for (const [, value, selector] of edits) {
      await expect(page.locator(selector)).toContainText(value);
    }

    for (const [fieldId] of edits) {
      await setField(page, fieldId, '');
    }
  });
```

- [ ] **Step 2: Run it and watch it fail**

Expected: FAIL — `#blueworx-field-vision_statement` does not exist.

- [ ] **Step 3: Add textarea support to the store's sanitising**

In `handle_content_save()` in `includes/class-blueworx-content.php`, replace the single sanitise line with a per-type switch:

```php
			$raw = (string) $submitted[ $field['id'] ];

			if ( $field['type'] === 'textarea' ) {
				$value = sanitize_textarea_field( $raw );
			} else {
				$value = sanitize_text_field( $raw );
			}
```

- [ ] **Step 4: Render a textarea for long fields**

In `render_edit_page()`, replace the single `<input>` with a branch:

```php
						<?php if ( $field['type'] === 'textarea' ) : ?>
							<textarea
								class="large-text"
								rows="4"
								id="blueworx-field-<?php echo esc_attr( $field['id'] ); ?>"
								name="blueworx_content[<?php echo esc_attr( $field['id'] ); ?>]"
							><?php echo esc_textarea( $value ); ?></textarea>
						<?php else : ?>
							<input
								type="text"
								class="large-text"
								id="blueworx-field-<?php echo esc_attr( $field['id'] ); ?>"
								name="blueworx_content[<?php echo esc_attr( $field['id'] ); ?>]"
								value="<?php echo esc_attr( $value ); ?>"
							>
						<?php endif; ?>
```

- [ ] **Step 5: Declare every text field and wire the renderer**

Extend `content_fields()` with the ids listed under **Interfaces** above, `type => 'text'` for headings, eyebrows, titles and the breadcrumb; `type => 'textarea'` for the lede paragraphs, pillar bodies, deliverable bodies, the vision statement, the delivers note and the closing title.

Then replace every remaining `esc_html_e( '…' )` and `esc_html( $pillar['title'] )`-style call in the five render methods with the same pattern used in Task 1. For the two repeating groups, thread the index through so the ids line up. In `pillars()`:

```php
	private function pillars(): array {
		$defaults = array(
			array( 'image' => 'strategy-pillar-01.jpg', 'title' => __( 'Officials', 'blueworx-client-wso' ), 'body' => __( 'WSO works to create clear development pathways which develop quality officiating from grassroots to elite levels, leveraging the Olympic cycle and building international networks.', 'blueworx-client-wso' ) ),
			array( 'image' => 'strategy-pillar-02.jpg', 'title' => __( 'Partnerships', 'blueworx-client-wso' ), 'body' => __( 'Building stronger collaboration with Continental Federations and Member National Federations to enable consistent delivery of officiating pathways, driving global development and knowledge sharing in officiating structures.', 'blueworx-client-wso' ) ),
			array( 'image' => 'strategy-pillar-03.jpg', 'title' => __( 'Organisation', 'blueworx-client-wso' ), 'body' => __( 'Advancing our team capability through established systems and technology, enabling WSO to continue utilising its expertise in delivering high-quality education and referee performance, while establishing sustainable financial models.', 'blueworx-client-wso' ) ),
			array( 'image' => 'strategy-pillar-04.jpg', 'title' => __( 'Products', 'blueworx-client-wso' ), 'body' => __( 'Delivering education and development through multiple channels, WSO’s digital platforms offer federations, referees and players extensive value in understanding and improving officiating standards.', 'blueworx-client-wso' ) ),
		);

		$pillars = array();
		foreach ( $defaults as $index => $pillar ) {
			$number    = $index + 1;
			$pillars[] = array(
				'image' => $pillar['image'],
				'title' => BlueWorx_Page_Content::get( self::PAGE_KEY, "pillar_{$number}_title", $pillar['title'] ),
				'body'  => BlueWorx_Page_Content::get( self::PAGE_KEY, "pillar_{$number}_body", $pillar['body'] ),
			);
		}

		return $pillars;
	}
```

Apply the same shape to `deliverables()`, keeping its `accent` flag untouched — that is layout, not content.

- [ ] **Step 6: Run the test and watch it pass**

Expected: PASS.

- [ ] **Step 7: Prove the shipped page is unchanged**

Run: `npx playwright test tests/strategy-geometry.spec.js tests/strategy-page.spec.js`
Expected: PASS. Every default must still reach the page.

- [ ] **Step 8: Lint and commit**

```bash
composer lint
git add includes/ tests/page-content-editor.spec.js
git commit -m "Make every line of the strategy page's copy editable"
```

---

### Task 3: Buttons

A button is one field with two inputs — a label and a link — because they are meaningless apart.

**Files:**
- Modify: `includes/class-blueworx-page-content.php` (add `button()`)
- Modify: `includes/class-blueworx-content.php` (render and sanitise the pair)
- Modify: `includes/class-blueworx-strategy-page.php` (declare the seven buttons, read them)
- Test: `tests/page-content-editor.spec.js`

**Interfaces:**
- Produces:
  - `BlueWorx_Page_Content::button( string $page_key, string $field_id, string $default_label, string $default_url ): array{label: string, url: string}`
  - Field ids: `btn_hero_1`, `btn_hero_2`, `btn_vision_1`, `btn_vision_2`, `btn_delivers_1`, `btn_closing_1`, `btn_closing_2`
  - Form input names: `blueworx_content[<id>][label]` and `blueworx_content[<id>][url]`
  - Stored shape: `array( 'label' => string, 'url' => string )`

- [ ] **Step 1: Write the failing test**

Add to `tests/page-content-editor.spec.js`:

```js
  async function setButton(page, fieldId, label, url) {
    await page.goto(EDITOR);
    await page.fill(`#blueworx-field-${fieldId}-label`, label);
    await page.fill(`#blueworx-field-${fieldId}-url`, url);
    await page.click('#submit');
    await expect(page.locator('.notice-success')).toBeVisible();
  }

  test('a button takes a new label and link', async ({ page }) => {
    await setButton(page, 'btn_hero_1', 'Read it now', 'https://example.org/strategy.pdf');

    await page.goto('/wso-strategy/');
    const button = page.locator('.bwstrat-hero .bwstrat-btn').first();
    await expect(button).toHaveText('Read it now');
    await expect(button).toHaveAttribute('href', 'https://example.org/strategy.pdf');

    await setButton(page, 'btn_hero_1', '', '');
  });

  test('a button with no link stays greyed out rather than dead', async ({ page }) => {
    await setButton(page, 'btn_hero_1', 'No link yet', '');

    await page.goto('/wso-strategy/');
    const button = page.locator('.bwstrat-hero .bwstrat-btn').first();
    await expect(button).toHaveText('No link yet');
    await expect(button).toHaveClass(/bwstrat-btn--disabled/);
    await expect(button).toHaveAttribute('aria-disabled', 'true');

    await setButton(page, 'btn_hero_1', '', '');
  });
```

- [ ] **Step 2: Run it and watch it fail**

Expected: FAIL — `#blueworx-field-btn_hero_1-label` does not exist.

- [ ] **Step 3: Add `button()` to the store**

```php
	/**
	 * A button's label and link, each falling back on its own — an edited label
	 * with no link is a button that is not ready yet, not a broken one.
	 *
	 * @return array{label: string, url: string}
	 */
	public static function button( string $page_key, string $field_id, string $default_label, string $default_url ): array {
		$stored = self::all( $page_key );
		$saved  = isset( $stored[ $field_id ] ) && is_array( $stored[ $field_id ] ) ? $stored[ $field_id ] : array();

		$label = isset( $saved['label'] ) ? (string) $saved['label'] : '';
		$url   = isset( $saved['url'] ) ? (string) $saved['url'] : '';

		return array(
			'label' => $label !== '' ? $label : $default_label,
			'url'   => $url !== '' ? $url : $default_url,
		);
	}
```

- [ ] **Step 4: Render and sanitise the pair**

In `render_edit_page()`, add a branch before the textarea one:

```php
						<?php if ( $field['type'] === 'button' ) : ?>
							<?php
							$saved_button = isset( $stored[ $field['id'] ] ) && is_array( $stored[ $field['id'] ] ) ? $stored[ $field['id'] ] : array();
							$saved_label  = isset( $saved_button['label'] ) ? (string) $saved_button['label'] : '';
							$saved_url    = isset( $saved_button['url'] ) ? (string) $saved_button['url'] : '';
							?>
							<input
								type="text"
								class="regular-text"
								id="blueworx-field-<?php echo esc_attr( $field['id'] ); ?>-label"
								name="blueworx_content[<?php echo esc_attr( $field['id'] ); ?>][label]"
								value="<?php echo esc_attr( $saved_label ); ?>"
								placeholder="<?php esc_attr_e( 'Button text', 'blueworx-client-wso' ); ?>"
							>
							<input
								type="text"
								class="regular-text"
								id="blueworx-field-<?php echo esc_attr( $field['id'] ); ?>-url"
								name="blueworx_content[<?php echo esc_attr( $field['id'] ); ?>][url]"
								value="<?php echo esc_attr( $saved_url ); ?>"
								placeholder="<?php esc_attr_e( 'Link', 'blueworx-client-wso' ); ?>"
							>
						<?php elseif ( $field['type'] === 'textarea' ) : ?>
```

In `handle_content_save()`, add the button branch before the textarea one. Anchors and `mailto:` must survive, so pass the protocols explicitly:

```php
			if ( $field['type'] === 'button' ) {
				$raw_button = is_array( $submitted[ $field['id'] ] ) ? $submitted[ $field['id'] ] : array();
				$label      = isset( $raw_button['label'] ) ? sanitize_text_field( (string) $raw_button['label'] ) : '';
				$raw_url    = isset( $raw_button['url'] ) ? trim( (string) $raw_button['url'] ) : '';

				// An in-page anchor is not a URL esc_url_raw() will keep, and the
				// design uses one to jump to the priorities.
				$url = strpos( $raw_url, '#' ) === 0
					? sanitize_text_field( $raw_url )
					: esc_url_raw( $raw_url, array( 'http', 'https', 'mailto' ) );

				if ( $label !== '' || $url !== '' ) {
					$clean[ $field['id'] ] = array(
						'label' => $label,
						'url'   => $url,
					);
				}

				continue;
			}
```

- [ ] **Step 5: Declare the buttons and read them**

Add seven `type => 'button'` entries to `content_fields()` with the ids under **Interfaces**, then change each `$this->button( __( 'Read the strategy', … ), self::PRIORITIES_ANCHOR )` call to take its values from the store. The hero's first button becomes:

```php
					<?php
					$hero_primary = BlueWorx_Page_Content::button(
						self::PAGE_KEY,
						'btn_hero_1',
						__( 'Read the strategy', 'blueworx-client-wso' ),
						self::PRIORITIES_ANCHOR
					);
					// phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- button() escapes every part it renders.
					echo $this->button( $hero_primary['label'], $hero_primary['url'] );
					?>
```

Apply the same to the other six, keeping each call's existing style argument (`'yellow'`, `'blue'`) exactly as it is — colour is not editable.

- [ ] **Step 6: Run the test and watch it pass**

Expected: PASS.

- [ ] **Step 7: Prove the shipped page is unchanged**

Run: `npx playwright test tests/strategy-geometry.spec.js tests/strategy-page.spec.js`
Expected: PASS — including the seven button-geometry assertions.

- [ ] **Step 8: Lint and commit**

```bash
composer lint
git add includes/ tests/page-content-editor.spec.js
git commit -m "Let the buttons take their own text and links"
```

---

### Task 4: Images

**Files:**
- Modify: `includes/class-blueworx-page-content.php` (add `image()`)
- Modify: `includes/class-blueworx-content.php` (media picker field, `absint` sanitising, enqueue `wp_enqueue_media()`)
- Create: `assets/admin-content-editor.js`
- Modify: `includes/class-blueworx-strategy-page.php` (declare the six images, read them)
- Test: `tests/page-content-editor.spec.js`

**Interfaces:**
- Produces:
  - `BlueWorx_Page_Content::image( string $page_key, string $field_id, string $default_url, string $default_alt ): array{url: string, alt: string}`
  - Field ids: `img_hero`, `img_pillar_1` … `img_pillar_4`, `img_delivers`
  - Stored value: an attachment id as an integer.

- [ ] **Step 1: Write the failing test**

Add to `tests/page-content-editor.spec.js`:

```js
  test('a chosen image replaces the shipped one, and a deleted one falls back', async ({ page }) => {
    // The media modal is JS-heavy and slow on the harness, so the test sets the
    // hidden id field directly — the same value the picker writes.
    await page.goto(EDITOR);
    const attachmentId = await page.evaluate(async () => {
      const res = await fetch('/wp-json/wp/v2/media?per_page=1', { credentials: 'same-origin' });
      const items = await res.json();
      return items.length ? items[0].id : 0;
    });
    test.skip(!attachmentId, 'no attachment in the library to pick');

    await page.fill('#blueworx-field-img_pillar_1', String(attachmentId));
    await page.click('#submit');
    await expect(page.locator('.notice-success')).toBeVisible();

    await page.goto('/wso-strategy/');
    const src = await page.locator('.bwstrat-pillar:nth-child(1) img').getAttribute('src');
    expect(src).not.toContain('strategy-pillar-01.jpg');

    // An id that no longer resolves must not blank the page.
    await page.goto(EDITOR);
    await page.fill('#blueworx-field-img_pillar_1', '999999');
    await page.click('#submit');

    await page.goto('/wso-strategy/');
    await expect(page.locator('.bwstrat-pillar:nth-child(1) img')).toHaveAttribute('src', /strategy-pillar-01\.jpg/);

    await page.goto(EDITOR);
    await page.fill('#blueworx-field-img_pillar_1', '');
    await page.click('#submit');
  });
```

The test needs an attachment to exist. Add one in `beforeAll`:

```js
  test.beforeAll(async ({ browser }) => {
    const page = await browser.newPage();
    await loginAsAdmin(page);
    await page.goto('/wp-admin/media-new.php?browser-uploader');
    await page.setInputFiles('#async-upload', 'assets/images/strategy-tick.svg');
    await page.click('#html-upload');
    await page.close();
  });
```

- [ ] **Step 2: Run it and watch it fail**

Expected: FAIL — `#blueworx-field-img_pillar_1` does not exist.

- [ ] **Step 3: Add `image()` to the store**

```php
	/**
	 * A picture's address and alt text.
	 *
	 * Alt comes from the attachment's own alt field, because that is where
	 * WordPress teaches everyone to write it. An id that no longer resolves —
	 * a deleted attachment — falls back to the picture that shipped, so a
	 * tidy-up in the media library cannot blank the page.
	 *
	 * @return array{url: string, alt: string}
	 */
	public static function image( string $page_key, string $field_id, string $default_url, string $default_alt ): array {
		$stored = self::all( $page_key );
		$id     = isset( $stored[ $field_id ] ) ? absint( $stored[ $field_id ] ) : 0;

		if ( $id > 0 ) {
			$src = wp_get_attachment_image_src( $id, 'full' );
			if ( is_array( $src ) && $src[0] !== '' ) {
				$alt = (string) get_post_meta( $id, '_wp_attachment_image_alt', true );

				return array(
					'url' => $src[0],
					'alt' => $alt !== '' ? $alt : $default_alt,
				);
			}
		}

		return array(
			'url' => $default_url,
			'alt' => $default_alt,
		);
	}
```

- [ ] **Step 4: Add the picker field**

In `render_edit_page()`, add a branch before the button one:

```php
						<?php if ( $field['type'] === 'image' ) : ?>
							<input
								type="hidden"
								id="blueworx-field-<?php echo esc_attr( $field['id'] ); ?>"
								name="blueworx_content[<?php echo esc_attr( $field['id'] ); ?>]"
								value="<?php echo esc_attr( $value ); ?>"
							>
							<button type="button" class="button blueworx-pick-image" data-field="<?php echo esc_attr( $field['id'] ); ?>">
								<?php esc_html_e( 'Choose image', 'blueworx-client-wso' ); ?>
							</button>
							<button type="button" class="button-link blueworx-clear-image" data-field="<?php echo esc_attr( $field['id'] ); ?>">
								<?php esc_html_e( 'Use the shipped image', 'blueworx-client-wso' ); ?>
							</button>
							<span class="blueworx-image-preview" id="blueworx-preview-<?php echo esc_attr( $field['id'] ); ?>"></span>
						<?php elseif ( $field['type'] === 'button' ) : ?>
```

In `handle_content_save()`, add before the button branch:

```php
			if ( $field['type'] === 'image' ) {
				$id = absint( $submitted[ $field['id'] ] );
				if ( $id > 0 ) {
					$clean[ $field['id'] ] = $id;
				}

				continue;
			}
```

- [ ] **Step 5: Add the picker script**

Create `assets/admin-content-editor.js`:

```js
/* global jQuery, wp */
jQuery(function ($) {
	$('.blueworx-pick-image').on('click', function () {
		var field = $(this).data('field');
		var frame = wp.media({ title: 'Choose image', multiple: false });

		frame.on('select', function () {
			var attachment = frame.state().get('selection').first().toJSON();
			$('#blueworx-field-' + field).val(attachment.id);
			$('#blueworx-preview-' + field).html(
				$('<img>', { src: attachment.url, alt: '', style: 'max-height:60px;vertical-align:middle' })
			);
		});

		frame.open();
	});

	$('.blueworx-clear-image').on('click', function () {
		var field = $(this).data('field');
		$('#blueworx-field-' + field).val('');
		$('#blueworx-preview-' + field).empty();
	});
});
```

Enqueue it in `enqueue_settings_assets()` in `includes/class-blueworx-content.php`, alongside the existing settings style:

```php
		if ( $hook === 'blueworx-content_page_' . BlueWorx_Page_Content::MENU_SLUG ) {
			wp_enqueue_media();
			wp_enqueue_script(
				'blueworx-content-editor',
				BLUEWORX_CLIENT_WSO_URL . 'assets/admin-content-editor.js',
				array( 'jquery' ),
				BLUEWORX_CLIENT_WSO_VERSION,
				true
			);
		}
```

Note the hook suffix: the sub-screen's hook is the parent slug plus `_page_` plus the sub-screen slug. If the script does not load, `error_log( $hook )` at the top of the method and read the value rather than guessing.

- [ ] **Step 6: Declare the images and read them**

Add six `type => 'image'` entries, then change each `img` in the renderer. The hero becomes:

```php
			<?php
			$hero_image = BlueWorx_Page_Content::image(
				self::PAGE_KEY,
				'img_hero',
				$this->image_url( 'strategy-hero.jpg' ),
				__( 'A WSO referee officiating a match', 'blueworx-client-wso' )
			);
			?>
			<img
				class="bwstrat-hero__image"
				src="<?php echo esc_url( $hero_image['url'] ); ?>"
				alt="<?php echo esc_attr( $hero_image['alt'] ); ?>"
				width="1920"
				height="976"
			>
```

The four pillar images and the delivers photograph are decorative (`alt=""` today); keep their default alt empty so they stay decorative unless the attachment carries its own alt.

- [ ] **Step 7: Run the test and watch it pass**

Expected: PASS.

- [ ] **Step 8: Prove the shipped page is unchanged**

Run: `npx playwright test tests/strategy-geometry.spec.js tests/strategy-page.spec.js`
Expected: PASS.

- [ ] **Step 9: Lint and commit**

```bash
composer lint
git add includes/ assets/admin-content-editor.js tests/page-content-editor.spec.js
git commit -m "Choose the page's photographs from the media library"
```

---

### Task 5: Refuse what was not declared

The save handler already rebuilds from the schema. This task proves it, and proves the screen is closed to non-administrators.

**Files:**
- Test: `tests/page-content-editor.spec.js`

**Interfaces:**
- Consumes: everything from Tasks 1–4. Adds no production interface.

- [ ] **Step 1: Write the failing test**

```js
  test('a field the page never declared is not stored', async ({ page }) => {
    await page.goto(EDITOR);
    await page.evaluate(() => {
      const input = document.createElement('input');
      input.type = 'hidden';
      input.name = 'blueworx_content[not_a_real_field]';
      input.value = 'should never be stored';
      document.querySelector('form').appendChild(input);
    });
    await page.click('#submit');
    await expect(page.locator('.notice-success')).toBeVisible();

    await page.goto('/wso-strategy/');
    await expect(page.locator('body')).not.toContainText('should never be stored');
  });

  test('the editor is closed to a subscriber', async ({ page, context }) => {
    await context.clearCookies();
    await page.goto(EDITOR);
    await expect(page.locator('body')).not.toContainText('Save content');
  });
```

- [ ] **Step 2: Run and confirm**

Expected: PASS immediately if Tasks 1–4 were built as specified. If either fails, the save handler is trusting the form rather than the schema — fix the handler, not the test.

- [ ] **Step 3: Commit**

```bash
git add tests/page-content-editor.spec.js
git commit -m "Prove the editor only stores fields the page declares"
```

---

### Task 6: Version, changelog, uninstall, and the note for the next page

**Files:**
- Modify: `blueworx-client-wso.php` (header version + `BLUEWORX_CLIENT_WSO_VERSION`)
- Modify: `package.json` (version)
- Modify: `readme.txt` (stable tag if present)
- Modify: `CHANGELOG.md`
- Modify: `uninstall.php` (delete the new options)
- Modify: `bin/build-zip.sh` (allow the new JS file into the artifact)

- [ ] **Step 1: Bump the version to 1.12.0**

A new feature, so a minor bump. The version appears in the plugin header, `BLUEWORX_CLIENT_WSO_VERSION`, and `package.json` — CI fails if they disagree. Leave `package-lock.json`'s version field alone.

- [ ] **Step 2: Add the changelog entry**

Written for the person using it, not the person who built it:

```markdown
## 1.12.0

- The strategy page's words, photographs and buttons can now be edited in
  wp-admin, under Content → Edit content. Leave a field empty to keep the
  wording the plugin shipped with.
```

- [ ] **Step 3: Delete the new options on uninstall**

`uninstall.php` deletes a fixed list, and the content option's name depends on the page key. Add, after the existing loop:

```php
// One content option per page the plugin serves.
foreach ( array( 'wso_strategy' ) as $blueworx_page_key ) {
	delete_option( 'blueworx_page_content_' . $blueworx_page_key );
}
```

- [ ] **Step 4: Let the new script into the zip**

`bin/build-zip.sh` ships from an allowlist. Add `assets/admin-content-editor.js` to it. Then:

```bash
npm run build:zip
```

Expected: the verification lines all report `ok`, and the entry count rises by one.

- [ ] **Step 5: Run everything**

```bash
npm run wp:up && PLAYWRIGHT_BASE_URL=http://127.0.0.1:8881 \
  WP_ADMIN_USER=admin WP_ADMIN_PASS=wptest-admin-pw \
  npx playwright test --workers=1 --reporter=list
composer lint
```

Expected: every spec passes, PHPCS clean.

- [ ] **Step 6: Commit and open the pull request**

```bash
git add -A
git commit -m "Release the page content editor as 1.12.0"
git push -u origin feat/page-content-editor
```

The PR description says what it does and what needs deciding — not a walkthrough.

---

## Adding the next page

For whoever ports the second page. The layer is finished when this is all it takes:

1. Add the page to `BlueWorx_Content::PAGES` (label, description, slug, enabled, query var) — as the strategy page already is.
2. Add a `public static function content_fields(): array` to the page's class.
3. Add the class to the map in `BlueWorx_Page_Content::fields()`.
4. Read each piece of content through `BlueWorx_Page_Content::get()`, `::button()` or `::image()`, passing the copy the page would otherwise have printed as the default.
5. Add the page key to the `uninstall.php` loop.

No new admin screen, no new save handler, no new sanitising.
