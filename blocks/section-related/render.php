<?php
/**
 * The related links section, drawn on the server.
 *
 * @package BlueWorx_Client_WSO
 *
 * @var array $attributes The block's attributes.
 */

defined( 'ABSPATH' ) || exit;

$wso_label = BlueWorx_Blocks::text_value( $attributes['label'] ?? '' );

// Only items that have a title or text.
$wso_items = array_filter(
	BlueWorx_Blocks::list_items( $attributes['items'] ?? array(), array( 'title', 'text', 'url' ) ),
	static function ( $wso_item ) {
		return '' !== $wso_item['title'] . $wso_item['text'];
	}
);

if ( '' === $wso_label && ! $wso_items ) {
	return;
}
?>
<section <?php echo get_block_wrapper_attributes( array( 'class' => 'wso-section wso-related' ) ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Escaped by core. ?>>
	<div class="wso-section__inner wso-related__inner">
		<?php if ( '' !== $wso_label ) : ?>
			<h2 class="wso-eyebrow wso-related__label"><?php echo esc_html( $wso_label ); ?></h2>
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
