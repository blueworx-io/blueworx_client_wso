<?php
/**
 * The steps section, drawn on the server.
 *
 * @package BlueWorx_Client_WSO
 *
 * @var array $attributes The block's attributes.
 */

defined( 'ABSPATH' ) || exit;

$wso_eyebrow   = BlueWorx_Blocks::text_value( $attributes['eyebrow'] ?? '' );
$wso_heading   = BlueWorx_Blocks::text_value( $attributes['heading'] ?? '' );
$wso_text      = BlueWorx_Blocks::text_value( $attributes['text'] ?? '' );
$wso_image_url = BlueWorx_Blocks::text_value( $attributes['imageUrl'] ?? '' );
$wso_image_alt = BlueWorx_Blocks::text_value( $attributes['imageAlt'] ?? '' );

// Only steps that have something to say.
$wso_steps = BlueWorx_Blocks::list_items(
	$attributes['steps'] ?? array(),
	array( 'title', 'text', 'ticks' ),
	array( 'ticks' => array( 'BlueWorx_Blocks', 'text_list' ) )
);

// A description with no image is not content.
if ( '' === $wso_eyebrow . $wso_heading . $wso_text . $wso_image_url && ! $wso_steps ) {
	return;
}

?>
<section <?php echo get_block_wrapper_attributes( array( 'class' => 'wso-section wso-steps' ) ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Escaped by core. ?>>
	<div class="wso-section__inner wso-section__inner--wide wso-steps__inner">
		<?php if ( '' !== $wso_eyebrow ) : ?>
			<p class="wso-eyebrow wso-steps__eyebrow"><?php echo esc_html( $wso_eyebrow ); ?></p>
		<?php endif; ?>
		<?php if ( '' !== $wso_heading ) : ?>
			<h2 class="wso-steps__heading"><?php echo BlueWorx_Blocks::inline_html( $wso_heading ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Filtered by wp_kses. ?></h2>
		<?php endif; ?>
		<?php if ( '' !== $wso_text ) : ?>
			<p class="wso-steps__text"><?php echo BlueWorx_Blocks::inline_html( $wso_text ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Filtered by wp_kses. ?></p>
		<?php endif; ?>
		<?php if ( $wso_steps ) : ?>
			<ol class="wso-steps__list" role="list">
				<?php foreach ( $wso_steps as $wso_step ) : ?>
					<?php $wso_ticks = $wso_step['ticks']; ?>
					<li class="wso-steps__step">
						<?php if ( '' !== $wso_step['title'] ) : ?>
							<h3 class="wso-steps__title"><?php echo esc_html( $wso_step['title'] ); ?></h3>
						<?php endif; ?>
						<?php if ( '' !== $wso_step['text'] ) : ?>
							<p class="wso-steps__step-text"><?php echo esc_html( $wso_step['text'] ); ?></p>
						<?php endif; ?>
						<?php if ( $wso_ticks ) : ?>
							<ul class="wso-steps__ticks" role="list">
								<?php foreach ( $wso_ticks as $wso_tick ) : ?>
									<li><?php echo esc_html( $wso_tick ); ?></li>
								<?php endforeach; ?>
							</ul>
						<?php endif; ?>
					</li>
				<?php endforeach; ?>
			</ol>
		<?php endif; ?>
	</div>
	<?php if ( '' !== $wso_image_url ) : ?>
		<div class="wso-steps__media">
			<?php // decoding="auto" is stated because WordPress adds decoding="async" to any image that does not say, and that left the photograph unpainted until scrolled to (an empty half to a page check). Lazy loading stays. ?>
			<img class="wso-steps__image" src="<?php echo esc_url( $wso_image_url ); ?>" alt="<?php echo esc_attr( $wso_image_alt ); ?>" loading="lazy" decoding="auto">
		</div>
	<?php endif; ?>
</section>
