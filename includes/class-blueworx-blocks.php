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
	 * Folder names under blocks/: the page sections, and the support chat window. A folder that is not there yet is skipped.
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
		'section-jumpbar',
		'section-courses',
		'section-spotlight',
		'support-chat',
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
	 * Pages (by slug) drawn to their own Figma design, on top of the shared section styles. Each
	 * loads the stylesheet blocks/<slug>-design.css, and only on that page.
	 *
	 * @var string[]
	 */
	const DESIGN_PAGES = array( 'appraisals' );

	/**
	 * The Event Management intro heading as the first layout (1.19.1, 13 Nov) saved it: the blue on the middle words.
	 *
	 * @var string
	 */
	const EVENT_INTRO_FIRST = 'A hassle-free, <strong>single-fee, turnkey solution</strong> for appointing referees — to make the process as seamless as possible.';

	/**
	 * The same words as the design has them: the blue on the closing line, which starts a new line.
	 *
	 * @var string
	 */
	const EVENT_INTRO_CURRENT = 'A hassle-free, single-fee, turnkey solution for appointing referees<br><strong>— to make the process as seamless as possible.</strong>';

	/**
	 * The screen sizes WordPress's Hide can name.
	 *
	 * @var string[]
	 */
	const SIZES = array( 'mobile', 'tablet', 'desktop' );

	/**
	 * Hooks registration.
	 */
	public function __construct() {
		add_action( 'init', array( $this, 'register' ) );
		add_filter( 'register_block_type_args', array( $this, 'add_shared_styles' ), 10, 2 );
		add_filter( 'block_type_metadata', array( $this, 'add_asset_version' ) );
		add_action( 'enqueue_block_editor_assets', array( $this, 'print_form_choices' ) );
		add_action( 'wp_enqueue_scripts', array( $this, 'enqueue_page_design' ), 20 );
		add_filter( 'render_block', array( $this, 'mark_event_page' ), 10, 2 );
		add_filter( 'render_block_data', array( $this, 'update_event_intro' ), 10, 1 );
		add_action( 'wp_enqueue_scripts', array( $this, 'drop_unused_styles' ), 100 );
		add_filter( 'hello_elementor_page_title', array( $this, 'hide_theme_page_title' ) );
		add_action( 'wp_head', array( $this, 'print_title_swap_style' ), 20 );
		add_filter( 'default_content', array( $this, 'fill_new_page' ), 10, 2 );
		add_filter( 'default_title', array( $this, 'title_new_page' ), 10, 2 );
		add_filter( 'surerank_post_analyzer_content', array( $this, 'analyser_content' ), 10, 2 );
		add_filter( 'blueworx_page_source', array( $this, 'page_source' ), 10, 2 );
	}

	/**
	 * The SureForms forms the request section can offer, by name, for its settings dropdown.
	 * SureForms off (no form post type) gives an empty list and false, so the editor shows a note.
	 *
	 * @return array{available: bool, forms: array<int, array{id: int, title: string}>}
	 */
	public static function form_choices(): array {
		if ( ! post_type_exists( 'sureforms_form' ) ) {
			return array(
				'available' => false,
				'forms'     => array(),
			);
		}

		$posts = get_posts(
			array(
				'post_type'      => 'sureforms_form',
				'post_status'    => 'publish',
				'posts_per_page' => -1,
				'orderby'        => 'title',
				'order'          => 'ASC',
				'no_found_rows'  => true,
			)
		);

		$name = static fn( $form ): string => trim( wp_specialchars_decode( wp_strip_all_tags( $form->post_title ), ENT_QUOTES ) );
		$seen = array_count_values( array_map( $name, $posts ) );

		$forms = array();
		foreach ( $posts as $form ) {
			$title = $name( $form );
			if ( '' === $title ) {
				/* translators: %d: a form's ID, shown when the form has no title. */
				$title = sprintf( __( 'Form %d (no title)', 'blueworx-client-wso' ), $form->ID );
			}
			if ( '' !== $name( $form ) && ( $seen[ $name( $form ) ] ?? 0 ) > 1 ) {
				/* translators: 1: a form's name, 2: its ID, shown when two forms share a name. */
				$title = sprintf( __( '%1$s (form %2$d)', 'blueworx-client-wso' ), $title, $form->ID );
			}
			$forms[] = array(
				'id'    => (int) $form->ID,
				'title' => $title,
			);
		}

		return array(
			'available' => true,
			'forms'     => $forms,
		);
	}

	/**
	 * Hands the form list to the editor, ahead of the shared editor script.
	 */
	public function print_form_choices(): void {
		if ( ! current_user_can( 'edit_posts' ) && ! current_user_can( 'edit_pages' ) ) {
			return;
		}
		wp_add_inline_script(
			'wso-blocks-editor',
			'window.wsoFormChoices = ' . wp_json_encode( self::form_choices(), JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT ) . ';',
			'before'
		);
	}

	/**
	 * Labels pages built from the WSO page sections in the Pages list's Source column (added by the Labs plugin).
	 * Labs also stops a labelled page being binned or deleted.
	 *
	 * @param mixed $label   What another plugin already called the page.
	 * @param mixed $post_id The page.
	 * @return mixed
	 */
	public function page_source( $label, $post_id ) {
		$post = get_post( (int) $post_id );
		if ( ! $post || 'page' !== $post->post_type || false === strpos( $post->post_content, '<!-- wp:wso/section-' ) ) {
			return $label;
		}

		return __( 'WSO page', 'blueworx-client-wso' );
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
			array( 'wp-blocks', 'wp-block-editor', 'wp-components', 'wp-compose', 'wp-data', 'wp-element', 'wp-hooks', 'wp-i18n', 'wp-server-side-render' ),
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
			'courses'          => array(
				'label'       => __( 'Courses page', 'blueworx-client-wso' ),
				'title'       => __( 'Courses', 'blueworx-client-wso' ),
				'description' => __( 'Every WSO course for referees, players and fans, in sliders with jump links.', 'blueworx-client-wso' ),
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
	 * Pages (drafts and published, and the bin only when asked) holding any of the page sections, newest first.
	 *
	 * @param bool $with_trashed Whether pages in the bin are included.
	 * @return WP_Post[]
	 */
	public static function pages_using_sections( bool $with_trashed = false ): array {
		global $wpdb;

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- A search inside page content, which WP_Query cannot do; read only on the Content screen.
		$ids = $wpdb->get_col(
			$wpdb->prepare(
				"SELECT ID FROM {$wpdb->posts} WHERE post_type = 'page' AND post_status NOT IN ( 'auto-draft', 'inherit' ) AND ( post_status <> 'trash' OR %d = 1 ) AND post_content LIKE %s ORDER BY post_date DESC",
				$with_trashed ? 1 : 0,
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
	 * Gives each of this plugin's blocks the plugin's version as its own, so the script and stylesheet files
	 * WordPress registers from block.json carry ?ver= and a browser fetches the new ones after an update
	 * instead of keeping the copy it cached.
	 *
	 * @param mixed $metadata The block.json contents.
	 * @return mixed
	 */
	public function add_asset_version( $metadata ) {
		if ( is_array( $metadata ) && isset( $metadata['name'] ) && is_string( $metadata['name'] ) && 0 === strpos( $metadata['name'], 'wso/' ) && ! isset( $metadata['version'] ) ) {
			$metadata['version'] = BLUEWORX_CLIENT_WSO_VERSION;
		}

		return $metadata;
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
	 * Loads a page's own design stylesheet, when the page being viewed has one and holds sections.
	 */
	public function enqueue_page_design(): void {
		if ( ! self::is_design_page() || ! self::page_has_sections() ) {
			return;
		}

		$post = get_queried_object();

		wp_enqueue_style(
			'wso-design-' . $post->post_name,
			BLUEWORX_CLIENT_WSO_URL . 'blocks/' . $post->post_name . '-design.css',
			array( 'wso-block-section' ),
			BLUEWORX_CLIENT_WSO_VERSION
		);
	}

	/**
	 * Whether the page being shown is one with a design of its own (DESIGN_PAGES), known by its address.
	 *
	 * @return bool
	 */
	public static function is_design_page(): bool {
		$post = is_page() ? get_queried_object() : null;
		return $post instanceof WP_Post && in_array( $post->post_name, self::DESIGN_PAGES, true );
	}

	/**
	 * Whether a page is the Event Management page. Its design uses smaller text, and the sections draw
	 * themselves to match. The page is known by what it holds, the proof and steps sections only that
	 * layout uses, not by a setting: nothing in the editor can switch it, and a page built from an earlier
	 * version of the layout gets the design as well. On a preview it is the previewed content that counts.
	 *
	 * @param int $post_id Page ID.
	 * @return bool
	 */
	public static function is_event_page( int $post_id ): bool {
		// A preview shows the autosave, which WordPress puts on the page being drawn (the global post); the
		// copy fetched by ID is only the last saved version. So judge the post being drawn when it is this page.
		$current = get_post();
		$post    = ( $current instanceof WP_Post && $current->ID === $post_id ) ? $current : get_post( $post_id );
		if ( ! $post instanceof WP_Post ) {
			return false;
		}

		// The answer is kept with the content it was worked out from. Every section on the page asks, so an
		// unchanged page is answered by one comparison, with no hashing or parsing; changed content (a preview) is read again.
		static $known = array();
		if ( ! isset( $known[ $post_id ] ) || $known[ $post_id ]['content'] !== $post->post_content ) {
			$names = array();
			// Read the way WordPress reads blocks, so spacing in the saved comments or a Group around a section changes nothing.
			self::collect_block_names( parse_blocks( $post->post_content ), $names );
			$known[ $post_id ] = array(
				'content' => $post->post_content,
				'result'  => isset( $names['wso/section-proof'], $names['wso/section-steps'] ),
			);
		}

		return $known[ $post_id ]['result'];
	}

	/**
	 * Draws the Event Management intro of a page saved by the first layout (1.19.1) the way the design has it,
	 * so the live page needs nobody to type its words again. Only the exact wording the first layout saved is
	 * read this way, and only on a page that is the Event Management page; a heading WSO has changed in any
	 * way is left as written. Nothing is saved: the page's stored content is not touched, and the same
	 * words are drawn, with the blue moved to the closing line.
	 *
	 * @param array $parsed_block The block about to be drawn.
	 * @return array
	 */
	public function update_event_intro( $parsed_block ) {
		if ( ! is_array( $parsed_block ) || 'wso/section-statement' !== ( $parsed_block['blockName'] ?? '' ) || ! isset( $parsed_block['attrs']['heading'] ) || ! is_string( $parsed_block['attrs']['heading'] ) ) {
			return $parsed_block;
		}

		// Spacing and typed-out symbols (&mdash; for the dash) change nothing about the words.
		$read = static function ( string $html ): string {
			return trim( (string) preg_replace( '/\s+/u', ' ', html_entity_decode( $html, ENT_QUOTES | ENT_HTML5, 'UTF-8' ) ) );
		};
		if ( $read( $parsed_block['attrs']['heading'] ) !== $read( self::EVENT_INTRO_FIRST ) || ! self::is_event_page( (int) get_the_ID() ) ) {
			return $parsed_block;
		}

		$parsed_block['attrs']['heading'] = self::EVENT_INTRO_CURRENT;

		return $parsed_block;
	}

	/**
	 * The names of the blocks in a list of blocks, however deeply nested, as the keys of $names.
	 *
	 * @param array $blocks Parsed blocks.
	 * @param array $names  Collected names, by reference.
	 */
	private static function collect_block_names( array $blocks, array &$names ): void {
		foreach ( $blocks as $block ) {
			if ( ! empty( $block['blockName'] ) ) {
				$names[ $block['blockName'] ] = true;
			}
			if ( ! empty( $block['innerBlocks'] ) && is_array( $block['innerBlocks'] ) ) {
				self::collect_block_names( $block['innerBlocks'], $names );
			}
		}
	}

	/**
	 * Marks each section on the Event Management page, for the smaller text sizes and the hero layout
	 * its design asks for (see assets/theme-names.css).
	 *
	 * @param string $content Rendered block.
	 * @param array  $block   Parsed block.
	 * @return string
	 */
	public function mark_event_page( $content, $block ) {
		$name = isset( $block['blockName'] ) && is_string( $block['blockName'] ) ? $block['blockName'] : '';
		if ( 0 !== strpos( $name, 'wso/section-' ) || '' === trim( (string) $content ) || ! self::is_event_page( (int) get_the_ID() ) ) {
			return $content;
		}

		$tags = new WP_HTML_Tag_Processor( (string) $content );
		if ( $tags->next_tag() ) {
			$tags->set_attribute( 'data-wso-small-text', 'true' );
		}

		return $tags->get_updated_html();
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
	 * Hello Elementor prints the page's title as a heading above the content. A page whose hero is shown
	 * already has its h1 there, so the theme's title is switched off for it. A hero hidden everywhere draws
	 * nothing, so the page keeps the title. A hero hidden on some screen sizes only (a phone, say) keeps it
	 * too, and print_title_swap_style() hides it again on the sizes where the hero shows.
	 *
	 * @param mixed $show Whether the theme shows the title.
	 * @return mixed
	 */
	public function hide_theme_page_title( $show ) {
		if ( ! $show || ! is_singular() ) {
			return $show;
		}

		$post = get_queried_object();
		if ( $post instanceof WP_Post && array() === self::hero_hidden_on( $post ) ) {
			return false;
		}

		return $show;
	}

	/**
	 * On a page whose hero is hidden on some screen sizes, hides the theme's title on the sizes where the
	 * hero shows, so each screen has one main heading.
	 */
	public function print_title_swap_style(): void {
		if ( ! is_singular() || 'hello-elementor' !== get_template() ) {
			return;
		}

		$post = get_queried_object();
		if ( $post instanceof WP_Post ) {
			$css = self::title_swap_css( $post );
			if ( '' !== $css ) {
				echo '<style id="wso-title-swap">' . $css . '</style>' . "\n"; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Built from the theme's own media queries and fixed text.
			}
		}
	}

	/**
	 * The rules that hide the theme's page header on the screen sizes where the page's hero shows. Empty
	 * unless the hero is hidden on some sizes but not all.
	 *
	 * @param WP_Post $post The page.
	 * @return string
	 */
	public static function title_swap_css( WP_Post $post ): string {
		$hidden = self::hero_hidden_on( $post );
		if ( ! $hidden || count( $hidden ) >= count( self::SIZES ) ) {
			return '';
		}

		$css = '';
		foreach ( self::size_queries() as $size => $query ) {
			if ( ! in_array( $size, $hidden, true ) ) {
				$css .= $query . '{.page-header{display:none!important}}';
			}
		}

		return $css;
	}

	/**
	 * The media query for each screen size Hide can name. WordPress 7.1 hands out its own, which follow the
	 * breakpoints a theme sets. WordPress 7.0 hides by the same three sizes without a function to ask, so
	 * its default breakpoints are used.
	 *
	 * @return array<string, string> Query for each of mobile, tablet and desktop.
	 */
	private static function size_queries(): array {
		$queries = array(
			'mobile'  => '@media (width <= 480px)',
			'tablet'  => '@media (480px < width <= 782px)',
			'desktop' => '@media (width > 782px)',
		);

		if ( method_exists( 'WP_Theme_JSON', 'get_viewport_media_queries' ) ) {
			foreach ( WP_Theme_JSON::get_viewport_media_queries( wp_get_global_settings( array( 'viewport' ) ), array( 'include_desktop' => true ) ) as $state => $query ) {
				$size = ltrim( (string) $state, '@' );
				if ( isset( $queries[ $size ] ) ) {
					$queries[ $size ] = $query;
				}
			}
		}

		return $queries;
	}

	/**
	 * The screen sizes the page's heroes are all hidden on, from the Hide setting the editor saves.
	 *
	 * Returns null when the page has no hero, an empty list when a hero shows on every size, the sizes (such
	 * as "mobile") where every hero is hidden otherwise, and all three sizes when no hero shows anywhere.
	 * Every hero counts, those inside a group too, and a hidden group hides the heroes in it. WordPress
	 * before 6.9 does not read the setting at all, and before 7.0 reads only the hide-everywhere form, so
	 * those versions show the hero and the answer follows.
	 *
	 * @param WP_Post $post The page.
	 * @return string[]|null
	 */
	private static function hero_hidden_on( WP_Post $post ): ?array {
		if ( ! has_block( 'wso/section-hero', $post ) ) {
			return null;
		}

		$heroes = array();
		self::collect_heroes( parse_blocks( $post->post_content ), array(), $heroes );
		if ( ! $heroes ) {
			return null;
		}

		return array_values( array_intersect( self::SIZES, ...$heroes ) );
	}

	/**
	 * Gathers, for each hero in some blocks, the sizes it is hidden on, counting what the blocks around it hide.
	 *
	 * @param array[]  $blocks Parsed blocks.
	 * @param string[] $hidden What the blocks around these hide.
	 * @param array[]  $heroes Filled with one list of hidden sizes for each hero.
	 */
	private static function collect_heroes( array $blocks, array $hidden, array &$heroes ): void {
		foreach ( $blocks as $block ) {
			$here = array_values( array_unique( array_merge( $hidden, self::hidden_sizes( $block ) ) ) );
			if ( 'wso/section-hero' === $block['blockName'] ) {
				$heroes[] = $here;
			}
			self::collect_heroes( $block['innerBlocks'] ?? array(), $here, $heroes );
		}
	}

	/**
	 * What one block's Hide setting hides: the names of the screen sizes, all of them when it is hidden everywhere.
	 *
	 * @param array $block A parsed block.
	 * @return string[]
	 */
	private static function hidden_sizes( array $block ): array {
		global $wp_version;

		if ( ! function_exists( 'wp_render_block_visibility_support' ) ) {
			return array();
		}

		$setting = $block['attrs']['metadata']['blockVisibility'] ?? null;
		if ( false === $setting ) {
			return self::SIZES;
		}
		if ( ! is_array( $setting ) || ! is_array( $setting['viewport'] ?? null ) || version_compare( (string) $wp_version, '7.0-alpha', '<' ) ) {
			return array();
		}

		$sizes = array();
		foreach ( $setting['viewport'] as $size => $shown ) {
			if ( false === $shown ) {
				$sizes[] = (string) $size;
			}
		}

		return $sizes;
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
