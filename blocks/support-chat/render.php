<?php
/**
 * The support chat window, drawn on the server.
 *
 * @package BlueWorx_Client_WSO
 */

defined( 'ABSPATH' ) || exit;

// The window's look is set on the frame itself, so it is right the moment it appears and no stylesheet is loaded on the page.
?>
<div <?php echo get_block_wrapper_attributes( array( 'class' => 'wso-support-chat' ) ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Escaped by core. ?>>
	<iframe class="wso-support-chat__frame" src="<?php echo esc_url( BlueWorx_Support_Chat::EMBED_URL ); ?>" title="<?php echo esc_attr__( 'Support chat', 'blueworx-client-wso' ); ?>" width="100%" height="640" style="display:block;width:100%;height:640px;border:0;border-radius:12px" loading="lazy"></iframe>
</div>
