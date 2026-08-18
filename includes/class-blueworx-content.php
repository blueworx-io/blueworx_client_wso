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

	public function __construct( bool $test_mode = false ) {
		if ( $test_mode ) {
			return;
		}

		add_action( 'admin_menu', array( $this, 'add_admin_page' ) );
		add_action( 'admin_enqueue_scripts', array( $this, 'enqueue_settings_assets' ) );
		add_action( 'admin_post_' . self::SAVE_ACTION, array( $this, 'handle_save' ) );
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
	}

	public function enqueue_settings_assets( string $hook ): void {
		$this->enqueue_admin_settings_style( $hook, 'toplevel_page_' . self::MENU_SLUG );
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
