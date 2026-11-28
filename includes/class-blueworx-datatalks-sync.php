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

		// A form is only made Active with a marketing consent box picked for it.
		$consent = $this->sanitize_consent_picks( $settings['sureforms_consent'] ?? array() );
		$forms   = array();
		foreach ( $this->sanitize_form_ids( $settings['sureforms_forms'] ?? array() ) as $form_id ) {
			$box = $this->chosen_consent_field( $form_id, array( 'sureforms_consent' => $consent ) );
			if ( ! empty( $box ) ) {
				$forms[] = $form_id;
				continue;
			}
			add_settings_error(
				'blueworx_datatalks_sync',
				'blueworx_form_' . $form_id,
				sprintf(
					/* translators: %s: form title */
					__( '%s was not made Active: choose its marketing consent checkbox first.', 'blueworx-client-wso' ),
					get_the_title( $form_id ) !== '' ? get_the_title( $form_id ) : '#' . $form_id
				)
			);
		}

		return array(
			'enabled'           => ! empty( $settings['enabled'] ) ? '1' : '0',
			'learndash_enabled' => ! empty( $settings['learndash_enabled'] ) ? '1' : '0',
			'sureforms_forms'   => $forms,
			'sureforms_consent' => $consent,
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
						</div>
					</div>

					<div class="blueworx-panel" id="blueworx-datatalks-forms">
						<div class="blueworx-panel-header">
							<div>
								<h2><?php echo esc_html__( 'Sign-up forms', 'blueworx-client-wso' ); ?></h2>
								<p><?php echo esc_html__( 'People who submit an Active form are added to WSO marketing in DataTalks. An Inactive form sends nothing. Choose each form’s marketing consent checkbox to make it Active.', 'blueworx-client-wso' ); ?></p>
							</div>
						</div>
						<div class="blueworx-panel-body">
							<?php $this->render_forms_picker( $settings ); ?>
						</div>
					</div>
				</div>
			</form>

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
					const toggles = document.querySelectorAll('input[name="<?php echo esc_js( self::OPTION_NAME ); ?>[enabled]"], input[name="<?php echo esc_js( self::OPTION_NAME ); ?>[learndash_enabled]"]');

					if (!toggles.length) {
						return;
					}

					toggles.forEach(function (toggle) {
						toggle.addEventListener('change', function () {
							const message = toggle.closest('.blueworx-toggle-control').querySelector('.blueworx-toggle-message');
							const formData = new FormData();
							formData.append('action', 'blueworx_datatalks_toggle');
							formData.append('nonce', '<?php echo esc_js( wp_create_nonce( 'blueworx_datatalks_toggle' ) ); ?>');
							formData.append('setting', toggle.name.indexOf('[learndash_enabled]') !== -1 ? 'learndash_enabled' : 'enabled');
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

		if ( ! in_array( $setting, array( 'enabled', 'learndash_enabled' ), true ) ) {
			wp_send_json_error();
		}

		$settings[ $setting ] = ! empty( $_POST['enabled'] ) ? '1' : '0';

		update_option( self::OPTION_NAME, $settings, false );
		wp_send_json_success( array( $setting => $settings[ $setting ] ) );
	}

	public function sync_new_user( int $user_id ): void {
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
	 */
	private function deliver( array $settings, array $payload, string $trigger, int $user_id, string $email ): void {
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
			return;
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
	 * form is on the Active list and has a required consent checkbox.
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

		$flat = array();
		$this->flatten_submission( $submission, '', $flat );

		$contact = $this->extract_contact( $form_id, $submission );

		if ( ! $this->has_marketing_consent( $form_id, $flat, $settings, $contact['rows'] ) ) {
			$this->add_history_record(
				array(
					'trigger' => $this->form_trigger( $form_id ),
					'status'  => 'Failed',
					'message' => 'The marketing consent box was not ticked in the submission, so nothing was sent.',
				)
			);
			return;
		}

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
	 *         found (see submitted_entries()), so the consent tick can be taken from the same row.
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

	private function collect_fields( array $blocks, string $repeaters = '' ): array {
		$fields = array();

		foreach ( $blocks as $block ) {
			$name = (string) ( $block['blockName'] ?? '' );
			$attr = is_array( $block['attrs'] ?? null ) ? $block['attrs'] : array();

			// SureForms' own blocks, and any other block that names a field with a slug: a site's
			// custom field shares a slug with the rest just the same, so it counts when checking.
			if ( strpos( $name, 'srfm/' ) === 0 || ( '' !== $name && is_string( $attr['slug'] ?? null ) && '' !== $attr['slug'] ) ) {
				$fields[] = array(
					'type'     => $name,
					'block_id' => strtolower( (string) ( $attr['block_id'] ?? '' ) ),
					'slug'     => strtolower( (string) ( $attr['slug'] ?? '' ) ),
					'label'    => (string) ( $attr['label'] ?? '' ),
					'required' => ! empty( $attr['required'] ),
					'checked'  => ! empty( $attr['checked'] ),
					'parent'   => $repeaters,
				);
			}

			if ( ! empty( $block['innerBlocks'] ) ) {
				$fields = array_merge( $fields, $this->collect_fields( $block['innerBlocks'], 'srfm/repeater' === $name ? $repeaters . '.' . str_replace( '/', '', strtolower( (string) ( $attr['block_id'] ?? '' ) ) ) : $repeaters ) );
			}
		}

		return $fields;
	}

	/**
	 * What was submitted for the given fields. SureForms names a submitted field
	 * after its block ID ("srfm-email-<id>-lbl-…-<slug>"); older versions use the
	 * slug alone, and then only a slug no other field shares. Names are matched
	 * exactly, never by a part of the name.
	 *
	 * @param array[]  $fields Fields to look up.
	 * @param string[] $types  Only fields of these block types (all when empty).
	 * @param string[] $flat   The flattened submission.
	 * @return string[] Values that were submitted and are not empty.
	 */
	private function submitted_values( array $fields, array $types, array $flat ): array {
		return array_column( $this->submitted_entries( $fields, $types, $flat ), 'value' );
	}

	/**
	 * Like submitted_values(), but each value comes with its row: the path in front of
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
			if ( '' !== $part && $this->name_is_field( $part, $field, $i > 1, $context ) ) {
				$row = implode( '/', array_slice( $parts, 0, $i ) );

				// A repeater that submits flat numbered names ("…-0", "…-1") puts each number in its own row.
				if ( '' !== $field['block_id'] && preg_match( '/^srfm-' . preg_quote( preg_replace( '#^srfm/#', '', (string) $field['type'] ), '/' ) . '-' . preg_quote( $field['block_id'], '/' ) . '-([0-9]+)$/', $part, $found ) ) {
					// Two repeaters' first rows are different rows: the repeater the field sits in is part of the row.
					$row .= ( '' !== (string) ( $field['parent'] ?? '' ) ? '/' . $field['parent'] : '' ) . '/' . $found[1];
				}

				return $row;
			}
		}

		return null;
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
	 * Active means: the admin ticked the form, it still exists, and the admin
	 * has identified a marketing consent checkbox on it that is still there.
	 */
	private function is_form_sendable( int $form_id, array $settings ): bool {
		return $form_id > 0
			&& in_array( $form_id, $this->sanitize_form_ids( $settings['sureforms_forms'] ?? array() ), true )
			&& get_post_type( $form_id ) === self::FORM_POST_TYPE
			&& ! empty( $this->chosen_consent_field( $form_id, $settings ) );
	}

	/**
	 * The checkboxes on a form that can be its marketing consent box: SureForms'
	 * GDPR block or a checkbox block, required, not ticked before the person
	 * touches the form (a box that starts ticked is not consent), and worded as
	 * agreement to marketing. Checked again on every sign-up, so a box whose
	 * wording changes stops qualifying.
	 *
	 * @return array[] Fields, as form_fields() returns them.
	 */
	private function consent_fields( int $form_id ): array {
		$filtered = $this->offered_checkboxes( $form_id );
		$defaults = array(
			'type'        => '',
			'block_id'    => '',
			'slug'        => '',
			'label'       => '',
			'required'    => false,
			'checked'     => false,
			'slug_unique' => false,
		);
		$eligible = array();
		$on_form  = $this->form_fields( $form_id );
		$slugs    = array_count_values( array_filter( array_column( $on_form, 'slug' ), 'strlen' ) );

		// Every field counts when checking a slug is shared: the ones on the form, and the ones
		// the site adds that are not on it. Only a box the form itself holds is not counted twice.
		foreach ( $filtered as $field ) {
			$field = array_merge( $defaults, $field );
			$slug  = strtolower( (string) $field['slug'] );
			$known = array_filter(
				$on_form,
				static function ( array $other ) use ( $field, $slug ): bool {
					return $other['type'] === $field['type'] && $other['block_id'] === strtolower( (string) $field['block_id'] ) && $other['slug'] === $slug;
				}
			);

			if ( '' !== $slug && empty( $known ) ) {
				$slugs[ $slug ] = ( $slugs[ $slug ] ?? 0 ) + 1;
			}
		}

		// The same rules for every box, built in or offered by a site.
		foreach ( $filtered as $field ) {
			$field             = array_merge( $defaults, $field );
			$field['block_id'] = strtolower( (string) $field['block_id'] );

			// A custom box with no block ID (older SureForms, or a site's own block) is named by
			// its slug in the submission. That is only safe when no other field shares the slug.
			if ( '' === (string) $field['block_id'] ) {
				$slug = strtolower( (string) $field['slug'] );

				$field['slug']        = $slug;
				$field['slug_unique'] = '' !== $slug && 1 === ( $slugs[ $slug ] ?? 0 );
			}

			// SureForms' GDPR block is always a required box; a checkbox is only when it is set to be.
			$required = $field['required'] || 'srfm/gdpr' === $field['type'];

			if ( $required && ! $field['checked'] && '' !== $this->consent_id( $field ) && $this->label_asks_for_marketing( (string) $field['label'] ) ) {
				$eligible[] = $field;
			}
		}

		return $eligible;
	}

	/**
	 * The checkboxes of the form that could be a consent box, plus any a site offers.
	 *
	 * @return array[] Fields as the `blueworx_datatalks_form_consent_fields` filter returns them.
	 */
	private function offered_checkboxes( int $form_id ): array {
		$fields = array_values(
			array_filter(
				$this->form_fields( $form_id ),
				static function ( array $field ): bool {
					return in_array( $field['type'], array( 'srfm/gdpr', 'srfm/checkbox' ), true );
				}
			)
		);

		/**
		 * Lets a site offer other checkboxes (a custom block, say) as the consent box.
		 * Each field needs a type, block_id, slug and label, and must be required, start
		 * unticked and be worded as agreement to marketing: the same rules as the
		 * built-in boxes. What the person submitted for it is checked on every sign-up.
		 *
		 * @param array[] $fields  The consent boxes found on the form.
		 * @param int     $form_id The SureForms form ID.
		 */
		$filtered = apply_filters( 'blueworx_datatalks_form_consent_fields', $fields, $form_id );

		return array_values( array_filter( is_array( $filtered ) ? $filtered : array(), 'is_array' ) );
	}

	/**
	 * The name a consent box is picked by: its block ID, or "slug:" and its slug when the
	 * box has no block ID and no other field shares the slug. The two kinds never collide.
	 */
	private function consent_id( array $field ): string {
		if ( ! empty( $field['block_id'] ) ) {
			// Plain characters only, so a block ID can never read as "slug:…".
			return preg_match( '/^[a-z0-9_-]+$/', (string) $field['block_id'] ) ? (string) $field['block_id'] : '';
		}

		return ! empty( $field['slug_unique'] ) ? 'slug:' . $field['slug'] : '';
	}

	/**
	 * Whether a checkbox's wording is an explicit agreement to hear from WSO: WSO is
	 * named as the sender in the same part of the wording that asks for marketing, news,
	 * offers or contact. "I am over 18", "I accept the WSO terms and agree to hear from
	 * my club", a box about some other organisation's updates, and a box worded as a
	 * refusal ("do not send me WSO marketing") do not count. A promise elsewhere in the
	 * wording ("WSO will never share my email") does not stop a clear opt-in qualifying.
	 */
	private function label_asks_for_marketing( string $label ): bool {
		$text = strtolower( trim( preg_replace( '/\s+/u', ' ', html_entity_decode( wp_strip_all_tags( $label ), ENT_QUOTES, 'UTF-8' ) ) ) );
		$text = str_replace( '’', "'", $text );

		if ( '' === $text ) {
			return false;
		}

		/**
		 * The names that mean the organisation in a consent box's wording.
		 *
		 * @param string[] $names Lower case names.
		 */
		$names = apply_filters( 'blueworx_datatalks_consent_organisation_names', array( 'wso', 'world squash officiating' ) );
		$names = array_values( array_filter( array_map( 'strtolower', array_map( 'strval', is_array( $names ) ? $names : array() ) ) ) );

		if ( empty( $names ) ) {
			return false;
		}

		// Longest first, so "world squash officiating" is read whole. Not WSO's partners, clubs or members.
		usort(
			$names,
			static function ( string $x, string $y ): int {
				return strlen( $y ) - strlen( $x );
			}
		);
		$name = '(?<![\p{L}\p{N}])(?:' . implode( '|', array_map( static fn( $n ) => preg_quote( $n, '/' ), $names ) ) . ')(?![\p{L}\p{N}])(?!(?:\'s)?\s+(?:partners?|sponsors?|affiliates?|clubs?|members?|third|sister))';

		$intent = '/marketing|newsletter|promotion|offers|\bnews\b|updates?\b|communications?|mailing list|subscrib|opt[- ]?in|hear from|in touch|keep me|(?:e-?mail|contact|message|text|call|write to|inform|notify) me\b|sign me up|(?:receive|get)\b.*\b(?:e-?mails?|messages?|information)/u';
		// A refusal to be contacted: "do not send me", "prefer not to receive". A promise about what WSO
		// will not do with the person's details ("never use my email for third-party marketing") is not one.
		$refuse = '/\b(?:no thanks|(?:do not|don\'t|dont) want|prefer not|rather not|opt me out)\b|\b(?:do not|don\'t|dont|never|not|no longer|would not|won\'t|without)\s+(?:[\p{L}\']+\s+){0,3}?(?:send me|send us|e-?mail me|e-?mail us|contact|message|text|call|receive|get|want|hear|keep me|inform|notify|write to|market)\b/u';
		$denied = '/\b(?:not|never|no|without)\b|n\'t/u';
		// Somebody other than WSO named as the sender: "from my club", "by our sponsors".
		$other = '/\b(?:from|by)\s+(?!(?:the\s+)?(?:' . $name . '|time to time|now on|e-?mail|text|sms|post|phone|letter)\b)/u';

		// Permission has to be given, in the same statement: "agree", "consent", "would like", "would love", "yes", "subscribe", "keep me ..." and the like.
		// "WSO will contact me to confirm my booking" says what to expect, not that the person agrees to marketing, and
		// an agreement in another sentence ("I agree to the privacy policy.") does not carry over.
		$grant = '/\b(?:agree[sd]?|accept(?:s|ed)?|accepte|consent[s]?|happy|willing|like|love|wish|glad|keen|delighted|pleased|interested|want|allow|permit|permission|authori[sz]e|yes|ok|okay|please|opt|subscribe|sign me up|keep me|add me|send me|stay in touch|keep in touch|oui|ja)\b/u';
		// Agreement to a policy or to terms, not to being contacted, and what the policy goes on to explain.
		$policy = '/\b(?:accept\w*|agree\w*|consent\w*|acknowledge\w*|understand\w*|read|have read)(?:\s+(?:to|with|that|and|the|our|your|my|these|those|all|of))*\s+(?:[\p{L}]+\s+){0,2}?(?:privacy|terms|conditions|polic(?:y|ies)|t&cs|notice|disclaimer)(?:\s+(?:policy|policies|and conditions|of use|notice|statement|terms))?\b(?:\s*,?\s*(?:which|that)\b[^,]*)?/u';
		// "I do not agree", "never consent": the permission itself is refused.
		$refused_grant = '/\b(?:not|never|no|don\'t|dont|won\'t|wouldn\'t)\s+(?:[\p{L}\']+\s+){0,2}?(?:agree|consent|accept|want|like|wish|happy|willing)\w*/u';
		// A message about the person's own booking, order or payment is a service message, not marketing, unless marketing is named too.
		$service   = '/\b(?:(?:my|your|the|a)\s+(?:booking|bookings|order|orders|registration|payment|payments|appointment|application|purchase|account)|booking|bookings|booked|confirm|confirms|confirmation|confirmations|receipt|receipts|invoice|invoices|reminder|reminders)\b/u';
		$marketing = '/marketing|newsletter|promotion|offers|\bnews\b|mailing list|\bsales?\b|discounts?|invitations?/u';
		// Somebody else as the subject of the contact: "my club may send me ...".
		$subject_other = '/\b(?:my|our|your|their)\s+(?!(?:' . $name . ')\b)(?:[\p{L}]+(?:\s+[\p{L}]+)?\s+(?:may|can|will|would|might|to|sending|emailing|contacting|messaging|texting|calling)\b|[\p{L}]+\'s\b)/u';
		// The contact has to be with the person: "email me", "keep us posted", not "notify the organisers".
		$verb  = '(?:e-?mail|contact|message|text|call|write to|inform|notify|update|send|keep)\b(?:\s+[\p{L}\']+){0,3}?\s+(?:me|us)\b';
		$modal = '/' . $name . '\s+(?:may|can)\s+(?:[\p{L}\']+\s+){0,3}?' . $verb . '/u';

		// Each statement on its own: a full stop, "but" or a new statement ends one ("and agree to...", ", I would like..."). A list ("newsletters and event invitations from WSO",
		// "news, offers & events") stays in one statement, and so does a bracket: what is in it belongs to the part around it.
		$starts = "i|we|you|agree|accept|consent|confirm|understand|acknowledge|certify|have|am|do|don't|please|never|not|no|will|would|they|it|that|this";
		// A promise in brackets ("we will never share your details") is not part of the opt-in; a refusal in brackets still is.
		$text       = preg_replace_callback(
			'/\(([^)]*)\)/u',
			static function ( array $m ) use ( $denied, $refuse ): string {
				$promise = preg_match( '/\byou(?:r|rs)?\b/u', $m[1] ) && ! preg_match( '/\b(?:i|me|my|us)\b/u', $m[1] );

				return ( $promise || ( preg_match( $denied, $m[1] ) && ! preg_match( $refuse, $m[1] ) ) ) ? ' ' : ' ' . $m[1] . ' ';
			},
			$text
		);
		$text       = str_replace( array( '(', ')' ), ' ', (string) $text );
		$statements = preg_split( '/[.;:!?\n–—]+| - |\b(?:but|while|whereas)\b|(?:,|&|\b(?:and|also|plus|or|as well as)\b)(?=\s*(?:' . $starts . ')\b)/u', $text );
		$optin      = false;

		foreach ( is_array( $statements ) ? $statements : array() as $statement ) {
			$statement = trim( $statement );

			if ( '' === $statement || ! preg_match( $intent, $statement ) ) {
				continue;
			}

			// A note addressed to the reader ("you can unsubscribe at any time") is neither an opt-in nor a refusal.
			if ( preg_match( '/\byou(?:r|rs)?\b/u', $statement ) && ! preg_match( '/\b(?:i|me|my|us)\b/u', $statement ) ) {
				continue;
			}

			// A statement that refuses contact ends it, whoever it names.
			if ( preg_match( $refuse, $statement ) ) {
				return false;
			}

			// "I do not agree to ...": no permission.
			if ( preg_match( $refused_grant, $statement ) ) {
				continue;
			}

			// What the person agrees to must be the contact: accepting a privacy policy, and what it explains, is not it.
			$agrees = (string) preg_replace( $policy, ' ', $statement );

			// The parts of a list that speak for WSO: a part about another sender (from my club, "my club may send me",
			// "my club's newsletter"), or a promise or condition ("WSO will never share my details"), is left out. The rest
			// is judged together, and the permission has to come from those parts too.
			$pool = array();
			foreach ( preg_split( '/,|&|\b(?:and|also|plus|or|as well as)\b/u', $agrees ) as $item ) {
				if ( '' !== trim( $item ) && ! preg_match( $other, $item ) && ! preg_match( $subject_other, $item ) && ! preg_match( $denied, $item ) ) {
					$pool[] = trim( $item );
				}
			}
			$mine = implode( ' | ', $pool );

			// "WSO may email me" gives permission itself, but not after a policy was accepted: that is not what was agreed to.
			$has_grant = (bool) preg_match( $grant, $mine );
			$has_modal = $agrees === $statement && preg_match( $modal, $mine );

			if ( '' === $mine || ( ! $has_grant && ! $has_modal ) ) {
				continue;
			}
			// Contact about a booking or an order, with no marketing named, is not an opt-in.
			if ( preg_match( $service, $mine ) && ! preg_match( $marketing, $mine ) ) {
				continue;
			}

			// WSO must be the sender, as in: from WSO, WSO marketing, WSO may email me, keep me posted on WSO, subscribe to WSO.
			if ( preg_match( $modal, $mine ) ) {
				$optin = true;
			} elseif (
				$has_grant && (
					preg_match( '/(?:from|by|de|du|d\')\s*(?:the\s+)?' . $name . '/u', $mine )
					|| preg_match( '/' . $name . '(?:\'s)?\s+(?:marketing|newsletters?|news|offers|updates|promotions?|promotional|communications?|mailing list|e-?mails?|messages?)\b/u', $mine )
					|| preg_match( '/' . $name . '\s+(?:to|will|would|might|could|shall)\s+(?:[\p{L}\']+\s+){0,3}?' . $verb . '/u', $mine )
					|| preg_match( '/' . $name . '\s+(?:sending|emailing|contacting|messaging|texting|calling|informing|notifying|updating)\s+(?:me|us)\b/u', $mine )
					|| preg_match( '/\b(?:keep|kept)\b.*\b(?:informed|posted|updated|up to date|in the loop)\b.*\b(?:about|on|of|with|by)\s+' . $name . '/u', $mine )
					|| preg_match( '/(?:subscribe|sign me up|opt[- ]?in)\b.{0,30}\b(?:to|for|with)\s+' . $name . '/u', $mine )
				)
			) {
				$optin = true;
			}
		}
		return $optin;
	}

	/**
	 * The consent box the admin picked for a form, or an empty array when none
	 * is picked or it is no longer on the form.
	 *
	 * @return array Field, as form_fields() returns it.
	 */
	private function chosen_consent_field( int $form_id, array $settings ): array {
		$picked = (string) ( $settings['sureforms_consent'][ $form_id ] ?? '' );

		if ( $picked === '' ) {
			return array();
		}

		foreach ( $this->consent_fields( $form_id ) as $field ) {
			if ( '' !== $this->consent_id( $field ) && $this->consent_id( $field ) === $picked ) {
				return $field;
			}
		}

		return array();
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
	 * Whether the person ticked the form's marketing consent checkbox in this
	 * submission. A box that is missing from the submission (hidden, or never
	 * ticked) is not consent, and neither is one that cannot be found. When the
	 * email came from a repeater row, only a tick in that row, or outside every
	 * repeater, counts: another row's tick is another person's consent.
	 *
	 * @param int      $form_id    The SureForms form ID.
	 * @param string[] $flat       The flattened submission.
	 * @param array    $settings   The sync settings.
	 * @param string[] $email_rows Rows the sign-up email was found in (empty when it was not read from the form,
	 *                             and then only a tick outside every repeater counts).
	 */
	private function has_marketing_consent( int $form_id, array $flat, array $settings, array $email_rows = array() ): bool {
		$field = $this->chosen_consent_field( $form_id, $settings );

		if ( empty( $field ) ) {
			return false;
		}

		// Every field of the form, the site's own boxes too: an exact block ID beats a numbered one.
		$known   = array(
			'type'     => '',
			'block_id' => '',
		);
		$context = array_merge(
			$this->form_fields( $form_id ),
			array_map(
				static function ( array $other ) use ( $known ): array {
					return array_merge( $known, $other );
				},
				$this->offered_checkboxes( $form_id )
			)
		);

		foreach ( $this->submitted_entries( array( $field ), array(), $flat, $context ) as $entry ) {
			if ( in_array( strtolower( $entry['value'] ), array( '0', 'false', 'off', 'no', 'unchecked' ), true ) ) {
				continue;
			}

			if ( $this->row_matches_email( $entry['row'], $email_rows ) ) {
				return true;
			}
		}

		return false;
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

	/**
	 * The consent box picked for each form, kept only where it is still a box the form can use.
	 *
	 * @param mixed $picks Form ID => block ID, as submitted.
	 * @return array<int,string>
	 */
	private function sanitize_consent_picks( $picks ): array {
		$clean = array();

		if ( ! is_array( $picks ) ) {
			return $clean;
		}

		foreach ( $picks as $form_id => $picked ) {
			$form_id = absint( $form_id );

			if ( $form_id < 1 || ! is_scalar( $picked ) || get_post_type( $form_id ) !== self::FORM_POST_TYPE ) {
				continue;
			}

			// The choice is kept exactly as the form offers it (a slug can hold characters like "%"):
			// it is compared with the eligible boxes, never rewritten.
			foreach ( $this->consent_fields( $form_id ) as $box ) {
				$id = $this->consent_id( $box );
				if ( '' !== $id && $id === strtolower( (string) $picked ) ) {
					$clean[ $form_id ] = $id;
					break;
				}
			}
		}

		return $clean;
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
					<th scope="col"><?php echo esc_html__( 'Marketing consent checkbox', 'blueworx-client-wso' ); ?></th>
					<th scope="col"><?php echo esc_html__( 'Status', 'blueworx-client-wso' ); ?></th>
				</tr>
			</thead>
			<tbody>
				<?php foreach ( $forms as $form ) : ?>
					<?php
					$form_id   = (int) $form->ID;
					$boxes     = $this->consent_fields( $form_id );
					$chosen    = $this->chosen_consent_field( $form_id, $settings );
					$is_active = ! empty( $chosen ) && in_array( $form_id, $active, true );
					/* translators: %d: form ID */
					$title = $form->post_title !== '' ? $form->post_title : sprintf( __( 'Form #%d', 'blueworx-client-wso' ), $form_id );
					?>
					<tr data-form-id="<?php echo esc_attr( (string) $form_id ); ?>">
						<td>
							<input type="checkbox" id="blueworx-form-<?php echo esc_attr( (string) $form_id ); ?>" name="<?php echo esc_attr( $name ); ?>" value="<?php echo esc_attr( (string) $form_id ); ?>" <?php checked( $is_active ); ?> <?php disabled( empty( $boxes ) ); ?>>
						</td>
						<td><label for="blueworx-form-<?php echo esc_attr( (string) $form_id ); ?>"><?php echo esc_html( $title ); ?></label></td>
						<td><?php echo esc_html( (string) $form_id ); ?></td>
						<td>
							<?php if ( empty( $boxes ) ) : ?>
								<?php echo esc_html__( 'None: needs a required checkbox that starts unticked', 'blueworx-client-wso' ); ?>
							<?php else : ?>
								<select name="<?php echo esc_attr( self::OPTION_NAME . '[sureforms_consent][' . $form_id . ']' ); ?>" aria-label="<?php echo esc_attr( sprintf( /* translators: %s: form title */ __( 'Marketing consent checkbox for %s', 'blueworx-client-wso' ), $title ) ); ?>">
									<option value=""><?php echo esc_html__( 'Choose the box', 'blueworx-client-wso' ); ?></option>
									<?php foreach ( $boxes as $box ) : ?>
										<option value="<?php echo esc_attr( $this->consent_id( $box ) ); ?>" <?php selected( $this->consent_id( $chosen ), $this->consent_id( $box ) ); ?>><?php echo esc_html( wp_strip_all_tags( (string) ( $box['label'] !== '' ? $box['label'] : $this->consent_id( $box ) ) ) ); ?></option>
									<?php endforeach; ?>
								</select>
							<?php endif; ?>
						</td>
						<td>
							<span class="blueworx-history-status blueworx-form-status <?php echo $is_active ? 'is-success is-active' : 'is-inactive'; ?>"><?php echo $is_active ? esc_html__( 'Active', 'blueworx-client-wso' ) : esc_html__( 'Inactive', 'blueworx-client-wso' ); ?></span>
						</td>
					</tr>
				<?php endforeach; ?>
			</tbody>
		</table>
		<p class="description"><?php echo esc_html__( 'For each form, choose the checkbox whose wording says the person agrees to marketing from WSO, tick the form, then save. Untick a form and save to take it off the Active list.', 'blueworx-client-wso' ); ?></p>
		<?php
	}

	private function get_settings(): array {
		$settings = get_option( self::OPTION_NAME, array() );

		return wp_parse_args(
			$settings,
			array(
				'enabled'           => '0',
				'learndash_enabled' => '0',
				'sureforms_forms'   => array(),
				'sureforms_consent' => array(),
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
