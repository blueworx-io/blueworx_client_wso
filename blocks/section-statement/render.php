<?php
/**
 * The statement section, drawn on the server.
 *
 * @package BlueWorx_Client_WSO
 *
 * @var array $attributes The block's attributes.
 */

defined( 'ABSPATH' ) || exit;

$wso_eyebrow  = BlueWorx_Blocks::text_value( $attributes['eyebrow'] ?? '' );
$wso_heading  = BlueWorx_Blocks::text_value( $attributes['heading'] ?? '' );
$wso_text_one = BlueWorx_Blocks::text_value( $attributes['textOne'] ?? '' );
$wso_text_two = BlueWorx_Blocks::text_value( $attributes['textTwo'] ?? '' );

// Only cards that have something to say.
$wso_cards = BlueWorx_Blocks::list_items( $attributes['cards'] ?? array(), array( 'label', 'text' ) );

if ( '' === $wso_eyebrow . $wso_heading . $wso_text_one . $wso_text_two && ! $wso_cards ) {
	return;
}

?>
<section <?php echo get_block_wrapper_attributes( array( 'class' => 'wso-section wso-statement' ) ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Escaped by core. ?>>
	<div class="wso-section__inner">
		<?php if ( '' !== $wso_eyebrow ) : ?>
			<p class="wso-eyebrow wso-statement__eyebrow"><?php echo esc_html( $wso_eyebrow ); ?></p>
		<?php endif; ?>
		<?php if ( '' !== $wso_heading ) : ?>
			<h2 class="wso-statement__heading"><?php echo BlueWorx_Blocks::inline_html( $wso_heading ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Filtered by wp_kses. ?></h2>
		<?php endif; ?>
		<?php if ( '' !== $wso_text_one . $wso_text_two ) : ?>
			<div class="wso-statement__columns">
				<?php if ( '' !== $wso_text_one ) : ?>
					<p class="wso-statement__text"><?php echo BlueWorx_Blocks::inline_html( $wso_text_one ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Filtered by wp_kses. ?></p>
				<?php endif; ?>
				<?php if ( '' !== $wso_text_two ) : ?>
					<p class="wso-statement__text"><?php echo BlueWorx_Blocks::inline_html( $wso_text_two ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Filtered by wp_kses. ?></p>
				<?php endif; ?>
			</div>
		<?php endif; ?>
		<?php if ( $wso_cards ) : ?>
			<div class="wso-statement__cards">
				<?php foreach ( $wso_cards as $wso_card ) : ?>
					<div class="wso-statement__card">
						<?php if ( '' !== $wso_card['label'] ) : ?>
							<h3 class="wso-statement__card-label"><?php echo esc_html( $wso_card['label'] ); ?></h3>
						<?php endif; ?>
						<?php if ( '' !== $wso_card['text'] ) : ?>
							<p class="wso-statement__card-text"><?php echo esc_html( $wso_card['text'] ); ?></p>
						<?php endif; ?>
					</div>
				<?php endforeach; ?>
			</div>
		<?php endif; ?>
	</div>
</section>
