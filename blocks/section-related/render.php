<?php
/**
 * The related links section, drawn on the server.
 *
 * @package BlueWorx_Client_WSO
 *
 * @var array $attributes The block's attributes.
 */

defined( 'ABSPATH' ) || exit;

$wso_label = isset( $attributes['label'] ) ? (string) $attributes['label'] : '';

// Only items that have something to say.
$wso_items = array();
if ( isset( $attributes['items'] ) && is_array( $attributes['items'] ) ) {
	foreach ( $attributes['items'] as $wso_item ) {
		if ( ! is_array( $wso_item ) ) {
			continue;
		}
		$wso_title = isset( $wso_item['title'] ) ? (string) $wso_item['title'] : '';
		$wso_text  = isset( $wso_item['text'] ) ? (string) $wso_item['text'] : '';
		$wso_url   = isset( $wso_item['url'] ) ? (string) $wso_item['url'] : '';
		if ( '' !== $wso_title . $wso_text ) {
			$wso_items[] = array(
				'title' => $wso_title,
				'text'  => $wso_text,
				'url'   => $wso_url,
			);
		}
	}
}

if ( '' === $wso_label && ! $wso_items ) {
	return;
}
?>
<section <?php echo get_block_wrapper_attributes( array( 'class' => 'wso-section wso-related' ) ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Escaped by core. ?>>
	<div class="wso-section__inner wso-related__inner">
		<?php if ( '' !== $wso_label ) : ?>
			<p class="wso-eyebrow wso-related__label"><?php echo esc_html( $wso_label ); ?></p>
		<?php endif; ?>
		<?php if ( $wso_items ) : ?>
			<ul class="wso-related__list">
				<?php foreach ( $wso_items as $wso_item ) : ?>
					<li>
						<?php if ( '' !== $wso_item['url'] ) : ?>
							<a class="wso-related__item wso-related__item--link" href="<?php echo esc_url( $wso_item['url'] ); ?>">
						<?php else : ?>
							<div class="wso-related__item">
						<?php endif; ?>
							<?php if ( '' !== $wso_item['title'] ) : ?>
								<h3 class="wso-related__title"><?php echo esc_html( $wso_item['title'] ); ?></h3>
							<?php endif; ?>
							<?php if ( '' !== $wso_item['text'] ) : ?>
								<p class="wso-related__text"><?php echo esc_html( $wso_item['text'] ); ?></p>
							<?php endif; ?>
						<?php echo '' !== $wso_item['url'] ? '</a>' : '</div>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Fixed markup. ?>
					</li>
				<?php endforeach; ?>
			</ul>
		<?php endif; ?>
	</div>
</section>
