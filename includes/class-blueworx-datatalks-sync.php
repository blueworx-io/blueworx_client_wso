<?php

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

final class BlueWorx_DataTalks_Sync {

	use BlueWorx_Admin_Settings_Style;

	private const OPTION_NAME      = 'blueworx_datatalks_sync_settings';
	private const LOG_OPTION       = 'blueworx_datatalks_sync_history';
	private const MAX_LOG_RECORDS  = 250;
	private const HISTORY_PER_PAGE = 25;
	private const SYNC_ACTION      = 'blueworx_datatalks_process_sync';
	private const FORM_SYNC_ACTION = 'blueworx_datatalks_process_form_sync';
	private const FORM_POST_TYPE   = 'sureforms_form';

	private const PURCHASE_SYNC_ACTION = 'blueworx_datatalks_process_purchase_sync';
	private const PURCHASE_SENT_PREFIX = 'blueworx_datatalks_purchase_';
	private const PURCHASE_TEST_ACTION = 'blueworx_datatalks_test_purchase';
	private const PURCHASE_TEST_EMAIL  = 'wso-test-buyer@example.com';
	private const PURCHASE_TEST_USER   = 'blueworx_datatalks_test_buyer_id';
	// A first-time buyer's website account can be made a moment after the purchase is reported.
	private const PURCHASE_MAX_RETRIES = 3;
	private const PURCHASE_RETRY_AFTER = 60;
	private const PURCHASE_LAST_META   = 'blueworx_datatalks_last_purchase_at';

	/**
	 * True while the made-up test buyer's account is being made, so it is not sent as a registration.
	 *
	 * @var bool
	 */
	private bool $making_test_buyer = false;

	/**
	 * Form + email pairs already queued during this request.
	 *
	 * @var array<string,bool>
	 */
	private array $handled = array();


	public function __construct() {
		add_action( 'admin_menu', array( $this, 'add_settings_page' ) );
		add_action( 'admin_init', array( $this, 'register_settings' ) );
		add_action( 'admin_enqueue_scripts', array( $this, 'enqueue_settings_assets' ) );
		add_action( 'wp_ajax_blueworx_datatalks_toggle', array( $this, 'ajax_update_integration_toggle' ) );
		add_action( 'user_register', array( $this, 'sync_new_user' ), 20, 1 );
		add_action( 'profile_update', array( $this, 'sync_updated_user' ), 20, 1 );
		add_action( 'acf/save_post', array( $this, 'sync_acf_user_profile' ), 20, 1 );
		add_action( 'learndash_course_completed', array( $this, 'sync_completed_learndash_course' ), 20, 1 );
		add_action( self::SYNC_ACTION, array( $this, 'process_queued_sync' ), 10, 4 );
		// SureForms fires this in the submission request itself, once it has accepted the
		// submission (stored or not), with the entry ID, the form ID and the submitted fields.
		add_action( 'srfm_submission_accepted', array( $this, 'sync_form_submission' ), 20, 3 );
		// Older SureForms versions do not have the hook above, but all of them fire this one in
		// the submission request. Newer versions fire both; the same person is only queued once.
		add_action( 'srfm_form_submit', array( $this, 'sync_form_response' ), 20, 1 );
		add_action( self::FORM_SYNC_ACTION, array( $this, 'process_queued_form_sync' ), 10, 4 );
		add_action( 'surecart/purchase_created', array( $this, 'sync_purchase' ), 20 );
		add_action( 'surecart/purchase_updated', array( $this, 'sync_upgraded_purchase' ), 20, 2 );
		add_action( self::PURCHASE_SYNC_ACTION, array( $this, 'process_queued_purchase_sync' ), 10, 5 );
		add_action( 'admin_post_' . self::PURCHASE_TEST_ACTION, array( $this, 'send_test_purchase' ) );
	}

	public function add_settings_page(): void {
		add_menu_page(
			'DataTalks Sync',
			'DataTalks Sync',
			'manage_options',
			'blueworx-datatalks-sync',
			array( $this, 'render_settings_page' ),
			'dashicons-update',
			59
		);
	}

	public function enqueue_settings_assets( string $hook ): void {
		// Top-level menu pages use a 'toplevel_page_<slug>' hook suffix
		// (an options-page would be 'settings_page_<slug>').
		$this->enqueue_admin_settings_style( $hook, 'toplevel_page_blueworx-datatalks-sync' );
	}

	public function register_settings(): void {
		register_setting(
			'blueworx_datatalks_sync',
			self::OPTION_NAME,
			array( $this, 'sanitize_settings' )
		);
	}

	public function sanitize_settings( $settings ): array {
		// WordPress can pass null/'' here when the option form submits no fields
		// for this setting, so never type-hint the parameter as array.
		$settings = is_array( $settings ) ? $settings : array();
		$existing = $this->get_settings();

		// The secret key is never rendered back to the browser, so an empty
		// submitted value means "keep the stored secret" rather than "clear it".
		$secret_key = sanitize_text_field( $settings['secret_key'] ?? '' );
		if ( $secret_key === '' ) {
			$secret_key = $existing['secret_key'];
		}

		$forms = $this->sanitize_form_ids( $settings['sureforms_forms'] ?? array() );

		return array(
			'enabled'           => ! empty( $settings['enabled'] ) ? '1' : '0',
			'learndash_enabled' => ! empty( $settings['learndash_enabled'] ) ? '1' : '0',
			'purchases_enabled' => ! empty( $settings['purchases_enabled'] ) ? '1' : '0',
			'sureforms_forms'   => $forms,
			'access_key'        => sanitize_text_field( $settings['access_key'] ?? '' ),
			'secret_key'        => $secret_key,
			'region'            => sanitize_text_field( $settings['region'] ?? 'eu-west-1' ),
			'service'           => sanitize_text_field( $settings['service'] ?? 'execute-api' ),
		);
	}

	public function render_settings_page(): void {
		if ( ! current_user_can( 'manage_options' ) ) {
			return;
		}

		$settings            = $this->get_settings();
		$history             = $this->get_history();
		$history_total       = count( $history );
		$history_total_pages = max( 1, (int) ceil( $history_total / self::HISTORY_PER_PAGE ) );
		// Read-only history pagination parameter on an admin screen; no form is processed.
		$requested_history_page = isset( $_GET['blueworx_history_page'] ) ? absint( wp_unslash( $_GET['blueworx_history_page'] ) ) : 1; // phpcs:ignore WordPress.Security.NonceVerification.Recommended
		$history_current_page   = min(
			$history_total_pages,
			max( 1, $requested_history_page )
		);
		$history_offset         = ( $history_current_page - 1 ) * self::HISTORY_PER_PAGE;
		$history_page_records   = array_slice( $history, $history_offset, self::HISTORY_PER_PAGE );
		$history_pagination     = $this->get_history_pagination( $history_current_page, $history_total_pages );
		?>
		<div class="wrap">
			<h1>DataTalks Sync</h1>
			<?php settings_errors( 'blueworx_datatalks_sync' ); ?>

			<form method="post" action="options.php">
				<?php settings_fields( 'blueworx_datatalks_sync' ); ?>
				<div class="blueworx-settings-shell">
					<div class="blueworx-panel">
						<div class="blueworx-panel-header">
							<div>
								<h2>API Configuration</h2>
								<p>These details are used to connect WordPress to DataTalks.</p>
							</div>
							<div class="blueworx-save-top">
								<?php submit_button( 'Save Changes', 'primary', 'submit', false ); ?>
							</div>
						</div>
						<div class="blueworx-panel-body">
							<div class="blueworx-config-grid">
								<div class="blueworx-config-field">
									<label>Base URL</label>
									<span class="blueworx-readonly-field"><?php echo esc_html( $this->get_base_url() ); ?></span>
								</div>
								<div class="blueworx-config-field">
									<label for="blueworx-datatalks-access-key">Access Key</label>
									<input class="regular-text" id="blueworx-datatalks-access-key" name="<?php echo esc_attr( self::OPTION_NAME ); ?>[access_key]" type="text" value="<?php echo esc_attr( $settings['access_key'] ); ?>">
								</div>
								<div class="blueworx-config-field">
									<label for="blueworx-datatalks-secret-key">Secret Key</label>
									<input class="regular-text" id="blueworx-datatalks-secret-key" name="<?php echo esc_attr( self::OPTION_NAME ); ?>[secret_key]" type="password" value="" autocomplete="new-password" placeholder="<?php echo $settings['secret_key'] !== '' ? '••••••••••••' : ''; ?>">
									<?php if ( $settings['secret_key'] !== '' ) : ?>
										<p class="description">A secret key is saved. Leave this blank to keep it, or enter a new value to replace it.</p>
									<?php endif; ?>
								</div>
								<div class="blueworx-config-field">
									<label for="blueworx-datatalks-region">Region</label>
									<input class="regular-text" id="blueworx-datatalks-region" name="<?php echo esc_attr( self::OPTION_NAME ); ?>[region]" type="text" value="<?php echo esc_attr( $settings['region'] ); ?>" placeholder="eu-west-1">
								</div>
								<div class="blueworx-config-field">
									<label for="blueworx-datatalks-service">Service</label>
									<input class="regular-text" id="blueworx-datatalks-service" name="<?php echo esc_attr( self::OPTION_NAME ); ?>[service]" type="text" value="<?php echo esc_attr( $settings['service'] ); ?>" placeholder="execute-api">
								</div>
							</div>
						</div>
					</div>

					<div class="blueworx-panel">
						<div class="blueworx-panel-header">
							<h2>Integrations</h2>
							<p>Choose which DataTalks actions should run automatically.</p>
						</div>
						<div class="blueworx-panel-body">
							<div class="blueworx-toggle-row">
								<div>
									<strong>Send new users to DataTalks</strong>
									<span>When enabled, each new WordPress user is sent to DataTalks.</span>
								</div>
								<div class="blueworx-toggle-control">
									<label class="blueworx-switch" aria-label="Send new users to DataTalks">
										<input type="checkbox" name="<?php echo esc_attr( self::OPTION_NAME ); ?>[enabled]" value="1" <?php checked( $settings['enabled'], '1' ); ?>>
										<span class="blueworx-switch-slider"></span>
									</label>
									<span class="blueworx-toggle-message" aria-live="polite"></span>
								</div>
							</div>
							<div class="blueworx-toggle-row">
								<div>
									<strong>Send LearnDash course completions to DataTalks</strong>
									<span>When enabled, completed LearnDash courses are sent as the latest course.</span>
								</div>
								<div class="blueworx-toggle-control">
									<label class="blueworx-switch" aria-label="Send LearnDash course completions to DataTalks">
										<input type="checkbox" name="<?php echo esc_attr( self::OPTION_NAME ); ?>[learndash_enabled]" value="1" <?php checked( $settings['learndash_enabled'], '1' ); ?>>
										<span class="blueworx-switch-slider"></span>
									</label>
									<span class="blueworx-toggle-message" aria-live="polite"></span>
								</div>
							</div>
							<div class="blueworx-toggle-row">
								<div>
									<strong>Send course purchases to DataTalks</strong>
									<span>When enabled, anyone who buys Level 1 or above, or a player certificate, is sent with their name, email, what they bought and when. Keep this off until DataTalks has confirmed the field names latest_purchase and purchase_date.</span>
								</div>
								<div class="blueworx-toggle-control">
									<label class="blueworx-switch" aria-label="Send course purchases to DataTalks">
										<input type="checkbox" name="<?php echo esc_attr( self::OPTION_NAME ); ?>[purchases_enabled]" value="1" <?php checked( $settings['purchases_enabled'], '1' ); ?>>
										<span class="blueworx-switch-slider"></span>
									</label>
									<span class="blueworx-toggle-message" aria-live="polite"></span>
								</div>
							</div>
						</div>
					</div>

					<div class="blueworx-panel" id="blueworx-datatalks-forms">
						<div class="blueworx-panel-header">
							<div>
								<h2><?php echo esc_html__( 'Sign-up forms', 'blueworx-client-wso' ); ?></h2>
								<p><?php echo esc_html__( 'Only switch on forms that have a compulsory marketing consent box. Everyone who submits an active form is added to WSO marketing.', 'blueworx-client-wso' ); ?></p>
							</div>
						</div>
						<div class="blueworx-panel-body">
							<?php $this->render_forms_picker( $settings ); ?>
						</div>
					</div>
				</div>
			</form>

			<?php $this->render_test_purchase(); ?>

			<div class="blueworx-history-divider"></div>
			<div class="blueworx-settings-shell">
				<div class="blueworx-panel">
					<div class="blueworx-panel-header">
						<h2>API History</h2>
						<p>Latest DataTalks API pushes from this site.</p>
					</div>
					<div class="blueworx-panel-body">
						<?php if ( ! empty( $history ) ) : ?>
							<?php $this->render_history_pagination( $history_total, $history_current_page, $history_total_pages, $history_pagination ); ?>
							<table class="widefat striped blueworx-history-table">
								<thead>
									<tr>
										<th>Date/time</th>
										<th>Trigger</th>
										<th>User ID</th>
										<th>Email</th>
										<th>Status</th>
										<th>Code</th>
										<th>Message</th>
									</tr>
								</thead>
								<tbody>
									<?php foreach ( $history_page_records as $record ) : ?>
										<tr>
											<td><?php echo esc_html( $record['created_at'] ?? '' ); ?></td>
											<td><?php echo esc_html( $record['trigger'] ?? '' ); ?></td>
											<td><?php echo esc_html( $record['user_id'] ?? '' ); ?></td>
											<td><?php echo esc_html( $record['email'] ?? '' ); ?></td>
											<td>
												<?php
												$status       = $record['status'] ?? 'Failed';
												$status_class = strtolower( $status ) === 'success' ? 'is-success' : 'is-failed';
												?>
												<span class="blueworx-history-status <?php echo esc_attr( $status_class ); ?>"><?php echo esc_html( $status ); ?></span>
											</td>
											<td><?php echo esc_html( $record['response_code'] ?? '' ); ?></td>
											<td><?php echo esc_html( $record['message'] ?? '' ); ?></td>
										</tr>
									<?php endforeach; ?>
								</tbody>
							</table>
							<?php $this->render_history_pagination( $history_total, $history_current_page, $history_total_pages, $history_pagination, 'bottom' ); ?>
						<?php else : ?>
							<p class="blueworx-empty-history">No API pushes recorded yet.</p>
						<?php endif; ?>
					</div>
				</div>
			</div>
			<script>
				(function () {
					const toggles = document.querySelectorAll('input[name="<?php echo esc_js( self::OPTION_NAME ); ?>[enabled]"], input[name="<?php echo esc_js( self::OPTION_NAME ); ?>[learndash_enabled]"], input[name="<?php echo esc_js( self::OPTION_NAME ); ?>[purchases_enabled]"]');

					if (!toggles.length) {
						return;
					}

					toggles.forEach(function (toggle) {
						toggle.addEventListener('change', function () {
							const message = toggle.closest('.blueworx-toggle-control').querySelector('.blueworx-toggle-message');
							const formData = new FormData();
							formData.append('action', 'blueworx_datatalks_toggle');
							formData.append('nonce', '<?php echo esc_js( wp_create_nonce( 'blueworx_datatalks_toggle' ) ); ?>');
							formData.append('setting', toggle.name.slice(toggle.name.indexOf('[') + 1, -1));
							formData.append('enabled', toggle.checked ? '1' : '0');

							toggle.disabled = true;
							message.textContent = 'Saving...';
							message.classList.add('is-visible');

							fetch(ajaxurl, {
								method: 'POST',
								credentials: 'same-origin',
								body: formData
							})
								.then(function (response) {
									return response.json();
								})
								.then(function (data) {
									if (!data || !data.success) {
										toggle.checked = !toggle.checked;
										message.textContent = 'Could not save.';
										message.classList.add('is-visible');
										return;
									}

									message.textContent = 'Saved.';
									message.classList.add('is-visible');
								})
								.catch(function () {
									toggle.checked = !toggle.checked;
									message.textContent = 'Could not save.';
									message.classList.add('is-visible');
								})
								.finally(function () {
									toggle.disabled = false;
									window.setTimeout(function () {
										message.textContent = '';
										message.classList.remove('is-visible');
									}, 2000);
								});
						});
					});
				})();
			</script>
		</div>
		<?php
	}

	public function ajax_update_integration_toggle(): void {
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_send_json_error();
		}

		check_ajax_referer( 'blueworx_datatalks_toggle', 'nonce' );

		$settings = $this->get_settings();
		$setting  = sanitize_key( $_POST['setting'] ?? 'enabled' );

		if ( ! in_array( $setting, array( 'enabled', 'learndash_enabled', 'purchases_enabled' ), true ) ) {
			wp_send_json_error();
		}

		$settings[ $setting ] = ! empty( $_POST['enabled'] ) ? '1' : '0';

		update_option( self::OPTION_NAME, $settings, false );
		wp_send_json_success( array( $setting => $settings[ $setting ] ) );
	}

	public function sync_new_user( int $user_id ): void {
		if ( $this->making_test_buyer ) {
			return;
		}

		$this->sync_user( $user_id, 'Registration' );
	}

	public function sync_updated_user( int $user_id ): void {
		$has_acf_data = isset( $_POST['acf'], $_POST['_acf_nonce'] )
			&& wp_verify_nonce( sanitize_text_field( wp_unslash( $_POST['_acf_nonce'] ) ), 'acf_nonce' );

		if ( $has_acf_data ) {
			return;
		}

		$this->sync_user( $user_id, 'Profile update' );
	}

	public function sync_acf_user_profile( $post_id ): void {
		if ( ! is_string( $post_id ) || strpos( $post_id, 'user_' ) !== 0 ) {
			return;
		}

		$user_id = (int) substr( $post_id, 5 );
		if ( $user_id > 0 ) {
			$this->sync_user( $user_id, 'Profile update' );
		}
	}

	public function sync_completed_learndash_course( array $data ): void {
		$user_id     = 0;
		$course_name = '';

		if ( ! empty( $data['user'] ) && $data['user'] instanceof WP_User ) {
			$user_id = (int) $data['user']->ID;
		}

		if ( ! empty( $data['course'] ) && $data['course'] instanceof WP_Post ) {
			$course_name = get_the_title( $data['course'] );
		}

		if ( $user_id > 0 && $course_name !== '' ) {
			$this->sync_user(
				$user_id,
				'Course completed',
				array(
					'latest_course' => $course_name,
				),
				'learndash_enabled'
			);
		}
	}

	private function sync_user( int $user_id, string $trigger, array $payload_overrides = array(), string $enabled_setting = 'enabled' ): void {
		$settings = $this->get_settings();

		if ( ( $settings[ $enabled_setting ] ?? '0' ) !== '1' || ! $this->has_required_settings( $settings ) ) {
			return;
		}

		$user = get_userdata( $user_id );
		if ( ! $user ) {
			return;
		}

		$args = array( $user_id, $trigger, $payload_overrides, $enabled_setting );

		if ( ! $this->queue_job( self::SYNC_ACTION, $args ) ) {
			// Last resort: no async runner accepted the job, so run it now.
			$this->process_queued_sync( $user_id, $trigger, $payload_overrides, $enabled_setting );
		}
	}

	/**
	 * Queues a background job. Returns true when the job is scheduled (or an
	 * identical one already is), false when nothing accepted it and the caller
	 * should run it inline.
	 */
	private function queue_job( string $action, array $args ): bool {
		if ( function_exists( 'as_enqueue_async_action' ) ) {
			try {
				// The enqueue is marked unique, so a falsy id can mean either
				// "queued" (positive id) or "an identical action is already
				// pending" (0). Both mean the work is scheduled; only a genuine
				// failure should fall through to WP-Cron, otherwise we would
				// double-schedule the same push.
				$action_id = as_enqueue_async_action( $action, $args, 'blueworx-datatalks', true );

				if ( $action_id ) {
					return true;
				}

				if (
					function_exists( 'as_has_scheduled_action' )
					&& as_has_scheduled_action( $action, $args, 'blueworx-datatalks' )
				) {
					return true;
				}
			} catch ( Throwable $exception ) { // phpcs:ignore Generic.CodeAnalysis.EmptyStatement.DetectedCatch -- Falling through to WordPress Cron below IS the handling.
				unset( $exception );
			}
		}

		$scheduled = wp_schedule_single_event( time(), $action, $args, true );

		if ( ! is_wp_error( $scheduled ) && $scheduled ) {
			return true;
		}

		// WP-Cron suppresses an identical event already due within ~10 minutes
		// and returns a duplicate error/false. That is not a failure: the sync
		// is already queued, so there is nothing to run inline.
		return (bool) wp_next_scheduled( $action, $args );
	}

	public function process_queued_sync( int $user_id, string $trigger, array $payload_overrides = array(), string $enabled_setting = 'enabled' ): void {
		$settings = $this->get_settings();

		if ( ( $settings[ $enabled_setting ] ?? '0' ) !== '1' || ! $this->has_required_settings( $settings ) ) {
			return;
		}

		$user = get_userdata( $user_id );
		if ( ! $user ) {
			return;
		}

		$this->deliver( $settings, $this->build_payload( $user, $payload_overrides ), $trigger, $user_id, $user->user_email );
	}

	/**
	 * Sends one signed payload to DataTalks and records the outcome in the API history.
	 *
	 * @return bool Whether DataTalks accepted it.
	 */
	private function deliver( array $settings, array $payload, string $trigger, int $user_id, string $email ): bool {
		$response = $this->send_signed_request( $settings, $payload );

		if ( is_wp_error( $response ) ) {
			$this->add_history_record(
				array(
					'trigger'       => $trigger,
					'user_id'       => $user_id,
					'email'         => $email,
					'status'        => 'Failed',
					'response_code' => '',
					'message'       => $response->get_error_message(),
				)
			);
			return false;
		}

		$code   = wp_remote_retrieve_response_code( $response );
		$body   = wp_remote_retrieve_body( $response );
		$status = $code >= 200 && $code < 300 ? 'Success' : 'Failed';

		$this->add_history_record(
			array(
				'trigger'       => $trigger,
				'user_id'       => $user_id,
				'email'         => $email,
				'status'        => $status,
				'response_code' => (string) $code,
				'message'       => $this->shorten_message( $body ),
			)
		);

		return 'Success' === $status;
	}

	/**
	 * Someone bought something in the shop.
	 *
	 * @param mixed $purchase The SureCart purchase.
	 */
	public function sync_purchase( $purchase ): void {
		if ( ! is_object( $purchase ) ) {
			return;
		}

		$bought_at = $purchase->created_at ?? 0;
		$bought_at = is_numeric( $bought_at ) ? (int) $bought_at : (int) strtotime( (string) $bought_at );

		// SureCart can report an old order again, long after it was sent or from before this was switched on.
		if ( $bought_at < time() - WEEK_IN_SECONDS ) {
			return;
		}

		$this->queue_purchase( $purchase, (string) ( $purchase->product_id ?? '' ), $bought_at );
	}

	/**
	 * A purchase changed. Only a move up to a higher level counts as buying something new.
	 *
	 * @param mixed $purchase The SureCart purchase.
	 * @param mixed $request  What changed, as SureCart was told it.
	 */
	public function sync_upgraded_purchase( $purchase, $request = null ): void {
		$to       = $request->data->object->product ?? '';
		$from     = $request->data->previous_attributes->product ?? '';
		$to       = is_object( $to ) ? (string) ( $to->id ?? '' ) : (string) $to;
		$from     = is_object( $from ) ? (string) ( $from->id ?? '' ) : (string) $from;
		$products = BlueWorx_Course_Catalog::PRODUCTS;
		$levels   = array_keys( BlueWorx_Course_Catalog::COURSES );

		// Courses are listed lowest level first.
		if ( ! is_object( $purchase ) || '' === $from || ! isset( $products[ $to ] )
			|| array_search( $products[ $to ], $levels, true ) <= (int) array_search( $products[ $from ] ?? 0, $levels, true ) ) {
			return;
		}

		$this->queue_purchase( $purchase, $to, time() );
	}

	private function queue_purchase( object $purchase, string $product_id, int $bought_at ): void {
		$settings = $this->get_settings();

		if ( '1' !== $settings['purchases_enabled'] || ! $this->has_required_settings( $settings )
			|| ! isset( BlueWorx_Course_Catalog::PRODUCTS[ $product_id ] )
			|| empty( $purchase->id ) || empty( $purchase->customer_id ) || empty( $purchase->live_mode ) || ! empty( $purchase->revoked ) ) {
			return;
		}

		$args = array( (string) $purchase->id, $product_id, (string) $purchase->customer_id, $bought_at );

		if ( ! $this->queue_job( self::PURCHASE_SYNC_ACTION, $args ) ) {
			$this->process_queued_purchase_sync( ...$args );
		}
	}

	public function process_queued_purchase_sync( string $purchase_id, string $product_id, string $customer_id, int $bought_at, int $attempt = 0 ): void {
		$settings = $this->get_settings();
		$course   = BlueWorx_Course_Catalog::full_label( BlueWorx_Course_Catalog::PRODUCTS[ $product_id ] ?? 0 );
		// SureCart reports a purchase at checkout and again by webhook: each course in it is sent once.
		$sent_key = self::PURCHASE_SENT_PREFIX . md5( $purchase_id . '|' . $course );

		// The switch is checked again here: it may have been turned off while the job waited.
		if ( '1' !== $settings['purchases_enabled'] || ! $this->has_required_settings( $settings ) || '' === $course || get_transient( $sent_key ) ) {
			return;
		}

		$trigger  = 'Purchase: ' . $course;
		$customer = class_exists( '\SureCart\Models\Customer' ) ? \SureCart\Models\Customer::find( $customer_id ) : null;
		$email    = is_object( $customer ) && ! is_wp_error( $customer ) ? sanitize_email( (string) ( $customer->email ?? '' ) ) : '';

		if ( ! is_email( $email ) ) {
			$this->add_history_record(
				array(
					'trigger' => $trigger,
					'status'  => 'Failed',
					'message' => 'The shop did not give an email address for this buyer, so nothing was sent.',
				)
			);
			return;
		}

		$first_name = sanitize_text_field( (string) ( $customer->first_name ?? '' ) );
		$last_name  = sanitize_text_field( (string) ( $customer->last_name ?? '' ) );
		$full_name  = trim( $first_name . ' ' . $last_name );
		$full_name  = '' !== $full_name ? $full_name : sanitize_text_field( (string) ( $customer->name ?? '' ) );

		// DataTalks refuses a purchase with no sso_id, which is the buyer's website user ID.
		$user = $this->find_buyer_account( $purchase_id, $email );

		if ( ! $user ) {
			// The account may still be being made at checkout: look again shortly before giving up.
			// A retry already waiting (from an earlier report of this purchase) counts as scheduled.
			if ( $attempt < self::PURCHASE_MAX_RETRIES ) {
				$retry = array( $purchase_id, $product_id, $customer_id, $bought_at, $attempt + 1 );

				if ( wp_next_scheduled( self::PURCHASE_SYNC_ACTION, $retry ) || wp_schedule_single_event( time() + self::PURCHASE_RETRY_AFTER, self::PURCHASE_SYNC_ACTION, $retry ) ) {
					return;
				}
			}

			$this->add_history_record(
				array(
					'trigger' => $trigger,
					'email'   => $email,
					'status'  => 'Skipped',
					'message' => 'This buyer has no website account, so there is no sso_id to send. Nothing was sent.',
				)
			);
			return;
		}

		// A sale that waited for its account must not replace a newer purchase DataTalks already has.
		if ( (int) get_user_meta( $user->ID, self::PURCHASE_LAST_META, true ) > $bought_at ) {
			$this->add_history_record(
				array(
					'trigger' => $trigger,
					'user_id' => (int) $user->ID,
					'email'   => $email,
					'status'  => 'Skipped',
					'message' => 'DataTalks was already sent a newer purchase for this buyer, so this older one was not sent.',
				)
			);
			return;
		}

		$payload = $this->build_purchase_payload( (int) $user->ID, $full_name !== '' ? $full_name : $email, $first_name, $last_name, $email, $course, $bought_at );

		// Marked before sending, so a second report that arrives meanwhile is not sent too.
		set_transient( $sent_key, 1, MONTH_IN_SECONDS );
		if ( $this->deliver( $settings, $payload, $trigger, (int) $user->ID, $email ) ) {
			update_user_meta( $user->ID, self::PURCHASE_LAST_META, $bought_at );
		} else {
			delete_transient( $sent_key );
		}
	}

	/**
	 * The website account behind a purchase: the one SureCart has linked to it, or else the one with the buyer's email.
	 */
	private function find_buyer_account( string $purchase_id, string $email ) {
		if ( class_exists( '\SureCart\Models\Purchase' ) ) {
			$purchase = \SureCart\Models\Purchase::find( $purchase_id );

			// A failed lookup says nothing about who bought: the email must not stand in for it.
			if ( ! is_object( $purchase ) || is_wp_error( $purchase ) ) {
				return null;
			}

			$linked = method_exists( $purchase, 'getWPUser' ) ? $purchase->getWPUser() : null;

			if ( $linked instanceof WP_User && $linked->ID ) {
				return $linked;
			}
		}

		return get_user_by( 'email', $email );
	}

	/**
	 * What DataTalks is told about a buyer. The sso_id is the buyer's website user ID, as in the profile sync.
	 * Nothing is said about marketing consent: buying a course is not agreeing to marketing.
	 */
	private function build_purchase_payload( int $user_id, string $name, string $first_name, string $last_name, string $email, string $course, int $bought_at ): array {
		return array(
			'type' => 'wso_profile',
			'data' => array(
				'name'            => $name,
				'first_name'      => $first_name,
				'last_name'       => $last_name,
				'email'           => $email,
				'sso_id'          => (string) $user_id,
				'latest_purchase' => $course,
				'purchase_date'   => gmdate( 'Y-m-d H:i:s', $bought_at ),
				'profile_updated' => gmdate( 'Y-m-d H:i:s' ),
			),
		);
	}

	/**
	 * Sends one made-up buyer, so DataTalks's answer to the purchase fields can be seen before real buyers are sent.
	 * Works while the switch is off.
	 */
	public function send_test_purchase(): void {
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( esc_html__( 'You are not allowed to do this.', 'blueworx-client-wso' ), '', array( 'response' => 403 ) );
		}

		check_admin_referer( self::PURCHASE_TEST_ACTION );

		$settings = $this->get_settings();
		$result   = 'missing';

		if ( $this->has_required_settings( $settings ) ) {
			$user_id = $this->get_test_buyer_id();

			if ( $user_id ) {
				$payload = $this->build_purchase_payload( $user_id, 'WSO Test Buyer', 'WSO', 'Test Buyer', self::PURCHASE_TEST_EMAIL, BlueWorx_Course_Catalog::full_label( 1802 ), time() );
				$result  = $this->deliver( $settings, $payload, 'Test purchase', $user_id, self::PURCHASE_TEST_EMAIL ) ? 'accepted' : 'refused';
			} else {
				$result = 'no_user';
			}
		}

		wp_safe_redirect( admin_url( 'admin.php?page=blueworx-datatalks-sync&blueworx_test_purchase=' . $result ) );
		exit;
	}

	/**
	 * The website user behind the made-up test buyer, so the test carries a real sso_id. Made once, then reused.
	 */
	private function get_test_buyer_id(): int {
		// The account is remembered by its ID, so editing its email or username does not lose it.
		$user = get_userdata( (int) get_option( self::PURCHASE_TEST_USER, 0 ) );
		$user = $user ? $user : get_user_by( 'email', self::PURCHASE_TEST_EMAIL );

		if ( $user ) {
			update_option( self::PURCHASE_TEST_USER, (int) $user->ID, false );
			return (int) $user->ID;
		}

		$login = 'wso-test-buyer';
		$i     = 2;
		while ( username_exists( $login ) ) {
			$login = 'wso-test-buyer-' . $i;
			++$i;
		}

		$this->making_test_buyer = true;
		$user_id                 = wp_insert_user(
			array(
				'user_login'   => $login,
				'user_email'   => self::PURCHASE_TEST_EMAIL,
				'user_pass'    => wp_generate_password( 32 ),
				'first_name'   => 'WSO',
				'last_name'    => 'Test Buyer',
				'display_name' => 'WSO Test Buyer',
				'role'         => 'subscriber',
			)
		);
		$this->making_test_buyer = false;

		if ( is_wp_error( $user_id ) ) {
			return 0;
		}

		update_option( self::PURCHASE_TEST_USER, (int) $user_id, false );
		return (int) $user_id;
	}

	private function render_test_purchase(): void {
		$messages = array(
			'accepted' => __( 'DataTalks accepted the test buyer. Ask them to check that the purchase and its date show on the profile.', 'blueworx-client-wso' ),
			'refused'  => __( 'DataTalks did not accept the test buyer. Its answer is at the top of the API History below.', 'blueworx-client-wso' ),
			'missing'  => __( 'Nothing was sent: the API details above are not complete.', 'blueworx-client-wso' ),
			'no_user'  => __( 'Nothing was sent: the test buyer needs a website account and it could not be made.', 'blueworx-client-wso' ),
		);
		$result   = isset( $_GET['blueworx_test_purchase'] ) ? sanitize_key( wp_unslash( $_GET['blueworx_test_purchase'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Only chooses which message to show.
		?>
		<div class="blueworx-settings-shell" id="blueworx-datatalks-test">
			<div class="blueworx-panel">
				<div class="blueworx-panel-header">
					<div>
						<h2><?php esc_html_e( 'Test a course purchase', 'blueworx-client-wso' ); ?></h2>
						<p>
							<?php
							/* translators: %s: email address of the made-up buyer. */
							echo esc_html( sprintf( __( 'Sends DataTalks one made-up buyer, %s, who bought Level 1 just now. It works while the purchases switch is off.', 'blueworx-client-wso' ), self::PURCHASE_TEST_EMAIL ) );
							?>
						</p>
					</div>
				</div>
				<div class="blueworx-panel-body">
					<?php if ( isset( $messages[ $result ] ) ) : ?>
						<div class="notice inline notice-<?php echo 'accepted' === $result ? 'success' : 'error'; ?>"><p><?php echo esc_html( $messages[ $result ] ); ?></p></div>
					<?php endif; ?>
					<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
						<input type="hidden" name="action" value="<?php echo esc_attr( self::PURCHASE_TEST_ACTION ); ?>">
						<?php wp_nonce_field( self::PURCHASE_TEST_ACTION ); ?>
						<?php submit_button( __( 'Send a test purchase', 'blueworx-client-wso' ), 'secondary', 'submit', false ); ?>
					</form>
				</div>
			</div>
		</div>
		<?php
	}

	/**
	 * Fallback for SureForms versions without srfm_submission_accepted.
	 *
	 * @param mixed $response The response array SureForms passes (form_id, entry_id, data).
	 */
	public function sync_form_response( $response ): void {
		if ( is_array( $response ) && is_array( $response['data'] ?? null ) ) {
			$this->sync_form_submission( $response['entry_id'] ?? 0, $response['form_id'] ?? 0, $response['data'] );
		}
	}

	/**
	 * A SureForms form was submitted. Sends the person to DataTalks only when the
	 * form is on the Active list. The site owns the consent box on its forms.
	 *
	 * @param mixed $entry_id   The SureForms entry ID (0 when the form does not store entries).
	 * @param mixed $form_id    The SureForms form ID.
	 * @param mixed $submission The submitted fields.
	 */
	public function sync_form_submission( $entry_id = 0, $form_id = 0, $submission = array() ): void {
		unset( $entry_id );

		if ( ! is_array( $submission ) ) {
			return;
		}

		$form_id  = absint( $form_id );
		$settings = $this->get_settings();

		if ( ! $this->is_form_sendable( $form_id, $settings ) || ! $this->has_required_settings( $settings ) ) {
			return;
		}

		$contact = $this->extract_contact( $form_id, $submission );

		if ( $contact['email'] === '' ) {
			$this->add_history_record(
				array(
					'trigger' => $this->form_trigger( $form_id ),
					'status'  => 'Failed',
					'message' => 'The submission had no single email address, so nothing was sent.',
				)
			);
			return;
		}

		// Both SureForms hooks can fire for one submission: send each person once per request.
		$once = $form_id . '|' . $contact['email'];
		if ( isset( $this->handled[ $once ] ) ) {
			return;
		}
		$this->handled[ $once ] = true;

		$args = array( $form_id, $contact['email'], $contact['first_name'], $contact['last_name'] );

		if ( ! $this->queue_job( self::FORM_SYNC_ACTION, $args ) ) {
			$this->process_queued_form_sync( ...$args );
		}
	}

	public function process_queued_form_sync( int $form_id, string $email, string $first_name = '', string $last_name = '' ): void {
		$settings = $this->get_settings();

		// Checked again here: the form may have been taken off the Active list while the job waited.
		if ( ! $this->is_form_sendable( $form_id, $settings ) || ! $this->has_required_settings( $settings ) || ! is_email( $email ) ) {
			return;
		}

		// Only what the person typed into the form. Account details (membership,
		// courses) stay with the profile sync, which has its own switches.
		$full_name = trim( $first_name . ' ' . $last_name );
		$payload   = array(
			'type' => 'wso_profile',
			'data' => array(
				'name'            => $full_name !== '' ? $full_name : $email,
				'first_name'      => $first_name,
				'last_name'       => $last_name,
				'email'           => $email,
				'profile_updated' => gmdate( 'Y-m-d H:i:s' ),
			),
		);

		$this->deliver( $settings, $payload, $this->form_trigger( $form_id ), 0, $email );
	}

	private function form_trigger( int $form_id ): string {
		$title = get_the_title( $form_id );

		return 'Form: ' . ( $title !== '' ? $title : '#' . $form_id );
	}

	/**
	 * Pulls the email and name out of a submission, going by the form's own
	 * fields: the Email field(s) and the field(s) labelled as the person's name.
	 * A key that merely contains "email" or "name" is never trusted. Forms that
	 * do it differently can use the 'blueworx_datatalks_form_contact' filter.
	 *
	 * @param int   $form_id    The SureForms form ID.
	 * @param array $submission The submitted fields.
	 * @return array{email:string,first_name:string,last_name:string,rows:string[]} The rows are where the email was
	 *         found (see submitted_entries()), so a name is taken from the same row.
	 */
	private function extract_contact( int $form_id, array $submission ): array {
		$flat   = array();
		$fields = $this->form_fields( $form_id );
		$this->flatten_submission( $submission, '', $flat );

		// Only the form's Email field counts. An address typed into some other
		// field (a notes box, say) is never taken as the sign-up.
		$emails = array();
		$rows   = array();
		foreach ( $this->submitted_entries( $fields, array( 'srfm/email' ), $flat ) as $entry ) {
			if ( is_email( $entry['value'] ) ) {
				$lower            = strtolower( sanitize_email( $entry['value'] ) );
				$emails[ $lower ] = sanitize_email( $entry['value'] );
				$rows[ $lower ][] = $entry['row'];
			}
		}
		// Two different addresses (say a billing one as well) cannot be told apart, so send neither.
		$email = count( $emails ) === 1 ? reset( $emails ) : '';
		$rows  = count( $emails ) === 1 ? array_values( array_unique( reset( $rows ) ) ) : array();

		// The registrant's name comes only from a field labelled as a person's name
		// ("Company name" is not one). Two fields for the same part: leave it blank.
		// An address in more than one repeater row could belong to either person: names are used only when every
		// one of those rows gives the same name, so a first name from one row is never joined to a last name from another.
		$names = array();
		foreach ( empty( $rows ) ? array( array() ) : array_map(
			static function ( string $row ): array {
				return array( $row );
			},
			$rows
		) as $from_rows ) {
			$first_name = $this->name_part( $fields, $flat, array( 'first name', 'given name', 'forename' ), $from_rows );
			$last_name  = $this->name_part( $fields, $flat, array( 'last name', 'surname', 'family name' ), $from_rows );
			$full_name  = $this->name_part( $fields, $flat, array( 'name', 'full name', 'your name', 'contact name' ), $from_rows );

			if ( $first_name === '' && $last_name === '' && $full_name !== '' ) {
				$parts      = explode( ' ', $full_name, 2 );
				$first_name = $parts[0];
				$last_name  = $parts[1] ?? '';
			}

			$names[ $first_name . "\n" . $last_name ] = array( $first_name, $last_name );
		}
		$names = 1 === count( $names ) ? reset( $names ) : array( '', '' );

		$first_name = $names[0];
		$last_name  = $names[1];

		$contact = array(
			'email'      => $email,
			'first_name' => $first_name,
			'last_name'  => $last_name,
		);

		/**
		 * Lets a site correct what was read from a form submission.
		 *
		 * @param array $contact    The email, first_name and last_name found.
		 * @param array $submission The raw SureForms submission.
		 */
		$filtered = apply_filters( 'blueworx_datatalks_form_contact', $contact, $submission );

		$final = is_array( $filtered ) ? sanitize_email( (string) ( $filtered['email'] ?? '' ) ) : '';

		return array(
			'email'      => $final,
			'first_name' => is_array( $filtered ) ? sanitize_text_field( (string) ( $filtered['first_name'] ?? '' ) ) : '',
			'last_name'  => is_array( $filtered ) ? sanitize_text_field( (string) ( $filtered['last_name'] ?? '' ) ) : '',
			// Where the email was read is only known when the form's own address is the one sent.
			'rows'       => strtolower( $final ) === strtolower( $email ) ? $rows : array(),
		);
	}

	/**
	 * The one value for a person's name part, or '' when no field, or more than one, is labelled that way.
	 *
	 * @param array[]  $fields The form's fields.
	 * @param string[] $flat   The flattened submission.
	 * @param string[] $labels Accepted labels, lower case.
	 * @param string[] $email_rows Rows the sign-up email was found in: a name from another repeater row is not used.
	 */
	private function name_part( array $fields, array $flat, array $labels, array $email_rows = array() ): string {
		$named = array_values(
			array_filter(
				$fields,
				static function ( array $field ) use ( $labels ): bool {
					$label = strtolower( trim( preg_replace( '/\s+/', ' ', str_replace( array( '*', ':' ), '', $field['label'] ) ) ) );

					return in_array( $field['type'], array( 'srfm/input', 'srfm/name' ), true ) && in_array( $label, $labels, true );
				}
			)
		);
		// Only a name from the email's own row (or outside every repeater row) belongs to that person.
		$entries = array_filter(
			$this->submitted_entries( $named, array(), $flat, $fields ),
			function ( array $entry ) use ( $email_rows ): bool {
				return $this->row_matches_email( $entry['row'], $email_rows );
			}
		);
		$found   = array_values( array_unique( array_column( $entries, 'value' ) ) );

		return count( $found ) === 1 ? sanitize_text_field( $found[0] ) : '';
	}

	/**
	 * The form's input fields, read from its blocks: type, block ID, slug and label.
	 *
	 * @return array<int,array{type:string,block_id:string,slug:string,label:string,required:bool,checked:bool,slug_unique:bool}>
	 */
	private function form_fields( int $form_id ): array {
		$post = get_post( $form_id );

		$fields = $post instanceof WP_Post ? $this->collect_fields( parse_blocks( $post->post_content ) ) : array();
		$slugs  = array_count_values( array_column( $fields, 'slug' ) );

		// A slug shared by two fields cannot say which one a submitted value came from.
		foreach ( $fields as $i => $field ) {
			$fields[ $i ]['slug_unique'] = $field['slug'] !== '' && 1 === $slugs[ $field['slug'] ];
		}

		return $fields;
	}

	/**
	 * What tells one repeater from another in a row: its block ID, or, when it has none, its place
	 * among its siblings (so two repeaters without block IDs next to each other never share a row;
	 * two such repeaters in different containers can still share a row).
	 *
	 * @param array $attr     The repeater's attributes.
	 * @param int   $position Its place among the blocks around it.
	 */
	private function repeater_key( array $attr, int $position ): string {
		$id = str_replace( '/', '', strtolower( (string) ( $attr['block_id'] ?? '' ) ) );

		return '' !== $id ? $id : '#' . $position;
	}

	private function collect_fields( array $blocks, string $repeaters = '', array $ancestors = array() ): array {
		$fields = array();

		foreach ( $blocks as $position => $block ) {
			$name            = (string) ( $block['blockName'] ?? '' );
			$attr            = is_array( $block['attrs'] ?? null ) ? $block['attrs'] : array();
			$inner_ancestors = $ancestors;

			// SureForms' own blocks, and any other block that names a field with a slug: a site's
			// custom field shares a slug with the rest just the same, so it counts when checking.
			if ( strpos( $name, 'srfm/' ) === 0 || ( '' !== $name && is_string( $attr['slug'] ?? null ) && '' !== $attr['slug'] ) ) {
				$fields[] = array(
					'type'      => $name,
					'block_id'  => strtolower( (string) ( $attr['block_id'] ?? '' ) ),
					'slug'      => strtolower( (string) ( $attr['slug'] ?? '' ) ),
					'label'     => (string) ( $attr['label'] ?? '' ),
					'required'  => ! empty( $attr['required'] ),
					'checked'   => ! empty( $attr['checked'] ),
					'parent'    => $repeaters,
					// The groups and repeaters this field sits in, outermost first. A submitted value is
					// only this field's when every container named in its path is one of them.
					'ancestors' => $ancestors,
				);

				$inner_ancestors[] = array(
					'type'     => $name,
					'block_id' => strtolower( (string) ( $attr['block_id'] ?? '' ) ),
					'slug'     => strtolower( (string) ( $attr['slug'] ?? '' ) ),
				);
			}

			if ( ! empty( $block['innerBlocks'] ) ) {
				$fields = array_merge( $fields, $this->collect_fields( $block['innerBlocks'], 'srfm/repeater' === $name ? $repeaters . '.' . $this->repeater_key( $attr, (int) $position ) : $repeaters, $inner_ancestors ) );
			}
		}

		return $fields;
	}

	/**
	 * What was submitted for the given fields, each value with its row: the path in front of
	 * the field's own name ('' at the top level, "/repeater/0" inside a repeater's first row).
	 *
	 * @param array[]  $fields Fields to look up.
	 * @param string[] $types  Only fields of these block types (all when empty).
	 * @param string[] $flat   The flattened submission.
	 * @param array[]  $context Every field of the form (the fields looked up when null), so an exact block ID wins over a numbered one.
	 * @return array<int,array{value:string,row:string}>
	 */
	private function submitted_entries( array $fields, array $types, array $flat, ?array $context = null ): array {
		$entries = array();
		$context = $context ?? $fields;

		foreach ( $fields as $field ) {
			if ( ! empty( $types ) && ! in_array( $field['type'], $types, true ) ) {
				continue;
			}
			foreach ( $flat as $key => $value ) {
				if ( $value === '' ) {
					continue;
				}
				$row = $this->field_row( (string) $key, $field, $context );
				if ( null !== $row ) {
					$entries[] = array(
						'value' => $value,
						'row'   => $row,
					);
				}
			}
		}

		return $entries;
	}

	/**
	 * Where in a submitted key the given field is named. A field inside a repeater or
	 * group is nested ("/repeater/0/srfm-email-…"), and a list of values adds an index
	 * after it, so the field's own name is one part of the path.
	 *
	 * @return string|null The path in front of the field's name, or null when the key is not this field.
	 */
	private function field_row( string $key, array $field, array $context = array() ): ?string {
		$parts = explode( '/', $key );

		foreach ( $parts as $i => $part ) {
			if ( '' !== $part && $this->name_is_field( $part, $field, $i > 1, $context ) && $this->path_is_inside_ancestors( array_slice( $parts, 0, $i ), $field ) ) {
				$row    = implode( '/', array_slice( $parts, 0, $i ) );
				$parent = '' !== (string) ( $field['parent'] ?? '' ) ? '/' . $field['parent'] : '';

				// A repeater that submits one list per field ("…/email/0", "…/email/1") puts each list
				// position in its own row. A row number already in the path stays the row.
				// The row is the repeater and the list position: a group the field sits in is left out, so a
				// field in a group and one beside it, at the same position, are in the same row.
				if ( '' !== $parent && '' === $this->row_scope( $row ) && isset( $parts[ $i + 1 ] ) && $this->is_digits( $parts[ $i + 1 ] ) ) {
					$row = $this->row_path_prefix( array_slice( $parts, 0, $i ), $field ) . $parent . '/' . $parts[ $i + 1 ];
				}

				// A repeater that submits flat numbered names ("…-0", "…-1") puts each number in its own row.
				if ( '' !== $field['block_id'] && preg_match( '/^srfm-' . preg_quote( preg_replace( '#^srfm/#', '', (string) $field['type'] ), '/' ) . '-' . preg_quote( $field['block_id'], '/' ) . '-([0-9]+)$/', $part, $found ) ) {
					// Two repeaters' first rows are different rows: the repeater the field sits in is part of the row.
					$row .= $parent . '/' . $found[1];
				}

				return $row;
			}
		}

		return null;
	}

	/**
	 * The path that identifies a repeater row for a field submitted as a list: everything up to and
	 * including the repeater the field sits in. When the submission leaves the repeater's name out,
	 * the parts that name the field's own groups are dropped instead, so a field in a group and one
	 * beside it at the same list position still share a row.
	 *
	 * @param string[] $path  The parts of the submitted key in front of the field's name.
	 * @param array    $field The field, as form_fields() returns it.
	 */
	private function row_path_prefix( array $path, array $field ): string {
		$ancestors = is_array( $field['ancestors'] ?? null ) ? $field['ancestors'] : array();
		$repeater  = null;

		foreach ( $ancestors as $ancestor ) {
			if ( 'srfm/repeater' === $ancestor['type'] ) {
				$repeater = $ancestor;
			}
		}

		if ( null !== $repeater ) {
			foreach ( $path as $index => $part ) {
				if ( $this->part_names_container( $part, $repeater ) ) {
					return implode( '/', array_slice( $path, 0, $index + 1 ) );
				}
			}
		}

		$kept = array();
		foreach ( $path as $part ) {
			$is_group = false;
			foreach ( $ancestors as $ancestor ) {
				if ( 'srfm/repeater' !== $ancestor['type'] && $this->part_names_container( $part, $ancestor ) ) {
					$is_group = true;
					break;
				}
			}
			if ( ! $is_group ) {
				$kept[] = $part;
			}
		}

		return implode( '/', $kept );
	}

	/**
	 * Whether one part of a submitted key is the name of the given group or repeater.
	 *
	 * @param string $part      The part of the key.
	 * @param array  $container Its type, block_id and slug.
	 */
	private function part_names_container( string $part, array $container ): bool {
		$type = preg_replace( '#^srfm/#', '', (string) $container['type'] );

		return '' !== $part && ( ( '' !== $container['block_id'] && $this->name_has_block_id( $part, $type, $container['block_id'] ) ) || ( '' !== $container['slug'] && $part === $container['slug'] ) );
	}

	/**
	 * Whether the path in front of a field's name only names containers the field really sits in.
	 * Row and list numbers are skipped. A container may be left out (a group can be flattened),
	 * but a name that is not one of the field's own groups or repeaters, such as a separate
	 * "emergency-contact" block with an "email" subfield, means the value is not this field's.
	 *
	 * @param string[] $path  The parts of the submitted key in front of the field's name.
	 * @param array    $field The field, as form_fields() returns it.
	 */
	private function path_is_inside_ancestors( array $path, array $field ): bool {
		$ancestors = is_array( $field['ancestors'] ?? null ) ? $field['ancestors'] : array();
		$next      = 0;

		foreach ( $path as $part ) {
			if ( '' === $part || $this->is_digits( $part ) ) {
				continue;
			}

			$found = false;
			$total = count( $ancestors );
			for ( $a = $next; $a < $total; $a++ ) {
				$type = preg_replace( '#^srfm/#', '', (string) $ancestors[ $a ]['type'] );
				if ( ( '' !== $ancestors[ $a ]['block_id'] && $this->name_has_block_id( $part, $type, $ancestors[ $a ]['block_id'] ) ) || ( '' !== $ancestors[ $a ]['slug'] && $part === $ancestors[ $a ]['slug'] ) ) {
					$next  = $a + 1;
					$found = true;
					break;
				}
			}

			if ( ! $found ) {
				return false;
			}
		}

		return true;
	}

	/**
	 * Whether a submitted name starts with the block type and block ID, then ends or carries a label marker or a repeat number.
	 */
	private function name_has_block_id( string $name, string $type, string $block_id ): bool {
		return 1 === preg_match( '/^srfm-' . preg_quote( $type, '/' ) . '-' . preg_quote( $block_id, '/' ) . '(?:-lbl-|-[0-9]+$|$)/', $name );
	}

	/**
	 * Whether one part of a submitted key is the name of the given field.
	 *
	 * @param string $name   The part of the key.
	 * @param array  $field  The field, as form_fields() returns it.
	 * @param bool   $nested True when the part is below the top level, where a number is a row or list position.
	 * @param array  $context Every field of the form: a longer block ID that also fits the name beats a shorter one.
	 */
	private function name_is_field( string $name, array $field, bool $nested = false, array $context = array() ): bool {
		$type = preg_replace( '#^srfm/#', '', (string) $field['type'] );

		if ( $field['block_id'] !== '' && $type !== '' && $this->name_has_block_id( $name, $type, $field['block_id'] ) ) {
			// Another field's own, longer ID wins: "marketing-1" or "marketing-lbl-extra" is that field, not a repeat or label of "marketing".
			foreach ( $context as $other ) {
				$other_id = strtolower( (string) ( $other['block_id'] ?? '' ) );
				if ( ( $other['type'] ?? '' ) === $field['type'] && $other_id !== $field['block_id'] && 0 === strpos( $other_id, $field['block_id'] . '-' ) && $this->name_has_block_id( $name, $type, $other_id ) ) {
					return false;
				}
			}

			return true;
		}
		// A SureForms name that carries a label marker is named by block ID, never by slug alone.
		if ( strpos( $name, 'srfm-' ) === 0 && strpos( $name, '-lbl-' ) !== false ) {
			return false;
		}

		// A number below the top level is a position in a list or a repeater, never a field's slug.
		if ( $nested && $this->is_digits( $name ) ) {
			return false;
		}

		// Without a block ID in the name, only a slug no other field shares can be trusted.
		return ! empty( $field['slug_unique'] ) && $name === $field['slug'];
	}

	/**
	 * Whether a string is only the digits 0 to 9 (no need for the optional Ctype extension).
	 */
	private function is_digits( string $value ): bool {
		return 1 === preg_match( '/^[0-9]+$/', $value );
	}

	private function flatten_submission( array $data, string $prefix, array &$flat ): void {
		foreach ( $data as $key => $value ) {
			$path = strtolower( $prefix . '/' . $key );

			if ( is_array( $value ) ) {
				$this->flatten_submission( $value, $path, $flat );
			} elseif ( is_scalar( $value ) ) {
				$flat[ $path ] = trim( (string) $value );
			}
		}
	}

	/**
	 * Active means: the admin ticked the form and it still exists. Consent is the
	 * site owner's job: the plugin does not read or judge the form's wording.
	 */
	private function is_form_sendable( int $form_id, array $settings ): bool {
		return $form_id > 0
			&& in_array( $form_id, $this->sanitize_form_ids( $settings['sureforms_forms'] ?? array() ), true )
			&& get_post_type( $form_id ) === self::FORM_POST_TYPE;
	}

	/**
	 * The repeater row a field's path sits in: the path up to and including its last row number
	 * ("/people/0/group" is in row "/people/0"), or '' when the field is not inside a repeater row.
	 */
	private function row_scope( string $row ): string {
		$parts = explode( '/', $row );

		for ( $i = count( $parts ) - 1; $i > 0; $i-- ) {
			if ( $this->is_digits( $parts[ $i ] ) ) {
				return implode( '/', array_slice( $parts, 0, $i + 1 ) );
			}
		}

		return '';
	}

	/**
	 * Whether something submitted in the given row belongs to the person whose email was found in the
	 * given rows: it sits outside every repeater row (the whole form's), or in the same repeater row as
	 * the email (a group inside the row is part of it). Another row is another person.
	 *
	 * @param string   $row        Row path of the value.
	 * @param string[] $email_rows Rows the email was found in.
	 */
	private function row_matches_email( string $row, array $email_rows ): bool {
		$scope = $this->row_scope( $row );

		if ( '' === $scope ) {
			return true;
		}

		foreach ( $email_rows as $email_row ) {
			$email_scope = $this->row_scope( $email_row );
			if ( $email_scope === $scope || 0 === strpos( $email_scope, $scope . '/' ) ) {
				return true;
			}
		}

		return false;
	}

	private function sanitize_form_ids( $ids ): array {
		if ( ! is_array( $ids ) ) {
			return array();
		}

		return array_values( array_unique( array_filter( array_map( 'absint', $ids ) ) ) );
	}

	/**
	 * @return WP_Post[]
	 */
	private function get_forms(): array {
		return get_posts(
			array(
				'post_type'      => self::FORM_POST_TYPE,
				'post_status'    => array( 'publish', 'draft', 'private' ),
				'posts_per_page' => -1, // Every form, so a saved pick is never dropped for not being on the list.
				'no_found_rows'  => true,
				'orderby'        => 'title',
				'order'          => 'ASC',
			)
		);
	}

	private function render_forms_picker( array $settings ): void {
		$forms  = $this->get_forms();
		$active = $this->sanitize_form_ids( $settings['sureforms_forms'] ?? array() );
		$name   = self::OPTION_NAME . '[sureforms_forms][]';

		if ( empty( $forms ) ) {
			echo '<p class="blueworx-empty-history">' . esc_html__( 'No SureForms forms found. Make sure SureForms is active and has at least one form.', 'blueworx-client-wso' ) . '</p>';
			return;
		}
		?>
		<table class="widefat striped blueworx-forms-table">
			<thead>
				<tr>
					<th scope="col"><?php echo esc_html__( 'Send', 'blueworx-client-wso' ); ?></th>
					<th scope="col"><?php echo esc_html__( 'Form', 'blueworx-client-wso' ); ?></th>
					<th scope="col"><?php echo esc_html__( 'ID', 'blueworx-client-wso' ); ?></th>
					<th scope="col"><?php echo esc_html__( 'Status', 'blueworx-client-wso' ); ?></th>
				</tr>
			</thead>
			<tbody>
				<?php foreach ( $forms as $form ) : ?>
					<?php
					$form_id   = (int) $form->ID;
					$is_active = in_array( $form_id, $active, true );
					/* translators: %d: form ID */
					$title = $form->post_title !== '' ? $form->post_title : sprintf( __( 'Form #%d', 'blueworx-client-wso' ), $form_id );
					?>
					<tr data-form-id="<?php echo esc_attr( (string) $form_id ); ?>">
						<td>
							<input type="checkbox" id="blueworx-form-<?php echo esc_attr( (string) $form_id ); ?>" name="<?php echo esc_attr( $name ); ?>" value="<?php echo esc_attr( (string) $form_id ); ?>" <?php checked( $is_active ); ?>>
						</td>
						<td><label for="blueworx-form-<?php echo esc_attr( (string) $form_id ); ?>"><?php echo esc_html( $title ); ?></label></td>
						<td><?php echo esc_html( (string) $form_id ); ?></td>
						<td>
							<span class="blueworx-history-status blueworx-form-status <?php echo $is_active ? 'is-success is-active' : 'is-inactive'; ?>"><?php echo $is_active ? esc_html__( 'Active', 'blueworx-client-wso' ) : esc_html__( 'Inactive', 'blueworx-client-wso' ); ?></span>
						</td>
					</tr>
				<?php endforeach; ?>
			</tbody>
		</table>
		<p class="description"><?php echo esc_html__( 'Tick a form and save to make it Active. Untick a form and save to take it off the Active list.', 'blueworx-client-wso' ); ?></p>
		<?php
	}

	private function get_settings(): array {
		$settings = get_option( self::OPTION_NAME, array() );
		$settings = is_array( $settings ) ? $settings : array();

		// Old settings carried a per-form consent pick. The plugin no longer reads consent, so the key is dropped.
		// The Active list stays exactly as saved.
		unset( $settings['sureforms_consent'] );

		return wp_parse_args(
			$settings,
			array(
				'enabled'           => '0',
				'learndash_enabled' => '0',
				'purchases_enabled' => '0',
				'sureforms_forms'   => array(),
				'access_key'        => '',
				'secret_key'        => '',
				'region'            => 'eu-west-1',
				'service'           => 'execute-api',
			)
		);
	}

	private function has_required_settings( array $settings ): bool {
		return ! empty( $settings['access_key'] )
			&& ! empty( $settings['secret_key'] )
			&& ! empty( $settings['region'] )
			&& ! empty( $settings['service'] );
	}

	private function get_history(): array {
		$history = get_option( self::LOG_OPTION, array() );

		return is_array( $history ) ? $history : array();
	}

	private function get_history_pagination( int $current_page, int $total_pages ): string {
		if ( $total_pages <= 1 ) {
			return '';
		}

		return (string) paginate_links(
			array(
				'base'      => add_query_arg( 'blueworx_history_page', '%#%', menu_page_url( 'blueworx-datatalks-sync', false ) ),
				'format'    => '',
				'current'   => $current_page,
				'total'     => $total_pages,
				'prev_text' => '&lsaquo;',
				'next_text' => '&rsaquo;',
				'type'      => 'plain',
			)
		);
	}

	private function render_history_pagination( int $total_records, int $current_page, int $total_pages, string $pagination, string $position = '' ): void {
		if ( $total_pages <= 1 ) {
			return;
		}

		$start = ( ( $current_page - 1 ) * self::HISTORY_PER_PAGE ) + 1;
		$end   = min( $total_records, $current_page * self::HISTORY_PER_PAGE );
		?>
		<div class="blueworx-history-pagination <?php echo esc_attr( $position ); ?>">
			<span><?php echo esc_html( sprintf( 'Showing %1$d-%2$d of %3$d records', $start, $end, $total_records ) ); ?></span>
			<div class="pagination-links"><?php echo wp_kses_post( $pagination ); ?></div>
		</div>
		<?php
	}

	private function add_history_record( array $record ): void {
		$history = $this->get_history();
		array_unshift(
			$history,
			array(
				'created_at'    => current_time( 'mysql' ),
				'trigger'       => sanitize_text_field( $record['trigger'] ?? '' ),
				'user_id'       => (int) ( $record['user_id'] ?? 0 ),
				'email'         => sanitize_email( $record['email'] ?? '' ),
				'status'        => sanitize_text_field( $record['status'] ?? 'Failed' ),
				'response_code' => sanitize_text_field( $record['response_code'] ?? '' ),
				'message'       => $this->shorten_message( $record['message'] ?? '' ),
			)
		);

		$history = array_slice( $history, 0, self::MAX_LOG_RECORDS );
		update_option( self::LOG_OPTION, $history, false );
	}

	private function shorten_message( string $message ): string {
		$message = trim( wp_strip_all_tags( $message ) );

		if ( $message === '' ) {
			return 'No message returned.';
		}

		return mb_substr( $message, 0, 180 );
	}

	private function build_payload( WP_User $user, array $data_overrides = array() ): array {
		$first_name   = (string) get_user_meta( $user->ID, 'first_name', true );
		$last_name    = (string) get_user_meta( $user->ID, 'last_name', true );
		$display_name = trim( $first_name . ' ' . $last_name );

		if ( $display_name === '' ) {
			$display_name = $user->display_name ? $user->display_name : $user->user_login;
		}

		$data = array(
			'name'              => $display_name,
			'first_name'        => $first_name,
			'last_name'         => $last_name,
			'email'             => $user->user_email,
			'sso_id'            => (string) $user->ID,
			'psa_membership_id' => (int) get_user_meta( $user->ID, 'psa_membership_id_2025', true ),
			'federation'        => (string) get_user_meta( $user->ID, 'federation', true ),
			'latest_course'     => (string) get_user_meta( $user->ID, 'latest_course', true ),
			'level_3_status'    => (string) get_user_meta( $user->ID, 'level_3_status', true ),
			'registration_date' => gmdate( 'Y-m-d H:i:s', strtotime( $user->user_registered ) ),
			'profile_updated'   => gmdate( 'Y-m-d H:i:s' ),
		);

		if ( ! empty( $data_overrides ) ) {
			$data = array_merge( $data, $data_overrides );
		}

		return array(
			'type' => 'wso_profile',
			'data' => $data,
		);
	}

	private function send_signed_request( array $settings, array $payload ) {
		$url     = $this->get_base_url();
		$body    = wp_json_encode( $payload );
		$headers = $this->build_aws_headers( $settings, $url, $body );

		return wp_remote_post(
			$url,
			array(
				'timeout' => 20,
				'headers' => $headers,
				'body'    => $body,
			)
		);
	}

	private function build_aws_headers( array $settings, string $url, string $body ): array {
		$parts        = wp_parse_url( $url );
		$host         = $parts['host'] ?? '';
		$path         = $parts['path'] ?? '/';
		$query        = $parts['query'] ?? '';
		$amz_date     = gmdate( 'Ymd\THis\Z' );
		$date_stamp   = gmdate( 'Ymd' );
		$payload_hash = hash( 'sha256', $body );

		$canonical_headers = array(
			'content-type'         => 'application/json',
			'host'                 => $host,
			'x-amz-content-sha256' => $payload_hash,
			'x-amz-date'           => $amz_date,
		);

		ksort( $canonical_headers );

		$canonical_header_string = '';
		foreach ( $canonical_headers as $key => $value ) {
			$canonical_header_string .= $key . ':' . trim( $value ) . "\n";
		}

		$signed_headers    = implode( ';', array_keys( $canonical_headers ) );
		$canonical_request = "POST\n"
			. $this->aws_uri_encode( $path, false ) . "\n"
			. $this->canonical_query_string( $query ) . "\n"
			. $canonical_header_string . "\n"
			. $signed_headers . "\n"
			. $payload_hash;

		$credential_scope = $date_stamp . '/' . $settings['region'] . '/' . $settings['service'] . '/aws4_request';
		$string_to_sign   = "AWS4-HMAC-SHA256\n"
			. $amz_date . "\n"
			. $credential_scope . "\n"
			. hash( 'sha256', $canonical_request );

		$signing_key = $this->get_signature_key( $settings['secret_key'], $date_stamp, $settings['region'], $settings['service'] );
		$signature   = hash_hmac( 'sha256', $string_to_sign, $signing_key );

		return array(
			'Content-Type'         => 'application/json',
			'Host'                 => $host,
			'X-Amz-Content-Sha256' => $payload_hash,
			'X-Amz-Date'           => $amz_date,
			'Authorization'        => 'AWS4-HMAC-SHA256 Credential=' . $settings['access_key'] . '/' . $credential_scope . ', SignedHeaders=' . $signed_headers . ', Signature=' . $signature,
		);
	}

	private function get_base_url(): string {
		return 'https://api.datatalks.se/v3/profiles';
	}

	private function get_signature_key( string $secret_key, string $date_stamp, string $region, string $service ): string {
		$k_date    = hash_hmac( 'sha256', $date_stamp, 'AWS4' . $secret_key, true );
		$k_region  = hash_hmac( 'sha256', $region, $k_date, true );
		$k_service = hash_hmac( 'sha256', $service, $k_region, true );

		return hash_hmac( 'sha256', 'aws4_request', $k_service, true );
	}

	private function canonical_query_string( string $query ): string {
		if ( $query === '' ) {
			return '';
		}

		parse_str( $query, $params );
		ksort( $params );

		$pairs = array();
		foreach ( $params as $key => $value ) {
			$pairs[] = $this->aws_uri_encode( (string) $key, true ) . '=' . $this->aws_uri_encode( (string) $value, true );
		}

		return implode( '&', $pairs );
	}

	private function aws_uri_encode( string $value, bool $encode_slash ): string {
		$encoded = rawurlencode( $value );
		$encoded = str_replace( '%7E', '~', $encoded );

		if ( ! $encode_slash ) {
			$encoded = str_replace( '%2F', '/', $encoded );
		}

		return $encoded;
	}
}
