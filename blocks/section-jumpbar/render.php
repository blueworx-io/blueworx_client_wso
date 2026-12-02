<?php
/**
 * The jump links bar, drawn on the server.
 *
 * @package BlueWorx_Client_WSO
 *
 * @var array $attributes The block's attributes.
 */

defined( 'ABSPATH' ) || exit;

$wso_label = BlueWorx_Blocks::text_value( $attributes['label'] ?? '' );

// Only links that have both their words and their address.
$wso_links = array_values(
	array_filter(
		BlueWorx_Blocks::list_items( $attributes['items'] ?? array(), array( 'label', 'url' ) ),
		static function ( $wso_link ) {
			return '' !== $wso_link['label'] && '' !== $wso_link['url'];
		}
	)
);

if ( ! $wso_links ) {
	return;
}
?>
<section <?php echo get_block_wrapper_attributes( array( 'class' => 'wso-section wso-jumpbar' ) ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Escaped by core. ?>>
	<nav class="wso-section__inner wso-jumpbar__inner" aria-label="<?php echo esc_attr( '' !== $wso_label ? $wso_label : __( 'Jump to a section', 'blueworx-client-wso' ) ); ?>">
		<?php if ( '' !== $wso_label ) : ?>
			<span class="wso-jumpbar__label"><?php echo esc_html( $wso_label ); ?></span>
		<?php endif; ?>
		<ul class="wso-jumpbar__links" role="list">
			<?php foreach ( $wso_links as $wso_link ) : ?>
				<li><a href="<?php echo esc_url( $wso_link['url'] ); ?>"><?php echo esc_html( $wso_link['label'] ); ?></a></li>
			<?php endforeach; ?>
		</ul>
	</nav>
</section>
