<?php

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Moves a member who has finished their referee level on to the next one: choose, review and pay, done.
 *
 * It only shows the way. The swap itself, the credit for unused time and the payment all stay on
 * SureCart's own confirm screen, which also checks that the subscription belongs to the member.
 * Whenever SureCart does not answer, or the member has no referee level subscription, the page they
 * are on is left exactly as it was.
 */
final class BlueWorx_Upgrade_Flow {

	private const FEATURE           = 'upgrade_flow';
	private const PRICING_SLUG      = 'referee-pricing';
	private const PRICING_PATH      = '/pricing/referee-pricing/';
	private const SUBSCRIPTION_PATH = '/portal/subscription/';
	private const COURSES_PATH      = '/portal/my-courses/';
	private const PENDING_META      = '_blueworx_wso_upgrade';
	private const CHECKOUT_PATH     = '/customer-dashboard/checkout/';
	private const STYLE_HANDLE      = 'blueworx-upgrade-flow';

	private const LEVEL_0_COURSE      = 1085;
	private const INTRODUCTORY_COURSE = 2271;
	private const TOURNAMENT_COURSE   = 4886;

	/**
	 * The paid referee levels, lowest first.
	 */
	private const LEVELS = array(
		1 => array(
			'number' => '1',
			'course' => 1802,
		),
		2 => array(
			'number' => '2',
			'course' => 2039,
		),
		3 => array(
			'number' => '3',
			'course' => 3282,
		),
		4 => array(
			'number' => '4/5',
			'course' => 3468,
		),
	);

	/** @var array<string, mixed>|null|false The signed-in member's plan; false until it has been looked up. */
	private $plan = false;

	/** @var string|null The Choose your level section, once drawn. */
	private $pricing_html = null;

	/** @var string|null The Done message, once drawn. */
	private $done_html = null;

	/** @var array<string, string> Where each button goes in a preview with a made-up member; empty for a real one. */
	private $sample_links = array();

	/** @var bool Whether the review panel is open around SureCart's confirm screen. */
	private $review_open = false;

	public function __construct() {
		if ( ! BlueWorx_Feature_Registry::enabled( self::FEATURE ) ) {
			return;
		}

		add_action( 'wp_enqueue_scripts', array( $this, 'register_style' ) );
		add_filter( 'body_class', array( $this, 'add_body_class' ) );
		// After Elementor (9) and WordPress's own formatting.
		add_filter( 'the_content', array( $this, 'replace_pricing_content' ), 99 );
		add_filter( 'surecart/dashboard/block/before', array( $this, 'before_dashboard_screen' ), 10, 3 );
		add_filter( 'surecart/dashboard/block/after', array( $this, 'after_dashboard_screen' ) );
		// After SureCart's own integrations, which run at 9 and take the old level's course away.
		add_action( 'surecart/purchase_updated', array( $this, 'keep_finished_course' ), 20, 2 );
	}

	public static function register_styles(): void {
		wp_register_style( self::STYLE_HANDLE, BLUEWORX_CLIENT_WSO_URL . 'assets/upgrade-flow.css', array( 'wso-block-section' ), BLUEWORX_CLIENT_WSO_VERSION );
	}

	public function register_style(): void {
		self::register_styles();

		if ( $this->shows_pricing() ) {
			wp_enqueue_style( self::STYLE_HANDLE );
		}
	}

	/**
	 * @param string[] $classes Body classes.
	 * @return string[]
	 */
	public function add_body_class( array $classes ): array {
		if ( $this->shows_pricing() ) {
			$classes[] = 'wso-upgrade-page';
		}

		return $classes;
	}

	/**
	 * Swaps the Referee Pricing page's content for the member's own levels.
	 *
	 * @param mixed $content The page's content.
	 * @return mixed
	 */
	public function replace_pricing_content( $content ) {
		if ( ! $this->shows_pricing() || get_the_ID() !== get_queried_object_id() ) {
			return $content;
		}

		if ( null === $this->pricing_html ) {
			$this->pricing_html = $this->get_choose_html( $this->get_plan() );
		}

		return $this->pricing_html;
	}

	/**
	 * Adds the banner, the review panel or the Done message above the member's Subscription screen.
	 *
	 * @param mixed $before     What SureCart shows above the screen.
	 * @param mixed $attributes The dashboard block's attributes.
	 * @param mixed $content    The screen's own content.
	 * @return mixed
	 */
	public function before_dashboard_screen( $before, $attributes = array(), $content = '' ) {
		if ( ! is_user_logged_in() || strpos( (string) $content, 'sc-subscriptions-list' ) === false ) {
			return $before;
		}

		$model = $this->get_query_value( 'model' );
		$html  = '';

		if ( 'subscription' === $model && 'confirm' === $this->get_query_value( 'action' ) ) {
			$html = $this->open_review();
		} elseif ( '' === $model ) {
			$plan = $this->get_plan();
			if ( $plan ) {
				// Kept for the visit: drawing it clears the note that it is due, and a page can be drawn twice.
				$this->done_html = $this->done_html ?? $this->get_done_html( $plan );
				$html            = '' !== $this->done_html ? $this->done_html : $this->get_banner_html( $plan );
			}
		}

		if ( '' !== $html ) {
			$this->register_style();
			wp_enqueue_style( self::STYLE_HANDLE );
		}

		return $before . $html;
	}

	/**
	 * @param mixed $after What SureCart shows below the screen.
	 * @return mixed
	 */
	public function after_dashboard_screen( $after ) {
		if ( ! $this->review_open ) {
			return $after;
		}

		$this->review_open = false;

		return '</div></div></div>' . $after;
	}

	/**
	 * Gives a finished course back after an upgrade: SureCart takes away the old level's course.
	 *
	 * @param mixed $purchase The SureCart purchase.
	 * @param mixed $request  What changed, as SureCart was told it.
	 */
	public function keep_finished_course( $purchase, $request = null ): void {
		if ( ! function_exists( 'ld_update_course_access' ) || ! is_object( $purchase ) || ! method_exists( $purchase, 'getWPUser' ) ) {
			return;
		}

		$from = $this->get_level_of( $this->get_id( $request->data->previous_attributes->product ?? '' ) );
		$to   = $this->get_level_of( $this->get_id( $request->data->object->product ?? '' ) );
		$user = $purchase->getWPUser();

		if ( $from && $to > $from && $user && $this->has_finished( $from, (int) $user->ID ) ) {
			ld_update_course_access( (int) $user->ID, self::LEVELS[ $from ]['course'] );
		}
	}

	/**
	 * What a member who has just finished a course can buy next, or null when there is nothing to offer them.
	 *
	 * A referee with a level is offered the swap to the next one. Someone who finished the free Level 0 is offered
	 * Level 1, and someone with the introductory certificate the tournament one, each at the visitor's country price.
	 *
	 * @return array<string, string>|null
	 */
	public function get_offer( int $course_id, int $user_id ): ?array {
		try {
			if ( self::INTRODUCTORY_COURSE === $course_id ) {
				return $this->get_tournament_offer( $user_id );
			}

			if ( self::LEVEL_0_COURSE === $course_id ) {
				return $this->get_first_level_offer( $user_id );
			}

			$level = (int) array_search( $course_id, array_combine( array_keys( self::LEVELS ), array_column( self::LEVELS, 'course' ) ), true );
			$plan  = $level && BlueWorx_Feature_Registry::enabled( self::FEATURE ) ? $this->get_plan() : null;

			if ( ! $plan || $plan['next'] !== $level + 1 || $this->has_course( self::LEVELS[ $level + 1 ]['course'], $user_id ) ) {
				return null;
			}

			return $this->get_level_offer( $plan, $level + 1 );
		} catch ( Throwable $error ) {
			return null;
		}
	}

	/**
	 * @param array<string, mixed> $plan The member's plan.
	 * @return array<string, string>
	 */
	private function get_level_offer( array $plan, int $level ): array {
		$price = $plan['prices'][ $level ] ?? array(
			'amount' => '',
			'was'    => '',
		);

		return array(
			'finished' => $this->get_full_name( $level - 1 ),
			'label'    => $this->get_number( $level ),
			'title'    => $this->get_name( $level ),
			'summary'  => $this->get_summary( $level ),
			'price'    => $this->get_yearly( $price['amount'] ),
			'was'      => $this->get_yearly( $price['was'] ),
			/* translators: 1: current level, 2: new level. */
			'swap'     => sprintf( __( 'Upgrading swaps your %1$s subscription for %2$s, with a pro-rata credit for your unused time. You keep access to your completed courses.', 'blueworx-client-wso' ), $this->get_number( $plan['level'] ), $this->get_number( $level ) ),
			'button'   => $this->get_upgrade_label( $level ),
			'url'      => $this->get_review_url( $plan, $level ),
			'later'    => __( 'Not ready yet? The offer stays in your Subscriptions.', 'blueworx-client-wso' ),
		);
	}

	/**
	 * @return array<string, string>|null
	 */
	private function get_first_level_offer( int $user_id ): ?array {
		if ( $this->has_course( self::LEVELS[1]['course'], $user_id ) || $this->get_plan() ) {
			return null;
		}

		$price = $this->get_prices( (int) substr( BlueWorx_Frontend::get_visitor_tier(), -1 ) - 1 )[1] ?? null;
		if ( ! $price ) {
			return null;
		}

		return array(
			'finished' => __( 'Level 0 – Rules', 'blueworx-client-wso' ),
			'label'    => $this->get_number( 1 ),
			'title'    => $this->get_name( 1 ),
			'summary'  => $this->get_summary( 1 ),
			'price'    => $this->get_yearly( $price['amount'] ),
			'was'      => $this->get_yearly( $price['was'] ),
			'swap'     => '',
			'button'   => __( 'Get Level 1', 'blueworx-client-wso' ),
			'url'      => self::get_checkout_url( $price['id'] ),
			'later'    => __( 'Not ready yet? You can buy it any time from the Pricing page.', 'blueworx-client-wso' ),
		);
	}

	/**
	 * @return array<string, string>|null
	 */
	private function get_tournament_offer( int $user_id ): ?array {
		if ( $this->has_course( self::TOURNAMENT_COURSE, $user_id ) || ! class_exists( '\SureCart\Models\Price' ) ) {
			return null;
		}

		$found = \SureCart\Models\Price::where(
			array(
				'product_ids' => array_keys( BlueWorx_Course_Catalog::PRODUCTS, self::TOURNAMENT_COURSE, true ),
				'archived'    => false,
			)
		)->get();

		foreach ( is_array( $found ) ? $found : array() as $price ) {
			if ( ! empty( $price->archived ) || ! empty( $price->ad_hoc ) || ! empty( $price->recurring_interval ) ) {
				continue;
			}

			return array(
				'finished' => __( 'Player Certificate – Introductory Level', 'blueworx-client-wso' ),
				'label'    => __( 'Player Certificate', 'blueworx-client-wso' ),
				'title'    => __( 'Tournament Level', 'blueworx-client-wso' ),
				'summary'  => __( 'For competitive players: lines of interpretation, common causes of interference and movement, in 5 modules.', 'blueworx-client-wso' ),
				'price'    => (string) $price->display_amount,
				'was'      => $this->get_was_amount( $price ),
				'swap'     => '',
				'button'   => __( 'Get Tournament Level', 'blueworx-client-wso' ),
				'url'      => self::get_checkout_url( (string) $price->id ),
				'later'    => __( 'Not ready yet? You can buy it any time from the Pricing page.', 'blueworx-client-wso' ),
			);
		}

		return null;
	}

	private function has_course( int $course_id, int $user_id ): bool {
		return function_exists( 'sfwd_lms_has_access' ) && sfwd_lms_has_access( $course_id, $user_id );
	}

	/**
	 * The shop's checkout with one thing in it, as the Pricing pages link to it.
	 */
	private static function get_checkout_url( string $price_id ): string {
		$item = array(
			'price_id' => $price_id,
			'quantity' => 1,
		);

		return home_url( self::CHECKOUT_PATH ) . '?' . http_build_query( array( 'line_items' => array( $item ) ) );
	}

	private function get_yearly( string $amount ): string {
		/* translators: %s: price, such as "$20". */
		return '' === $amount ? '' : sprintf( __( '%s / year', 'blueworx-client-wso' ), $amount );
	}

	/**
	 * The price before a discount, when the shop says the price is on sale.
	 *
	 * @param object $price The SureCart price.
	 */
	private function get_was_amount( object $price ): string {
		$was = $price->scratch_display_amount ?? '';

		return ! empty( $price->is_on_sale ) && is_string( $was ) ? $was : '';
	}

	private function get_summary( int $level ): string {
		$summaries = array(
			1 => __( 'The theory of squash officiating, the rules and the role of a referee. Online modules and testing.', 'blueworx-client-wso' ),
			2 => __( 'Apply the rules, present and control a match. Online modules, testing and appraisals.', 'blueworx-client-wso' ),
			3 => __( 'Elite movement, match management and composure under stress. Online modules, testing and appraisals.', 'blueworx-client-wso' ),
			4 => __( 'For the highest levels of squash, including coping strategies for pressure. Online modules and appraisals.', 'blueworx-client-wso' ),
		);

		return $summaries[ $level ];
	}

	/**
	 * One step of the flow for a made-up member who has finished Level 1, with the shop's real prices, so WSO can
	 * look at it without a subscription or a payment. Reads and changes nothing about anybody.
	 *
	 * @param string                $step  choose, banner, review or done.
	 * @param int                   $tier  Country price tier: 1, 2 or 3.
	 * @param array<string, string> $links Where the buttons go: choose, review, done.
	 */
	public function get_sample_html( string $step, int $tier, array $links ): string {
		$plan               = $this->get_sample_plan( $tier, 'done' === $step );
		$this->sample_links = $links;
		$html               = '';

		if ( 'choose' === $step ) {
			$html = $this->get_choose_html( $plan );
		} elseif ( 'banner' === $step ) {
			$html = $this->get_banner_html( $plan );
		} elseif ( 'review' === $step ) {
			$html = $this->get_review_html( $plan, 2 ) . $this->get_sample_payment_html( $plan ) . '</div></div></div>';
		} elseif ( 'done' === $step ) {
			$html = $this->get_done_message_html( $plan, time() );
		}

		$this->sample_links = array();

		return $html;
	}

	/**
	 * What the end of course popup offers the same made-up member.
	 *
	 * @param int                   $tier    Country price tier, 1 to 3.
	 * @param array<string, string> $links   Where the buttons go.
	 * @param bool                  $on_sale Whether to show a discount.
	 * @return array<string, string>
	 */
	public function get_sample_offer( int $tier, array $links, bool $on_sale ): array {
		$plan               = $this->get_sample_plan( $tier, false );
		$this->sample_links = $links;
		$offer              = $this->get_level_offer( $plan, 2 );
		$this->sample_links = array();

		if ( $on_sale && '' === $offer['was'] && '' !== $offer['price'] ) {
			$offer['was']   = $offer['price'];
			$offer['price'] = $this->get_yearly( self::get_dollars( (int) round( ( $plan['prices'][2]['cents'] ?? 0 ) * 0.8 ) ) );
		}

		return $offer;
	}

	/**
	 * @return array<string, mixed>
	 */
	private function get_sample_plan( int $tier, bool $is_upgraded ): array {
		try {
			$prices = class_exists( '\SureCart\Models\Price' ) ? $this->get_prices( $tier - 1 ) : array();
		} catch ( Throwable $error ) {
			$prices = array();
		}

		$plan         = array(
			'id'         => 'sample',
			'level'      => $is_upgraded ? 2 : 1,
			'tier'       => $tier - 1,
			'ends_at'    => time() + ( $is_upgraded ? YEAR_IN_SECONDS : 8 * MONTH_IN_SECONDS ),
			'cancelling' => false,
			'can_switch' => true,
			'is_unpaid'  => false,
			'paid'       => '',
			'prices'     => $prices,
			'next'       => $is_upgraded ? 0 : 2,
		);
		$plan['paid'] = $is_upgraded && $prices ? self::get_dollars( $this->get_sample_total( $plan ) ) : '';

		return $plan;
	}

	/**
	 * Level 2 less eight of Level 1's twelve months.
	 *
	 * @param array<string, mixed> $plan The made-up member's plan.
	 */
	private function get_sample_total( array $plan ): int {
		return max( 0, ( $plan['prices'][2]['cents'] ?? 0 ) - (int) round( ( $plan['prices'][1]['cents'] ?? 0 ) * 8 / 12 ) );
	}

	private static function get_dollars( int $cents ): string {
		return '$' . number_format( $cents / 100, $cents % 100 ? 2 : 0 );
	}

	/**
	 * Stands in for SureCart's own payment summary, which only a real subscription can show.
	 *
	 * @param array<string, mixed> $plan The made-up member's plan.
	 */
	private function get_sample_payment_html( array $plan ): string {
		$total = $this->get_sample_total( $plan );
		$full  = $plan['prices'][2]['cents'] ?? 0;
		$rows  = array(
			$this->get_full_name( 2 )                  => self::get_dollars( $full ),
			__( 'Credit for unused Level 1 time', 'blueworx-client-wso' ) => '−' . self::get_dollars( $full - $total ),
			__( 'Total today', 'blueworx-client-wso' ) => self::get_dollars( $total ),
		);

		ob_start();
		?>
		<h2 class="wso-upgrade__subtitle"><?php esc_html_e( 'Order summary', 'blueworx-client-wso' ); ?></h2>
		<dl class="wso-upgrade__rows">
			<?php foreach ( $rows as $label => $value ) : ?>
				<div><dt><?php echo esc_html( $label ); ?></dt><dd><?php echo esc_html( $value ); ?></dd></div>
			<?php endforeach; ?>
		</dl>
		<p class="wso-upgrade__note"><?php esc_html_e( 'Sample figures. A member sees the shop’s own summary and card details here.', 'blueworx-client-wso' ); ?></p>
		<p class="wso-upgrade__sample-pay"><a class="wso-upgrade__button wso-upgrade__button--primary" href="<?php echo esc_url( $this->sample_links['done'] ); ?>"><?php esc_html_e( 'Pay and upgrade', 'blueworx-client-wso' ); ?></a></p>
		<?php
		return (string) ob_get_clean();
	}

	private function shows_pricing(): bool {
		// The page builder loads the page itself to edit it, and must get the real content.
		if ( ! is_user_logged_in() || ! is_page( self::PRICING_SLUG ) || is_preview() || isset( $_GET['elementor-preview'] ) ) { // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Only decides what to show.
			return false;
		}

		return null !== $this->get_plan();
	}

	/**
	 * The signed-in member's highest referee level subscription, or null when they have none.
	 *
	 * @return array<string, mixed>|null
	 */
	private function get_plan(): ?array {
		if ( false === $this->plan ) {
			try {
				$this->plan = $this->find_plan();
			} catch ( Throwable $error ) {
				$this->plan = null;
			}
		}

		return $this->plan;
	}

	/**
	 * @return array<string, mixed>|null
	 */
	private function find_plan(): ?array {
		if ( ! is_user_logged_in() || ! class_exists( '\SureCart\Models\Subscription' ) || ! class_exists( '\SureCart\Models\User' ) ) {
			return null;
		}

		// Everything here says the new level starts today, which is only so while the store swaps plans straight away.
		$account = class_exists( '\SureCart' ) ? \SureCart::account() : null;
		if ( 'pending' === ( $account->subscription_protocol->upgrade_behavior ?? '' ) ) {
			return null;
		}

		$customer_ids = array_values( array_filter( (array) \SureCart\Models\User::current()->customerIds() ) );
		if ( ! $customer_ids ) {
			return null;
		}

		$subscriptions = \SureCart\Models\Subscription::where(
			array(
				'customer_ids' => $customer_ids,
				'status'       => array( 'active', 'trialing', 'past_due' ),
			)
		)->with( array( 'price', 'price.product', 'current_period', 'period.checkout' ) )->get();

		if ( ! is_array( $subscriptions ) ) {
			return null;
		}

		$plan = null;
		foreach ( $subscriptions as $subscription ) {
			$product_id = $this->get_id( $subscription->price->product ?? '' );
			$level      = $this->get_level_of( $product_id );
			if ( ! $level || empty( $subscription->id ) ) {
				continue;
			}

			// The highest level wins; between two at the same level, the one that can be upgraded.
			$can_switch = (bool) $subscription->canBeSwitched();
			if ( $plan && ( $plan['level'] > $level || ( $plan['level'] === $level && ( $plan['can_switch'] || ! $can_switch ) ) ) ) {
				continue;
			}

			// SureCart words an unpaid amount as "$0", so the figure itself decides.
			$checkout = $subscription->current_period->checkout ?? null;
			$paid     = (int) ( $checkout->paid_amount ?? 0 ) > 0 ? ( $checkout->paid_display_amount ?? '' ) : '';
			$plan     = array(
				'id'         => (string) $subscription->id,
				'level'      => $level,
				'tier'       => (int) array_search( $product_id, self::get_products( $level ), true ),
				'ends_at'    => $this->get_timestamp( $subscription->current_period_end_at ?? null ),
				'cancelling' => ! empty( $subscription->cancel_at_period_end ),
				'can_switch' => $can_switch,
				'is_unpaid'  => 'past_due' === ( $subscription->status ?? '' ),
				'paid'       => is_string( $paid ) ? $paid : '',
			);
		}

		if ( ! $plan ) {
			return null;
		}

		$plan['prices'] = $this->get_prices( $plan['tier'] );
		$plan['next']   = $this->get_next_level( $plan );

		return $plan['prices'] ? $plan : null;
	}

	/**
	 * Each level's yearly price in the given country tier.
	 *
	 * @return array<int, array{id: string, amount: string, was: string, cents: int}>
	 */
	private function get_prices( int $tier ): array {
		$product_ids = array();
		foreach ( array_keys( self::LEVELS ) as $level ) {
			$product_ids[ $level ] = self::get_products( $level )[ $tier ];
		}

		$found  = \SureCart\Models\Price::where(
			array(
				'product_ids' => array_values( $product_ids ),
				'archived'    => false,
			)
		)->get();
		$prices = array();

		foreach ( is_array( $found ) ? $found : array() as $price ) {
			$level     = (int) array_search( $this->get_id( $price->product ?? '' ), $product_ids, true );
			$is_yearly = 'year' === ( $price->recurring_interval ?? '' ) && 1 === (int) ( $price->recurring_interval_count ?? 1 );
			if ( ! $level || ! $is_yearly || isset( $prices[ $level ] ) || ! empty( $price->archived ) || ! empty( $price->ad_hoc ) ) {
				continue;
			}

			$prices[ $level ] = array(
				'id'     => (string) $price->id,
				'amount' => (string) $price->display_amount,
				'was'    => $this->get_was_amount( $price ),
				'cents'  => (int) ( $price->amount ?? 0 ),
			);
		}

		return $prices;
	}

	/**
	 * The highest level the member can move up to now, or 0.
	 *
	 * @param array<string, mixed> $plan The member's plan.
	 */
	private function get_next_level( array $plan ): int {
		$next = 0;

		foreach ( array_keys( self::LEVELS ) as $level ) {
			if ( isset( $plan['prices'][ $level ] ) && 'unlocked' === $this->get_state( $plan, $level ) ) {
				$next = $level;
			}
		}

		return $plan['can_switch'] ? $next : 0;
	}

	/**
	 * @param array<string, mixed> $plan The member's plan.
	 * @return string below, current, unlocked, approval or locked.
	 */
	private function get_state( array $plan, int $level ): string {
		if ( $level <= $plan['level'] ) {
			return $level === $plan['level'] ? 'current' : 'below';
		}

		if ( ! $this->has_finished( $level - 1, get_current_user_id() ) ) {
			return 'locked';
		}

		return 4 === $level && ! BlueWorx_WSO_Enhancements::is_level_4_approved( get_current_user_id() ) ? 'approval' : 'unlocked';
	}

	private function has_finished( int $level, int $user_id ): bool {
		if ( $this->sample_links ) {
			return 1 === $level;
		}

		return (int) get_user_meta( $user_id, 'course_completed_' . self::LEVELS[ $level ]['course'], true ) > 0;
	}

	/**
	 * A level's products, in country price tier order: 1, 2, 3.
	 *
	 * @return string[]
	 */
	private static function get_products( int $level ): array {
		return array_keys( BlueWorx_Course_Catalog::PRODUCTS, self::LEVELS[ $level ]['course'], true );
	}

	private function get_level_of( string $product_id ): int {
		foreach ( array_keys( self::LEVELS ) as $level ) {
			if ( in_array( $product_id, self::get_products( $level ), true ) ) {
				return $level;
			}
		}

		return 0;
	}

	/**
	 * SureCart gives a related record as its ID or as the whole record.
	 *
	 * @param mixed $record The record or its ID.
	 */
	private function get_id( $record ): string {
		$id = is_object( $record ) ? ( $record->id ?? '' ) : $record;

		return is_string( $id ) ? $id : '';
	}

	/**
	 * @param mixed $value A date as SureCart gives it: a number or text.
	 */
	private function get_timestamp( $value ): int {
		return is_numeric( $value ) ? (int) $value : (int) strtotime( is_string( $value ) ? $value : '' );
	}

	private function get_date( int $timestamp ): string {
		return $timestamp > 0 ? (string) wp_date( 'j M Y', $timestamp ) : '';
	}

	private function get_query_value( string $key ): string {
		return isset( $_GET[ $key ] ) && is_string( $_GET[ $key ] ) ? sanitize_text_field( wp_unslash( $_GET[ $key ] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Only decides what to show.
	}

	/**
	 * @param array<string, string> $args Query values.
	 */
	private function get_subscription_url( array $args = array() ): string {
		if ( $this->sample_links ) {
			return $this->sample_links[ 'confirm' === ( $args['action'] ?? '' ) ? 'review' : 'banner' ];
		}

		return add_query_arg( array_map( 'rawurlencode', $args ), home_url( self::SUBSCRIPTION_PATH ) );
	}

	/**
	 * @param array<string, mixed> $plan The member's plan.
	 */
	private function get_manage_url( array $plan ): string {
		return $this->get_subscription_url(
			array(
				'action' => 'edit',
				'model'  => 'subscription',
				'id'     => $plan['id'],
			)
		);
	}

	/**
	 * SureCart's own confirm screen, where the member sees the total and pays.
	 *
	 * @param array<string, mixed> $plan The member's plan.
	 */
	private function get_review_url( array $plan, int $level ): string {
		return $this->get_subscription_url(
			array(
				'action'   => 'confirm',
				'model'    => 'subscription',
				'id'       => $plan['id'],
				'price_id' => $plan['prices'][ $level ]['id'] ?? '',
				'nonce'    => wp_create_nonce( 'subscription-switch' ),
			)
		);
	}

	private function get_number( int $level ): string {
		/* translators: %s: level number. */
		return sprintf( __( 'Level %s', 'blueworx-client-wso' ), self::LEVELS[ $level ]['number'] );
	}

	private function get_name( int $level ): string {
		$names = array(
			1 => __( 'Club', 'blueworx-client-wso' ),
			2 => __( 'Tournament', 'blueworx-client-wso' ),
			3 => __( 'National', 'blueworx-client-wso' ),
			4 => __( 'Continental / World', 'blueworx-client-wso' ),
		);

		return $names[ $level ];
	}

	private function get_full_name( int $level ): string {
		return $this->get_number( $level ) . ' – ' . $this->get_name( $level );
	}

	private function get_upgrade_label( int $level ): string {
		/* translators: %s: level, such as "Level 2". */
		return sprintf( __( 'Upgrade to %s', 'blueworx-client-wso' ), $this->get_number( $level ) );
	}

	/**
	 * @return string[]
	 */
	private function get_features( int $level ): array {
		$features = array(
			1 => array( __( 'Online theory modules', 'blueworx-client-wso' ), __( 'Online testing', 'blueworx-client-wso' ), __( 'Club referee certificate', 'blueworx-client-wso' ) ),
			2 => array( __( 'Online modules and testing', 'blueworx-client-wso' ), __( 'Appraisals towards Level 2', 'blueworx-client-wso' ), __( 'Tournament referee certificate', 'blueworx-client-wso' ) ),
			3 => array( __( 'Online modules and testing', 'blueworx-client-wso' ), __( 'Appraisals at national events', 'blueworx-client-wso' ), __( 'National referee certificate', 'blueworx-client-wso' ) ),
			4 => array( __( 'Online modules and appraisals', 'blueworx-client-wso' ), __( 'Performance under pressure', 'blueworx-client-wso' ), __( 'Continental / World certificate', 'blueworx-client-wso' ) ),
		);

		return $features[ $level ];
	}

	/**
	 * @return string[]
	 */
	private function get_benefits( int $level ): array {
		$benefits = array(
			1 => array( __( '10% off SquashTV', 'blueworx-client-wso' ), __( '50% off SquashPlayer', 'blueworx-client-wso' ) ),
			2 => array( __( '25% off SquashTV', 'blueworx-client-wso' ), __( '50% off SquashPlayer', 'blueworx-client-wso' ) ),
			3 => array( __( '50% off SquashTV', 'blueworx-client-wso' ), __( '50% off SquashPlayer', 'blueworx-client-wso' ) ),
			4 => array( __( 'Free SquashPlayer', 'blueworx-client-wso' ) ),
		);

		return $benefits[ $level ];
	}

	/**
	 * When the member's subscription renews, or ends if they have cancelled it.
	 *
	 * @param array<string, mixed> $plan The member's plan.
	 */
	private function get_renewal_text( array $plan ): string {
		$date = $this->get_date( $plan['ends_at'] );
		if ( '' === $date ) {
			return '';
		}

		return $plan['cancelling']
			/* translators: %s: date. */
			? sprintf( __( 'Ends %s', 'blueworx-client-wso' ), $date )
			/* translators: %s: date. */
			: sprintf( __( 'Renews %s', 'blueworx-client-wso' ), $date );
	}

	private function get_steps_html( int $current ): string {
		$steps = array( __( 'Choose level', 'blueworx-client-wso' ), __( 'Review and pay', 'blueworx-client-wso' ), __( 'Done', 'blueworx-client-wso' ) );
		$html  = '';

		foreach ( $steps as $index => $label ) {
			$number = $index + 1;
			$state  = $number < $current ? 'finished' : 'next';
			$state  = $number === $current ? 'current' : $state;
			$html  .= sprintf(
				'<li class="wso-upgrade__step wso-upgrade__step--%1$s"%2$s><span class="wso-upgrade__step-number" aria-hidden="true">%3$s</span><span>%4$s</span></li>',
				esc_attr( $state ),
				'current' === $state ? ' aria-current="step"' : '',
				'finished' === $state ? '' : esc_html( (string) $number ),
				esc_html( $label )
			);
		}

		return '<ol class="wso-upgrade__steps">' . $html . '</ol>';
	}

	/**
	 * @param string[] $items Lines to tick.
	 */
	private function get_ticks_html( array $items ): string {
		$html = '';
		foreach ( $items as $item ) {
			$html .= '<li>' . esc_html( $item ) . '</li>';
		}

		return '<ul class="wso-upgrade__ticks">' . $html . '</ul>';
	}

	/**
	 * @param array<string, mixed> $plan The member's plan.
	 */
	private function get_choose_html( array $plan ): string {
		$summary = array_filter(
			array(
				/* translators: %s: level and its name, such as "Level 1 – Club". */
				sprintf( __( 'Your plan: %s', 'blueworx-client-wso' ), $this->get_full_name( $plan['level'] ) ),
				lcfirst( $this->get_renewal_text( $plan ) ),
				/* translators: %s: level, such as "Level 2". */
				$plan['next'] ? sprintf( __( '%s is now unlocked', 'blueworx-client-wso' ), $this->get_number( $plan['next'] ) ) : '',
			)
		);

		ob_start();
		?>
		<section class="alignfull wso-section wso-upgrade wso-upgrade--choose wp-block-wso-section-upgrade">
			<div class="wso-section__inner">
				<?php echo $this->get_steps_html( 1 ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Escaped where it is built. ?>
				<p class="wso-eyebrow"><?php esc_html_e( 'Referee subscriptions', 'blueworx-client-wso' ); ?></p>
				<h1 class="wso-upgrade__title"><?php esc_html_e( 'Choose your level', 'blueworx-client-wso' ); ?></h1>
				<p class="wso-upgrade__lead"><?php esc_html_e( 'Each level is an annual subscription. When you finish a level, the next one unlocks and you can upgrade in one step: your current subscription is swapped for the new level.', 'blueworx-client-wso' ); ?></p>
				<div class="wso-upgrade__plan">
					<p><?php echo esc_html( implode( ' · ', $summary ) ); ?></p>
					<a href="<?php echo esc_url( $this->get_subscription_url() ); ?>"><?php esc_html_e( 'Manage in Subscriptions', 'blueworx-client-wso' ); ?> <span aria-hidden="true">→</span></a>
				</div>
				<ul class="wso-upgrade__cards">
					<?php
					foreach ( array_keys( self::LEVELS ) as $level ) {
						echo $this->get_card_html( $plan, $level ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Escaped where it is built.
					}
					?>
				</ul>
				<p class="wso-upgrade__note"><?php esc_html_e( 'Each level unlocks when you finish the one before it. Level 0 – Rules stays free and is not part of the subscription.', 'blueworx-client-wso' ); ?></p>
			</div>
		</section>
		<?php
		return (string) ob_get_clean();
	}

	/**
	 * The badge, the line above the button, and the button (address, words, colour) on a level's card.
	 *
	 * @param array<string, mixed> $plan The member's plan.
	 * @return array{badge: string, note: string, button: string[]}
	 */
	private function get_card_status( array $plan, int $level ): array {
		$status = array(
			'badge'  => __( 'Locked', 'blueworx-client-wso' ),
			'note'   => '',
			'button' => array(),
		);

		switch ( $this->get_state( $plan, $level ) ) {
			case 'below':
				$status['badge'] = $this->has_finished( $level, get_current_user_id() ) ? __( 'Completed', 'blueworx-client-wso' ) : '';
				break;
			case 'current':
				$status['badge']  = __( 'Your plan', 'blueworx-client-wso' );
				$status['note']   = $this->get_renewal_text( $plan );
				$status['button'] = array( $this->get_manage_url( $plan ), __( 'Manage subscription', 'blueworx-client-wso' ), 'dark' );
				break;
			case 'approval':
				$status['note'] = __( 'Waiting for WSO approval', 'blueworx-client-wso' );
				break;
			case 'unlocked':
				$status['badge'] = __( 'Unlocked', 'blueworx-client-wso' );
				if ( ! $plan['can_switch'] ) {
					/* translators: %s: level, such as "Level 1". */
					$status['note'] = sprintf( __( 'Your %s subscription needs attention first', 'blueworx-client-wso' ), $this->get_number( $plan['level'] ) );
					break;
				}
				/* translators: %s: level, such as "Level 1". */
				$status['note'] = sprintf( __( 'Unlocked: you completed %s', 'blueworx-client-wso' ), $this->get_number( $level - 1 ) );
				if ( isset( $plan['prices'][ $level ] ) ) {
					$status['button'] = array( $this->get_review_url( $plan, $level ), $this->get_upgrade_label( $level ), 'primary' );
				}
				break;
			default:
				/* translators: %s: level, such as "Level 2". */
				$status['note'] = sprintf( __( 'Complete %s to unlock', 'blueworx-client-wso' ), $this->get_number( $level - 1 ) );
		}

		return $status;
	}

	/**
	 * @param array<string, mixed> $plan The member's plan.
	 */
	private function get_card_html( array $plan, int $level ): string {
		$state  = $this->get_state( $plan, $level );
		$status = $this->get_card_status( $plan, $level );
		$price  = $plan['prices'][ $level ]['amount'] ?? '';

		ob_start();
		?>
		<li class="wso-upgrade__card wso-upgrade__card--<?php echo esc_attr( 'approval' === $state ? 'locked' : $state ); ?>" data-level="<?php echo esc_attr( self::LEVELS[ $level ]['number'] ); ?>">
			<div class="wso-upgrade__card-top">
				<span class="wso-upgrade__level"><?php echo esc_html( $this->get_number( $level ) ); ?></span>
				<?php if ( '' !== $status['badge'] ) : ?>
					<span class="wso-upgrade__badge"><?php echo esc_html( $status['badge'] ); ?></span>
				<?php endif; ?>
			</div>
			<h2 class="wso-upgrade__name"><?php echo esc_html( $this->get_name( $level ) ); ?></h2>
			<?php if ( '' !== $price ) : ?>
				<p class="wso-upgrade__price"><strong><?php echo esc_html( $price ); ?></strong> <?php esc_html_e( '/ year', 'blueworx-client-wso' ); ?></p>
			<?php endif; ?>
			<?php echo $this->get_ticks_html( $this->get_features( $level ) ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Escaped where it is built. ?>
			<h3 class="wso-upgrade__benefits-title"><?php esc_html_e( 'Member benefits', 'blueworx-client-wso' ); ?></h3>
			<ul class="wso-upgrade__benefits">
				<?php foreach ( $this->get_benefits( $level ) as $benefit ) : ?>
					<li><?php echo esc_html( $benefit ); ?></li>
				<?php endforeach; ?>
			</ul>
			<?php if ( '' !== $status['note'] ) : ?>
				<p class="wso-upgrade__card-note"><?php echo esc_html( $status['note'] ); ?></p>
			<?php endif; ?>
			<?php if ( $status['button'] ) : ?>
				<a class="wso-upgrade__button wso-upgrade__button--<?php echo esc_attr( $status['button'][2] ); ?>" href="<?php echo esc_url( $status['button'][0] ); ?>"><?php echo esc_html( $status['button'][1] ); ?></a>
			<?php endif; ?>
		</li>
		<?php
		return (string) ob_get_clean();
	}

	/**
	 * @param array<string, mixed> $plan The member's plan.
	 */
	private function get_banner_html( array $plan ): string {
		$next = $plan['next'];
		if ( ! $next ) {
			return '';
		}

		/* translators: %s: level, such as "Level 2". */
		$label = sprintf( __( '%s is unlocked', 'blueworx-client-wso' ), $this->get_number( $next ) );
		/* translators: %s: level and its name, such as "Level 2 – Tournament". */
		$title = sprintf( __( 'Upgrade to %s', 'blueworx-client-wso' ), $this->get_full_name( $next ) );
		/* translators: 1: current level, 2: new level. */
		$text = sprintf( __( 'Your %1$s subscription is swapped for %2$s, with a pro-rata credit for your unused time. You keep access to your completed courses.', 'blueworx-client-wso' ), $this->get_number( $plan['level'] ), $this->get_number( $next ) );

		ob_start();
		?>
		<section class="wso-upgrade wso-upgrade--banner wp-block-wso-section-upgrade">
			<div class="wso-upgrade__banner-text">
				<p class="wso-upgrade__banner-label"><?php echo esc_html( $label ); ?></p>
				<h2 class="wso-upgrade__banner-title"><?php echo esc_html( $title ); ?></h2>
				<p><?php echo esc_html( $text ); ?></p>
			</div>
			<div class="wso-upgrade__banner-links">
				<a class="wso-upgrade__button wso-upgrade__button--primary" href="<?php echo esc_url( $this->get_review_url( $plan, $next ) ); ?>"><?php echo esc_html( $this->get_upgrade_label( $next ) ); ?></a>
				<a class="wso-upgrade__compare" href="<?php echo esc_url( $this->sample_links['choose'] ?? home_url( self::PRICING_PATH ) ); ?>"><?php esc_html_e( 'Compare all levels', 'blueworx-client-wso' ); ?></a>
			</div>
		</section>
		<?php
		return (string) ob_get_clean();
	}

	/**
	 * Opens the review panel around SureCart's confirm screen; after_dashboard_screen() closes it.
	 */
	private function open_review(): string {
		$plan = $this->get_plan();
		if ( ! $plan || ! $plan['can_switch'] || $this->get_query_value( 'id' ) !== $plan['id'] ) {
			return '';
		}

		$price_ids = array_map( static fn( array $price ): string => $price['id'], $plan['prices'] );
		$level     = (int) array_search( $this->get_query_value( 'price_id' ), $price_ids, true );
		if ( ! $level || 'unlocked' !== $this->get_state( $plan, $level ) ) {
			return '';
		}

		// Remembered so the Subscription screen can say "done" once the swap has gone through.
		update_user_meta(
			get_current_user_id(),
			self::PENDING_META,
			array(
				'id'    => $plan['id'],
				'level' => $level,
				'at'    => time(),
			)
		);

		$this->review_open = true;

		return $this->get_review_html( $plan, $level );
	}

	/**
	 * The review panel up to where the payment summary goes; its last three boxes are left open.
	 *
	 * @param array<string, mixed> $plan The member's plan.
	 */
	private function get_review_html( array $plan, int $level ): string {
		$ticks = array(
			/* translators: %s: level, such as "Level 2". */
			sprintf( __( '%s opens straight away', 'blueworx-client-wso' ), $this->get_number( $level ) ),
			/* translators: %s: level, such as "Level 1". */
			sprintf( __( '%s stops; you keep your completed courses', 'blueworx-client-wso' ), $this->get_number( $plan['level'] ) ),
			__( 'Your new year starts today', 'blueworx-client-wso' ),
		);
		if ( $this->has_finished( $plan['level'], get_current_user_id() ) ) {
			/* translators: %s: level, such as "Level 1". */
			$ticks[] = sprintf( __( '%s certificate stays valid', 'blueworx-client-wso' ), $this->get_number( $plan['level'] ) );
		}

		ob_start();
		?>
		<div class="wso-upgrade wso-upgrade--review wp-block-wso-section-upgrade">
			<?php echo $this->get_steps_html( 2 ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Escaped where it is built. ?>
			<div class="wso-upgrade__columns">
				<div class="wso-upgrade__main">
					<h1 class="wso-upgrade__title"><?php esc_html_e( 'Review your upgrade', 'blueworx-client-wso' ); ?></h1>
					<div class="wso-upgrade__swap">
						<div class="wso-upgrade__from">
							<p class="wso-upgrade__swap-label"><?php esc_html_e( 'From', 'blueworx-client-wso' ); ?></p>
							<p class="wso-upgrade__swap-name"><?php echo esc_html( $this->get_full_name( $plan['level'] ) ); ?></p>
							<p><?php esc_html_e( 'Ends today', 'blueworx-client-wso' ); ?></p>
						</div>
						<span class="wso-upgrade__arrow" aria-hidden="true">→</span>
						<div class="wso-upgrade__to">
							<p class="wso-upgrade__swap-label"><?php esc_html_e( 'To', 'blueworx-client-wso' ); ?></p>
							<p class="wso-upgrade__swap-name"><?php echo esc_html( $this->get_full_name( $level ) ); ?></p>
							<p><?php esc_html_e( 'Starts today, renews every year', 'blueworx-client-wso' ); ?></p>
						</div>
					</div>
					<h2 class="wso-upgrade__subtitle"><?php esc_html_e( 'What happens when you upgrade', 'blueworx-client-wso' ); ?></h2>
					<?php echo $this->get_ticks_html( $ticks ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Escaped where it is built. ?>
				</div>
				<div class="wso-upgrade__pay">
		<?php
		return (string) ob_get_clean();
	}

	/**
	 * Tells the member, once, that the upgrade they reviewed has gone through.
	 *
	 * @param array<string, mixed> $plan The member's plan.
	 */
	private function get_done_html( array $plan ): string {
		$user_id = get_current_user_id();
		$pending = get_user_meta( $user_id, self::PENDING_META, true );
		if ( ! is_array( $pending ) || $plan['is_unpaid'] ) {
			return '';
		}

		$is_swapped = ( $pending['id'] ?? '' ) === $plan['id'] && ( $pending['level'] ?? 0 ) === $plan['level'];
		$is_old     = time() - (int) ( $pending['at'] ?? 0 ) > DAY_IN_SECONDS;
		if ( $is_swapped || $is_old ) {
			delete_user_meta( $user_id, self::PENDING_META );
		}
		if ( ! $is_swapped || $is_old ) {
			return '';
		}

		return $this->get_done_message_html( $plan, (int) $pending['at'] );
	}

	/**
	 * @param array<string, mixed> $plan       The member's plan.
	 * @param int                  $started_at When they upgraded.
	 */
	private function get_done_message_html( array $plan, int $started_at ): string {
		$level  = $plan['level'];
		$number = $this->get_number( $level );
		$course = $this->sample_links ? $this->sample_links['choose'] : get_permalink( self::LEVELS[ $level ]['course'] );
		$renews = $this->get_date( $plan['ends_at'] );
		$price  = $plan['prices'][ $level ]['amount'] ?? '';
		if ( '' !== $renews && '' !== $price ) {
			/* translators: 1: date, 2: price. */
			$renews = sprintf( __( '%1$s at %2$s / year', 'blueworx-client-wso' ), $renews, $price );
		}
		$rows = array_filter(
			array(
				__( 'Level', 'blueworx-client-wso' )      => $this->get_full_name( $level ),
				__( 'Started', 'blueworx-client-wso' )    => $this->get_date( $started_at ),
				__( 'Renews', 'blueworx-client-wso' )     => $renews,
				__( 'Paid today', 'blueworx-client-wso' ) => $plan['paid'],
			)
		);

		/* translators: %s: level, such as "Level 2". */
		$title = sprintf( __( 'You’re on %s', 'blueworx-client-wso' ), $number );
		/* translators: %s: level and its name, such as "Level 2 – Tournament". */
		$lead = sprintf( __( '%s is open in My courses.', 'blueworx-client-wso' ), $this->get_full_name( $level ) );
		if ( '' !== $plan['paid'] ) {
			$lead .= ' ' . __( 'We’ve emailed your receipt.', 'blueworx-client-wso' );
		}
		/* translators: %s: level, such as "Level 2". */
		$start = sprintf( __( 'Start %s', 'blueworx-client-wso' ), $number );

		ob_start();
		?>
		<section class="wso-upgrade wso-upgrade--done wp-block-wso-section-upgrade">
			<?php echo $this->get_steps_html( 3 ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Escaped where it is built. ?>
			<span class="wso-upgrade__done-mark" aria-hidden="true"></span>
			<p class="wso-upgrade__done-label"><?php esc_html_e( 'Upgrade complete', 'blueworx-client-wso' ); ?></p>
			<h1 class="wso-upgrade__title"><?php echo esc_html( $title ); ?></h1>
			<p class="wso-upgrade__lead"><?php echo esc_html( $lead ); ?></p>
			<dl class="wso-upgrade__rows">
				<?php foreach ( $rows as $label => $value ) : ?>
					<div><dt><?php echo esc_html( $label ); ?></dt><dd><?php echo esc_html( $value ); ?></dd></div>
				<?php endforeach; ?>
			</dl>
			<div class="wso-upgrade__done-links">
				<a class="wso-upgrade__button wso-upgrade__button--primary" href="<?php echo esc_url( $course ? $course : home_url( self::COURSES_PATH ) ); ?>"><?php echo esc_html( $start ); ?></a>
				<a class="wso-upgrade__button wso-upgrade__button--dark" href="<?php echo esc_url( $this->get_manage_url( $plan ) ); ?>"><?php esc_html_e( 'View subscription', 'blueworx-client-wso' ); ?></a>
			</div>
		</section>
		<?php
		return (string) ob_get_clean();
	}
}
