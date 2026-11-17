<?php
/**
 * The testimonials section, drawn on the server.
 *
 * @package BlueWorx_Client_WSO
 *
 * @var array $attributes The block's attributes.
 */

defined( 'ABSPATH' ) || exit;

$wso_eyebrow = BlueWorx_Blocks::text_value( $attributes['eyebrow'] ?? '' );

// Only quotes that have something to say. A logo with no quote and no name is not a quote.
$wso_quotes = array_values(
	array_filter(
		BlueWorx_Blocks::list_items( $attributes['quotes'] ?? array(), array( 'quote', 'name', 'role', 'imageUrl', 'imageAlt' ) ),
		static function ( $q ) {
			return '' !== $q['quote'] . $q['name'] . $q['role'];
		}
	)
);

if ( '' === $wso_eyebrow && ! $wso_quotes ) {
	return;
}

/**
 * Draws one quote: the words, then who said it, with their logo when there is one.
 *
 * @param array  $q     The quote.
 * @param string $extra Extra class.
 */
$wso_draw_quote = static function ( array $q, string $extra = '' ) {
	?>
	<figure class="wso-testimonials__quote<?php echo '' === $extra ? '' : ' ' . esc_attr( $extra ); ?>">
		<?php if ( '' !== $q['quote'] ) : ?>
			<blockquote class="wso-testimonials__words"><p><?php echo esc_html( $q['quote'] ); ?></p></blockquote>
		<?php endif; ?>
		<?php if ( '' !== $q['name'] . $q['role'] ) : ?>
			<figcaption class="wso-testimonials__by">
				<?php if ( '' !== $q['imageUrl'] ) : ?>
					<img class="wso-testimonials__logo" src="<?php echo esc_url( $q['imageUrl'] ); ?>" alt="<?php echo esc_attr( $q['imageAlt'] ); ?>" loading="lazy" decoding="async">
				<?php endif; ?>
				<span>
					<?php if ( '' !== $q['name'] ) : ?>
						<cite class="wso-testimonials__name"><?php echo esc_html( $q['name'] ); ?></cite>
					<?php endif; ?>
					<?php if ( '' !== $q['role'] ) : ?>
						<span class="wso-testimonials__role"><?php echo esc_html( $q['role'] ); ?></span>
					<?php endif; ?>
				</span>
			</figcaption>
		<?php endif; ?>
	</figure>
	<?php
};

// The first quote is the large one; the next fills the left column below it, the rest stack on the right.
$wso_featured = array_shift( $wso_quotes );
$wso_left     = array_shift( $wso_quotes );
?>
<section <?php echo BlueWorx_Blocks::wrapper( 'wso-section wso-testimonials' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Escaped by core. ?>>
	<div class="wso-section__inner">
		<?php if ( '' !== $wso_eyebrow ) : ?>
			<p class="wso-eyebrow wso-testimonials__eyebrow"><?php echo esc_html( $wso_eyebrow ); ?></p>
		<?php endif; ?>
		<?php
		if ( $wso_featured ) {
			$wso_draw_quote( $wso_featured, 'wso-testimonials__quote--featured' );
		}
		?>
		<?php if ( $wso_left ) : ?>
			<div class="wso-testimonials__more">
				<div class="wso-testimonials__column">
					<?php $wso_draw_quote( $wso_left, 'wso-testimonials__quote--long' ); ?>
				</div>
				<?php if ( $wso_quotes ) : ?>
					<div class="wso-testimonials__column">
						<?php
						foreach ( $wso_quotes as $wso_quote ) {
							$wso_draw_quote( $wso_quote );
						}
						?>
					</div>
				<?php endif; ?>
			</div>
		<?php endif; ?>
	</div>
</section>
