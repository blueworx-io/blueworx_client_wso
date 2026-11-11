<?php
/**
 * The statement section, drawn on the server.
 *
 * @package BlueWorx_Client_WSO
 *
 * @var array $attributes The block's attributes.
 */

defined( 'ABSPATH' ) || exit;

$wso_eyebrow  = isset( $attributes['eyebrow'] ) ? (string) $attributes['eyebrow'] : '';
$wso_heading  = isset( $attributes['heading'] ) ? (string) $attributes['heading'] : '';
$wso_text_one = isset( $attributes['textOne'] ) ? (string) $attributes['textOne'] : '';
$wso_text_two = isset( $attributes['textTwo'] ) ? (string) $attributes['textTwo'] : '';

// Only cards that have something to say.
$wso_cards = array();
if ( isset( $attributes['cards'] ) && is_array( $attributes['cards'] ) ) {
	foreach ( $attributes['cards'] as $wso_card ) {
		if ( ! is_array( $wso_card ) ) {
			continue;
		}
		$wso_card_label = isset( $wso_card['label'] ) ? (string) $wso_card['label'] : '';
		$wso_card_text  = isset( $wso_card['text'] ) ? (string) $wso_card['text'] : '';
		if ( '' !== $wso_card_label . $wso_card_text ) {
			$wso_cards[] = array(
				'label' => $wso_card_label,
				'text'  => $wso_card_text,
			);
		}
	}
}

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
