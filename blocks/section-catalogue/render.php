<?php
/**
 * The catalogue section, drawn on the server.
 *
 * @package BlueWorx_Client_WSO
 *
 * @var array $attributes The block's attributes.
 */

defined( 'ABSPATH' ) || exit;

$wso_eyebrow = BlueWorx_Blocks::text_value( $attributes['eyebrow'] ?? '' );
$wso_heading = BlueWorx_Blocks::text_value( $attributes['heading'] ?? '' );
$wso_text    = BlueWorx_Blocks::text_value( $attributes['text'] ?? '' );
$wso_note    = BlueWorx_Blocks::text_value( $attributes['note'] ?? '' );

// Only cards that have something to say.
$wso_cards = BlueWorx_Blocks::list_items(
	$attributes['items'] ?? array(),
	array( 'number', 'level', 'title', 'text', 'details', 'price', 'buttonLabel', 'buttonUrl' )
);

if ( '' === $wso_eyebrow . $wso_heading . $wso_text . $wso_note && ! $wso_cards ) {
	return;
}
?>
<section <?php echo BlueWorx_Blocks::wrapper( 'wso-section wso-catalogue', $attributes['anchor'] ?? '' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Escaped by core. ?>>
	<div class="wso-section__inner">
		<?php if ( '' !== $wso_eyebrow . $wso_heading . $wso_text ) : ?>
			<div class="wso-catalogue__head">
				<?php if ( '' !== $wso_eyebrow . $wso_heading ) : ?>
					<div>
						<?php if ( '' !== $wso_eyebrow ) : ?>
							<p class="wso-eyebrow wso-catalogue__eyebrow"><?php echo esc_html( $wso_eyebrow ); ?></p>
						<?php endif; ?>
						<?php if ( '' !== $wso_heading ) : ?>
							<h2 class="wso-catalogue__heading"><?php echo BlueWorx_Blocks::inline_html( $wso_heading ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Filtered by wp_kses. ?></h2>
						<?php endif; ?>
					</div>
				<?php endif; ?>
				<?php if ( '' !== $wso_text ) : ?>
					<p class="wso-catalogue__text"><?php echo BlueWorx_Blocks::inline_html( $wso_text ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Filtered by wp_kses. ?></p>
				<?php endif; ?>
			</div>
		<?php endif; ?>
		<?php if ( $wso_cards ) : ?>
			<ul class="wso-catalogue__cards" role="list">
				<?php foreach ( $wso_cards as $wso_card ) : ?>
					<?php
					// One detail per line, "Label | Value". A line without "|" is a label with no value.
					$wso_details = array();
					foreach ( BlueWorx_Blocks::lines( $wso_card['details'] ) as $wso_line ) {
						$wso_parts     = explode( '|', $wso_line, 2 );
						$wso_details[] = array( trim( $wso_parts[0] ), isset( $wso_parts[1] ) ? trim( $wso_parts[1] ) : '' );
					}
					?>
					<li class="wso-catalogue__card">
						<?php if ( '' !== $wso_card['number'] . $wso_card['level'] ) : ?>
							<p class="wso-catalogue__top">
								<?php if ( '' !== $wso_card['number'] ) : ?>
									<span class="wso-catalogue__number"><?php echo esc_html( $wso_card['number'] ); ?></span>
								<?php endif; ?>
								<?php if ( '' !== $wso_card['level'] ) : ?>
									<span class="wso-catalogue__level"><?php echo esc_html( $wso_card['level'] ); ?></span>
								<?php endif; ?>
							</p>
						<?php endif; ?>
						<?php if ( '' !== $wso_card['title'] ) : ?>
							<h3 class="wso-catalogue__title"><?php echo esc_html( $wso_card['title'] ); ?></h3>
						<?php endif; ?>
						<p class="wso-catalogue__summary"><?php echo esc_html( $wso_card['text'] ); ?></p>
						<?php if ( $wso_details ) : ?>
							<dl class="wso-catalogue__details">
								<?php foreach ( $wso_details as $wso_detail ) : ?>
									<div class="wso-catalogue__detail">
										<dt><?php echo esc_html( $wso_detail[0] ); ?></dt>
										<dd><?php echo esc_html( $wso_detail[1] ); ?></dd>
									</div>
								<?php endforeach; ?>
							</dl>
						<?php endif; ?>
						<?php if ( '' !== $wso_card['price'] ) : ?>
							<p class="wso-catalogue__price"><?php echo esc_html( $wso_card['price'] ); ?></p>
						<?php endif; ?>
						<?php if ( '' !== $wso_card['buttonLabel'] && '' !== $wso_card['buttonUrl'] ) : ?>
							<a class="wso-button wso-catalogue__button" href="<?php echo esc_url( $wso_card['buttonUrl'] ); ?>"><?php echo esc_html( $wso_card['buttonLabel'] ); ?></a>
						<?php endif; ?>
					</li>
				<?php endforeach; ?>
			</ul>
		<?php endif; ?>
		<?php if ( '' !== $wso_note ) : ?>
			<p class="wso-catalogue__note"><?php echo esc_html( $wso_note ); ?></p>
		<?php endif; ?>
	</div>
</section>
