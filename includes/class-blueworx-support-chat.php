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
	 * Hooks registration.
	 */
	public function __construct() {
		add_action( 'wp_enqueue_scripts', array( $this, 'enqueue_widget' ) );
	}

	/**
	 * Loads the chat button's script on the public site. Never in wp-admin: this hook only runs on the site.
	 */
	public function enqueue_widget(): void {
		if ( ! BlueWorx_Feature_Registry::enabled( self::FEATURE ) ) {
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
