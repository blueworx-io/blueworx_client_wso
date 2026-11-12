<?php

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * The Content screen: the pages this plugin serves in code rather than through
 * the page builder, each with a switch and an editable URL.
 *
 * This is the registry the migration away from Elementor hangs off. A page
 * declares itself in PAGES; everything else — the admin screen, the stored
 * option, the URL helpers and the rewrite-flush bookkeeping — is shared, so
 * the next page ported over is a few lines here plus its own renderer.
 */
final class BlueWorx_Content {

	use BlueWorx_Admin_Settings_Style;

	public const MENU_SLUG    = 'blueworx-content';
	public const OPTION       = 'blueworx_content_pages';
	public const ROUTES_STATE = 'blueworx_content_routes_state';

	/**
	 * The pages on offer. Keys are stable identifiers stored in the option, so
	 * renaming one orphans its saved settings — add a new key instead.
	 *
	 * @var array<string, array{label: string, description: string, shortcode: string}>
	 */
	private const PAGES = array(
		'wso_strategy' => array(
			'label'       => 'WSO Strategy 2025–2028',
			'description' => 'The strategy page: vision, the four pillars, what WSO delivers.',
			'shortcode'   => 'wso_strategy',
		),
	);

	/**
	 * The Edit content sub-screen’s hook, as WordPress actually names it —
	 * captured from add_submenu_page()’s own return value rather than
	 * reconstructed from the parent slug. WordPress builds a submenu’s hook
	 * from the parent menu’s TITLE, not its slug, so a hand-built string here
	 * silently drifts the moment that title changes and the gate below stops
	 * matching — which is exactly what happened before this was captured.
	 *
	 * @var string
	 */
	private string $edit_page_hook = '';

	public function __construct( bool $test_mode = false ) {
		if ( $test_mode ) {
			return;
		}

		add_action( 'admin_menu', array( $this, 'add_admin_page' ) );
		add_action( 'init', array( __CLASS__, 'release_old_routes' ) );
		add_action( 'admin_enqueue_scripts', array( $this, 'enqueue_settings_assets' ) );
		add_action( 'admin_post_' . BlueWorx_Page_Content::SAVE_ACTION, array( $this, 'handle_content_save' ) );
	}

	/**
	 * Every registered page key.
	 *
	 * @return list<string>
	 */
	public static function page_keys(): array {
		return array_keys( self::PAGES );
	}

	/**
	 * A page's definition.
	 *
	 * @return array{label: string, description: string, shortcode: string}|null
	 */
	public static function page( string $key ): ?array {
		return self::PAGES[ $key ] ?? null;
	}

	/** The shortcode that puts this page on a WordPress page. */
	public static function shortcode( string $key ): string {
		$page = self::page( $key );

		return $page ? '[' . $page['shortcode'] . ']' : '';
	}

	/**
	 * These pages used to answer at an address of their own, registered as a
	 * rewrite rule. They are shortcodes now, so that rule is gone — but rewrite
	 * rules are cached in an option, and a stale one would keep the old address
	 * alive and shadow any real WordPress page later given the same slug.
	 *
	 * Flushing once, on the upgrade that removed them, releases the address for
	 * good. The marker is what stops it flushing on every request afterwards.
	 */
	public static function release_old_routes(): void {
		$done = 'shortcodes-' . BLUEWORX_CLIENT_WSO_VERSION;
		if ( get_option( self::ROUTES_STATE ) === $done ) {
			return;
		}

		flush_rewrite_rules( false );
		update_option( self::ROUTES_STATE, $done, false );
	}
	/**
	 * The menu icon: lucide's "file-text", the icon set this project already
	 * standardises on, rather than one of WordPress's own dashicons.
	 *
	 * WordPress takes an inline SVG as a base64 data URI. It is drawn in the
	 * admin menu's own grey and picks up the hover and current-page colours
	 * from the scheme, which is why the colour is left as currentColor rather
	 * than fixed here.
	 *
	 * Source: lucide.dev/icons/file-text (ISC licence).
	 */
	private static function menu_icon(): string {
		$svg = '<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round">'
			. '<path d="M15 2H6a2 2 0 0 0-2 2v16a2 2 0 0 0 2 2h12a2 2 0 0 0 2-2V7Z"/>'
			. '<path d="M14 2v4a2 2 0 0 0 2 2h4"/>'
			. '<path d="M10 9H8"/>'
			. '<path d="M16 13H8"/>'
			. '<path d="M16 17H8"/>'
			. '</svg>';

		return 'data:image/svg+xml;base64,' . base64_encode( $svg ); // phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.obfuscation_base64_encode -- Not obfuscation: WordPress's own documented format for a custom admin menu icon.
	}

	public function add_admin_page(): void {
		add_menu_page(
			'Content',
			'Content',
			'manage_options',
			self::MENU_SLUG,
			array( $this, 'render_admin_page' ),
			self::menu_icon(),
			57
		);

		$hook                 = add_submenu_page(
			self::MENU_SLUG,
			'Edit content',
			'Edit content',
			'manage_options',
			BlueWorx_Page_Content::MENU_SLUG,
			array( $this, 'render_edit_page' )
		);
		$this->edit_page_hook = is_string( $hook ) ? $hook : '';
	}

	/**
	 * The page being edited, or null if the request names one this plugin does
	 * not serve.
	 */
	private function requested_page_key(): ?string {
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Read-only; the save path checks its own nonce.
		$key = isset( $_GET['content_page'] ) ? sanitize_key( wp_unslash( $_GET['content_page'] ) ) : '';

		if ( in_array( $key, self::page_keys(), true ) ) {
			return $key;
		}

		// Reached without naming a page — which is what the menu's own "Edit
		// content" link does. Show the first page rather than an error: the
		// person clicked a menu item, they did not make a mistake.
		$keys = self::page_keys();

		return $keys === array() ? null : $keys[0];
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
						<?php if ( $field['type'] === 'image' ) : ?>
							<?php
							// As with the button field, the box holds the raw
							// stored attachment id — so an untouched save round-trips
							// it unchanged — but the preview below shows the EFFECTIVE
							// picture: the stored one if it still resolves, otherwise
							// the shipped default. A deleted attachment must not look
							// like a blank page.
							$effective_image = BlueWorx_Page_Content::image(
								$key,
								$field['id'],
								isset( $field['default_url'] ) ? (string) $field['default_url'] : '',
								isset( $field['default_alt'] ) ? (string) $field['default_alt'] : ''
							);
							?>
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
							<br>
							<span class="blueworx-image-preview" id="blueworx-preview-<?php echo esc_attr( $field['id'] ); ?>">
								<img src="<?php echo esc_url( $effective_image['url'] ); ?>" alt="" style="max-height:60px;vertical-align:middle">
							</span>
						<?php elseif ( $field['type'] === 'button' ) : ?>
							<?php
							// The effective value — stored override or shipped
							// default — not the raw stored value. A never-touched
							// button has no stored entry at all, so reading the
							// raw value would show an empty URL box for a button
							// that is actually live, and re-saving would wipe it.
							$effective_button = BlueWorx_Page_Content::button(
								$key,
								$field['id'],
								isset( $field['default_label'] ) ? (string) $field['default_label'] : '',
								isset( $field['default_url'] ) ? (string) $field['default_url'] : ''
							);
							?>
							<input
								type="text"
								class="regular-text"
								id="blueworx-field-<?php echo esc_attr( $field['id'] ); ?>-label"
								name="blueworx_content[<?php echo esc_attr( $field['id'] ); ?>][label]"
								value="<?php echo esc_attr( $effective_button['label'] ); ?>"
								placeholder="<?php esc_attr_e( 'Button text', 'blueworx-client-wso' ); ?>"
							>
							<input
								type="text"
								class="regular-text"
								id="blueworx-field-<?php echo esc_attr( $field['id'] ); ?>-url"
								name="blueworx_content[<?php echo esc_attr( $field['id'] ); ?>][url]"
								value="<?php echo esc_attr( $effective_button['url'] ); ?>"
								placeholder="<?php esc_attr_e( 'Link', 'blueworx-client-wso' ); ?>"
							>
							<?php
							// An unticked checkbox sends nothing at all, so the
							// hidden input ahead of it is what tells the save
							// "switched off" apart from "this form never had the
							// field". PHP keeps the last value for a repeated
							// key, so a tick overrides the 0 sitting behind it.
							?>
							<label class="blueworx-field-toggle" for="blueworx-field-<?php echo esc_attr( $field['id'] ); ?>-visible">
								<input
									type="hidden"
									name="blueworx_content[<?php echo esc_attr( $field['id'] ); ?>][visible]"
									value="0"
								>
								<input
									type="checkbox"
									id="blueworx-field-<?php echo esc_attr( $field['id'] ); ?>-visible"
									name="blueworx_content[<?php echo esc_attr( $field['id'] ); ?>][visible]"
									value="1"
									<?php checked( $effective_button['visible'] ); ?>
								>
								<?php esc_html_e( 'Show this button on the page', 'blueworx-client-wso' ); ?>
							</label>
						<?php elseif ( $field['type'] === 'textarea' ) : ?>
							<textarea
								class="large-text"
								rows="4"
								id="blueworx-field-<?php echo esc_attr( $field['id'] ); ?>"
								name="blueworx_content[<?php echo esc_attr( $field['id'] ); ?>]"
								placeholder="<?php echo esc_attr( $field['default'] ); ?>"
							><?php echo esc_textarea( $value ); ?></textarea>
						<?php else : ?>
							<input
								type="text"
								class="large-text"
								id="blueworx-field-<?php echo esc_attr( $field['id'] ); ?>"
								name="blueworx_content[<?php echo esc_attr( $field['id'] ); ?>]"
								value="<?php echo esc_attr( $value ); ?>"
								placeholder="<?php echo esc_attr( $field['default'] ); ?>"
							>
						<?php endif; ?>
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

		// phpcs:ignore WordPress.Security.NonceVerification.Missing, WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- check_admin_referer() above; each value is sanitized below via sanitize_text_field() before use.
		$submitted = isset( $_POST['blueworx_content'] ) ? (array) wp_unslash( $_POST['blueworx_content'] ) : array();

		// Rebuilt from the page's own declaration, so a field the form invented
		// is never stored — only ids this plugin declares.
		$clean = array();
		foreach ( BlueWorx_Page_Content::fields( $key ) as $field ) {
			if ( ! isset( $submitted[ $field['id'] ] ) ) {
				continue;
			}

			if ( $field['type'] === 'image' ) {
				$id = absint( $submitted[ $field['id'] ] );
				if ( $id > 0 ) {
					$clean[ $field['id'] ] = $id;
				}

				continue;
			}

			if ( $field['type'] === 'button' ) {
				$raw_button = is_array( $submitted[ $field['id'] ] ) ? $submitted[ $field['id'] ] : array();
				$label      = isset( $raw_button['label'] ) ? sanitize_text_field( (string) $raw_button['label'] ) : '';
				$raw_url    = isset( $raw_button['url'] ) ? trim( (string) $raw_button['url'] ) : '';

				// An in-page anchor is not a URL esc_url_raw() will keep, and the
				// design uses one to jump to the priorities.
				$url = strpos( $raw_url, '#' ) === 0
					? sanitize_text_field( $raw_url )
					: esc_url_raw( $raw_url, array( 'http', 'https', 'mailto' ) );

				$default_label = isset( $field['default_label'] ) ? (string) $field['default_label'] : '';
				$default_url   = isset( $field['default_url'] ) ? (string) $field['default_url'] : '';

				// The screen shows the effective value, so an untouched field
				// round-trips unchanged — only a genuine difference from the
				// shipped default is stored, and each half is judged on its
				// own. A key left out of $entry means "not overridden", which
				// is not the same as a key present with an empty string,
				// meaning "deliberately cleared" (see BlueWorx_Page_Content::button()).
				$entry = array();
				if ( $label !== $default_label ) {
					$entry['label'] = $label;
				}
				if ( $url !== $default_url ) {
					$entry['url'] = $url;
				}
				// Every button ships visible, so only a switched-off one is
				// worth storing — and storing it is what keeps it off after a
				// save that changes nothing else.
				if ( ! isset( $raw_button['visible'] ) || (string) $raw_button['visible'] !== '1' ) {
					$entry['hidden'] = true;
				}

				if ( $entry !== array() ) {
					$clean[ $field['id'] ] = $entry;
				}

				continue;
			}

			$raw = (string) $submitted[ $field['id'] ];

			if ( $field['type'] === 'textarea' ) {
				$value = sanitize_textarea_field( $raw );
			} else {
				$value = sanitize_text_field( $raw );
			}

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

	public function enqueue_settings_assets( string $hook ): void {
		$this->enqueue_admin_settings_style( $hook, 'toplevel_page_' . self::MENU_SLUG );

		// The Edit content sub-screen also carries the "wrap blueworx-settings"
		// markup, so it needs the same stylesheet. Compared against the hook
		// add_submenu_page() actually returned rather than a rebuilt string —
		// see the note on $edit_page_hook above for why a hand-built string is
		// exactly what broke the media picker's own enqueue gate.
		if ( $this->edit_page_hook !== '' ) {
			$this->enqueue_admin_settings_style( $hook, $this->edit_page_hook );
		}

		// Compared against the hook add_submenu_page() actually returned, not
		// a rebuilt string — WordPress derives a submenu's hook from the parent
		// menu's TITLE, not its slug, so reconstructing it here previously drifted
		// silently and left wp.media() and the picker script never loading.
		if ( $this->edit_page_hook !== '' && $hook === $this->edit_page_hook ) {
			wp_enqueue_media();
			wp_enqueue_script(
				'blueworx-content-editor',
				BLUEWORX_CLIENT_WSO_URL . 'assets/admin-content-editor.js',
				array( 'jquery' ),
				BLUEWORX_CLIENT_WSO_VERSION,
				true
			);
		}
	}

	public function render_admin_page(): void {
		if ( ! current_user_can( 'manage_options' ) ) {
			return;
		}
		?>
		<div class="wrap blueworx-settings">
			<h1><?php esc_html_e( 'Content', 'blueworx-client-wso' ); ?></h1>
			<p class="description">
				<?php esc_html_e( 'Pages this plugin builds in code. Put one on any WordPress page by pasting its shortcode into the page, and that page decides the address and whether it is published.', 'blueworx-client-wso' ); ?>
			</p>

			<table class="widefat striped blueworx-content-table">
				<thead>
					<tr>
						<th scope="col"><?php esc_html_e( 'Page', 'blueworx-client-wso' ); ?></th>
						<th scope="col"><?php esc_html_e( 'Shortcode', 'blueworx-client-wso' ); ?></th>
					</tr>
				</thead>
				<tbody>
				<?php foreach ( self::page_keys() as $key ) : ?>
					<?php
					$page = self::page( $key );
					if ( ! $page ) {
						continue;
					}
					?>
					<tr>
						<td>
							<strong><?php echo esc_html( $page['label'] ); ?></strong><br>
							<span class="description"><?php echo esc_html( $page['description'] ); ?></span>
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
						</td>
						<td>
							<input
								type="text"
								class="regular-text code blueworx-shortcode"
								id="blueworx-shortcode-<?php echo esc_attr( $key ); ?>"
								value="<?php echo esc_attr( self::shortcode( $key ) ); ?>"
								readonly
								onfocus="this.select();"
							>
							<p class="description">
								<?php esc_html_e( 'Paste this into a WordPress page to show this page there.', 'blueworx-client-wso' ); ?>
							</p>
						</td>
					</tr>
				<?php endforeach; ?>
				</tbody>
			</table>

			<?php $this->render_layouts(); ?>
		</div>
		<?php
	}

	/**
	 * The page layouts built from the page sections: each with a way to start a new page from it,
	 * then every page already holding the sections. Unlike the shortcode pages above, their wording
	 * is changed in the page editor.
	 */
	private function render_layouts(): void {
		if ( ! class_exists( 'BlueWorx_Blocks' ) ) {
			return;
		}
		?>
		<h2><?php esc_html_e( 'Page layouts', 'blueworx-client-wso' ); ?></h2>
		<p class="description">
			<?php esc_html_e( 'Ready-made pages built from the WSO page sections. Start a new page from one, then change the words, pictures and links in the page editor. The layout itself stays as designed.', 'blueworx-client-wso' ); ?>
		</p>

		<table class="widefat striped blueworx-layout-table">
			<thead>
				<tr>
					<th scope="col"><?php esc_html_e( 'Layout', 'blueworx-client-wso' ); ?></th>
					<th scope="col"><?php esc_html_e( 'New page', 'blueworx-client-wso' ); ?></th>
				</tr>
			</thead>
			<tbody>
			<?php foreach ( BlueWorx_Blocks::layouts() as $key => $layout ) : ?>
				<?php
				$new_page_url = add_query_arg(
					array(
						'post_type'  => 'page',
						'wso_layout' => $key,
					),
					admin_url( 'post-new.php' )
				);
				?>
				<tr id="blueworx-layout-<?php echo esc_attr( $key ); ?>">
					<td>
						<strong><?php echo esc_html( $layout['label'] ); ?></strong><br>
						<span class="description"><?php echo esc_html( $layout['description'] ); ?></span>
					</td>
					<td>
						<a class="button" href="<?php echo esc_url( $new_page_url ); ?>"><?php esc_html_e( 'Create a page from this layout', 'blueworx-client-wso' ); ?></a>
					</td>
				</tr>
			<?php endforeach; ?>
			</tbody>
		</table>

		<h2><?php esc_html_e( 'Pages using the page sections', 'blueworx-client-wso' ); ?></h2>
		<?php $pages = BlueWorx_Blocks::pages_using_sections(); ?>
		<?php if ( array() === $pages ) : ?>
			<p class="blueworx-layout-pages"><?php esc_html_e( 'No pages yet.', 'blueworx-client-wso' ); ?></p>
		<?php else : ?>
			<table class="widefat striped blueworx-layout-pages">
				<thead>
					<tr>
						<th scope="col"><?php esc_html_e( 'Page', 'blueworx-client-wso' ); ?></th>
						<th scope="col"><?php esc_html_e( 'Status', 'blueworx-client-wso' ); ?></th>
					</tr>
				</thead>
				<tbody>
				<?php foreach ( $pages as $post ) : ?>
					<?php $status = get_post_status_object( $post->post_status ); ?>
					<tr>
						<td>
							<strong><?php echo esc_html( get_the_title( $post ) !== '' ? get_the_title( $post ) : __( '(no title)', 'blueworx-client-wso' ) ); ?></strong><br>
							<?php if ( current_user_can( 'edit_post', $post->ID ) ) : ?>
								<a href="<?php echo esc_url( (string) get_edit_post_link( $post->ID ) ); ?>"><?php esc_html_e( 'Edit', 'blueworx-client-wso' ); ?></a> |
							<?php endif; ?>
							<a href="<?php echo esc_url( (string) get_permalink( $post ) ); ?>"><?php esc_html_e( 'View', 'blueworx-client-wso' ); ?></a>
						</td>
						<td><?php echo esc_html( $status ? $status->label : $post->post_status ); ?></td>
					</tr>
				<?php endforeach; ?>
				</tbody>
			</table>
		<?php endif; ?>
		<?php
	}
}
