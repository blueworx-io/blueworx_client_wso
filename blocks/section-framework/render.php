<?php
/**
 * The framework section, drawn on the server.
 *
 * @package BlueWorx_Client_WSO
 *
 * @var array $attributes The block's attributes.
 */

defined( 'ABSPATH' ) || exit;

$wso_eyebrow     = BlueWorx_Blocks::text_value( $attributes['eyebrow'] ?? '' );
$wso_heading_one = BlueWorx_Blocks::text_value( $attributes['headingOne'] ?? '' );
$wso_heading_two = BlueWorx_Blocks::text_value( $attributes['headingTwo'] ?? '' );
$wso_stat_value  = BlueWorx_Blocks::text_value( $attributes['statValue'] ?? '' );
$wso_stat_label  = BlueWorx_Blocks::text_value( $attributes['statLabel'] ?? '' );
$wso_text        = BlueWorx_Blocks::text_value( $attributes['text'] ?? '' );

// Only notes that have something to say.
$wso_notes = BlueWorx_Blocks::list_items( $attributes['notes'] ?? array(), array( 'label', 'text' ) );

if ( '' === $wso_eyebrow . $wso_heading_one . $wso_heading_two . $wso_stat_value . $wso_stat_label . $wso_text && ! $wso_notes ) {
	return;
}

?>
<section <?php echo get_block_wrapper_attributes( array( 'class' => 'wso-section wso-framework' ) ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Escaped by core. ?>>
	<div class="wso-section__inner wso-framework__inner">
		<div class="wso-framework__lead">
			<?php if ( '' !== $wso_eyebrow ) : ?>
				<p class="wso-eyebrow wso-framework__eyebrow"><?php echo esc_html( $wso_eyebrow ); ?></p>
			<?php endif; ?>
			<?php if ( '' !== $wso_heading_one . $wso_heading_two ) : ?>
				<?php // The two halves are one heading. The plus is only drawn, and read out as "and". ?>
				<h2 class="wso-framework__heading">
					<?php if ( '' !== $wso_heading_one ) : ?>
						<span class="wso-framework__line"><?php echo BlueWorx_Blocks::inline_html( $wso_heading_one ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Filtered by wp_kses. ?></span>
					<?php endif; ?>
					<?php if ( '' !== $wso_heading_one && '' !== $wso_heading_two ) : ?>
						<span class="wso-framework__plus" aria-hidden="true">+</span>
						<span class="wso-framework__and"><?php esc_html_e( 'and', 'blueworx-client-wso' ); ?></span>
					<?php endif; ?>
					<?php if ( '' !== $wso_heading_two ) : ?>
						<span class="wso-framework__line"><?php echo BlueWorx_Blocks::inline_html( $wso_heading_two ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Filtered by wp_kses. ?></span>
					<?php endif; ?>
				</h2>
			<?php endif; ?>
			<?php if ( '' !== $wso_stat_value . $wso_stat_label ) : ?>
				<div class="wso-framework__stat">
					<?php if ( '' !== $wso_stat_value ) : ?>
						<span class="wso-framework__stat-value"><?php echo esc_html( $wso_stat_value ); ?></span>
					<?php endif; ?>
					<?php if ( '' !== $wso_stat_label ) : ?>
						<span class="wso-framework__stat-label"><?php echo esc_html( $wso_stat_label ); ?></span>
					<?php endif; ?>
				</div>
			<?php endif; ?>
		</div>
		<?php if ( '' !== $wso_text || $wso_notes ) : ?>
			<div class="wso-framework__body">
				<?php if ( '' !== $wso_text ) : ?>
					<p class="wso-framework__text"><?php echo BlueWorx_Blocks::inline_html( $wso_text ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Filtered by wp_kses. ?></p>
				<?php endif; ?>
				<?php if ( $wso_notes ) : ?>
					<div class="wso-framework__notes">
						<?php foreach ( $wso_notes as $wso_note ) : ?>
							<div class="wso-framework__note">
								<?php if ( '' !== $wso_note['label'] ) : ?>
									<h3 class="wso-framework__note-label"><?php echo esc_html( $wso_note['label'] ); ?></h3>
								<?php endif; ?>
								<?php if ( '' !== $wso_note['text'] ) : ?>
									<p class="wso-framework__note-text"><?php echo esc_html( $wso_note['text'] ); ?></p>
								<?php endif; ?>
							</div>
						<?php endforeach; ?>
					</div>
				<?php endif; ?>
			</div>
		<?php endif; ?>
	</div>
</section>
