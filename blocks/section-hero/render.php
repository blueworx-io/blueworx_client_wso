<?php
/**
 * The hero section, drawn on the server.
 *
 * @package BlueWorx_Client_WSO
 *
 * @var array $attributes The block's attributes.
 */

defined( 'ABSPATH' ) || exit;

$wso_eyebrow   = isset( $attributes['eyebrow'] ) ? (string) $attributes['eyebrow'] : '';
$wso_heading   = isset( $attributes['heading'] ) ? (string) $attributes['heading'] : '';
$wso_text      = isset( $attributes['text'] ) ? (string) $attributes['text'] : '';
$wso_label     = isset( $attributes['buttonLabel'] ) ? (string) $attributes['buttonLabel'] : '';
$wso_url       = isset( $attributes['buttonUrl'] ) ? (string) $attributes['buttonUrl'] : '';
$wso_image_url = isset( $attributes['imageUrl'] ) ? (string) $attributes['imageUrl'] : '';
$wso_image_alt = isset( $attributes['imageAlt'] ) ? (string) $attributes['imageAlt'] : '';

if ( '' === $wso_eyebrow . $wso_heading . $wso_text . $wso_label . $wso_url . $wso_image_url . $wso_image_alt ) {
	return;
}

// Home, each ancestor page from the top down, then the page being viewed.
$wso_crumbs = array();
if ( is_page() ) {
	$wso_page_id  = get_queried_object_id();
	$wso_crumbs[] = array(
		'label' => __( 'Home', 'blueworx-client-wso' ),
		'url'   => home_url( '/' ),
	);
	foreach ( array_reverse( get_post_ancestors( $wso_page_id ) ) as $wso_ancestor_id ) {
		$wso_crumbs[] = array(
			'label' => get_the_title( $wso_ancestor_id ),
			'url'   => get_permalink( $wso_ancestor_id ),
		);
	}
	$wso_crumbs[] = array(
		'label' => get_the_title( $wso_page_id ),
		'url'   => '',
	);
}
?>
<section <?php echo get_block_wrapper_attributes( array( 'class' => 'wso-section wso-hero' ) ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Escaped by core. ?>>
	<?php if ( '' !== $wso_image_url ) : ?>
		<img class="wso-hero__image" src="<?php echo esc_url( $wso_image_url ); ?>" alt="<?php echo esc_attr( $wso_image_alt ); ?>">
	<?php endif; ?>
	<span class="wso-hero__edge" aria-hidden="true"></span>
	<div class="wso-section__inner wso-section__inner--wide wso-hero__inner">
		<?php if ( $wso_crumbs ) : ?>
			<nav class="wso-hero__breadcrumb" aria-label="<?php esc_attr_e( 'Breadcrumb', 'blueworx-client-wso' ); ?>">
				<ol>
					<?php foreach ( $wso_crumbs as $wso_crumb ) : ?>
						<?php if ( '' !== $wso_crumb['url'] ) : ?>
							<li><a href="<?php echo esc_url( $wso_crumb['url'] ); ?>"><?php echo esc_html( $wso_crumb['label'] ); ?></a></li>
						<?php else : ?>
							<li aria-current="page"><?php echo esc_html( $wso_crumb['label'] ); ?></li>
						<?php endif; ?>
					<?php endforeach; ?>
				</ol>
			</nav>
		<?php endif; ?>
		<?php if ( '' !== $wso_eyebrow ) : ?>
			<p class="wso-eyebrow wso-hero__eyebrow"><?php echo esc_html( $wso_eyebrow ); ?></p>
		<?php endif; ?>
		<?php if ( '' !== $wso_heading ) : ?>
			<h1 class="wso-hero__heading"><?php echo BlueWorx_Blocks::inline_html( $wso_heading ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Filtered by wp_kses. ?></h1>
		<?php endif; ?>
		<?php if ( '' !== $wso_text ) : ?>
			<p class="wso-hero__text"><?php echo BlueWorx_Blocks::inline_html( $wso_text ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Filtered by wp_kses. ?></p>
		<?php endif; ?>
		<?php if ( '' !== $wso_label && '' !== $wso_url ) : ?>
			<a class="wso-button wso-hero__button" href="<?php echo esc_url( $wso_url ); ?>"><?php echo esc_html( $wso_label ); ?></a>
		<?php endif; ?>
	</div>
</section>
