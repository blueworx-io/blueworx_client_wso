<?php
/**
 * One option of the options section. Included by render.php once for each option, so both are drawn by the same code.
 *
 * @package BlueWorx_Client_WSO
 *
 * @var array $wso_option One option, already read by render.php.
 */

defined( 'ABSPATH' ) || exit;

// With a tier label on any price, the note sits beside the "Cost" label and the prices run across below.
$wso_has_tiers = false;
foreach ( $wso_option['prices'] as $wso_price ) {
	if ( '' !== $wso_price['label'] ) {
		$wso_has_tiers = true;
	}
}

// The page may be kept and given to a visitor from another country, so assets/country-tier.js adds the link.
$wso_wait = $wso_option['byCountry'] && BlueWorx_Feature_Registry::enabled( 'country_tiers' );

$wso_has_how   = '' !== $wso_option['stepsHeading'] || $wso_option['steps'];
$wso_has_cost  = '' !== $wso_option['costLabel'] . $wso_option['costNote'] . $wso_option['costText'] || $wso_option['prices'];
$wso_has_aside = '' !== $wso_option['asideHeading'] . $wso_option['asideText'];
?>
<article class="wso-options__option">
	<div class="wso-options__head">
		<h3 class="wso-options__title"><?php echo esc_html( $wso_option['title'] ); ?></h3>
		<?php if ( '' !== $wso_option['intro'] ) : ?>
			<p class="wso-options__intro"><?php echo esc_html( $wso_option['intro'] ); ?></p>
		<?php endif; ?>
		<?php if ( '' !== $wso_option['detail'] ) : ?>
			<p class="wso-options__detail"><?php echo esc_html( $wso_option['detail'] ); ?></p>
		<?php endif; ?>
	</div>
	<?php if ( $wso_has_how ) : ?>
		<div class="wso-options__how">
			<?php if ( '' !== $wso_option['stepsHeading'] ) : ?>
				<h4 class="wso-options__subheading"><?php echo esc_html( $wso_option['stepsHeading'] ); ?></h4>
			<?php endif; ?>
			<?php if ( $wso_option['steps'] ) : ?>
				<ol class="wso-options__steps" role="list">
					<?php foreach ( $wso_option['steps'] as $wso_step ) : ?>
						<li class="wso-options__step"><?php echo esc_html( $wso_step ); ?></li>
					<?php endforeach; ?>
				</ol>
			<?php endif; ?>
		</div>
	<?php endif; ?>
	<?php if ( $wso_has_cost ) : ?>
		<div class="wso-options__cost<?php echo $wso_has_tiers ? ' wso-options__cost--tiers' : ''; ?><?php echo $wso_option['byCountry'] ? ' wso-options__cost--by-country' : ''; ?>">
			<?php if ( '' !== $wso_option['costLabel'] ) : ?>
				<p class="wso-options__cost-label"><?php echo esc_html( $wso_option['costLabel'] ); ?></p>
			<?php endif; ?>
			<?php if ( $wso_option['prices'] ) : ?>
				<ul class="wso-options__prices" role="list">
					<?php foreach ( $wso_option['prices'] as $wso_price ) : ?>
						<li class="wso-options__price"<?php echo $wso_option['byCountry'] ? ' data-wso-tier="' . esc_attr( $wso_price['tier'] ) . '"' : ''; ?>>
							<?php if ( '' !== $wso_price['label'] ) : ?>
								<span class="wso-options__price-label"><?php echo esc_html( $wso_price['label'] ); ?></span>
							<?php endif; ?>
							<span class="wso-options__price-amount"><?php echo esc_html( $wso_price['amount'] ); ?></span>
							<?php if ( '' !== $wso_price['url'] && '' !== $wso_option['buttonLabel'] ) : ?>
								<a class="wso-button wso-options__buy" <?php echo $wso_wait ? 'role="link" tabindex="0" aria-disabled="true" data-wso-' : ''; ?>href="<?php echo esc_url( $wso_price['url'] ); ?>"><?php echo esc_html( $wso_option['buttonLabel'] ); ?><span class="wso-options__buy-price"> <?php echo esc_html( trim( $wso_price['label'] . ' ' . $wso_price['amount'] ) ); ?></span></a>
							<?php endif; ?>
						</li>
					<?php endforeach; ?>
				</ul>
			<?php endif; ?>
			<?php if ( '' !== $wso_option['costNote'] ) : ?>
				<p class="wso-options__cost-note"><?php echo esc_html( $wso_option['costNote'] ); ?></p>
			<?php endif; ?>
			<?php if ( '' !== $wso_option['costText'] ) : ?>
				<p class="wso-options__cost-text"><?php echo esc_html( $wso_option['costText'] ); ?></p>
			<?php endif; ?>
		</div>
	<?php endif; ?>
	<?php if ( $wso_has_aside ) : ?>
		<div class="wso-options__aside">
			<?php if ( '' !== $wso_option['asideHeading'] ) : ?>
				<h4 class="wso-options__aside-heading"><?php echo esc_html( $wso_option['asideHeading'] ); ?></h4>
			<?php endif; ?>
			<?php if ( '' !== $wso_option['asideText'] ) : ?>
				<p class="wso-options__aside-text"><?php echo BlueWorx_Blocks::inline_html( $wso_option['asideText'] ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Filtered by wp_kses. ?></p>
			<?php endif; ?>
		</div>
	<?php endif; ?>
</article>
