<?php
/**
 * The spotlight section, drawn on the server.
 *
 * @package BlueWorx_Client_WSO
 *
 * @var array $attributes The block's attributes.
 */

defined( 'ABSPATH' ) || exit;

$wso_eyebrow    = BlueWorx_Blocks::text_value( $attributes['eyebrow'] ?? '' );
$wso_heading    = BlueWorx_Blocks::text_value( $attributes['heading'] ?? '' );
$wso_text       = BlueWorx_Blocks::text_value( $attributes['text'] ?? '' );
$wso_tag        = BlueWorx_Blocks::text_value( $attributes['cardTag'] ?? '' );
$wso_card_title = BlueWorx_Blocks::text_value( $attributes['cardTitle'] ?? '' );
$wso_card_text  = BlueWorx_Blocks::text_value( $attributes['cardText'] ?? '' );
$wso_facts      = BlueWorx_Blocks::pair_list( $attributes['details'] ?? array(), array( 'label', 'value' ), 0 );
$wso_label      = BlueWorx_Blocks::text_value( $attributes['buttonLabel'] ?? '' );
$wso_url        = BlueWorx_Blocks::text_value( $attributes['buttonUrl'] ?? '' );

$wso_has_copy = '' !== $wso_eyebrow . $wso_heading . $wso_text;
$wso_has_card = '' !== $wso_tag . $wso_card_title . $wso_card_text . $wso_label . $wso_url || $wso_facts;

if ( ! $wso_has_copy && ! $wso_has_card ) {
	return;
}
?>
<section <?php echo BlueWorx_Blocks::wrapper( 'wso-section wso-spotlight', $attributes['anchor'] ?? '' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Escaped by core. ?>>
	<div class="wso-section__inner wso-spotlight__inner">
		<?php if ( $wso_has_copy ) : ?>
			<div class="wso-spotlight__copy">
				<?php if ( '' !== $wso_eyebrow ) : ?>
					<p class="wso-eyebrow wso-spotlight__eyebrow"><?php echo esc_html( $wso_eyebrow ); ?></p>
				<?php endif; ?>
				<?php if ( '' !== $wso_heading ) : ?>
					<h2 class="wso-spotlight__heading"><?php echo BlueWorx_Blocks::inline_html( $wso_heading ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Filtered by wp_kses. ?></h2>
				<?php endif; ?>
				<?php if ( '' !== $wso_text ) : ?>
					<p class="wso-spotlight__text"><?php echo BlueWorx_Blocks::inline_html( $wso_text ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Filtered by wp_kses. ?></p>
				<?php endif; ?>
			</div>
		<?php endif; ?>
		<?php if ( $wso_has_card ) : ?>
			<div class="wso-spotlight__card">
				<?php if ( '' !== $wso_tag ) : ?>
					<p class="wso-spotlight__tag"><?php echo esc_html( $wso_tag ); ?></p>
				<?php endif; ?>
				<?php if ( '' !== $wso_card_title ) : ?>
					<h3 class="wso-spotlight__title"><?php echo esc_html( $wso_card_title ); ?></h3>
				<?php endif; ?>
				<?php if ( '' !== $wso_card_text ) : ?>
					<p class="wso-spotlight__summary"><?php echo esc_html( $wso_card_text ); ?></p>
				<?php endif; ?>
				<?php if ( $wso_facts ) : ?>
					<dl class="wso-spotlight__facts">
						<?php foreach ( $wso_facts as $wso_fact ) : ?>
							<div class="wso-spotlight__fact">
								<dt><?php echo esc_html( $wso_fact['label'] ); ?></dt>
								<dd><?php echo esc_html( $wso_fact['value'] ); ?></dd>
							</div>
						<?php endforeach; ?>
					</dl>
				<?php endif; ?>
				<?php if ( '' !== $wso_label && '' !== $wso_url ) : ?>
					<a class="wso-button wso-spotlight__button" href="<?php echo esc_url( $wso_url ); ?>"><?php echo esc_html( $wso_label ); ?></a>
				<?php endif; ?>
			</div>
		<?php endif; ?>
	</div>
</section>
