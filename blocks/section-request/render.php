<?php
/**
 * The request section, drawn on the server.
 *
 * The form is a SureForms form, chosen by its ID, so the site's team can change its fields and
 * where its entries go without a plugin release. When no form is chosen, or SureForms is off,
 * a button takes its place.
 *
 * @package BlueWorx_Client_WSO
 *
 * @var array $attributes The block's attributes.
 */

defined( 'ABSPATH' ) || exit;

$wso_eyebrow = BlueWorx_Blocks::text_value( $attributes['eyebrow'] ?? '' );
$wso_heading = BlueWorx_Blocks::text_value( $attributes['heading'] ?? '' );
$wso_text    = BlueWorx_Blocks::text_value( $attributes['text'] ?? '' );
$wso_label   = BlueWorx_Blocks::text_value( $attributes['buttonLabel'] ?? '' );
$wso_url     = BlueWorx_Blocks::text_value( $attributes['buttonUrl'] ?? '' );
$wso_form_id = absint( $attributes['formId'] ?? 0 );

$wso_form = '';
if ( $wso_form_id > 0 && shortcode_exists( 'sureforms' ) ) {
	$wso_form = trim( (string) do_shortcode( '[sureforms id="' . $wso_form_id . '"]' ) );
}

$wso_has_button = '' === $wso_form && '' !== $wso_label && '' !== $wso_url;

if ( '' === $wso_eyebrow . $wso_heading . $wso_text . $wso_form && ! $wso_has_button ) {
	return;
}
?>
<section <?php echo BlueWorx_Blocks::wrapper( 'wso-section wso-request', $attributes['anchor'] ?? '' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Escaped by core. ?>>
	<div class="wso-section__inner wso-request__inner">
		<?php if ( '' !== $wso_eyebrow . $wso_heading . $wso_text ) : ?>
			<div class="wso-request__main">
				<?php if ( '' !== $wso_eyebrow ) : ?>
					<p class="wso-eyebrow wso-request__eyebrow"><?php echo esc_html( $wso_eyebrow ); ?></p>
				<?php endif; ?>
				<?php if ( '' !== $wso_heading ) : ?>
					<h2 class="wso-request__heading"><?php echo BlueWorx_Blocks::inline_html( $wso_heading ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Filtered by wp_kses. ?></h2>
				<?php endif; ?>
				<?php if ( '' !== $wso_text ) : ?>
					<p class="wso-request__text"><?php echo BlueWorx_Blocks::inline_html( $wso_text ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Filtered by wp_kses. ?></p>
				<?php endif; ?>
			</div>
		<?php endif; ?>
		<?php if ( '' !== $wso_form ) : ?>
			<div class="wso-request__form">
				<?php echo $wso_form; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- SureForms' own output, escaped by SureForms. ?>
			</div>
		<?php elseif ( $wso_has_button ) : ?>
			<div class="wso-request__form wso-request__form--button">
				<a class="wso-button wso-request__button" href="<?php echo esc_url( $wso_url ); ?>"><?php echo esc_html( $wso_label ); ?></a>
			</div>
		<?php endif; ?>
	</div>
</section>
