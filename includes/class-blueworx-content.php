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
	public const SAVE_ACTION  = 'blueworx_save_content_pages';
	public const ROUTES_STATE = 'blueworx_content_routes_state';

	/**
	 * The pages on offer. Keys are stable identifiers stored in the option, so
	 * renaming one orphans its saved settings — add a new key instead.
	 *
	 * @var array<string, array{label: string, description: string, slug: string, enabled: bool, query_var: string}>
	 */
	private const PAGES = array(
		'wso_strategy' => array(
			'label'       => 'WSO Strategy 2025–2028',
			'description' => 'The strategy page: vision, the four pillars, what WSO delivers.',
			'slug'        => 'wso-strategy',
			'enabled'     => true,
			'query_var'   => 'blueworx_wso_strategy',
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
		add_action( 'admin_enqueue_scripts', array( $this, 'enqueue_settings_assets' ) );
		add_action( 'admin_post_' . self::SAVE_ACTION, array( $this, 'handle_save' ) );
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
	 * A page's definition merged with whatever has been saved for it.
	 *
	 * @return array{label: string, description: string, slug: string, enabled: bool, query_var: string}|null
	 */
	public static function page( string $key ): ?array {
		if ( ! isset( self::PAGES[ $key ] ) ) {
			return null;
		}

		$saved = get_option( self::OPTION, array() );
		$saved = is_array( $saved ) && isset( $saved[ $key ] ) && is_array( $saved[ $key ] ) ? $saved[ $key ] : array();

		$page = self::PAGES[ $key ];

		if ( isset( $saved['slug'] ) ) {
			$slug = self::clean_slug( (string) $saved['slug'] );
			if ( $slug !== '' ) {
				$page['slug'] = $slug;
			}
		}
		if ( isset( $saved['enabled'] ) ) {
			$page['enabled'] = (bool) $saved['enabled'];
		}

		return $page;
	}

	public static function is_enabled( string $key ): bool {
		$page = self::page( $key );

		return $page ? $page['enabled'] : false;
	}

	public static function slug( string $key ): string {
		$page = self::page( $key );

		return $page ? $page['slug'] : '';
	}

	public static function query_var( string $key ): string {
		$page = self::page( $key );

		return $page ? $page['query_var'] : '';
	}

	/**
	 * The page's public URL, honouring whether permalinks are switched on. With
	 * plain permalinks there is no rewrite rule to match, so the query var is
	 * the only way in.
	 */
	public static function url( string $key ): string {
		$slug = self::slug( $key );
		if ( $slug === '' ) {
			return '';
		}

		if ( get_option( 'permalink_structure' ) ) {
			return home_url( '/' . $slug . '/' );
		}

		return add_query_arg( self::query_var( $key ), '1', home_url( '/' ) );
	}

	/**
	 * A slug WordPress can route: lowercase, hyphenated, no slashes.
	 *
	 * sanitize_title() would happily return an empty string for input that is
	 * all punctuation, so callers treat '' as "keep the default".
	 */
	public static function clean_slug( string $raw ): string {
		$raw = trim( $raw );
		$raw = trim( $raw, '/' );

		return sanitize_title( $raw );
	}

	/**
	 * Rewrite rules are cached, so a changed slug — or a page switched on or
	 * off — only takes effect once they are rebuilt. Rather than flushing on
	 * every request, the routes are fingerprinted and the flush happens when
	 * the fingerprint moves.
	 *
	 * MUST be called from init and only after the routes for this request have
	 * been registered: flush_rewrite_rules() rebuilds from the rules registered
	 * so far, so calling it any earlier caches the previous set of addresses.
	 */
	public static function maybe_flush_routes(): void {
		$state = array();
		foreach ( self::page_keys() as $key ) {
			$page          = self::page( $key );
			$state[ $key ] = $page ? ( $page['enabled'] ? $page['slug'] : '' ) : '';
		}

		$fingerprint = wp_json_encode( $state );
		if ( get_option( self::ROUTES_STATE ) === $fingerprint ) {
			return;
		}

		flush_rewrite_rules( false );
		update_option( self::ROUTES_STATE, $fingerprint, false );
	}

	public function add_admin_page(): void {
		add_menu_page(
			'Content',
			'Content',
			'manage_options',
			self::MENU_SLUG,
			array( $this, 'render_admin_page' ),
			'dashicons-media-document',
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

	public function handle_save(): void {
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( esc_html__( 'You do not have permission to change content settings.', 'blueworx-client-wso' ) );
		}
		check_admin_referer( self::SAVE_ACTION );

		// Sanitised at the read, then rebuilt from the registry — so nothing a
		// form invents can reach the option, only keys this plugin declares.
		// phpcs:ignore WordPress.Security.NonceVerification.Missing -- check_admin_referer() above.
		$submitted_enabled = isset( $_POST['blueworx_enabled'] )
			? (array) map_deep( wp_unslash( $_POST['blueworx_enabled'] ), 'sanitize_text_field' )
			: array();
		// phpcs:ignore WordPress.Security.NonceVerification.Missing -- check_admin_referer() above.
		$submitted_slugs = isset( $_POST['blueworx_slug'] )
			? (array) map_deep( wp_unslash( $_POST['blueworx_slug'] ), 'sanitize_text_field' )
			: array();

		$saved  = array();
		$notice = 'saved';

		foreach ( self::page_keys() as $key ) {
			$default = self::PAGES[ $key ];

			$slug = isset( $submitted_slugs[ $key ] ) ? self::clean_slug( (string) $submitted_slugs[ $key ] ) : '';
			if ( $slug === '' ) {
				$slug = $default['slug'];
			}

			// A slug that already belongs to a real page would be shadowed by
			// this route — or shadow it — depending on rule order. Refusing it
			// is kinder than a page that silently stops working.
			if ( $this->slug_is_taken( $slug ) ) {
				$slug   = self::slug( $key );
				$notice = 'slug-taken';
			}

			$saved[ $key ] = array(
				'enabled' => isset( $submitted_enabled[ $key ] ),
				'slug'    => $slug,
			);
		}

		update_option( self::OPTION, $saved, false );

		// Do NOT flush here. The routes for THIS request were registered on init
		// from the old settings, so flushing now would cache the old rule and
		// stamp it as current — leaving the new address permanently dead.
		// Clearing the fingerprint instead makes the next request rebuild them,
		// by which point init has registered the new rule.
		delete_option( self::ROUTES_STATE );

		wp_safe_redirect(
			add_query_arg(
				array(
					'page'             => self::MENU_SLUG,
					'blueworx-content' => $notice,
				),
				admin_url( 'admin.php' )
			)
		);
		exit;
	}

	/**
	 * Whether a real WordPress page already answers at this address.
	 *
	 * One lookup for the slug in hand, rather than listing every page on the
	 * site and comparing — the answer is the same and it does not grow with
	 * the site.
	 */
	private function slug_is_taken( string $slug ): bool {
		$existing = get_page_by_path( $slug, OBJECT, 'page' );

		return $existing instanceof WP_Post;
	}

	public function render_admin_page(): void {
		if ( ! current_user_can( 'manage_options' ) ) {
			return;
		}

		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Read-only notice flag, no action taken on it.
		$notice = isset( $_GET['blueworx-content'] ) ? sanitize_key( wp_unslash( $_GET['blueworx-content'] ) ) : '';
		?>
		<div class="wrap blueworx-settings">
			<h1><?php esc_html_e( 'Content', 'blueworx-client-wso' ); ?></h1>
			<p class="description">
				<?php esc_html_e( 'Pages built into the plugin rather than the page builder. Switch one off and its address stops existing.', 'blueworx-client-wso' ); ?>
			</p>

			<?php if ( $notice === 'saved' ) : ?>
				<div class="notice notice-success is-dismissible"><p><?php esc_html_e( 'Content settings saved.', 'blueworx-client-wso' ); ?></p></div>
			<?php elseif ( $notice === 'slug-taken' ) : ?>
				<div class="notice notice-error is-dismissible"><p><?php esc_html_e( 'That address is already used by a WordPress page, so it was left unchanged. Pick another one.', 'blueworx-client-wso' ); ?></p></div>
			<?php endif; ?>

			<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
				<input type="hidden" name="action" value="<?php echo esc_attr( self::SAVE_ACTION ); ?>">
				<?php wp_nonce_field( self::SAVE_ACTION ); ?>

				<table class="widefat striped blueworx-content-table">
					<thead>
						<tr>
							<th scope="col"><?php esc_html_e( 'Page', 'blueworx-client-wso' ); ?></th>
							<th scope="col"><?php esc_html_e( 'Visible', 'blueworx-client-wso' ); ?></th>
							<th scope="col"><?php esc_html_e( 'Address', 'blueworx-client-wso' ); ?></th>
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
								<label>
									<input
										type="checkbox"
										name="blueworx_enabled[<?php echo esc_attr( $key ); ?>]"
										value="1"
										<?php checked( $page['enabled'] ); ?>
									>
									<?php esc_html_e( 'Show this page', 'blueworx-client-wso' ); ?>
								</label>
							</td>
							<td>
								<span class="blueworx-content-url-prefix"><?php echo esc_html( trailingslashit( home_url( '/' ) ) ); ?></span>
								<input
									type="text"
									class="regular-text"
									name="blueworx_slug[<?php echo esc_attr( $key ); ?>]"
									value="<?php echo esc_attr( $page['slug'] ); ?>"
								>
								<?php if ( $page['enabled'] ) : ?>
									<p class="description">
										<a href="<?php echo esc_url( self::url( $key ) ); ?>" target="_blank" rel="noopener">
											<?php echo esc_html( self::url( $key ) ); ?>
										</a>
									</p>
								<?php endif; ?>
							</td>
						</tr>
					<?php endforeach; ?>
					</tbody>
				</table>

				<?php submit_button( __( 'Save changes', 'blueworx-client-wso' ) ); ?>
			</form>
		</div>
		<?php
	}
}
