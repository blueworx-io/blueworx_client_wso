<?php

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * The home page hero — a looping background video under a heading, two
 * buttons and the founding partners' logos.
 *
 * Placed with an Elementor widget while the site is still built in Elementor.
 * The markup lives here rather than in the widget so nothing about it depends
 * on Elementor: when the home page moves off the page builder, a shortcode can
 * hand render() the same settings.
 *
 * The video comes from the media library or from YouTube. Either way it
 * carries no controls and is muted (browsers refuse to autoplay
 * anything with sound), and a visitor who has asked their device for reduced
 * motion gets the still image instead of the moving one.
 */
final class BlueWorx_Hero {

	public const STYLE_HANDLE = 'blueworx-hero';

	public function __construct() {
		add_action( 'init', array( $this, 'register_assets' ) );

		// Only fires when Elementor is active, so the widget class — which
		// extends one of Elementor's — is never loaded on a site without it.
		add_action( 'elementor/widgets/register', array( $this, 'register_widget' ) );
	}

	public function register_assets(): void {
		wp_register_style(
			self::STYLE_HANDLE,
			BLUEWORX_CLIENT_WSO_URL . 'assets/hero.css',
			array(),
			BLUEWORX_CLIENT_WSO_VERSION
		);
	}

	/**
	 * @param \Elementor\Widgets_Manager $widgets_manager Elementor's widget registry.
	 */
	public function register_widget( $widgets_manager ): void {
		require_once __DIR__ . '/class-blueworx-hero-widget.php';

		$widgets_manager->register( new BlueWorx_Hero_Widget() );
	}

	/**
	 * The hero's markup, every part escaped.
	 *
	 * @param array<string, mixed> $settings The widget's settings, in the shape
	 *                                       Elementor stores them.
	 */
	public static function render( array $settings ): string {
		$is_youtube = ( $settings['video_source'] ?? '' ) === 'youtube';
		$video_url  = $is_youtube ? '' : self::media_url( $settings['video'] ?? array() );
		$youtube_id = $is_youtube ? self::youtube_id( (string) ( $settings['youtube_url'] ?? '' ) ) : '';
		$poster_url = self::media_url( $settings['poster'] ?? array() );
		$heading    = trim( (string) ( $settings['heading'] ?? '' ) );

		$style = sprintf(
			'--bwhero-overlay:%s;--bwhero-overlay-opacity:%s;',
			self::css_colour( (string) ( $settings['overlay_color'] ?? '' ), '#1e1450' ),
			self::opacity( $settings['overlay_opacity'] ?? array() )
		);

		// The still image sits behind the video: it is what shows while the
		// video loads, and all that shows when motion is reduced.
		if ( $poster_url !== '' ) {
			$style .= 'background-image:url("' . esc_url( $poster_url ) . '");';
		}

		ob_start();
		?>
		<section class="bwhero" style="<?php echo esc_attr( $style ); ?>">
			<?php if ( $video_url !== '' ) : ?>
				<video
					class="bwhero__video"
					autoplay
					muted
					loop
					playsinline
					disablepictureinpicture
					disableremoteplayback
					preload="auto"
					aria-hidden="true"
					tabindex="-1"
					<?php if ( $poster_url !== '' ) : ?>
						poster="<?php echo esc_url( $poster_url ); ?>"
					<?php endif; ?>
				>
					<source src="<?php echo esc_url( $video_url ); ?>" type="<?php echo esc_attr( self::video_type( $settings['video'] ?? array() ) ); ?>">
				</video>
			<?php endif; ?>

			<?php if ( $youtube_id !== '' ) : ?>
				<div class="bwhero__youtube-wrap" aria-hidden="true">
					<iframe
						class="bwhero__youtube"
						src="<?php echo esc_url( self::youtube_embed_url( $youtube_id ) ); ?>"
						title="<?php esc_attr_e( 'Background video', 'blueworx-client-wso' ); ?>"
						tabindex="-1"
						allow="autoplay; encrypted-media"
						referrerpolicy="strict-origin-when-cross-origin"
					></iframe>
				</div>
			<?php endif; ?>

			<div class="bwhero__overlay" aria-hidden="true"></div>

			<div class="bwhero__inner">
				<?php if ( $heading !== '' ) : ?>
					<h1 class="bwhero__title"><?php echo esc_html( $heading ); ?></h1>
				<?php endif; ?>

				<?php
				// phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- actions() escapes every part it renders.
				echo self::actions( $settings );
				// phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- founders() escapes every part it renders.
				echo self::founders( $settings );
				?>
			</div>
		</section>
		<?php

		return (string) ob_get_clean();
	}

	/**
	 * The two buttons. One without both a label and a link is left out, so a
	 * half-filled button cannot ship as a dead link; with neither, the row
	 * prints nothing.
	 *
	 * @param array<string, mixed> $settings
	 */
	private static function actions( array $settings ): string {
		$markup = '';

		$styles = array(
			1 => 'blue',
			2 => 'yellow',
		);

		foreach ( $styles as $n => $style ) {
			$label = trim( (string) ( $settings[ "button_{$n}_text" ] ?? '' ) );
			$link  = $settings[ "button_{$n}_link" ] ?? array();
			$url   = is_array( $link ) ? trim( (string) ( $link['url'] ?? '' ) ) : '';

			if ( $label === '' || $url === '' ) {
				continue;
			}

			$markup .= sprintf(
				'<a class="bwhero__btn bwhero__btn--%s" href="%s"%s>%s</a>',
				esc_attr( $style ),
				esc_url( $url ),
				empty( $link['is_external'] ) ? '' : ' target="_blank" rel="noopener"',
				esc_html( $label )
			);
		}

		return $markup === '' ? '' : '<div class="bwhero__actions">' . $markup . '</div>';
	}

	/**
	 * The "Founded by" label and its logos. Each logo's name is its alt text;
	 * left empty, the media library's own alt text is used.
	 *
	 * @param array<string, mixed> $settings
	 */
	private static function founders( array $settings ): string {
		$logos = '';

		foreach ( (array) ( $settings['logos'] ?? array() ) as $item ) {
			if ( ! is_array( $item ) ) {
				continue;
			}

			$media = is_array( $item['logo'] ?? null ) ? $item['logo'] : array();
			$name  = trim( (string) ( $item['name'] ?? '' ) );
			$id    = (int) ( $media['id'] ?? 0 );
			$img   = '';

			if ( $id > 0 ) {
				$attrs = array( 'class' => 'bwhero__logo' );
				if ( $name !== '' ) {
					$attrs['alt'] = $name;
				}
				$img = wp_get_attachment_image( $id, 'medium', false, $attrs );
			}

			// No attachment, or one WordPress cannot size (an SVG, usually).
			if ( $img === '' ) {
				$url = self::media_url( $media );
				if ( $url === '' ) {
					continue;
				}
				$img = sprintf( '<img class="bwhero__logo" src="%s" alt="%s">', esc_url( $url ), esc_attr( $name ) );
			}

			$logos .= '<li>' . $img . '</li>';
		}

		$label = trim( (string) ( $settings['founded_label'] ?? '' ) );

		if ( $logos === '' && $label === '' ) {
			return '';
		}

		$markup = '<div class="bwhero__founders">';
		if ( $label !== '' ) {
			$markup .= '<p class="bwhero__founders-label">' . esc_html( $label ) . '</p>';
		}
		if ( $logos !== '' ) {
			$markup .= '<ul class="bwhero__logos">' . $logos . '</ul>';
		}

		return $markup . '</div>';
	}

	/**
	 * A media setting's address: the attachment's current one when it is in
	 * the library, so a replaced file is picked up; otherwise the stored URL.
	 *
	 * @param mixed $media
	 */
	private static function media_url( $media ): string {
		if ( ! is_array( $media ) ) {
			return '';
		}

		$id = (int) ( $media['id'] ?? 0 );
		if ( $id > 0 ) {
			$url = wp_get_attachment_url( $id );
			if ( is_string( $url ) && $url !== '' ) {
				return $url;
			}
		}

		return trim( (string) ( $media['url'] ?? '' ) );
	}

	/**
	 * The 11-character video id from any of the shapes a YouTube link is
	 * shared in — watch?v=, youtu.be/, /embed/, /shorts/, /live/. Anything
	 * that is not a YouTube link gives '', and the hero falls back to its still
	 * image rather than embedding someone else's page.
	 */
	private static function youtube_id( string $url ): string {
		$parts = wp_parse_url( trim( $url ) );
		$host  = strtolower( (string) ( $parts['host'] ?? '' ) );
		$path  = (string) ( $parts['path'] ?? '' );

		if ( $host === 'youtu.be' ) {
			$candidate = ltrim( $path, '/' );
		} elseif ( preg_match( '/(^|\.)youtube(-nocookie)?\.com$/', $host ) ) {
			parse_str( (string) ( $parts['query'] ?? '' ), $query );
			$candidate = (string) ( $query['v'] ?? '' );

			if ( $candidate === '' && preg_match( '#^/(embed|shorts|live)/([^/]+)#', $path, $m ) ) {
				$candidate = $m[2];
			}
		} else {
			return '';
		}

		return preg_match( '/^[A-Za-z0-9_-]{11}$/', $candidate ) ? $candidate : '';
	}

	/**
	 * Muted, looping, controls off. The no-cookie host sets no tracking
	 * cookies until a visitor interacts with the player — which, with clicks
	 * passed through to the page, they never do.
	 */
	private static function youtube_embed_url( string $id ): string {
		return add_query_arg(
			array(
				'autoplay'       => '1',
				'mute'           => '1',
				'loop'           => '1',
				// YouTube only loops a single video when it is also its own playlist.
				'playlist'       => $id,
				'controls'       => '0',
				'playsinline'    => '1',
				'disablekb'      => '1',
				'rel'            => '0',
				'iv_load_policy' => '3',
			),
			'https://www.youtube-nocookie.com/embed/' . $id
		);
	}

	/** @param mixed $media */
	private static function video_type( $media ): string {
		$id   = is_array( $media ) ? (int) ( $media['id'] ?? 0 ) : 0;
		$type = $id > 0 ? get_post_mime_type( $id ) : false;

		return is_string( $type ) && strpos( $type, 'video/' ) === 0 ? $type : 'video/mp4';
	}

	/**
	 * A colour fit to drop into a style attribute. Elementor hands back a hex
	 * or rgba value, or a var() for a global colour; anything carrying other
	 * characters is refused rather than passed into the page's CSS.
	 */
	private static function css_colour( string $value, string $fallback ): string {
		$value = trim( $value );

		return ( $value !== '' && preg_match( '/^[#a-zA-Z0-9(),.%\s-]+$/', $value ) ) ? $value : $fallback;
	}

	/**
	 * @param mixed $slider Elementor's slider value, with the number under 'size'.
	 */
	private static function opacity( $slider ): string {
		$size = is_array( $slider ) && is_numeric( $slider['size'] ?? null ) ? (float) $slider['size'] : 0.6;

		return (string) max( 0, min( 1, $size ) );
	}
}
