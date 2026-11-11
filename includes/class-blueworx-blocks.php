<?php
/**
 * Registers the page section blocks and the styles and editor helper they share.
 *
 * @package BlueWorx_Client_WSO
 */

defined( 'ABSPATH' ) || exit;

/**
 * Section blocks for building product pages in the block editor.
 */
class BlueWorx_Blocks {

	/**
	 * Folder names under blocks/. A folder that is not there yet is skipped.
	 *
	 * @var string[]
	 */
	const SECTIONS = array(
		'section-hero',
		'section-statement',
		'section-proof',
		'section-steps',
		'section-framework',
		'section-options',
		'section-cta',
		'section-related',
	);

	/**
	 * Hooks registration.
	 */
	public function __construct() {
		add_action( 'init', array( $this, 'register' ) );
		add_filter( 'register_block_type_args', array( $this, 'add_shared_styles' ), 10, 2 );
	}

	/**
	 * Registers the shared assets, then each block.
	 */
	public function register(): void {
		$url = BLUEWORX_CLIENT_WSO_URL . 'blocks/';
		$ver = BLUEWORX_CLIENT_WSO_VERSION;

		wp_register_style( 'wso-block-tokens', $url . 'tokens.css', array(), $ver );
		wp_register_style( 'wso-block-section', $url . 'shared/section.css', array( 'wso-block-tokens' ), $ver );
		wp_register_script(
			'wso-blocks-editor',
			$url . 'shared/editor.js',
			array( 'wp-blocks', 'wp-block-editor', 'wp-components', 'wp-element', 'wp-i18n' ),
			$ver,
			true
		);

		foreach ( self::SECTIONS as $name ) {
			$dir = BLUEWORX_CLIENT_WSO_DIR . 'blocks/' . $name;
			if ( is_dir( $dir ) ) {
				register_block_type( $dir );
			}
		}
	}

	/**
	 * Limits rich-text attributes to inline markup, so a heading or paragraph never holds blocks.
	 *
	 * @param string $html Markup typed into a rich-text field.
	 * @return string
	 */
	public static function inline_html( string $html ): string {
		return wp_kses(
			$html,
			array(
				'em'     => array(),
				'strong' => array(),
				'i'      => array(),
				'b'      => array(),
				'br'     => array(),
				'a'      => array(
					'href'   => true,
					'target' => true,
					'rel'    => true,
				),
			)
		);
	}

	/**
	 * Puts the shared styles ahead of each section block's own, on the page and in the editor.
	 *
	 * @param array  $args       Block arguments.
	 * @param string $block_type Block name.
	 * @return array
	 */
	public function add_shared_styles( array $args, string $block_type ): array {
		if ( 0 === strpos( $block_type, 'wso/section-' ) ) {
			$existing              = isset( $args['style_handles'] ) ? (array) $args['style_handles'] : array();
			$args['style_handles'] = array_values( array_unique( array_merge( array( 'wso-block-section' ), $existing ) ) );
		}

		return $args;
	}
}
