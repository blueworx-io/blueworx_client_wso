<?php
/**
 * The call to action section, drawn on the server.
 *
 * @package BlueWorx_Client_WSO
 *
 * @var array $attributes The block's attributes.
 */

defined( 'ABSPATH' ) || exit;

$wso_eyebrow   = isset( $attributes['eyebrow'] ) ? (string) $attributes['eyebrow'] : '';
$wso_heading   = isset( $attributes['heading'] ) ? (string) $attributes['heading'] : '';
$wso_text      = isset( $attributes['text'] ) ? (string) $attributes['text'] : '';
$wso_side_text = isset( $attributes['sideText'] ) ? (string) $attributes['sideText'] : '';
$wso_label     = isset( $attributes['buttonLabel'] ) ? (string) $attributes['buttonLabel'] : '';
$wso_url       = isset( $attributes['buttonUrl'] ) ? (string) $attributes['buttonUrl'] : '';

// Only factors that have words.
$wso_factors = array();
if ( isset( $attributes['factors'] ) && is_array( $attributes['factors'] ) ) {
	foreach ( $attributes['factors'] as $wso_factor ) {
		$wso_factor_label = is_array( $wso_factor ) && isset( $wso_factor['label'] ) ? (string) $wso_factor['label'] : '';
		if ( '' !== $wso_factor_label ) {
			$wso_factors[] = $wso_factor_label;
		}
	}
}

$wso_has_button = '' !== $wso_label && '' !== $wso_url;
$wso_has_main   = '' !== $wso_eyebrow . $wso_heading . $wso_text || $wso_factors;
$wso_has_aside  = '' !== $wso_side_text || $wso_has_button;

if ( ! $wso_has_main && ! $wso_has_aside ) {
	return;
}
?>
<section <?php echo get_block_wrapper_attributes( array( 'class' => 'wso-section wso-cta' ) ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Escaped by core. ?>>
	<div class="wso-section__inner wso-cta__inner">
		<?php if ( $wso_has_main ) : ?>
			<div class="wso-cta__main">
				<?php if ( '' !== $wso_eyebrow ) : ?>
					<p class="wso-eyebrow wso-cta__eyebrow"><?php echo esc_html( $wso_eyebrow ); ?></p>
				<?php endif; ?>
				<?php if ( '' !== $wso_heading ) : ?>
					<h2 class="wso-cta__heading"><?php echo BlueWorx_Blocks::inline_html( $wso_heading ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Filtered by wp_kses. ?></h2>
				<?php endif; ?>
				<?php if ( '' !== $wso_text ) : ?>
					<p class="wso-cta__text"><?php echo BlueWorx_Blocks::inline_html( $wso_text ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Filtered by wp_kses. ?></p>
				<?php endif; ?>
				<?php if ( $wso_factors ) : ?>
					<ul class="wso-cta__factors">
						<?php foreach ( $wso_factors as $wso_factor_label ) : ?>
							<li><?php echo esc_html( $wso_factor_label ); ?></li>
						<?php endforeach; ?>
					</ul>
				<?php endif; ?>
			</div>
		<?php endif; ?>
		<?php if ( $wso_has_aside ) : ?>
			<div class="wso-cta__aside">
				<?php if ( '' !== $wso_side_text ) : ?>
					<p class="wso-cta__side-text"><?php echo BlueWorx_Blocks::inline_html( $wso_side_text ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Filtered by wp_kses. ?></p>
				<?php endif; ?>
				<?php if ( $wso_has_button ) : ?>
					<a class="wso-button wso-cta__button" href="<?php echo esc_url( $wso_url ); ?>"><?php echo esc_html( $wso_label ); ?></a>
				<?php endif; ?>
			</div>
		<?php endif; ?>
	</div>
</section>
