<?php
/**
 * The process section, drawn on the server.
 *
 * @package BlueWorx_Client_WSO
 *
 * @var array $attributes The block's attributes.
 */

defined( 'ABSPATH' ) || exit;

$wso_eyebrow = BlueWorx_Blocks::text_value( $attributes['eyebrow'] ?? '' );
$wso_heading = BlueWorx_Blocks::text_value( $attributes['heading'] ?? '' );

// Only steps that have something to say. They are numbered in order, from 1.
$wso_steps = BlueWorx_Blocks::list_items( $attributes['steps'] ?? array(), array( 'title', 'text' ) );

if ( '' === $wso_eyebrow . $wso_heading && ! $wso_steps ) {
	return;
}
?>
<section <?php echo BlueWorx_Blocks::wrapper( 'wso-section wso-process' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Escaped by core. ?>>
	<div class="wso-section__inner">
		<?php if ( '' !== $wso_eyebrow ) : ?>
			<p class="wso-eyebrow wso-process__eyebrow"><?php echo esc_html( $wso_eyebrow ); ?></p>
		<?php endif; ?>
		<?php if ( '' !== $wso_heading ) : ?>
			<h2 class="wso-process__heading"><?php echo BlueWorx_Blocks::inline_html( $wso_heading ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Filtered by wp_kses. ?></h2>
		<?php endif; ?>
		<?php if ( $wso_steps ) : ?>
			<ol class="wso-process__steps" role="list">
				<?php foreach ( $wso_steps as $wso_index => $wso_step ) : ?>
					<li class="wso-process__step">
						<span class="wso-process__number" aria-hidden="true"><?php echo esc_html( (string) ( $wso_index + 1 ) ); ?></span>
						<?php if ( '' !== $wso_step['title'] ) : ?>
							<h3 class="wso-process__title"><?php echo esc_html( $wso_step['title'] ); ?></h3>
						<?php endif; ?>
						<?php if ( '' !== $wso_step['text'] ) : ?>
							<p class="wso-process__text"><?php echo esc_html( $wso_step['text'] ); ?></p>
						<?php endif; ?>
					</li>
				<?php endforeach; ?>
			</ol>
		<?php endif; ?>
	</div>
</section>
