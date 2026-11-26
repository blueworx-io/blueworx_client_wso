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
		'section-intro',
		'section-catalogue',
		'section-addons',
		'section-programme',
		'section-process',
		'section-testimonials',
		'section-request',
	);

	/**
	 * The brand typeface. The same handle and address as the strategy page uses, so a page holding
	 * both asks for the font once.
	 *
	 * @var string
	 */
	const INTER_HANDLE = 'blueworx-inter';

	/**
	 * Where Inter is loaded from (Google Fonts; there are no local font files).
	 *
	 * @var string
	 */
	const INTER_URL = 'https://fonts.googleapis.com/css2?family=Inter:wght@400;500;600;700&display=swap';

	/**
	 * Hooks registration.
	 */
	public function __construct() {
		add_action( 'init', array( $this, 'register' ) );
		add_filter( 'register_block_type_args', array( $this, 'add_shared_styles' ), 10, 2 );
		add_action( 'wp_enqueue_scripts', array( $this, 'drop_unused_styles' ), 100 );
		add_filter( 'hello_elementor_page_title', array( $this, 'hide_theme_page_title' ) );
		add_filter( 'default_content', array( $this, 'fill_new_page' ), 10, 2 );
		add_filter( 'default_title', array( $this, 'title_new_page' ), 10, 2 );
		add_filter( 'surerank_post_analyzer_content', array( $this, 'analyser_content' ), 10, 2 );
	}

	/**
	 * Registers the shared assets, then each block.
	 */
	public function register(): void {
		$url = BLUEWORX_CLIENT_WSO_URL . 'blocks/';
		$ver = BLUEWORX_CLIENT_WSO_VERSION;

		if ( ! wp_style_is( self::INTER_HANDLE, 'registered' ) ) {
			wp_register_style(
				self::INTER_HANDLE,
				self::INTER_URL,
				array(),
				null // phpcs:ignore WordPress.WP.EnqueuedResourceParameters.MissingVersion -- Deliberately unversioned: Google serves its own cache headers and a ?ver= would only bust them.
			);
		}
		// The theme's names for colours, fonts and text sizes: the one file that defines them, so moving to the theme means deleting it.
		wp_register_style( 'wso-theme-names', BLUEWORX_CLIENT_WSO_URL . 'assets/theme-names.css', array( self::INTER_HANDLE ), $ver );
		wp_register_style( 'wso-block-tokens', $url . 'tokens.css', array( 'wso-theme-names' ), $ver );
		wp_register_style( 'wso-block-section', $url . 'shared/section.css', array( 'wso-block-tokens' ), $ver );
		wp_register_script(
			'wso-blocks-editor',
			$url . 'shared/editor.js',
			array( 'wp-blocks', 'wp-block-editor', 'wp-components', 'wp-element', 'wp-i18n', 'wp-server-side-render' ),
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
	 * The whole pages on offer: in the editor's pattern inserter, and on the Content screen as a
	 * starting point for a new page. Each key names its file under blocks/patterns/.
	 *
	 * @return array<string, array{label: string, title: string, description: string}>
	 */
	public static function layouts(): array {
		return array(
			'event-management' => array(
				'label'       => __( 'Event Management page', 'blueworx-client-wso' ),
				'title'       => __( 'Event Management', 'blueworx-client-wso' ),
				'description' => __( 'How WSO appoints and looks after the referees for an event.', 'blueworx-client-wso' ),
			),
			'appraisals'       => array(
				'label'       => __( 'Appraisals page', 'blueworx-client-wso' ),
				'title'       => __( 'Appraisals', 'blueworx-client-wso' ),
				'description' => __( 'In-person and online appraisals for referees.', 'blueworx-client-wso' ),
			),
			'workshops'        => array(
				'label'       => __( 'Workshops page', 'blueworx-client-wso' ),
				'title'       => __( 'Workshops', 'blueworx-client-wso' ),
				'description' => __( 'A catalogue of WSO workshops, with add-ons, booking steps and a request form.', 'blueworx-client-wso' ),
			),
		);
	}

	/**
	 * A layout's sections as saved in a page, or '' for a layout this plugin does not have.
	 *
	 * @param string $key Layout key.
	 * @return string
	 */
	public static function layout_content( string $key ): string {
		if ( ! isset( self::layouts()[ $key ] ) ) {
			return '';
		}
		$file = BLUEWORX_CLIENT_WSO_DIR . 'blocks/patterns/' . $key . '.php';

		return is_readable( $file ) ? (string) include $file : '';
	}

	/**
	 * The layout a new page was asked to start from (the Content screen's "Create a page" link),
	 * or '' when none was, or the person cannot make pages.
	 *
	 * @param mixed $post The new post.
	 * @return string
	 */
	private static function requested_layout( $post ): string {
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Only picks what a new, unsaved page starts with.
		$key = isset( $_GET['wso_layout'] ) ? sanitize_key( wp_unslash( $_GET['wso_layout'] ) ) : '';
		if ( '' === $key || ! isset( self::layouts()[ $key ] ) ) {
			return '';
		}
		if ( ! ( $post instanceof WP_Post ) || 'page' !== $post->post_type || ! current_user_can( 'edit_pages' ) ) {
			return '';
		}

		return $key;
	}

	/**
	 * Fills a new page with the layout it was started from.
	 *
	 * @param string $content Default content.
	 * @param mixed  $post    The new post.
	 * @return string
	 */
	public function fill_new_page( $content, $post = null ) {
		$key = self::requested_layout( $post );

		return '' === $key ? $content : self::layout_content( $key );
	}

	/**
	 * Titles a new page after the layout it was started from.
	 *
	 * @param string $title Default title.
	 * @param mixed  $post  The new post.
	 * @return string
	 */
	public function title_new_page( $title, $post = null ) {
		$key = self::requested_layout( $post );

		return '' === $key ? $title : self::layouts()[ $key ]['title'];
	}

	/**
	 * Pages (drafts and published, not in the bin) holding any of the page sections, newest first.
	 *
	 * @return WP_Post[]
	 */
	public static function pages_using_sections(): array {
		global $wpdb;

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- A search inside page content, which WP_Query cannot do; read only on the Content screen.
		$ids = $wpdb->get_col(
			$wpdb->prepare(
				"SELECT ID FROM {$wpdb->posts} WHERE post_type = 'page' AND post_status NOT IN ( 'trash', 'auto-draft', 'inherit' ) AND post_content LIKE %s ORDER BY post_date DESC",
				'%' . $wpdb->esc_like( '<!-- wp:wso/section-' ) . '%'
			)
		);

		return array_values( array_filter( array_map( 'get_post', array_map( 'intval', (array) $ids ) ) ) );
	}

	/**
	 * Offers the whole pages in the editor's pattern inserter.
	 */
	private function register_patterns(): void {
		if ( ! function_exists( 'register_block_pattern' ) ) {
			return;
		}

		register_block_pattern_category(
			'wso-pages',
			array( 'label' => __( 'WSO pages', 'blueworx-client-wso' ) )
		);

		foreach ( self::layouts() as $key => $layout ) {
			$content = self::layout_content( $key );
			if ( '' === $content ) {
				continue;
			}
			register_block_pattern(
				'wso/page-' . $key,
				array(
					'title'      => $layout['label'],
					'categories' => array( 'wso-pages' ),
					'blockTypes' => array(),
					'content'    => $content,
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
	 * A section's anchor as an id: lower case, hyphens, nothing else. Empty when not given.
	 *
	 * @param mixed $value Attribute value.
	 * @return string
	 */
	public static function anchor( $value ): string {
		return sanitize_title( self::text_value( $value ) );
	}

	/**
	 * Wrapper attributes for a section: its classes, and its anchor as the id when it has one.
	 *
	 * @param string $classes The section's classes.
	 * @param mixed  $anchor  The anchor attribute.
	 * @return string
	 */
	public static function wrapper( string $classes, $anchor = '' ): string {
		$extra = array( 'class' => $classes );
		$id    = self::anchor( $anchor );
		if ( '' !== $id ) {
			$extra['id'] = $id;
		}

		return get_block_wrapper_attributes( $extra );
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
	 * A list of words: an array of strings, as the editor's list field saves it. Each is trimmed, blanks
	 * are dropped, and a "0" is kept. A page saved before the list field existed holds one string with an
	 * item on each line, and that still reads as the same list, so nothing already built changes.
	 *
	 * @param mixed $value List attribute value.
	 * @return string[]
	 */
	public static function text_list( $value ): array {
		if ( is_string( $value ) ) {
			return self::lines( $value );
		}
		if ( ! is_array( $value ) ) {
			return array();
		}

		return array_values(
			array_filter(
				array_map( array( self::class, 'text_value' ), $value ),
				static function ( $text ) {
					return '' !== $text;
				}
			)
		);
	}

	/**
	 * A list of pairs, such as price tiers: an array of objects holding the two given keys, as the editor's
	 * list field saves them. Items with neither field filled in are dropped. A page saved before the list
	 * field existed holds one string with a "First | Second" line for each pair, and that still reads as the
	 * same list; a line with no bar goes into the field at $bare.
	 *
	 * @param mixed    $value List attribute value.
	 * @param string[] $keys  The two fields each pair holds.
	 * @param int      $bare  Which of the two a legacy line with no "|" belongs in: 0 or 1.
	 * @return array<int, array<string, string>>
	 */
	public static function pair_list( $value, array $keys, int $bare = 0 ): array {
		$pairs = array();

		if ( is_string( $value ) ) {
			foreach ( self::lines( $value ) as $line ) {
				$parts = explode( '|', $line, 2 );
				$pair  = array_fill_keys( $keys, '' );
				if ( isset( $parts[1] ) ) {
					$pair[ $keys[0] ] = trim( $parts[0] );
					$pair[ $keys[1] ] = trim( $parts[1] );
				} else {
					$pair[ $keys[ $bare ] ] = trim( $parts[0] );
				}
				$pairs[] = $pair;
			}
			return $pairs;
		}

		foreach ( is_array( $value ) ? $value : array() as $raw ) {
			if ( ! is_array( $raw ) ) {
				continue;
			}
			$pair = array();
			foreach ( $keys as $key ) {
				$pair[ $key ] = self::text_value( $raw[ $key ] ?? '' );
			}
			if ( '' !== implode( '', $pair ) ) {
				$pairs[] = $pair;
			}
		}

		return $pairs;
	}

	/**
	 * Cleans a list attribute: a list of arrays holding exactly the given keys, each a trimmed string.
	 * Skips anything that is not an array and items whose every field is empty.
	 *
	 * A key named in $readers holds a list inside the item rather than one string, and is read by the callable
	 * given for it (text_list() for a list of words), which returns an array.
	 *
	 * @param mixed                   $value   List attribute value.
	 * @param string[]                $keys    The fields each item holds.
	 * @param array<string, callable> $readers Reader for each field that holds a list.
	 * @return array[]
	 */
	public static function list_items( $value, array $keys, array $readers = array() ): array {
		$items = array();
		if ( ! is_array( $value ) ) {
			return $items;
		}
		foreach ( $value as $raw ) {
			if ( ! is_array( $raw ) ) {
				continue;
			}
			$item  = array();
			$empty = true;
			foreach ( $keys as $key ) {
				if ( isset( $readers[ $key ] ) ) {
					$item[ $key ] = (array) call_user_func( $readers[ $key ], $raw[ $key ] ?? array() );
					$empty        = $empty && ! $item[ $key ];
				} else {
					$item[ $key ] = self::text_value( isset( $raw[ $key ] ) ? $raw[ $key ] : '' );
					$empty        = $empty && '' === $item[ $key ];
				}
			}
			if ( ! $empty ) {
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

	/**
	 * On a site that loads every block's styles on every page (a classic theme on WordPress before
	 * 6.8, or a site that opts out of loading them on demand), takes the sections' styles and font
	 * off pages that do not hold a section. Never in wp-admin or the editor.
	 *
	 * A section drawn from somewhere other than the page's own content still gets its styles:
	 * WordPress asks for a block's styles again when it draws the block.
	 */
	public function drop_unused_styles(): void {
		if ( is_admin() || self::styles_load_on_demand() || self::page_has_sections() ) {
			return;
		}

		foreach ( self::style_handles() as $handle ) {
			wp_dequeue_style( $handle );
		}
	}

	/**
	 * Hello Elementor prints the page's title as a heading above the content. A page that opens
	 * with a hero already has its h1 there, so the theme's title is switched off for it.
	 *
	 * @param mixed $show Whether the theme shows the title.
	 * @return mixed
	 */
	public function hide_theme_page_title( $show ) {
		if ( ! $show || ! is_singular() ) {
			return $show;
		}

		$post = get_queried_object();
		if ( $post instanceof WP_Post && self::has_visible_hero( $post ) ) {
			return false;
		}

		return $show;
	}

	/**
	 * Whether a page holds a hero section that is shown. A hero hidden in the editor draws nothing, so the
	 * page keeps its theme title as its main heading.
	 *
	 * @param WP_Post $post The page.
	 * @return bool
	 */
	private static function has_visible_hero( WP_Post $post ): bool {
		if ( ! has_block( 'wso/section-hero', $post ) ) {
			return false;
		}
		foreach ( parse_blocks( $post->post_content ) as $block ) {
			if ( 'wso/section-hero' === $block['blockName'] && false !== ( $block['attrs']['metadata']['blockVisibility'] ?? null ) ) {
				return true;
			}
		}

		return false;
	}

	/**
	 * Gives SureRank the words the page shows. The sections are drawn on the server and the page saves
	 * only their block comments, which SureRank strips as markup, so its focus keyword check would find
	 * no words at all. A section hidden in the editor is left out, as it is on the page.
	 *
	 * @param mixed $content The post content SureRank is about to read.
	 * @param mixed $post    The post.
	 * @return mixed
	 */
	public function analyser_content( $content, $post = null ) {
		if ( ! is_string( $content ) || ! ( $post instanceof WP_Post ) || false === strpos( $content, '<!-- wp:wso/section-' ) ) {
			return $content;
		}

		// The sections read the page they are drawn on, so the post is set while they draw and put back after.
		$previous        = $GLOBALS['post'] ?? null;
		$GLOBALS['post'] = $post; // phpcs:ignore WordPress.WP.GlobalVariablesOverride.Prohibited -- Put back below.
		try {
			return do_blocks( $content );
		} finally {
			$GLOBALS['post'] = $previous; // phpcs:ignore WordPress.WP.GlobalVariablesOverride.Prohibited -- Put back.
		}
	}

	/**
	 * Whether WordPress loads block styles only for the blocks a page draws.
	 *
	 * @return bool
	 */
	private static function styles_load_on_demand(): bool {
		if ( function_exists( 'wp_should_load_block_assets_on_demand' ) ) {
			return wp_should_load_block_assets_on_demand();
		}

		return wp_should_load_separate_core_block_assets();
	}

	/**
	 * Whether the page being viewed holds a section block in its content.
	 *
	 * @return bool
	 */
	private static function page_has_sections(): bool {
		if ( ! is_singular() ) {
			return false;
		}

		$post = get_queried_object();
		return $post instanceof WP_Post && false !== strpos( (string) $post->post_content, '<!-- wp:wso/section-' );
	}

	/**
	 * Every stylesheet the section blocks load, as WordPress registered them.
	 *
	 * @return string[]
	 */
	private static function style_handles(): array {
		$handles = array( 'wso-theme-names', 'wso-block-tokens', 'wso-block-section' );
		foreach ( WP_Block_Type_Registry::get_instance()->get_all_registered() as $name => $block_type ) {
			if ( 0 === strpos( $name, 'wso/section-' ) ) {
				$handles = array_merge( $handles, (array) $block_type->style_handles );
			}
		}

		return array_values( array_unique( $handles ) );
	}
}
