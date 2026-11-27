<?php
/**
 * The Event Management page: every section, with the approved wording.
 *
 * @package BlueWorx_Client_WSO
 */

defined( 'ABSPATH' ) || exit;

$wso_images = BLUEWORX_CLIENT_WSO_URL . 'assets/images/products/';

// Every section on this page uses the design's smaller text sizes (see assets/theme-names.css). The
// setting has no control in the editor, so only this layout switches it on.
$wso_scaled = array( 'smallText' => true );

return BlueWorx_Blocks::block_markup(
	'wso/section-hero',
	array(
		'eyebrow'     => 'REFEREE APPOINTMENTS, HANDLED',
		'heading'     => 'EVENT MANAGEMENT',
		'text'        => 'The right referees, available and at your event — WSO removes the stress for you and makes it an enjoyable experience.',
		'buttonLabel' => 'REQUEST A QUOTE',
		'buttonUrl'   => '/contact/',
		'imageUrl'    => $wso_images . 'hero.jpg',
		'imageAlt'    => 'A referee officiating a squash match from the front row',
	) + $wso_scaled
) . "\n\n" . BlueWorx_Blocks::block_markup(
	'wso/section-statement',
	array(
		'eyebrow' => 'What WSO does for you',
		'heading' => 'A hassle-free, single-fee, turnkey solution for appointing referees<br><strong>— to make the process as seamless as possible.</strong>',
		'textOne' => 'If you are running an event and are not sure which referees to use because of their current level and activity, their availability, or the logistics around getting them to your event, WSO Event Management is an ideal solution.',
		'textTwo' => 'WSO also works closely with many PSA Challenger Tour events, collaborating with you to appoint the best officiating team available for the event.',
	) + $wso_scaled
) . "\n\n" . BlueWorx_Blocks::block_markup(
	'wso/section-proof',
	array(
		'eyebrow'   => 'A requirement at major events',
		'heading'   => 'WSO is the official appointing body for PSA Squash Tour World Events and major World Squash Championships.',
		'statValue' => '60+',
		'statLabel' => 'events managed by WSO per season, on average',
		'imageUrl'  => $wso_images . 'event-proof.jpg',
		'imageAlt'  => 'A referee seated courtside watching a player during a match',
	) + $wso_scaled
) . "\n\n" . BlueWorx_Blocks::block_markup(
	'wso/section-steps',
	array(
		'eyebrow'  => 'How it works',
		'heading'  => 'ONE FEE.<br>A COMPLETE PACKAGE.',
		'text'     => 'WSO offers a complete package for a single fee to make appointing referees as logistically seamless as possible.',
		'steps'    => array(
			array(
				'title' => 'Tell us about your event',
				'text'  => 'Share your event details and WSO will quote a single fee for your event.',
				'ticks' => array(),
			),
			array(
				'title' => 'One fee covers the officiating',
				'text'  => 'The single fee includes:',
				'ticks' => array( 'Referee Fees', 'Travel and Expenses', 'WSO Management' ),
			),
			array(
				'title' => 'WSO appoints your officiating team',
				'text'  => 'WSO collaborates closely with you to appoint the best officiating team available for the event.',
				'ticks' => array(),
			),
			array(
				'title' => 'You book the referees’ accommodation',
				'text'  => 'This is the event’s only responsibility.',
				'ticks' => array(),
			),
		),
		'imageUrl' => $wso_images . 'event-steps.jpg',
		'imageAlt' => 'Two players mid-rally on a glass court',
	) + $wso_scaled
) . "\n\n" . BlueWorx_Blocks::block_markup(
	'wso/section-cta',
	array(
		'eyebrow'     => 'Cost',
		'heading'     => 'QUOTED FOR YOUR EVENT',
		'text'        => 'Cost varies depending on the number of referees required, the duration of the event, and the number of courts required.',
		'factors'     => array(
			array( 'label' => 'Referees' ),
			array( 'label' => 'Duration' ),
			array( 'label' => 'Courts' ),
		),
		'sideText'    => 'Tell us about your event and WSO will collaborate closely with you to appoint the best officiating team available.',
		'buttonLabel' => 'REQUEST A QUOTE',
		'buttonUrl'   => '/contact/',
	) + $wso_scaled
) . "\n\n" . BlueWorx_Blocks::block_markup(
	'wso/section-related',
	array(
		'label' => 'Also from WSO',
		'items' => array(
			array(
				'title' => 'Workshops',
				'text'  => 'A catalogue of defined WSO workshops',
				'url'   => '/products/workshops/',
			),
			array(
				'title' => 'Appraisals',
				'text'  => 'Official WSO appraisals, face to face or online',
				'url'   => '/products/appraisals/',
			),
		),
	) + $wso_scaled
);
