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
 * Steps are a list of words and prices a list of tier and amount, as the editor's list fields save them;
 * a page saved with one step or "Label | Amount" price on each line reads the same.
 */
$wso_read_option = static function ( $raw ): array {
	$raw    = is_array( $raw ) ? $raw : array();
	$option = array();
	foreach ( array( 'title', 'intro', 'detail', 'stepsHeading', 'costLabel', 'costNote', 'costText', 'buttonLabel', 'asideHeading', 'asideText' ) as $key ) {
		$option[ $key ] = BlueWorx_Blocks::text_value( $raw[ $key ] ?? '' );
	}

	$option['steps'] = BlueWorx_Blocks::text_list( $raw['steps'] ?? array() );

	// A price needs an amount; its tier label and checkout link are optional.
	$option['prices'] = array_values(
		array_filter(
			BlueWorx_Blocks::pair_list( $raw['prices'] ?? array(), array( 'label', 'amount', 'url' ), 1 ),
			static function ( $price ) {
				return '' !== $price['amount'];
			}
		)
	);

	// Each visitor sees only their own country's price, once there is one for every tier: "Tier 1", "Tier 2", "Tier 3".
	$tiers = array();
	foreach ( $option['prices'] as $index => $price ) {
		$tier                                = preg_match( '/^tier\s*([123])$/i', $price['label'], $found ) ? $found[1] : '';
		$option['prices'][ $index ]['tier'] = $tier;
		$tiers[]                             = $tier;
	}
	sort( $tiers );
	$option['byCountry'] = ! empty( $raw['byCountry'] ) && array( '1', '2', '3' ) === $tiers;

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
