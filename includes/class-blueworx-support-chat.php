<?php
/**
 * The Handover support chat: the chat button on every page of the site.
 *
 * The embedded chat window is the wso/support-chat block (blocks/support-chat/). Both addresses live
 * here so there is one place to change them.
 *
 * @package BlueWorx_Client_WSO
 */

defined( 'ABSPATH' ) || exit;

/**
 * Loads the Handover chat widget script on the public site, unless it is switched off.
 */
class BlueWorx_Support_Chat {

	/**
	 * The feature switch on the BlueWorx Labs screen (see BlueWorx_Feature_Registry).
	 *
	 * @var string
	 */
	const FEATURE = 'support_chat';

	/**
	 * Script handle.
	 *
	 * @var string
	 */
	const HANDLE = 'wso-support-chat';

	/**
	 * The chat button's script, as sent by Handover.
	 *
	 * @var string
	 */
	const WIDGET_URL = 'https://handover.support/widget/v1mpQUvwYkpwcGZ8KA1N3mGA.js';

	/**
	 * The embedded chat window's address, as sent by Handover.
	 *
	 * @var string
	 */
	const EMBED_URL = 'https://wso.handover.support/?embed=1';

	/**
	 * The saved choice of who sees the chat button.
	 *
	 * @var string
	 */
	const AUDIENCE_OPTION = 'blueworx_support_chat_audience';

	/**
	 * Only signed-in users who can manage the site see the chat button. The default.
	 *
	 * @var string
	 */
	const AUDIENCE_ADMINS = 'admins';

	/**
	 * Every visitor sees the chat button.
	 *
	 * @var string
	 */
	const AUDIENCE_EVERYONE = 'everyone';

	/**
	 * Hooks registration.
	 */
	public function __construct() {
		add_action( 'wp_enqueue_scripts', array( $this, 'enqueue_widget' ) );
		add_action( 'admin_init', array( $this, 'register_audience_setting' ) );
	}

	/**
	 * The two choices for who sees the chat, value => label.
	 *
	 * @return array<string, string>
	 */
	public static function audiences(): array {
		return array(
			self::AUDIENCE_ADMINS   => __( 'Admins only', 'blueworx-client-wso' ),
			self::AUDIENCE_EVERYONE => __( 'Everyone', 'blueworx-client-wso' ),
		);
	}

	/**
	 * Who sees the chat now. Anything saved that is not "Everyone" (nothing saved, or a value we do not know)
	 * means admins only, so a site updating from an earlier version hides the chat from visitors straight away.
	 */
	public static function audience(): string {
		return self::AUDIENCE_EVERYONE === get_option( self::AUDIENCE_OPTION, self::AUDIENCE_ADMINS )
			? self::AUDIENCE_EVERYONE
			: self::AUDIENCE_ADMINS;
	}

	/**
	 * Cleans the saved choice: only the two known values are kept.
	 *
	 * @param mixed $value Raw value from the settings form.
	 */
	public static function sanitize_audience( $value ): string {
		return self::AUDIENCE_EVERYONE === $value ? self::AUDIENCE_EVERYONE : self::AUDIENCE_ADMINS;
	}

	/**
	 * Saves the choice together with the BlueWorx Labs feature switches (same settings group, same form).
	 */
	public function register_audience_setting(): void {
		register_setting(
			BlueWorx_Feature_Registry::OPTION,
			self::AUDIENCE_OPTION,
			array(
				'type'              => 'string',
				'default'           => self::AUDIENCE_ADMINS,
				'sanitize_callback' => array( self::class, 'sanitize_audience' ),
			)
		);
	}

	/**
	 * Whether the person asking should be given the chat button, by the saved choice.
	 */
	private function visitor_may_see_chat(): bool {
		if ( self::AUDIENCE_EVERYONE === self::audience() ) {
			return true;
		}
		return is_user_logged_in() && current_user_can( 'manage_options' );
	}

	/**
	 * Loads the chat button's script on the public site. Never in wp-admin: this hook only runs on the site.
	 */
	public function enqueue_widget(): void {
		if ( ! BlueWorx_Feature_Registry::enabled( self::FEATURE ) || ! $this->visitor_may_see_chat() ) {
			return;
		}

		wp_enqueue_script(
			self::HANDLE,
			self::WIDGET_URL,
			array(),
			null, // phpcs:ignore WordPress.WP.EnqueuedResourceParameters.MissingVersion -- Someone else's script: Handover versions it in the address, and a ?ver= would only break its caching.
			array(
				'in_footer' => true,
				'strategy'  => 'async',
			)
		);
	}
}
