<?php
/**
 * The programme section, drawn on the server.
 *
 * @package BlueWorx_Client_WSO
 *
 * @var array $attributes The block's attributes.
 */

defined( 'ABSPATH' ) || exit;

$wso_eyebrow   = BlueWorx_Blocks::text_value( $attributes['eyebrow'] ?? '' );
$wso_heading   = BlueWorx_Blocks::text_value( $attributes['heading'] ?? '' );
$wso_text      = BlueWorx_Blocks::text_value( $attributes['text'] ?? '' );
$wso_label     = BlueWorx_Blocks::text_value( $attributes['buttonLabel'] ?? '' );
$wso_url       = BlueWorx_Blocks::text_value( $attributes['buttonUrl'] ?? '' );
$wso_note      = BlueWorx_Blocks::text_value( $attributes['note'] ?? '' );
$wso_image_url = BlueWorx_Blocks::text_value( $attributes['imageUrl'] ?? '' );
$wso_image_alt = BlueWorx_Blocks::text_value( $attributes['imageAlt'] ?? '' );

// The ticked items are a list; blank ones are skipped. A page saved with one on each line reads the same.
$wso_ticks = BlueWorx_Blocks::text_list( $attributes['ticks'] ?? array() );

$wso_has_button = '' !== $wso_label && '' !== $wso_url;

// A description with no image is not content.
if ( '' === $wso_eyebrow . $wso_heading . $wso_text . $wso_note . $wso_image_url && ! $wso_ticks && ! $wso_has_button ) {
	return;
}

$wso_classes = 'wso-section wso-programme' . ( '' === $wso_image_url ? ' wso-programme--no-image' : '' );
?>
<section <?php echo BlueWorx_Blocks::wrapper( $wso_classes, $attributes['anchor'] ?? '' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Escaped by core. ?>>
	<?php if ( '' !== $wso_image_url ) : ?>
		<div class="wso-programme__media">
			<img class="wso-programme__image" src="<?php echo esc_url( $wso_image_url ); ?>" alt="<?php echo esc_attr( $wso_image_alt ); ?>" loading="lazy" decoding="async">
		</div>
	<?php endif; ?>
	<div class="wso-programme__body">
		<?php if ( '' !== $wso_eyebrow ) : ?>
			<p class="wso-eyebrow wso-programme__eyebrow"><?php echo esc_html( $wso_eyebrow ); ?></p>
		<?php endif; ?>
		<?php if ( '' !== $wso_heading ) : ?>
			<h2 class="wso-programme__heading"><?php echo BlueWorx_Blocks::inline_html( $wso_heading ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Filtered by wp_kses. ?></h2>
		<?php endif; ?>
		<?php if ( '' !== $wso_text ) : ?>
			<p class="wso-programme__text"><?php echo BlueWorx_Blocks::inline_html( $wso_text ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Filtered by wp_kses. ?></p>
		<?php endif; ?>
		<?php if ( $wso_ticks ) : ?>
			<ul class="wso-programme__ticks" role="list">
				<?php foreach ( $wso_ticks as $wso_tick ) : ?>
					<li><?php echo esc_html( $wso_tick ); ?></li>
				<?php endforeach; ?>
			</ul>
		<?php endif; ?>
		<?php if ( $wso_has_button || '' !== $wso_note ) : ?>
			<div class="wso-programme__action">
				<?php if ( $wso_has_button ) : ?>
					<a class="wso-button wso-button--outline wso-programme__button" href="<?php echo esc_url( $wso_url ); ?>"><?php echo esc_html( $wso_label ); ?></a>
				<?php endif; ?>
				<?php if ( '' !== $wso_note ) : ?>
					<p class="wso-programme__note"><?php echo esc_html( $wso_note ); ?></p>
				<?php endif; ?>
			</div>
		<?php endif; ?>
	</div>
</section>
