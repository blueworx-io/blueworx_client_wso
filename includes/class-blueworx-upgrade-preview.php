<?php

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Lets WSO look at the upgrade flow and the end of course popup before they are switched on.
 *
 * Add ?wso-preview=choose to the Referee Pricing address. Staff who can edit pages can open it, and the bar at
 * the top gives them a link that works for anyone they send it to. The member shown is made up; the prices are
 * the shop's. Nothing can be bought or changed from it.
 */
final class BlueWorx_Upgrade_Preview {

	private const PAGE_SLUG = 'referee-pricing';
	private const PAGE_PATH = '/pricing/referee-pricing/';

	/** @var bool Whether the page being shown is a preview. */
	private static $is_open = false;

	/** @var BlueWorx_Upgrade_Flow */
	private $flow;

	/** @var string */
	private $step = '';

	/** @var int */
	private $tier = 1;

	/** @var string|null The preview, once drawn. */
	private $html = null;

	public function __construct( BlueWorx_Upgrade_Flow $flow ) {
		$this->flow = $flow;

		add_action( 'template_redirect', array( $this, 'open' ) );
	}

	public static function is_open(): bool {
		return self::$is_open;
	}

	public function open(): void {
		$step = $this->get_query_value( 'wso-preview' );
		if ( ! isset( self::get_steps()[ $step ] ) || ! is_page( self::PAGE_SLUG ) || ! $this->is_allowed() ) {
			return;
		}

		$tier       = $this->get_query_value( 'tier' );
		$this->tier = in_array( $tier, array( '1', '2', '3' ), true ) ? (int) $tier : (int) substr( BlueWorx_Frontend::get_visitor_tier(), -1 );
		$this->step = $step;

		self::$is_open = true;

		nocache_headers();
		add_filter( 'wp_robots', 'wp_robots_no_robots' );
		add_filter( 'body_class', array( $this, 'add_body_class' ) );
		add_filter( 'the_content', array( $this, 'replace_content' ), 100 );
		add_action( 'wp_enqueue_scripts', array( $this, 'enqueue_assets' ) );
		add_action( 'wp_footer', array( $this, 'show_popup' ), 5 );
	}

	/**
	 * @return array<string, string>
	 */
	private static function get_steps(): array {
		return array(
			'choose'      => __( '1. Choose level', 'blueworx-client-wso' ),
			'banner'      => __( '2. Subscriptions', 'blueworx-client-wso' ),
			'review'      => __( '3. Review and pay', 'blueworx-client-wso' ),
			'done'        => __( '4. Done', 'blueworx-client-wso' ),
			'popup'       => __( 'End of course popup', 'blueworx-client-wso' ),
			'popup-offer' => __( 'Popup with a discount', 'blueworx-client-wso' ),
		);
	}

	private function is_allowed(): bool {
		return current_user_can( 'edit_pages' ) || hash_equals( self::get_key(), $this->get_query_value( 'key' ) );
	}

	private static function get_key(): string {
		return substr( wp_hash( 'wso-upgrade-preview' ), 0, 20 );
	}

	private function get_query_value( string $key ): string {
		return isset( $_GET[ $key ] ) && is_string( $_GET[ $key ] ) ? sanitize_text_field( wp_unslash( $_GET[ $key ] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Only decides what to show.
	}

	private function get_url( string $step, int $tier = 0 ): string {
		return add_query_arg(
			array(
				'wso-preview' => $step,
				'tier'        => $tier ? $tier : $this->tier,
				'key'         => self::get_key(),
			),
			home_url( self::PAGE_PATH )
		);
	}

	/**
	 * @return array<string, string>
	 */
	private function get_links(): array {
		return array(
			'choose' => $this->get_url( 'choose' ),
			'banner' => $this->get_url( 'banner' ),
			'review' => $this->get_url( 'review' ),
			'done'   => $this->get_url( 'done' ),
		);
	}

	private function is_popup(): bool {
		return 0 === strpos( $this->step, 'popup' );
	}

	/**
	 * @param string[] $classes Body classes.
	 * @return string[]
	 */
	public function add_body_class( array $classes ): array {
		$classes[] = 'wso-upgrade-page';

		return $classes;
	}

	public function enqueue_assets(): void {
		BlueWorx_Upgrade_Flow::register_styles();
		wp_enqueue_style( 'blueworx-upgrade-flow' );

		if ( $this->is_popup() ) {
			BlueWorx_Course_Popup::enqueue_assets();
		}
	}

	/**
	 * @param mixed $content The page's content.
	 * @return mixed
	 */
	public function replace_content( $content ) {
		if ( get_the_ID() !== get_queried_object_id() ) {
			return $content;
		}

		if ( null === $this->html ) {
			$sample     = $this->flow->get_sample_html( $this->is_popup() ? 'choose' : $this->step, $this->tier, $this->get_links() );
			$this->html = $this->get_bar_html() . ( in_array( $this->step, array( 'banner', 'review', 'done' ), true ) ? '<div class="wso-upgrade-frame">' . $sample . '</div>' : $sample );
		}

		return $this->html;
	}

	public function show_popup(): void {
		if ( $this->is_popup() ) {
			echo BlueWorx_Course_Popup::get_html( $this->flow->get_sample_offer( $this->tier, $this->get_links(), 'popup-offer' === $this->step ), $this->get_url( $this->step ) ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Escaped where it is built.
		}
	}

	private function get_bar_html(): string {
		ob_start();
		?>
		<nav class="wso-upgrade wso-upgrade-bar wp-block-wso-section-upgrade" aria-label="<?php esc_attr_e( 'Preview', 'blueworx-client-wso' ); ?>">
			<p><strong><?php esc_html_e( 'Preview', 'blueworx-client-wso' ); ?></strong> <?php esc_html_e( 'A made-up member who has finished Level 1, with the shop’s real prices. Nothing here can be bought.', 'blueworx-client-wso' ); ?></p>
			<ul>
				<?php foreach ( self::get_steps() as $step => $label ) : ?>
					<li><a href="<?php echo esc_url( $this->get_url( $step ) ); ?>"<?php echo $step === $this->step ? ' aria-current="page"' : ''; ?>><?php echo esc_html( $label ); ?></a></li>
				<?php endforeach; ?>
			</ul>
			<ul>
				<?php for ( $tier = 1; $tier <= 3; $tier++ ) : ?>
					<?php /* translators: %d: country price tier, 1 to 3. */ ?>
					<li><a href="<?php echo esc_url( $this->get_url( $this->step, $tier ) ); ?>"<?php echo $tier === $this->tier ? ' aria-current="true"' : ''; ?>><?php echo esc_html( sprintf( __( 'Tier %d prices', 'blueworx-client-wso' ), $tier ) ); ?></a></li>
				<?php endfor; ?>
			</ul>
			<?php if ( current_user_can( 'edit_pages' ) ) : ?>
				<p><?php esc_html_e( 'To share this preview, send:', 'blueworx-client-wso' ); ?> <code><?php echo esc_html( $this->get_url( 'choose' ) ); ?></code></p>
			<?php endif; ?>
		</nav>
		<?php
		return (string) ob_get_clean();
	}
}
