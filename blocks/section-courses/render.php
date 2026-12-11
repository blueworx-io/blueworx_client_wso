<?php
/**
 * The course slider section, drawn on the server.
 *
 * @package BlueWorx_Client_WSO
 *
 * @var array $attributes The block's attributes.
 */

defined( 'ABSPATH' ) || exit;

$wso_eyebrow = BlueWorx_Blocks::text_value( $attributes['eyebrow'] ?? '' );
$wso_heading = BlueWorx_Blocks::text_value( $attributes['heading'] ?? '' );
$wso_text    = BlueWorx_Blocks::text_value( $attributes['text'] ?? '' );
$wso_white   = 'white' === BlueWorx_Blocks::text_value( $attributes['background'] ?? '' );

// Only cards that have something to say, and that WSO has not hidden.
$wso_cards = array_values(
	array_filter(
		BlueWorx_Blocks::list_items(
			$attributes['items'] ?? array(),
			array( 'level', 'tag', 'title', 'text', 'details', 'buttonLabel', 'buttonUrl', 'hidden' ),
			array(
				'details' => static function ( $value ) {
					return BlueWorx_Blocks::pair_list( $value, array( 'label', 'value' ), 0 );
				},
			)
		),
		static function ( $wso_item ) {
			return '1' !== $wso_item['hidden'];
		}
	)
);

if ( '' === $wso_eyebrow . $wso_heading . $wso_text && ! $wso_cards ) {
	return;
}

$wso_count = count( $wso_cards );
$wso_class = $wso_white ? 'wso-section wso-courses wso-courses--white' : 'wso-section wso-courses';
?>
<section <?php echo BlueWorx_Blocks::wrapper( $wso_class, $attributes['anchor'] ?? '' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Escaped by core. ?>>
	<div class="wso-section__inner">
		<div class="wso-courses__head">
			<div class="wso-courses__intro">
				<?php if ( '' !== $wso_eyebrow ) : ?>
					<p class="wso-eyebrow wso-courses__eyebrow"><?php echo esc_html( $wso_eyebrow ); ?></p>
				<?php endif; ?>
				<?php if ( '' !== $wso_heading ) : ?>
					<h2 class="wso-courses__heading"><?php echo BlueWorx_Blocks::inline_html( $wso_heading ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Filtered by wp_kses. ?></h2>
				<?php endif; ?>
				<?php if ( '' !== $wso_text ) : ?>
					<p class="wso-courses__text"><?php echo BlueWorx_Blocks::inline_html( $wso_text ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Filtered by wp_kses. ?></p>
				<?php endif; ?>
			</div>
			<?php if ( $wso_cards ) : ?>
				<div class="wso-courses__tools">
					<p class="wso-courses__count">
						<?php
						/* translators: %d: how many courses the row holds. */
						echo esc_html( sprintf( _n( '%d course', '%d courses', $wso_count, 'blueworx-client-wso' ), $wso_count ) );
						?>
					</p>
					<div class="wso-courses__arrows">
						<button type="button" class="wso-courses__arrow wso-courses__arrow--prev" aria-label="<?php esc_attr_e( 'Previous courses', 'blueworx-client-wso' ); ?>">
							<svg viewBox="0 0 24 24" width="20" height="20" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true" focusable="false"><path d="M19 12H5M11 18l-6-6 6-6"/></svg>
						</button>
						<button type="button" class="wso-courses__arrow wso-courses__arrow--next" aria-label="<?php esc_attr_e( 'Next courses', 'blueworx-client-wso' ); ?>">
							<svg viewBox="0 0 24 24" width="20" height="20" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true" focusable="false"><path d="M5 12h14M13 6l6 6-6 6"/></svg>
						</button>
					</div>
				</div>
			<?php endif; ?>
		</div>
		<?php if ( $wso_cards ) : ?>
			<div class="wso-courses__viewport" role="region" tabindex="0" aria-label="<?php echo esc_attr( '' !== $wso_heading ? wp_strip_all_tags( $wso_heading ) : __( 'Courses', 'blueworx-client-wso' ) ); ?>">
				<ul class="wso-courses__cards" role="list">
					<?php foreach ( $wso_cards as $wso_card ) : ?>
						<li class="wso-courses__card">
							<?php if ( '' !== $wso_card['level'] . $wso_card['tag'] ) : ?>
								<p class="wso-courses__top">
									<span class="wso-courses__level"><?php echo esc_html( $wso_card['level'] ); ?></span>
									<?php if ( '' !== $wso_card['tag'] ) : ?>
										<span class="wso-courses__tag"><?php echo esc_html( $wso_card['tag'] ); ?></span>
									<?php endif; ?>
								</p>
							<?php endif; ?>
							<?php if ( '' !== $wso_card['title'] ) : ?>
								<h3 class="wso-courses__title"><?php echo esc_html( $wso_card['title'] ); ?></h3>
							<?php endif; ?>
							<p class="wso-courses__summary"><?php echo esc_html( $wso_card['text'] ); ?></p>
							<?php if ( $wso_card['details'] ) : ?>
								<dl class="wso-courses__facts">
									<?php foreach ( $wso_card['details'] as $wso_fact ) : ?>
										<div class="wso-courses__fact">
											<dt><?php echo esc_html( $wso_fact['label'] ); ?></dt>
											<?php
											// "10% off SquashTV / 50% off SquashPlayer": each part goes on its own line.
											$wso_lines = array_values( array_filter( array_map( 'trim', explode( ' / ', $wso_fact['value'] ) ), 'strlen' ) );
											?>
											<?php if ( count( $wso_lines ) > 1 ) : ?>
												<dd>
													<?php foreach ( $wso_lines as $wso_line ) : ?>
														<span class="wso-courses__line"><?php echo esc_html( $wso_line ); ?></span>
													<?php endforeach; ?>
												</dd>
											<?php else : ?>
												<dd><?php echo esc_html( $wso_fact['value'] ); ?></dd>
											<?php endif; ?>
										</div>
									<?php endforeach; ?>
								</dl>
							<?php endif; ?>
							<?php if ( '' !== $wso_card['buttonLabel'] && '' !== $wso_card['buttonUrl'] ) : ?>
								<a class="wso-button wso-courses__button" href="<?php echo esc_url( $wso_card['buttonUrl'] ); ?>"<?php echo '' !== $wso_card['title'] ? ' aria-label="' . esc_attr( $wso_card['buttonLabel'] . ': ' . $wso_card['title'] ) . '"' : ''; ?>><?php echo esc_html( $wso_card['buttonLabel'] ); ?></a>
							<?php endif; ?>
						</li>
					<?php endforeach; ?>
				</ul>
			</div>
		<?php endif; ?>
	</div>
</section>
