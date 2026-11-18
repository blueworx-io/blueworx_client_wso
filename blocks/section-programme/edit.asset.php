<?php
/**
 * What edit.js needs loaded first. Hand-written because there is no build step.
 *
 * @package BlueWorx_Client_WSO
 */

return array(
	'dependencies' => array( 'wso-blocks-editor', 'wp-blocks', 'wp-block-editor', 'wp-components', 'wp-element', 'wp-i18n', 'wp-server-side-render' ),
	'version'      => BLUEWORX_CLIENT_WSO_VERSION,
);
