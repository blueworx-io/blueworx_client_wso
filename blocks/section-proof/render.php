<?php
/**
 * The proof section, drawn on the server.
 *
 * @package BlueWorx_Client_WSO
 *
 * @var array $attributes The block's attributes.
 */

defined( 'ABSPATH' ) || exit;

$wso_eyebrow     = BlueWorx_Blocks::text_value( $attributes['eyebrow'] ?? '' );
$wso_heading     = BlueWorx_Blocks::text_value( $attributes['heading'] ?? '' );
$wso_stat_value  = BlueWorx_Blocks::text_value( $attributes['statValue'] ?? '' );
$wso_stat_label  = BlueWorx_Blocks::text_value( $attributes['statLabel'] ?? '' );
$wso_image_url   = BlueWorx_Blocks::text_value( $attributes['imageUrl'] ?? '' );
$wso_image_alt   = BlueWorx_Blocks::text_value( $attributes['imageAlt'] ?? '' );

// A description with no image is not content.
if ( '' === $wso_eyebrow . $wso_heading . $wso_stat_value . $wso_stat_label . $wso_image_url ) {
	return;
}

?>
<section <?php echo get_block_wrapper_attributes( array( 'class' => 'wso-section wso-proof' ) ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Escaped by core. ?>>
	<div class="wso-section__inner wso-proof__inner">
		<?php if ( '' !== $wso_eyebrow ) : ?>
			<p class="wso-eyebrow wso-proof__eyebrow"><?php echo esc_html( $wso_eyebrow ); ?></p>
		<?php endif; ?>
		<?php if ( '' !== $wso_heading ) : ?>
			<h2 class="wso-proof__heading"><?php echo BlueWorx_Blocks::inline_html( $wso_heading ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Filtered by wp_kses. ?></h2>
		<?php endif; ?>
		<?php if ( '' !== $wso_stat_value . $wso_stat_label ) : ?>
			<p class="wso-proof__stat">
				<?php if ( '' !== $wso_stat_value ) : ?>
					<span class="wso-proof__stat-value"><?php echo esc_html( $wso_stat_value ); ?></span>
				<?php endif; ?>
				<?php if ( '' !== $wso_stat_label ) : ?>
					<span class="wso-proof__stat-label"><?php echo esc_html( $wso_stat_label ); ?></span>
				<?php endif; ?>
			</p>
		<?php endif; ?>
	</div>
	<?php if ( '' !== $wso_image_url ) : ?>
		<div class="wso-proof__media">
			<img class="wso-proof__image" src="<?php echo esc_url( $wso_image_url ); ?>" alt="<?php echo esc_attr( $wso_image_alt ); ?>" loading="lazy" decoding="async">
		</div>
	<?php endif; ?>
</section>
