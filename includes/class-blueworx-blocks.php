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

		$this->register_patterns();
	}

	/**
	 * Offers the two whole pages in the editor's pattern inserter.
	 */
	private function register_patterns(): void {
		if ( ! function_exists( 'register_block_pattern' ) ) {
			return;
		}

		register_block_pattern_category(
			'wso-pages',
			array( 'label' => __( 'WSO pages', 'blueworx-client-wso' ) )
		);

		$pages = array(
			'wso/page-event-management' => array( 'event-management', __( 'Event Management page', 'blueworx-client-wso' ) ),
			'wso/page-appraisals'       => array( 'appraisals', __( 'Appraisals page', 'blueworx-client-wso' ) ),
		);

		foreach ( $pages as $name => $page ) {
			$file = BLUEWORX_CLIENT_WSO_DIR . 'blocks/patterns/' . $page[0] . '.php';
			if ( ! is_readable( $file ) ) {
				continue;
			}
			register_block_pattern(
				$name,
				array(
					'title'      => $page[1],
					'categories' => array( 'wso-pages' ),
					'blockTypes' => array(),
					'content'    => include $file,
				)
			);
		}
	}

	/**
	 * A block as saved in a page: its name and attributes, escaped the way core saves them.
	 *
	 * @param string $name       Block name.
	 * @param array  $attributes Attribute values.
	 * @return string
	 */
	public static function block_markup( string $name, array $attributes ): string {
		if ( function_exists( 'serialize_block_attributes' ) ) {
			$json = serialize_block_attributes( $attributes );
		} else {
			$json = preg_replace( '/--/', '\\u002d\\u002d', (string) wp_json_encode( $attributes, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE ) );
			$json = str_replace( array( '<', '>', '&', '\\"' ), array( '\\u003c', '\\u003e', '\\u0026', '\\u0022' ), (string) $json );
		}

		return '<!-- wp:' . $name . ' ' . $json . ' /-->';
	}

	/**
	 * A text attribute as trimmed text: anything that is not a string or number is empty.
	 *
	 * @param mixed $value Attribute value.
	 * @return string
	 */
	public static function text_value( $value ): string {
		return is_string( $value ) || is_numeric( $value ) ? trim( (string) $value ) : '';
	}

	/**
	 * A multi-line string as a list of lines: split on any line ending, each trimmed, blank lines dropped.
	 * Anything that is not a string gives an empty list. A line that is just "0" is kept.
	 *
	 * @param mixed $value A string with one item per line.
	 * @return string[]
	 */
	public static function lines( $value ): array {
		if ( ! is_string( $value ) ) {
			return array();
		}
		$lines = preg_split( '/\R/u', $value );
		if ( false === $lines ) {
			$lines = preg_split( '/\R/', $value );
		}
		$lines = array_map( 'trim', (array) $lines );
		return array_values(
			array_filter(
				$lines,
				static function ( $line ) {
					return '' !== $line;
				}
			)
		);
	}

	/**
	 * Cleans a list attribute: a list of arrays holding exactly the given keys, each a trimmed string.
	 * Skips anything that is not an array and items whose every field is empty.
	 *
	 * @param mixed    $value List attribute value.
	 * @param string[] $keys  The fields each item holds.
	 * @return array[]
	 */
	public static function list_items( $value, array $keys ): array {
		$items = array();
		if ( ! is_array( $value ) ) {
			return $items;
		}
		foreach ( $value as $raw ) {
			if ( ! is_array( $raw ) ) {
				continue;
			}
			$item = array();
			foreach ( $keys as $key ) {
				$item[ $key ] = self::text_value( isset( $raw[ $key ] ) ? $raw[ $key ] : '' );
			}
			if ( '' !== implode( '', $item ) ) {
				$items[] = $item;
			}
		}
		return $items;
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
