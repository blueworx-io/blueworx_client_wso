<?php
/**
 * BlueWorx LearnDash integrations.
 *
 * Ports WSO snippets 06 (cert_expire) and 40 (assignment uploads), and adds
 * the [wso_course_reset] panel.
 * Each feature is gated by BlueWorx_Feature_Registry::enabled().
 *
 * @package BlueWorx_Client_WSO
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

final class BlueWorx_LearnDash {

	/** POST field that marks a course reset request. */
	private const RESET_ACTION = 'bw_course_reset';

	public function __construct( bool $test_mode = false ) {
		if ( $test_mode ) {
			return;
		}
		if ( BlueWorx_Feature_Registry::enabled( 'cert_expiry' ) ) {
			add_shortcode( 'cert_expire', array( $this, 'render_cert_expire' ) );
		}
		if ( BlueWorx_Feature_Registry::enabled( 'assignment_uploads' ) ) {
			add_action( 'show_user_profile', array( $this, 'render_user_assignments' ) );
			add_action( 'edit_user_profile', array( $this, 'render_user_assignments' ) );
		}
		if ( BlueWorx_Feature_Registry::enabled( 'course_reset' ) ) {
			add_shortcode( 'wso_course_reset', array( $this, 'render_course_reset' ) );
			add_action( 'template_redirect', array( $this, 'handle_course_reset' ) );
			add_action( 'wp_enqueue_scripts', array( $this, 'register_course_reset_assets' ) );
		}
	}

	/**
	 * Register the course reset panel's script and styles. Enqueued only
	 * inside render_course_reset(), so they load only where the panel is.
	 */
	public function register_course_reset_assets(): void {
		wp_register_script(
			'blueworx-course-reset',
			BLUEWORX_CLIENT_WSO_URL . 'assets/course-reset.js',
			array(),
			BLUEWORX_CLIENT_WSO_VERSION,
			true
		);
		wp_register_style(
			'blueworx-course-reset',
			BLUEWORX_CLIENT_WSO_URL . 'assets/course-reset.css',
			array(),
			BLUEWORX_CLIENT_WSO_VERSION
		);
	}

	/**
	 * [wso_course_reset] shortcode — lists the WSO courses the current user
	 * has passed, each with a button to reset it so they can take it again
	 * and earn a certificate with the new completion date.
	 *
	 * Uses the posting page as the form target, so it works wherever the
	 * shortcode is placed (the Referee Profile is a SureDash portal page).
	 *
	 * @return string Panel HTML, or '' for guests.
	 */
	public function render_course_reset(): string {
		if ( ! is_user_logged_in() ) {
			return '';
		}

		$user_id = get_current_user_id();
		$passed  = array();
		foreach ( array_keys( BlueWorx_Course_Catalog::COURSES ) as $course_id ) {
			$completed = (int) get_user_meta( $user_id, 'course_completed_' . $course_id, true );
			if ( $completed > 0 ) {
				$passed[ $course_id ] = $completed;
			}
		}

		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- display-only notice after our own redirect.
		$just_reset = isset( $_GET['course_reset'] ) ? absint( $_GET['course_reset'] ) : 0;

		wp_enqueue_script( 'blueworx-course-reset' );
		wp_enqueue_style( 'blueworx-course-reset' );

		ob_start();
		?>
		<section class="bw-course-reset" aria-labelledby="bw-course-reset-title">
			<h2 id="bw-course-reset-title"><?php esc_html_e( 'Retake a course', 'blueworx-client-wso' ); ?></h2>
			<p><?php esc_html_e( 'Resetting a course wipes your progress and quiz results for it, so you can take it again and get a certificate with the new date.', 'blueworx-client-wso' ); ?></p>
			<?php if ( $just_reset && ! isset( $passed[ $just_reset ] ) && BlueWorx_Course_Catalog::full_label( $just_reset ) !== '' ) : ?>
				<p class="bw-course-reset__notice" role="status">
					<?php
					/* translators: %s: course name. */
					echo esc_html( sprintf( __( '%s has been reset. You can now take it again.', 'blueworx-client-wso' ), BlueWorx_Course_Catalog::full_label( $just_reset ) ) );
					?>
				</p>
			<?php endif; ?>
			<?php if ( empty( $passed ) ) : ?>
				<p><?php esc_html_e( 'You have no completed courses to reset.', 'blueworx-client-wso' ); ?></p>
			<?php else : ?>
				<ul class="bw-course-reset__list">
					<?php
					foreach ( $passed as $course_id => $completed ) :
						$label = BlueWorx_Course_Catalog::full_label( $course_id );
						?>
						<li class="bw-course-reset__item">
							<span class="bw-course-reset__name"><?php echo esc_html( $label ); ?></span>
							<span class="bw-course-reset__date">
								<?php
								/* translators: %s: completion date. */
								echo esc_html( sprintf( __( 'Passed %s', 'blueworx-client-wso' ), date_i18n( get_option( 'date_format' ), $completed ) ) );
								?>
							</span>
							<form method="post" data-confirm="<?php echo esc_attr( sprintf( /* translators: %s: course name. */ __( 'Reset %s? This wipes your progress and quiz results for this course so you can take it again. It cannot be undone.', 'blueworx-client-wso' ), $label ) ); ?>">
								<?php wp_nonce_field( self::RESET_ACTION . '_' . $course_id ); ?>
								<input type="hidden" name="<?php echo esc_attr( self::RESET_ACTION ); ?>" value="<?php echo esc_attr( (string) $course_id ); ?>">
								<button type="submit" aria-label="<?php echo esc_attr( sprintf( /* translators: %s: course name. */ __( 'Reset %s', 'blueworx-client-wso' ), $label ) ); ?>"><?php esc_html_e( 'Reset', 'blueworx-client-wso' ); ?></button>
							</form>
						</li>
					<?php endforeach; ?>
				</ul>
			<?php endif; ?>
		</section>
		<?php
		return (string) ob_get_clean();
	}

	/**
	 * Handle a reset posted from the [wso_course_reset] panel, then redirect
	 * back to the same page so a refresh cannot post it again.
	 *
	 * Only ever acts on the signed-in user's own record, and only for a WSO
	 * catalog course. A missing or bad security token is ignored silently.
	 */
	public function handle_course_reset(): void {
		// phpcs:ignore WordPress.Security.NonceVerification.Missing -- nonce checked below, per course.
		if ( ! isset( $_POST[ self::RESET_ACTION ] ) || ! is_user_logged_in() ) {
			return;
		}

		// phpcs:ignore WordPress.Security.NonceVerification.Missing -- nonce checked below, per course.
		$course_id = absint( $_POST[ self::RESET_ACTION ] );
		$nonce     = isset( $_POST['_wpnonce'] ) ? sanitize_text_field( wp_unslash( $_POST['_wpnonce'] ) ) : '';

		if ( BlueWorx_Course_Catalog::full_label( $course_id ) === '' || ! wp_verify_nonce( $nonce, self::RESET_ACTION . '_' . $course_id ) ) {
			return;
		}

		$this->reset_course( get_current_user_id(), $course_id );

		wp_safe_redirect( add_query_arg( 'course_reset', $course_id ) );
		exit;
	}

	/**
	 * Wipe one user's progress on one course, as if they had never taken it.
	 *
	 * LearnDash's own reset does most of it. The rest is cleared here as well,
	 * because the certificate date, the course report, the user database and
	 * the banners each read one of these records, and any one left behind
	 * would still show the old pass. Enrolment is left alone, so they can
	 * start again straight away.
	 *
	 * @param int $user_id   User whose progress is wiped.
	 * @param int $course_id LearnDash course ID.
	 */
	private function reset_course( int $user_id, int $course_id ): void {
		global $wpdb;

		if ( function_exists( 'learndash_delete_course_progress' ) ) {
			learndash_delete_course_progress( $course_id, $user_id );
		}

		delete_user_meta( $user_id, 'course_completed_' . $course_id );

		$progress = get_user_meta( $user_id, '_sfwd-course_progress', true );
		if ( is_array( $progress ) && isset( $progress[ $course_id ] ) ) {
			unset( $progress[ $course_id ] );
			update_user_meta( $user_id, '_sfwd-course_progress', $progress );
		}

		// Quiz attempts count towards a quiz's retake limit, so they go too.
		$attempts = get_user_meta( $user_id, '_sfwd-quizzes', true );
		if ( is_array( $attempts ) ) {
			$kept = array_values(
				array_filter(
					$attempts,
					static function ( $attempt ) use ( $course_id ) {
						return (int) ( $attempt['course'] ?? 0 ) !== $course_id;
					}
				)
			);
			if ( count( $kept ) !== count( $attempts ) ) {
				update_user_meta( $user_id, '_sfwd-quizzes', $kept );
			}
		}

		// The course report and user database read completion from here. The
		// 'access' row is enrolment, so it stays.
		if ( class_exists( 'LDLMS_DB' ) ) {
			$activity = LDLMS_DB::get_table_name( 'user_activity' );
			$meta     = LDLMS_DB::get_table_name( 'user_activity_meta' );
			// phpcs:disable WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
			$ids = $wpdb->get_col(
				$wpdb->prepare(
					"SELECT activity_id FROM {$activity} WHERE user_id = %d AND course_id = %d AND activity_type <> 'access'",
					$user_id,
					$course_id
				)
			);
			foreach ( array_map( 'intval', $ids ) as $activity_id ) {
				$wpdb->delete( $meta, array( 'activity_id' => $activity_id ), array( '%d' ) );
				$wpdb->delete( $activity, array( 'activity_id' => $activity_id ), array( '%d' ) );
			}
			// phpcs:enable WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
		}
	}

	/**
	 * [cert_expire] shortcode — ported from WSO snippet 06.
	 *
	 * Usage: [cert_expire offset="+2 years" format="M j, Y"][courseinfo show="completed_on" format="Y-m-d"][/cert_expire]
	 *
	 * Hardening over original: if do_shortcode resolves to empty or strtotime()
	 * returns false, returns '' (prevents 1970 date from an inactive LearnDash).
	 *
	 * @param array       $atts    Shortcode attributes.
	 * @param string|null $content Inner shortcode content.
	 * @return string Formatted expiry date, or '' when the date cannot be resolved.
	 */
	public function render_cert_expire( $atts, $content = null ): string {
		$atts     = shortcode_atts(
			array(
				'offset' => '+2 years',
				'format' => 'M j, Y',
			),
			$atts
		);
		$resolved = trim( (string) do_shortcode( (string) $content ) );
		if ( $resolved === '' ) {
			return '';
		}
		$timestamp = strtotime( $resolved );
		if ( $timestamp === false ) {
			return '';
		}
		$expiry = strtotime( $atts['offset'], $timestamp );
		if ( $expiry === false ) {
			return '';
		}
		return date( $atts['format'], $expiry ); // phpcs:ignore WordPress.DateTime.RestrictedFunctions.date_date -- byte-identical to original snippet
	}

	/**
	 * Render assignment uploads section on the user's admin profile page.
	 *
	 * Ported from WSO snippet 40. Hardening over original:
	 * - `$user instanceof WP_User` guard added.
	 * - `'no_found_rows' => true` added for performance.
	 * - `rel="noopener noreferrer"` added to target="_blank" link.
	 * - Title and link text escaped with esc_html/esc_url.
	 *
	 * @param WP_User $user The user whose profile is being displayed.
	 */
	public function render_user_assignments( WP_User $user ): void {
		if ( ! current_user_can( 'manage_options' ) || ! ( $user instanceof WP_User ) ) {
			return;
		}

		$assignments = get_posts(
			array(
				'post_type'      => 'sfwd-assignment',
				'posts_per_page' => -1,
				'post_status'    => 'any',
				'author'         => $user->ID,
				'no_found_rows'  => true,
			)
		);

		if ( empty( $assignments ) ) {
			return;
		}

		echo '<h2>' . esc_html__( 'User Assignments', 'blueworx-client-wso' ) . '</h2>';
		echo '<ul>';
		foreach ( $assignments as $assignment ) {
			$edit_link = get_edit_post_link( $assignment->ID );
			if ( ! $edit_link ) {
				continue;
			}
			echo '<li><a href="' . esc_url( $edit_link ) . '" target="_blank" rel="noopener noreferrer">'
				. esc_html( get_the_title( $assignment ) ) . '</a></li>';
		}
		echo '</ul>';
	}
}
