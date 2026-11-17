<?php
/**
 * The add-ons section, drawn on the server.
 *
 * @package BlueWorx_Client_WSO
 *
 * @var array $attributes The block's attributes.
 */

defined( 'ABSPATH' ) || exit;

$wso_eyebrow    = BlueWorx_Blocks::text_value( $attributes['eyebrow'] ?? '' );
$wso_heading    = BlueWorx_Blocks::text_value( $attributes['heading'] ?? '' );
$wso_text       = BlueWorx_Blocks::text_value( $attributes['text'] ?? '' );
$wso_note       = BlueWorx_Blocks::text_value( $attributes['note'] ?? '' );
$wso_more_title = BlueWorx_Blocks::text_value( $attributes['moreTitle'] ?? '' );
$wso_more_text  = BlueWorx_Blocks::text_value( $attributes['moreText'] ?? '' );

// Only add-ons that have something to say.
$wso_items = BlueWorx_Blocks::list_items( $attributes['items'] ?? array(), array( 'title', 'text' ) );

// The last row, marked with a plus: anything not listed.
if ( '' !== $wso_more_title . $wso_more_text ) {
	$wso_items[] = array(
		'title' => $wso_more_title,
		'text'  => $wso_more_text,
		'more'  => true,
	);
}

if ( '' === $wso_eyebrow . $wso_heading . $wso_text . $wso_note && ! $wso_items ) {
	return;
}
?>
<section <?php echo BlueWorx_Blocks::wrapper( 'wso-section wso-addons' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Escaped by core. ?>>
	<div class="wso-section__inner wso-addons__inner">
		<?php if ( '' !== $wso_eyebrow . $wso_heading . $wso_text . $wso_note ) : ?>
			<div class="wso-addons__main">
				<?php if ( '' !== $wso_eyebrow ) : ?>
					<p class="wso-eyebrow wso-addons__eyebrow"><?php echo esc_html( $wso_eyebrow ); ?></p>
				<?php endif; ?>
				<?php if ( '' !== $wso_heading ) : ?>
					<h2 class="wso-addons__heading"><?php echo BlueWorx_Blocks::inline_html( $wso_heading ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Filtered by wp_kses. ?></h2>
				<?php endif; ?>
				<?php if ( '' !== $wso_text ) : ?>
					<p class="wso-addons__text"><?php echo BlueWorx_Blocks::inline_html( $wso_text ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Filtered by wp_kses. ?></p>
				<?php endif; ?>
				<?php if ( '' !== $wso_note ) : ?>
					<p class="wso-addons__note"><?php echo esc_html( $wso_note ); ?></p>
				<?php endif; ?>
			</div>
		<?php endif; ?>
		<?php if ( $wso_items ) : ?>
			<ul class="wso-addons__list" role="list">
				<?php foreach ( $wso_items as $wso_item ) : ?>
					<li class="wso-addons__item<?php echo empty( $wso_item['more'] ) ? '' : ' wso-addons__item--more'; ?>">
						<span class="wso-addons__marker" aria-hidden="true"></span>
						<div>
							<?php if ( '' !== $wso_item['title'] ) : ?>
								<h3 class="wso-addons__title"><?php echo esc_html( $wso_item['title'] ); ?></h3>
							<?php endif; ?>
							<?php if ( '' !== $wso_item['text'] ) : ?>
								<p class="wso-addons__item-text"><?php echo esc_html( $wso_item['text'] ); ?></p>
							<?php endif; ?>
						</div>
					</li>
				<?php endforeach; ?>
			</ul>
		<?php endif; ?>
	</div>
</section>
