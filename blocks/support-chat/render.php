<?php
/**
 * The support chat window, drawn on the server.
 *
 * @package BlueWorx_Client_WSO
 */

defined( 'ABSPATH' ) || exit;

// The window's look is set on the frame and its box themselves, so it is right the moment it appears and no stylesheet is
// loaded on the page. The box takes the full width of whatever holds it, a Row or Group included.
?>
<div <?php echo get_block_wrapper_attributes( array( 'class' => 'wso-support-chat', 'style' => 'width:100%;max-width:none;flex:1 1 100%;min-width:0' ) ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Escaped by core. ?>>
	<iframe class="wso-support-chat__frame" src="<?php echo esc_url( BlueWorx_Support_Chat::EMBED_URL ); ?>" title="<?php echo esc_attr__( 'Support chat', 'blueworx-client-wso' ); ?>" width="100%" height="640" style="display:block;width:100%;height:640px;border:0;border-radius:12px" loading="lazy"></iframe>
</div>
