<?php

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * The end of course popup: once, after a member finishes a course, their certificate and what comes next.
 *
 * Finishing a course is noted on the member, and the popup shows on the next page they open: the last quiz
 * finishes a course without loading a page. When there is nothing to offer them, nothing is shown. The shop may
 * only have failed to answer, so it is asked again an hour later, for a week.
 */
final class BlueWorx_Course_Popup {

	private const FEATURE      = 'course_popup';
	private const PENDING_META = '_blueworx_wso_course_popup_';
	private const WAIT_META    = '_blueworx_wso_popup_wait_';
	private const HANDLE       = 'blueworx-course-popup';
	private const SEEN_ACTION  = 'blueworx_course_popup_seen';
	private const KEPT_FOR     = WEEK_IN_SECONDS;
	private const RETRY_AFTER  = HOUR_IN_SECONDS;

	/** @var BlueWorx_Upgrade_Flow */
	private $flow;

	public function __construct( BlueWorx_Upgrade_Flow $flow ) {
		$this->flow = $flow;

		if ( ! BlueWorx_Feature_Registry::enabled( self::FEATURE ) ) {
			return;
		}

		add_action( 'learndash_course_completed', array( $this, 'remember_course' ), 20 );
		add_action( 'wp_footer', array( $this, 'show_popup' ), 5 );
		add_action( 'wp_ajax_' . self::SEEN_ACTION, array( $this, 'ajax_mark_seen' ) );
	}

	/**
	 * @param mixed $data What LearnDash says was finished, and by whom.
	 */
	public function remember_course( $data ): void {
		$user_id   = is_array( $data ) ? (int) ( $data['user']->ID ?? 0 ) : 0;
		$course_id = is_array( $data ) ? (int) ( $data['course']->ID ?? 0 ) : 0;

		if ( $user_id && isset( BlueWorx_Course_Catalog::COURSES[ $course_id ] ) ) {
			update_user_meta( $user_id, self::PENDING_META . $course_id, array( 'at' => time() ) );
			delete_user_meta( $user_id, self::WAIT_META . $course_id );
		}
	}

	public function show_popup(): void {
		$user_id = get_current_user_id();
		if ( ! $user_id || $this->is_paying() || BlueWorx_Upgrade_Preview::is_open() ) {
			return;
		}

		$offer     = null;
		$course_id = 0;
		foreach ( $this->get_pending( $user_id ) as $course_id => $course ) {
			// Too long ago, or reset since it was finished.
			if ( time() - $course['at'] >= self::KEPT_FOR || ! get_user_meta( $user_id, 'course_completed_' . $course_id, true ) ) {
				delete_user_meta( $user_id, self::PENDING_META . $course_id );
				delete_user_meta( $user_id, self::WAIT_META . $course_id );
				continue;
			}

			if ( time() < (int) get_user_meta( $user_id, self::WAIT_META . $course_id, true ) ) {
				continue;
			}

			$offer = $this->flow->get_offer( $course_id, $user_id );
			if ( $offer ) {
				break;
			}

			// Not kept with the course: a slow answer here must not bring back one already shown in another tab.
			update_user_meta( $user_id, self::WAIT_META . $course_id, time() + self::RETRY_AFTER );
		}

		if ( ! $offer ) {
			return;
		}

		$certificate = function_exists( 'learndash_get_course_certificate_link' ) ? (string) learndash_get_course_certificate_link( $course_id, $user_id ) : '';

		self::enqueue_assets();
		wp_add_inline_script(
			self::HANDLE,
			'window.blueworxCoursePopup = ' . wp_json_encode(
				array(
					'url'    => admin_url( 'admin-ajax.php' ),
					'action' => self::SEEN_ACTION,
					'nonce'  => wp_create_nonce( self::SEEN_ACTION ),
					'course' => $course_id,
				)
			) . ';',
			'before'
		);

		echo self::get_html( $offer, $certificate ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Escaped where it is built.
	}

	/**
	 * The popup has opened in front of the member, so it is not shown again for that course.
	 */
	public function ajax_mark_seen(): void {
		check_ajax_referer( self::SEEN_ACTION, 'nonce' );

		$course_id = isset( $_POST['course'] ) ? absint( wp_unslash( $_POST['course'] ) ) : 0;
		if ( isset( BlueWorx_Course_Catalog::COURSES[ $course_id ] ) ) {
			delete_user_meta( get_current_user_id(), self::PENDING_META . $course_id );
			delete_user_meta( get_current_user_id(), self::WAIT_META . $course_id );
		}

		wp_send_json_success();
	}

	/**
	 * The courses finished and not yet shown, latest first. Each is kept on its own, so one page noting a course
	 * cannot undo what another has just noted.
	 *
	 * @return array<int, array{at: int}>
	 */
	private function get_pending( int $user_id ): array {
		$pending = array();
		foreach ( array_keys( BlueWorx_Course_Catalog::COURSES ) as $course_id ) {
			$course = get_user_meta( $user_id, self::PENDING_META . $course_id, true );
			if ( is_array( $course ) && isset( $course['at'] ) ) {
				$pending[ $course_id ] = $course;
			}
		}

		uasort(
			$pending,
			static function ( array $one, array $two ) {
				return $two['at'] <=> $one['at'];
			}
		);

		return $pending;
	}

	/**
	 * Nobody is interrupted at the checkout or on the shop's confirm screen.
	 */
	private function is_paying(): bool {
		return is_page( 'checkout' ) || isset( $_GET['action'], $_GET['model'] ); // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Only decides what to show.
	}

	public static function enqueue_assets(): void {
		wp_enqueue_style( self::HANDLE, BLUEWORX_CLIENT_WSO_URL . 'assets/course-popup.css', array( 'wso-block-section' ), BLUEWORX_CLIENT_WSO_VERSION );
		wp_enqueue_script( self::HANDLE, BLUEWORX_CLIENT_WSO_URL . 'assets/course-popup.js', array(), BLUEWORX_CLIENT_WSO_VERSION, true );
	}

	/**
	 * @param array<string, string> $offer       What comes next, from BlueWorx_Upgrade_Flow.
	 * @param string                $certificate Address of the certificate, or nothing.
	 */
	public static function get_html( array $offer, string $certificate ): string {
		/* translators: %s: what the next course is, such as "Level 2". */
		$label = '' !== $offer['was'] ? sprintf( __( '%s · Offer price', 'blueworx-client-wso' ), $offer['label'] ) : sprintf( __( '%s · Unlocked', 'blueworx-client-wso' ), $offer['label'] );

		ob_start();
		?>
		<dialog class="wso-popup wp-block-wso-section-popup" aria-labelledby="wso-popup-title">
			<div class="wso-popup__box">
				<div class="wso-popup__top">
					<p class="wso-popup__badge"><span class="wso-popup__tick" aria-hidden="true"></span><?php esc_html_e( 'Course complete', 'blueworx-client-wso' ); ?></p>
					<button type="button" class="wso-popup__close" data-wso-popup-close aria-label="<?php esc_attr_e( 'Close', 'blueworx-client-wso' ); ?>"></button>
				</div>
				<?php /* translators: %s: course, such as "Level 1 – Club". */ ?>
				<h2 class="wso-popup__title" id="wso-popup-title" tabindex="-1" autofocus><?php echo esc_html( sprintf( __( 'You’ve completed %s', 'blueworx-client-wso' ), $offer['finished'] ) ); ?></h2>
				<?php if ( '' !== $certificate ) : ?>
					<p class="wso-popup__certificate">
						<span><?php esc_html_e( 'Your certificate is ready.', 'blueworx-client-wso' ); ?></span>
						<a href="<?php echo esc_url( $certificate ); ?>" target="_blank" rel="noopener"><?php esc_html_e( 'Download certificate', 'blueworx-client-wso' ); ?> <span aria-hidden="true">→</span></a>
					</p>
				<?php endif; ?>
				<h3 class="wso-popup__next"><?php esc_html_e( 'Your next step', 'blueworx-client-wso' ); ?></h3>
				<div class="wso-popup__offer">
					<div class="wso-popup__offer-top">
						<p class="wso-popup__label"><?php echo esc_html( $label ); ?></p>
						<?php if ( '' !== $offer['price'] ) : ?>
							<p class="wso-popup__price">
								<?php if ( '' !== $offer['was'] ) : ?>
									<del><span class="wso-popup__hidden"><?php esc_html_e( 'Was', 'blueworx-client-wso' ); ?> </span><?php echo esc_html( $offer['was'] ); ?></del>
								<?php endif; ?>
								<strong><?php echo esc_html( $offer['price'] ); ?></strong>
							</p>
						<?php endif; ?>
					</div>
					<h4 class="wso-popup__name"><?php echo esc_html( $offer['title'] ); ?></h4>
					<p class="wso-popup__summary"><?php echo esc_html( $offer['summary'] ); ?></p>
				</div>
				<?php if ( '' !== $offer['swap'] ) : ?>
					<p class="wso-popup__note"><?php echo esc_html( $offer['swap'] ); ?></p>
				<?php endif; ?>
				<div class="wso-popup__actions">
					<a class="wso-popup__button" href="<?php echo esc_url( $offer['url'] ); ?>"><?php echo esc_html( $offer['button'] ); ?></a>
					<button type="button" class="wso-popup__later" data-wso-popup-close><?php esc_html_e( 'Maybe later', 'blueworx-client-wso' ); ?></button>
				</div>
				<p class="wso-popup__note"><?php echo esc_html( $offer['later'] ); ?></p>
			</div>
		</dialog>
		<?php
		return (string) ob_get_clean();
	}
}
