<?php
/**
 * The options section, drawn on the server.
 *
 * @package BlueWorx_Client_WSO
 *
 * @var array $attributes The block's attributes.
 */

defined( 'ABSPATH' ) || exit;

$wso_eyebrow   = BlueWorx_Blocks::text_value( $attributes['eyebrow'] ?? '' );
$wso_heading   = BlueWorx_Blocks::text_value( $attributes['heading'] ?? '' );
$wso_image_url = BlueWorx_Blocks::text_value( $attributes['imageUrl'] ?? '' );
$wso_image_alt = BlueWorx_Blocks::text_value( $attributes['imageAlt'] ?? '' );

/**
 * One option read defensively: anything that is not an array is empty, every field is trimmed text.
 * Steps and prices become lists; a price line is "Label | Amount", split on the first bar only.
 */
$wso_read_option = static function ( $raw ): array {
	$raw    = is_array( $raw ) ? $raw : array();
	$option = array();
	foreach ( array( 'title', 'intro', 'detail', 'stepsHeading', 'steps', 'costLabel', 'costNote', 'prices', 'costText', 'asideHeading', 'asideText' ) as $key ) {
		$option[ $key ] = BlueWorx_Blocks::text_value( $raw[ $key ] ?? '' );
	}

	$option['steps'] = BlueWorx_Blocks::lines( $option['steps'] );

	$prices = array();
	foreach ( BlueWorx_Blocks::lines( $option['prices'] ) as $line ) {
		$bar    = strpos( $line, '|' );
		$label  = false === $bar ? '' : trim( substr( $line, 0, $bar ) );
		$amount = false === $bar ? $line : trim( substr( $line, $bar + 1 ) );
		if ( '' !== $amount ) {
			$prices[] = array(
				'label'  => $label,
				'amount' => $amount,
			);
		}
	}
	$option['prices'] = $prices;

	return $option;
};

// An option without a title is not drawn.
$wso_options = array_values(
	array_filter(
		array(
			$wso_read_option( $attributes['optionOne'] ?? array() ),
			$wso_read_option( $attributes['optionTwo'] ?? array() ),
		),
		static function ( $option ) {
			return '' !== $option['title'];
		}
	)
);

// A description with no image is not content.
if ( '' === $wso_eyebrow . $wso_heading . $wso_image_url && ! $wso_options ) {
	return;
}

?>
<section <?php echo get_block_wrapper_attributes( array( 'class' => 'wso-section wso-options' ) ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Escaped by core. ?>>
	<div class="wso-section__inner wso-options__inner">
		<?php if ( '' !== $wso_eyebrow ) : ?>
			<p class="wso-eyebrow wso-options__eyebrow"><?php echo esc_html( $wso_eyebrow ); ?></p>
		<?php endif; ?>
		<?php if ( '' !== $wso_heading ) : ?>
			<h2 class="wso-options__heading"><?php echo BlueWorx_Blocks::inline_html( $wso_heading ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Filtered by wp_kses. ?></h2>
		<?php endif; ?>
		<?php if ( '' !== $wso_image_url ) : ?>
			<div class="wso-options__media">
				<img class="wso-options__image" src="<?php echo esc_url( $wso_image_url ); ?>" alt="<?php echo esc_attr( $wso_image_alt ); ?>" loading="lazy" decoding="async">
			</div>
		<?php endif; ?>
		<?php if ( $wso_options ) : ?>
			<div class="wso-options__columns<?php echo 1 === count( $wso_options ) ? ' wso-options__columns--single' : ''; ?>">
				<?php foreach ( $wso_options as $wso_option ) : ?>
					<?php include __DIR__ . '/option.php'; ?>
				<?php endforeach; ?>
			</div>
		<?php endif; ?>
	</div>
</section>
