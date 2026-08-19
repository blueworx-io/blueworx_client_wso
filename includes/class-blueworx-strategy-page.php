<?php

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * The WSO Strategy 2025–2028 page — the first page built in code rather than
 * in the page builder.
 *
 * It renders as a standalone document: no theme header, no theme footer, by
 * request. wp_head() and wp_footer() still run, so anything the site hooks in
 * — analytics, a consent banner — behaves as it does elsewhere; it is only the
 * theme's chrome that is absent. Its address and its on/off switch live on the
 * Content screen — see BlueWorx_Content.
 *
 * Switched off, no rewrite rule is registered at all, so the address is not a
 * page WordPress knows about and a visitor gets a real 404 rather than an empty
 * shell that answers 200 to search engines.
 */
final class BlueWorx_Strategy_Page {

	public const PAGE_KEY = 'wso_strategy';

	/**
	 * Dropped into an ordinary WordPress page, this renders the same page body
	 * inside the theme — so the site's header, navigation and footer wrap it,
	 * exactly as they wrap every other page. The plugin's own address at
	 * BlueWorx_Content's slug keeps working and stays standalone; switch it off
	 * on the Content screen once a WordPress page is carrying the shortcode, so
	 * the same content is not answering at two addresses.
	 */
	public const SHORTCODE = 'wso_strategy';

	/**
	 * The strategy documents. Both are still to be supplied — until one is set,
	 * its buttons render in a disabled state rather than as a dead link.
	 */
	private const FULL_STRATEGY_URL = '';
	private const SUMMARY_URL       = '';

	/** Where "partner with us" and "contact the team" go until there is a form. */
	private const CONTACT_EMAIL = 'info@worldsquashofficiating.com';

	private const PRIORITIES_ANCHOR = '#wso-strategy-priorities';

	/**
	 * What an administrator may change on this page. Order is the order the
	 * editor screen shows them, which is the order they appear on the page.
	 *
	 * Each field's `default` is for display only — it becomes the input's
	 * placeholder so an editor can see the shipped copy they are replacing.
	 * What actually reaches the page is the argument the renderer passes to
	 * BlueWorx_Page_Content::get() at its own call site.
	 *
	 * A button field additionally carries `default_label` and `default_url` —
	 * the shipped label and link, matching character for character what the
	 * renderer passes as the default arguments at its own call site. Those two
	 * are what the edit screen shows and compares against, since a button's
	 * effective value can differ from its raw stored value (see button()).
	 *
	 * An image field carries `default_url` and `default_alt` in the same
	 * spirit — the shipped file and its alt text, matching the arguments the
	 * renderer passes to BlueWorx_Page_Content::image() at its own call site.
	 *
	 * @return list<array{id: string, type: string, section: string, label: string, help: string, default: string, default_label?: string, default_url?: string, default_alt?: string}>
	 */
	public static function content_fields(): array {
		$pillar_fields = array();
		foreach ( self::pillar_defaults() as $index => $pillar ) {
			$number          = $index + 1;
			$pillar_fields[] = array(
				'id'          => "img_pillar_{$number}",
				'type'        => 'image',
				'section'     => 'Priorities',
				/* translators: %d: pillar number, 1-4. */
				'label'       => sprintf( __( 'Pillar %d image', 'blueworx-client-wso' ), $number ),
				'help'        => '',
				'default'     => '',
				'default_url' => self::image_url( $pillar['image'] ),
				'default_alt' => '',
			);
			$pillar_fields[] = array(
				'id'      => "pillar_{$number}_title",
				'type'    => 'text',
				'section' => 'Priorities',
				/* translators: %d: pillar number, 1-4. */
				'label'   => sprintf( __( 'Pillar %d title', 'blueworx-client-wso' ), $number ),
				'help'    => '',
				'default' => $pillar['title'],
			);
			$pillar_fields[] = array(
				'id'      => "pillar_{$number}_body",
				'type'    => 'textarea',
				'section' => 'Priorities',
				/* translators: %d: pillar number, 1-4. */
				'label'   => sprintf( __( 'Pillar %d body', 'blueworx-client-wso' ), $number ),
				'help'    => '',
				'default' => $pillar['body'],
			);
		}

		$deliverable_fields = array();
		foreach ( self::deliverable_defaults() as $index => $item ) {
			$number               = $index + 1;
			$deliverable_fields[] = array(
				'id'      => "deliverable_{$number}_title",
				'type'    => 'text',
				'section' => 'Delivers',
				/* translators: %d: deliverable row number, 1-5. */
				'label'   => sprintf( __( 'Delivery row %d title', 'blueworx-client-wso' ), $number ),
				'help'    => '',
				'default' => $item['title'],
			);
			$deliverable_fields[] = array(
				'id'      => "deliverable_{$number}_body",
				'type'    => 'textarea',
				'section' => 'Delivers',
				/* translators: %d: deliverable row number, 1-5. */
				'label'   => sprintf( __( 'Delivery row %d body', 'blueworx-client-wso' ), $number ),
				'help'    => '',
				'default' => $item['body'],
			);
		}

		$hero_fields = array(
			array(
				'id'          => 'img_hero',
				'type'        => 'image',
				'section'     => 'Hero',
				'label'       => 'Hero image',
				'help'        => '',
				'default'     => '',
				'default_url' => self::image_url( 'strategy-hero.jpg' ),
				'default_alt' => __( 'A WSO referee officiating a match', 'blueworx-client-wso' ),
			),
			array(
				'id'      => 'hero_eyebrow',
				'type'    => 'text',
				'section' => 'Hero',
				'label'   => 'Eyebrow',
				'help'    => 'The short line above the headline.',
				'default' => __( 'Know the rules. Raise the standard.', 'blueworx-client-wso' ),
			),
			array(
				'id'      => 'crumb_current',
				'type'    => 'text',
				'section' => 'Hero',
				'label'   => 'Breadcrumb, current page',
				'help'    => 'The last, non-linked item in the breadcrumb trail.',
				'default' => __( 'WSO Strategy 2025–2028', 'blueworx-client-wso' ),
			),
			array(
				'id'      => 'hero_title_line_1',
				'type'    => 'text',
				'section' => 'Hero',
				'label'   => 'Headline, first line',
				'help'    => 'Two short sentences read best — the design sets this very large.',
				'default' => __( 'For referees. For players.', 'blueworx-client-wso' ),
			),
			array(
				'id'      => 'hero_title_line_2',
				'type'    => 'text',
				'section' => 'Hero',
				'label'   => 'Headline, second line',
				'help'    => 'Shown smaller, beneath the first line.',
				'default' => __( 'For national federations. For fans.', 'blueworx-client-wso' ),
			),
			array(
				'id'      => 'hero_lede',
				'type'    => 'textarea',
				'section' => 'Hero',
				'label'   => 'Lede',
				'help'    => 'The paragraph beneath the headline.',
				'default' => __( 'The World Squash Officiating strategy for 2025–2028 — one global standard for officiating education, development and performance.', 'blueworx-client-wso' ),
			),
			array(
				'id'            => 'btn_hero_1',
				'type'          => 'button',
				'section'       => 'Hero',
				'label'         => 'Primary button',
				'help'          => '',
				'default'       => '',
				'default_label' => __( 'Read the strategy', 'blueworx-client-wso' ),
				'default_url'   => self::PRIORITIES_ANCHOR,
			),
			array(
				'id'            => 'btn_hero_2',
				'type'          => 'button',
				'section'       => 'Hero',
				'label'         => 'Secondary button',
				'help'          => '',
				'default'       => '',
				'default_label' => __( 'Download summary', 'blueworx-client-wso' ),
				'default_url'   => self::SUMMARY_URL,
			),
		);

		$vision_fields = array(
			array(
				'id'      => 'vision_eyebrow',
				'type'    => 'text',
				'section' => 'Vision',
				'label'   => 'Eyebrow',
				'help'    => 'The short line above the vision statement.',
				'default' => __( 'The vision', 'blueworx-client-wso' ),
			),
			array(
				'id'      => 'vision_statement',
				'type'    => 'textarea',
				'section' => 'Vision',
				'label'   => 'Vision statement',
				'help'    => 'The large heading in the vision section.',
				'default' => __( 'To establish squash officiating as a globally standardised, inclusive, and respected practice that advances the sport at all levels through excellence and innovation.', 'blueworx-client-wso' ),
			),
			array(
				'id'            => 'btn_vision_1',
				'type'          => 'button',
				'section'       => 'Vision',
				'label'         => 'Primary button',
				'help'          => '',
				'default'       => '',
				'default_label' => __( 'Our four pillars', 'blueworx-client-wso' ),
				'default_url'   => self::PRIORITIES_ANCHOR,
			),
			array(
				'id'            => 'btn_vision_2',
				'type'          => 'button',
				'section'       => 'Vision',
				'label'         => 'Secondary button',
				'help'          => '',
				'default'       => '',
				'default_label' => __( 'Partner with WSO', 'blueworx-client-wso' ),
				'default_url'   => self::contact_url(),
			),
		);

		$priorities_fields = array_merge(
			array(
				array(
					'id'      => 'priorities_eyebrow',
					'type'    => 'text',
					'section' => 'Priorities',
					'label'   => 'Eyebrow',
					'help'    => 'The short line above the section title.',
					'default' => __( 'The strategy', 'blueworx-client-wso' ),
				),
				array(
					'id'      => 'priorities_title',
					'type'    => 'text',
					'section' => 'Priorities',
					'label'   => 'Section title',
					'help'    => '',
					'default' => __( 'Strategic priorities', 'blueworx-client-wso' ),
				),
				array(
					'id'      => 'priorities_lede',
					'type'    => 'textarea',
					'section' => 'Priorities',
					'label'   => 'Lede',
					'help'    => 'The paragraph beneath the section title.',
					'default' => __( 'Four priorities carry the 2025–2028 plan: officials, partnerships, organisation and products — each with its own owners, milestones and measures of success.', 'blueworx-client-wso' ),
				),
			),
			$pillar_fields
		);

		$delivers_fields = array_merge(
			array(
				array(
					'id'      => 'delivers_eyebrow',
					'type'    => 'text',
					'section' => 'Delivers',
					'label'   => 'Eyebrow',
					'help'    => 'The short line above the section title.',
					'default' => __( 'Delivery', 'blueworx-client-wso' ),
				),
				array(
					'id'      => 'delivers_title',
					'type'    => 'text',
					'section' => 'Delivers',
					'label'   => 'Section title',
					'help'    => '',
					'default' => __( 'What WSO delivers', 'blueworx-client-wso' ),
				),
				array(
					'id'      => 'delivers_lede',
					'type'    => 'textarea',
					'section' => 'Delivers',
					'label'   => 'Lede',
					'help'    => 'The paragraph beneath the section title.',
					'default' => __( 'WSO delivers the systems, standards and expertise that ensure high-quality officiating education across the global game — raising the standard of officiating and achieving standardisation in referee education worldwide.', 'blueworx-client-wso' ),
				),
			),
			$deliverable_fields,
			array(
				array(
					'id'      => 'delivers_note',
					'type'    => 'textarea',
					'section' => 'Delivers',
					'label'   => 'Note beneath the delivery list',
					'help'    => '',
					'default' => __( 'Continental and Member National Federations remain central to delivery — responsible for recruiting and developing officials at Levels 0–3, in line with WSO’s framework.', 'blueworx-client-wso' ),
				),
				array(
					'id'            => 'btn_delivers_1',
					'type'          => 'button',
					'section'       => 'Delivers',
					'label'         => 'Button',
					'help'          => '',
					'default'       => '',
					'default_label' => __( 'Read the full strategy', 'blueworx-client-wso' ),
					'default_url'   => self::FULL_STRATEGY_URL,
				),
				array(
					'id'          => 'img_delivers',
					'type'        => 'image',
					'section'     => 'Delivers',
					'label'       => 'Delivers photograph',
					'help'        => '',
					'default'     => '',
					'default_url' => self::image_url( 'strategy-delivers.jpg' ),
					'default_alt' => '',
				),
			)
		);

		$closing_fields = array(
			array(
				'id'      => 'closing_title',
				'type'    => 'textarea',
				'section' => 'Closing',
				'label'   => 'Title',
				'help'    => 'The large heading in the closing section.',
				'default' => __( 'One global standard for officiating — delivered through education, development and partnership at every level of the game.', 'blueworx-client-wso' ),
			),
			array(
				'id'      => 'closing_lede',
				'type'    => 'textarea',
				'section' => 'Closing',
				'label'   => 'Lede',
				'help'    => '',
				'default' => __( 'Read the full 2025–2028 strategy, or talk to us about delivering it in your region.', 'blueworx-client-wso' ),
			),
			array(
				'id'            => 'btn_closing_1',
				'type'          => 'button',
				'section'       => 'Closing',
				'label'         => 'Primary button',
				'help'          => '',
				'default'       => '',
				'default_label' => __( 'Download the strategy', 'blueworx-client-wso' ),
				'default_url'   => self::FULL_STRATEGY_URL,
			),
			array(
				'id'            => 'btn_closing_2',
				'type'          => 'button',
				'section'       => 'Closing',
				'label'         => 'Secondary button',
				'help'          => '',
				'default'       => '',
				'default_label' => __( 'Contact the WSO team', 'blueworx-client-wso' ),
				'default_url'   => self::contact_url(),
			),
		);

		return array_merge( $hero_fields, $vision_fields, $priorities_fields, $delivers_fields, $closing_fields );
	}

	public function __construct( bool $test_mode = false ) {
		if ( $test_mode ) {
			return;
		}

		add_action( 'init', array( $this, 'register_route' ) );
		add_filter( 'query_vars', array( $this, 'register_query_var' ) );
		add_action( 'template_redirect', array( $this, 'maybe_render' ) );

		add_shortcode( self::SHORTCODE, array( $this, 'render_shortcode' ) );
		add_action( 'wp_enqueue_scripts', array( $this, 'maybe_enqueue_for_shortcode' ) );
	}

	public function register_route(): void {
		if ( BlueWorx_Content::is_enabled( self::PAGE_KEY ) ) {
			$slug = BlueWorx_Content::slug( self::PAGE_KEY );
			add_rewrite_rule(
				'^' . $slug . '/?$',
				'index.php?' . BlueWorx_Content::query_var( self::PAGE_KEY ) . '=1',
				'top'
			);
		}

		BlueWorx_Content::maybe_flush_routes();
	}

	public function register_query_var( array $vars ): array {
		$vars[] = BlueWorx_Content::query_var( self::PAGE_KEY );

		return $vars;
	}

	public function maybe_render(): void {
		if ( ! get_query_var( BlueWorx_Content::query_var( self::PAGE_KEY ) ) ) {
			return;
		}

		// Belt and braces: the rule is not registered while the page is off, but
		// a cached rewrite rule could still route here before the flush lands.
		if ( ! BlueWorx_Content::is_enabled( self::PAGE_KEY ) ) {
			return;
		}

		$this->enqueue_assets();

		add_filter( 'document_title_parts', array( $this, 'filter_title' ) );
		add_filter( 'body_class', array( $this, 'filter_body_class' ) );

		nocache_headers();
		$this->render_document();
		exit;
	}

	/**
	 * The page as a standalone document: no theme header, no theme footer.
	 *
	 * wp_head() and wp_footer() still run, so stylesheets, analytics and any
	 * consent banner behave as they do everywhere else on the site — it is the
	 * theme's chrome that is deliberately absent, not WordPress itself.
	 */
	private function render_document(): void {
		?>
<!DOCTYPE html>
<html <?php language_attributes(); ?>>
<head>
	<meta charset="<?php bloginfo( 'charset' ); ?>">
	<meta name="viewport" content="width=device-width, initial-scale=1">
		<?php wp_head(); ?>
</head>
<body <?php body_class(); ?>>
		<?php $this->render_body(); ?>
		<?php wp_footer(); ?>
</body>
</html>
		<?php
	}

	/**
	 * @param array<string, string> $parts
	 * @return array<string, string>
	 */
	public function filter_title( array $parts ): array {
		$parts['title'] = __( 'WSO Strategy 2025–2028', 'blueworx-client-wso' );

		return $parts;
	}

	/**
	 * @param array $classes Body classes WordPress has built so far.
	 * @return array
	 */
	public function filter_body_class( array $classes ): array {
		$classes[] = 'blueworx-strategy';

		return $classes;
	}

	/**
	 * The shortcode's output: the page body only, for the theme to wrap.
	 */
	public function render_shortcode(): string {
		// Belt and braces — the enqueue normally happens on wp_enqueue_scripts,
		// before the head is printed. Repeating it here is free (WordPress
		// ignores a handle it already has) and covers a theme or builder that
		// renders content outside the main loop, where the check below cannot
		// see the shortcode coming.
		$this->enqueue_assets();

		ob_start();
		// alignfull is WordPress's own "let this run edge to edge" class, which
		// block themes and the major page builders already honour. The CSS
		// break-out below it is the fallback for a theme that does not.
		$this->render_body( 'bwstrat--embedded alignfull' );

		return (string) ob_get_clean();
	}

	/**
	 * Loads the stylesheet in the head for a page carrying the shortcode,
	 * rather than waiting for the shortcode itself to run — which happens after
	 * the head is written, and would show the page unstyled for a moment.
	 */
	public function maybe_enqueue_for_shortcode(): void {
		if ( ! is_singular() ) {
			return;
		}

		$post = get_post();
		if ( $post instanceof WP_Post && has_shortcode( (string) $post->post_content, self::SHORTCODE ) ) {
			$this->enqueue_assets();
		}
	}

	private function enqueue_assets(): void {
		// Inter is the brand's sole typeface, and the design system loads it from
		// Google Fonts (tokens/fonts.css) — there are no local font files. The
		// stylesheet below falls back to the system sans if this never arrives.
		wp_enqueue_style(
			'blueworx-inter',
			'https://fonts.googleapis.com/css2?family=Inter:wght@400;500;600;700&display=swap',
			array(),
			null // phpcs:ignore WordPress.WP.EnqueuedResourceParameters.MissingVersion -- Deliberately unversioned: Google serves its own cache headers and a ?ver= would only bust them.
		);

		wp_enqueue_style(
			'blueworx-strategy-page',
			BLUEWORX_CLIENT_WSO_URL . 'assets/strategy-page.css',
			array( 'blueworx-inter' ),
			BLUEWORX_CLIENT_WSO_VERSION
		);
	}

	private static function image_url( string $file ): string {
		return BLUEWORX_CLIENT_WSO_URL . 'assets/images/' . $file;
	}

	/**
	 * One button. An empty $url renders a disabled control instead of a link,
	 * so a document that has not been supplied yet cannot ship as a dead link.
	 */
	private function button( string $label, string $url, string $style = 'primary' ): string {
		$classes = 'bwstrat-btn bwstrat-btn--' . $style;

		if ( $url === '' ) {
			return sprintf(
				'<span class="%s bwstrat-btn--disabled" aria-disabled="true" title="%s">%s</span>',
				esc_attr( $classes ),
				esc_attr__( 'Coming soon', 'blueworx-client-wso' ),
				esc_html( $label )
			);
		}

		return sprintf(
			'<a class="%s" href="%s">%s</a>',
			esc_attr( $classes ),
			esc_url( $url ),
			esc_html( $label )
		);
	}

	private static function contact_url(): string {
		return 'mailto:' . self::CONTACT_EMAIL;
	}

	/**
	 * @param string $extra_class Added to the wrapper. The shortcode passes
	 *                            'bwstrat--embedded', which is what turns on the
	 *                            rules that break the bands back out of a
	 *                            theme's fixed-width container. The standalone
	 *                            address passes nothing, so its geometry — which
	 *                            the design tests measure to the pixel — is
	 *                            untouched by any of this.
	 */
	private function render_body( string $extra_class = '' ): void {
		$classes = 'bwstrat' . ( $extra_class === '' ? '' : ' ' . $extra_class );
		?>
		<main class="<?php echo esc_attr( $classes ); ?>" id="wso-strategy">
			<?php
			$this->render_hero();
			$this->render_vision();
			$this->render_priorities();
			$this->render_delivers();
			$this->render_closing();
			?>
		</main>
		<?php
	}

	private function render_hero(): void {
		$hero_image = BlueWorx_Page_Content::image(
			self::PAGE_KEY,
			'img_hero',
			self::image_url( 'strategy-hero.jpg' ),
			__( 'A WSO referee officiating a match', 'blueworx-client-wso' )
		);
		?>
		<section class="bwstrat-hero" aria-labelledby="bwstrat-hero-title">
			<img
				class="bwstrat-hero__image"
				src="<?php echo esc_url( $hero_image['url'] ); ?>"
				alt="<?php echo esc_attr( $hero_image['alt'] ); ?>"
				width="1920"
				height="976"
			>
			<div class="bwstrat-hero__inner bwstrat-shell bwstrat-shell--wide">
				<nav class="bwstrat-crumbs" aria-label="<?php esc_attr_e( 'Breadcrumb', 'blueworx-client-wso' ); ?>">
					<a href="<?php echo esc_url( home_url( '/' ) ); ?>"><?php esc_html_e( 'Home', 'blueworx-client-wso' ); ?></a>
					<span aria-hidden="true">›</span>
					<span><?php esc_html_e( 'About', 'blueworx-client-wso' ); ?></span>
					<span aria-hidden="true">›</span>
					<span class="bwstrat-crumbs__current"><?php echo esc_html( BlueWorx_Page_Content::get( self::PAGE_KEY, 'crumb_current', __( 'WSO Strategy 2025–2028', 'blueworx-client-wso' ) ) ); ?></span>
				</nav>

				<p class="bwstrat-eyebrow bwstrat-eyebrow--yellow">
					<?php
					echo esc_html(
						BlueWorx_Page_Content::get(
							self::PAGE_KEY,
							'hero_eyebrow',
							__( 'Know the rules. Raise the standard.', 'blueworx-client-wso' )
						)
					);
					?>
				</p>

				<h1 class="bwstrat-hero__title" id="bwstrat-hero-title">
					<?php
					echo esc_html(
						BlueWorx_Page_Content::get(
							self::PAGE_KEY,
							'hero_title_line_1',
							__( 'For referees. For players.', 'blueworx-client-wso' )
						)
					);
					?>
					<span><?php echo esc_html( BlueWorx_Page_Content::get( self::PAGE_KEY, 'hero_title_line_2', __( 'For national federations. For fans.', 'blueworx-client-wso' ) ) ); ?></span>
				</h1>

				<p class="bwstrat-hero__lede">
					<?php
					echo esc_html(
						BlueWorx_Page_Content::get(
							self::PAGE_KEY,
							'hero_lede',
							__( 'The World Squash Officiating strategy for 2025–2028 — one global standard for officiating education, development and performance.', 'blueworx-client-wso' )
						)
					);
					?>
				</p>

				<p class="bwstrat-actions">
					<?php
					$hero_primary = BlueWorx_Page_Content::button(
						self::PAGE_KEY,
						'btn_hero_1',
						__( 'Read the strategy', 'blueworx-client-wso' ),
						self::PRIORITIES_ANCHOR
					);
					// phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- button() escapes every part it renders.
					echo $this->button( $hero_primary['label'], $hero_primary['url'] );

					$hero_secondary = BlueWorx_Page_Content::button(
						self::PAGE_KEY,
						'btn_hero_2',
						__( 'Download summary', 'blueworx-client-wso' ),
						self::SUMMARY_URL
					);
					// phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- button() escapes every part it renders.
					echo $this->button( $hero_secondary['label'], $hero_secondary['url'], 'yellow' );
					?>
				</p>
			</div>
		</section>
		<?php
	}

	private function render_vision(): void {
		?>
		<section class="bwstrat-vision" aria-labelledby="bwstrat-vision-title">
			<div class="bwstrat-shell bwstrat-centred">
				<p class="bwstrat-eyebrow bwstrat-eyebrow--yellow"><?php echo esc_html( BlueWorx_Page_Content::get( self::PAGE_KEY, 'vision_eyebrow', __( 'The vision', 'blueworx-client-wso' ) ) ); ?></p>
				<h2 class="bwstrat-vision__title" id="bwstrat-vision-title">
					<?php
					echo esc_html(
						BlueWorx_Page_Content::get(
							self::PAGE_KEY,
							'vision_statement',
							__( 'To establish squash officiating as a globally standardised, inclusive, and respected practice that advances the sport at all levels through excellence and innovation.', 'blueworx-client-wso' )
						)
					);
					?>
				</h2>
				<p class="bwstrat-actions bwstrat-actions--centred">
					<?php
					$vision_primary = BlueWorx_Page_Content::button(
						self::PAGE_KEY,
						'btn_vision_1',
						__( 'Our four pillars', 'blueworx-client-wso' ),
						self::PRIORITIES_ANCHOR
					);
					// phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- button() escapes every part it renders.
					echo $this->button( $vision_primary['label'], $vision_primary['url'], 'blue' );

					$vision_secondary = BlueWorx_Page_Content::button(
						self::PAGE_KEY,
						'btn_vision_2',
						__( 'Partner with WSO', 'blueworx-client-wso' ),
						self::contact_url()
					);
					// phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- button() escapes every part it renders.
					echo $this->button( $vision_secondary['label'], $vision_secondary['url'], 'yellow' );
					?>
				</p>
			</div>
		</section>
		<?php
	}

	/**
	 * The shipped copy for the four strategic priorities, in the order they
	 * carry the plan. Unkeyed by admin overrides — see pillars().
	 *
	 * @return list<array{image: string, title: string, body: string}>
	 */
	private static function pillar_defaults(): array {
		return array(
			array(
				'image' => 'strategy-pillar-01.jpg',
				'title' => __( 'Officials', 'blueworx-client-wso' ),
				'body'  => __( 'WSO works to create clear development pathways which develop quality officiating from grassroots to elite levels, leveraging the Olympic cycle and building international networks.', 'blueworx-client-wso' ),
			),
			array(
				'image' => 'strategy-pillar-02.jpg',
				'title' => __( 'Partnerships', 'blueworx-client-wso' ),
				'body'  => __( 'Building stronger collaboration with Continental Federations and Member National Federations to enable consistent delivery of officiating pathways, driving global development and knowledge sharing in officiating structures.', 'blueworx-client-wso' ),
			),
			array(
				'image' => 'strategy-pillar-03.jpg',
				'title' => __( 'Organisation', 'blueworx-client-wso' ),
				'body'  => __( 'Advancing our team capability through established systems and technology, enabling WSO to continue utilising its expertise in delivering high-quality education and referee performance, while establishing sustainable financial models.', 'blueworx-client-wso' ),
			),
			array(
				'image' => 'strategy-pillar-04.jpg',
				'title' => __( 'Products', 'blueworx-client-wso' ),
				'body'  => __( 'Delivering education and development through multiple channels, WSO’s digital platforms offer federations, referees and players extensive value in understanding and improving officiating standards.', 'blueworx-client-wso' ),
			),
		);
	}

	/**
	 * The four strategic priorities, in the order they carry the plan, with
	 * any admin overrides applied.
	 *
	 * @return list<array{image: array{url: string, alt: string}, title: string, body: string}>
	 */
	private function pillars(): array {
		$pillars = array();
		foreach ( self::pillar_defaults() as $index => $pillar ) {
			$number    = $index + 1;
			$pillars[] = array(
				'image' => BlueWorx_Page_Content::image(
					self::PAGE_KEY,
					"img_pillar_{$number}",
					self::image_url( $pillar['image'] ),
					''
				),
				'title' => BlueWorx_Page_Content::get( self::PAGE_KEY, "pillar_{$number}_title", $pillar['title'] ),
				'body'  => BlueWorx_Page_Content::get( self::PAGE_KEY, "pillar_{$number}_body", $pillar['body'] ),
			);
		}

		return $pillars;
	}

	private function render_priorities(): void {
		?>
		<section class="bwstrat-priorities" id="wso-strategy-priorities" aria-labelledby="bwstrat-priorities-title">
			<div class="bwstrat-shell">
				<div class="bwstrat-centred">
					<p class="bwstrat-eyebrow bwstrat-eyebrow--blue"><?php echo esc_html( BlueWorx_Page_Content::get( self::PAGE_KEY, 'priorities_eyebrow', __( 'The strategy', 'blueworx-client-wso' ) ) ); ?></p>
					<h2 class="bwstrat-section-title" id="bwstrat-priorities-title"><?php echo esc_html( BlueWorx_Page_Content::get( self::PAGE_KEY, 'priorities_title', __( 'Strategic priorities', 'blueworx-client-wso' ) ) ); ?></h2>
					<p class="bwstrat-section-lede">
						<?php
						echo esc_html(
							BlueWorx_Page_Content::get(
								self::PAGE_KEY,
								'priorities_lede',
								__( 'Four priorities carry the 2025–2028 plan: officials, partnerships, organisation and products — each with its own owners, milestones and measures of success.', 'blueworx-client-wso' )
							)
						);
						?>
					</p>
				</div>

				<ol class="bwstrat-pillars">
					<?php foreach ( $this->pillars() as $index => $pillar ) : ?>
						<li class="bwstrat-pillar">
							<div class="bwstrat-pillar__media">
								<img
									src="<?php echo esc_url( $pillar['image']['url'] ); ?>"
									alt="<?php echo esc_attr( $pillar['image']['alt'] ); ?>"
									width="584"
									height="388"
									loading="lazy"
								>
								<span class="bwstrat-pillar__index">
									<?php
									printf(
										/* translators: %s: two-digit pillar number, e.g. 01. */
										esc_html__( 'Pillar %s', 'blueworx-client-wso' ),
										esc_html( str_pad( (string) ( $index + 1 ), 2, '0', STR_PAD_LEFT ) )
									);
									?>
								</span>
							</div>
							<div class="bwstrat-pillar__body">
								<h3 class="bwstrat-pillar__title"><?php echo esc_html( $pillar['title'] ); ?></h3>
								<p><?php echo esc_html( $pillar['body'] ); ?></p>
							</div>
						</li>
					<?php endforeach; ?>
				</ol>
			</div>
		</section>
		<?php
	}

	/**
	 * The shipped copy for what WSO delivers, as the design's vertical
	 * timeline. Unkeyed by admin overrides — see deliverables().
	 *
	 * @return list<array{title: string, body: string, accent: bool}>
	 */
	private static function deliverable_defaults(): array {
		return array(
			array(
				'title'  => __( 'Education and Development', 'blueworx-client-wso' ),
				'body'   => __( 'World-class, expert-led training and continuous professional development, from entry-level to the world stage.', 'blueworx-client-wso' ),
				'accent' => false,
			),
			array(
				'title'  => __( 'Federation Support', 'blueworx-client-wso' ),
				'body'   => __( 'Partnership with federations on officiating structures and referee development, aligned with global standards.', 'blueworx-client-wso' ),
				'accent' => false,
			),
			array(
				'title'  => __( 'Performance and Standards', 'blueworx-client-wso' ),
				'body'   => __( 'Quality control and levelling for Level 4 and 5 officials, upholding high-performance standards at the elite level.', 'blueworx-client-wso' ),
				'accent' => false,
			),
			array(
				'title'  => __( 'Selection and Appointments', 'blueworx-client-wso' ),
				'body'   => __( 'Official appointing body for PSA Squash Tour World Events and Major World Squash Championships.', 'blueworx-client-wso' ),
				'accent' => false,
			),
			array(
				'title'  => __( 'Systems and Technology', 'blueworx-client-wso' ),
				'body'   => __( 'Digital platforms supporting the education, development and appointment of officials worldwide.', 'blueworx-client-wso' ),
				'accent' => true,
			),
		);
	}

	/**
	 * What WSO delivers, as the design's vertical timeline, with any admin
	 * overrides applied. The `accent` flag is layout, not content, so it is
	 * carried through untouched.
	 *
	 * @return list<array{title: string, body: string, accent: bool}>
	 */
	private function deliverables(): array {
		$deliverables = array();
		foreach ( self::deliverable_defaults() as $index => $item ) {
			$number         = $index + 1;
			$deliverables[] = array(
				'title'  => BlueWorx_Page_Content::get( self::PAGE_KEY, "deliverable_{$number}_title", $item['title'] ),
				'body'   => BlueWorx_Page_Content::get( self::PAGE_KEY, "deliverable_{$number}_body", $item['body'] ),
				'accent' => $item['accent'],
			);
		}

		return $deliverables;
	}

	private function render_delivers(): void {
		?>
		<section class="bwstrat-delivers" aria-labelledby="bwstrat-delivers-title">
			<div class="bwstrat-delivers__grid">
				<div class="bwstrat-delivers__content">
					<p class="bwstrat-eyebrow bwstrat-eyebrow--yellow"><?php echo esc_html( BlueWorx_Page_Content::get( self::PAGE_KEY, 'delivers_eyebrow', __( 'Delivery', 'blueworx-client-wso' ) ) ); ?></p>
					<h2 class="bwstrat-section-title bwstrat-section-title--light" id="bwstrat-delivers-title">
						<?php echo esc_html( BlueWorx_Page_Content::get( self::PAGE_KEY, 'delivers_title', __( 'What WSO delivers', 'blueworx-client-wso' ) ) ); ?>
					</h2>
					<p class="bwstrat-section-lede bwstrat-section-lede--light">
						<?php
						echo esc_html(
							BlueWorx_Page_Content::get(
								self::PAGE_KEY,
								'delivers_lede',
								__( 'WSO delivers the systems, standards and expertise that ensure high-quality officiating education across the global game — raising the standard of officiating and achieving standardisation in referee education worldwide.', 'blueworx-client-wso' )
							)
						);
						?>
					</p>

					<ul class="bwstrat-timeline">
						<?php foreach ( $this->deliverables() as $item ) : ?>
							<li class="bwstrat-timeline__item">
								<img
									class="bwstrat-timeline__marker"
									src="<?php echo esc_url( self::image_url( $item['accent'] ? 'strategy-tick-alt.svg' : 'strategy-tick.svg' ) ); ?>"
									alt=""
									width="26"
									height="26"
									loading="lazy"
								>
								<div>
									<h3 class="bwstrat-timeline__title"><?php echo esc_html( $item['title'] ); ?></h3>
									<p class="bwstrat-timeline__body"><?php echo esc_html( $item['body'] ); ?></p>
								</div>
							</li>
						<?php endforeach; ?>
					</ul>

					<p class="bwstrat-delivers__note">
						<?php
						echo esc_html(
							BlueWorx_Page_Content::get(
								self::PAGE_KEY,
								'delivers_note',
								__( 'Continental and Member National Federations remain central to delivery — responsible for recruiting and developing officials at Levels 0–3, in line with WSO’s framework.', 'blueworx-client-wso' )
							)
						);
						?>
					</p>

					<p class="bwstrat-actions">
						<?php
						$delivers_button = BlueWorx_Page_Content::button(
							self::PAGE_KEY,
							'btn_delivers_1',
							__( 'Read the full strategy', 'blueworx-client-wso' ),
							self::FULL_STRATEGY_URL
						);
						// phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- button() escapes every part it renders.
						echo $this->button( $delivers_button['label'], $delivers_button['url'] );
						?>
					</p>
				</div>

				<?php
				$delivers_image = BlueWorx_Page_Content::image(
					self::PAGE_KEY,
					'img_delivers',
					self::image_url( 'strategy-delivers.jpg' ),
					''
				);
				?>
				<div class="bwstrat-delivers__media" aria-hidden="true">
					<img
						src="<?php echo esc_url( $delivers_image['url'] ); ?>"
						alt=""
						width="1100"
						height="1604"
						loading="lazy"
					>
				</div>
			</div>
		</section>
		<?php
	}

	private function render_closing(): void {
		?>
		<section class="bwstrat-closing" aria-labelledby="bwstrat-closing-title">
			<div class="bwstrat-shell bwstrat-centred">
				<h2 class="bwstrat-closing__title" id="bwstrat-closing-title">
					<?php
					echo esc_html(
						BlueWorx_Page_Content::get(
							self::PAGE_KEY,
							'closing_title',
							__( 'One global standard for officiating — delivered through education, development and partnership at every level of the game.', 'blueworx-client-wso' )
						)
					);
					?>
				</h2>
				<p class="bwstrat-closing__lede">
					<?php
					echo esc_html(
						BlueWorx_Page_Content::get(
							self::PAGE_KEY,
							'closing_lede',
							__( 'Read the full 2025–2028 strategy, or talk to us about delivering it in your region.', 'blueworx-client-wso' )
						)
					);
					?>
				</p>
				<p class="bwstrat-actions bwstrat-actions--centred">
					<?php
					$closing_primary = BlueWorx_Page_Content::button(
						self::PAGE_KEY,
						'btn_closing_1',
						__( 'Download the strategy', 'blueworx-client-wso' ),
						self::FULL_STRATEGY_URL
					);
					// phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- button() escapes every part it renders.
					echo $this->button( $closing_primary['label'], $closing_primary['url'] );

					$closing_secondary = BlueWorx_Page_Content::button(
						self::PAGE_KEY,
						'btn_closing_2',
						__( 'Contact the WSO team', 'blueworx-client-wso' ),
						self::contact_url()
					);
					// phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- button() escapes every part it renders.
					echo $this->button( $closing_secondary['label'], $closing_secondary['url'], 'yellow' );
					?>
				</p>
			</div>
		</section>
		<?php
	}
}
