<?php
/**
 * The intro section, drawn on the server.
 *
 * @package BlueWorx_Client_WSO
 *
 * @var array $attributes The block's attributes.
 */

defined( 'ABSPATH' ) || exit;

$wso_eyebrow    = BlueWorx_Blocks::text_value( $attributes['eyebrow'] ?? '' );
$wso_heading    = BlueWorx_Blocks::text_value( $attributes['heading'] ?? '' );
$wso_tags_label = BlueWorx_Blocks::text_value( $attributes['tagsLabel'] ?? '' );
$wso_text       = BlueWorx_Blocks::text_value( $attributes['text'] ?? '' );

// The tags are a list; blank ones are skipped. A page saved with one tag on each line reads the same.
$wso_tags = BlueWorx_Blocks::text_list( $attributes['tags'] ?? array() );

if ( '' === $wso_eyebrow . $wso_heading . $wso_tags_label . $wso_text && ! $wso_tags ) {
	return;
}

$wso_has_side = '' !== $wso_tags_label . $wso_text || $wso_tags;
?>
<section <?php echo BlueWorx_Blocks::wrapper( 'wso-section wso-intro' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Escaped by core. ?>>
	<div class="wso-section__inner wso-intro__inner">
		<?php if ( '' !== $wso_eyebrow . $wso_heading ) : ?>
			<div class="wso-intro__main">
				<?php if ( '' !== $wso_eyebrow ) : ?>
					<p class="wso-eyebrow wso-intro__eyebrow"><?php echo esc_html( $wso_eyebrow ); ?></p>
				<?php endif; ?>
				<?php if ( '' !== $wso_heading ) : ?>
					<h2 class="wso-intro__heading"><?php echo BlueWorx_Blocks::inline_html( $wso_heading ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Filtered by wp_kses. ?></h2>
				<?php endif; ?>
			</div>
		<?php endif; ?>
		<?php if ( $wso_has_side ) : ?>
			<div class="wso-intro__side">
				<?php if ( '' !== $wso_tags_label ) : ?>
					<p class="wso-eyebrow wso-intro__tags-label"><?php echo esc_html( $wso_tags_label ); ?></p>
				<?php endif; ?>
				<?php if ( $wso_tags ) : ?>
					<ul class="wso-intro__tags" role="list">
						<?php foreach ( $wso_tags as $wso_tag ) : ?>
							<li><?php echo esc_html( $wso_tag ); ?></li>
						<?php endforeach; ?>
					</ul>
				<?php endif; ?>
				<?php if ( '' !== $wso_text ) : ?>
					<p class="wso-intro__text"><?php echo BlueWorx_Blocks::inline_html( $wso_text ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Filtered by wp_kses. ?></p>
				<?php endif; ?>
			</div>
		<?php endif; ?>
	</div>
</section>
