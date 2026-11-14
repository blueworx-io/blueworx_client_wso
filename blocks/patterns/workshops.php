<?php
/**
 * The Workshops page: every section, with first-draft wording.
 *
 * The approved Workshops design (Figma, "WSO Workshops Page – Redesign") was not
 * readable when this was built, so the wording below follows the redesign brief:
 * a catalogue of defined workshops, delivered in person or online, at $200. It is
 * to be checked against the design, and the photos swapped for the ones the
 * client supplied, before the page goes live.
 *
 * @package BlueWorx_Client_WSO
 */

defined( 'ABSPATH' ) || exit;

$wso_images = BLUEWORX_CLIENT_WSO_URL . 'assets/images/products/';

return BlueWorx_Blocks::block_markup(
	'wso/section-hero',
	array(
		'eyebrow'     => 'TRAINING FROM WSO',
		'heading'     => 'WORKSHOPS',
		'text'        => 'A catalogue of defined WSO workshops for referees and officiating teams, delivered in person or online.',
		'buttonLabel' => 'BOOK A WORKSHOP',
		'buttonUrl'   => '/contact/',
		'imageUrl'    => $wso_images . 'hero.jpg',
		'imageAlt'    => 'A referee officiating a squash match from the front row',
	)
) . "\n\n" . BlueWorx_Blocks::block_markup(
	'wso/section-statement',
	array(
		'eyebrow' => 'What is a WSO workshop?',
		'heading' => 'Choose from a catalogue of <strong>defined WSO workshops</strong>, each led by WSO and focused on one area of officiating.',
		'textOne' => 'Every workshop has a set topic and content, so you know exactly what your referees will cover before you book.',
		'textTwo' => 'Workshops can be delivered in person at your venue or online, whichever suits your group.',
		'cards'   => array(),
	)
) . "\n\n" . BlueWorx_Blocks::block_markup(
	'wso/section-steps',
	array(
		'eyebrow'  => 'The workshops',
		'heading'  => 'CHOOSE A WORKSHOP',
		'text'     => 'Pick the workshop that fits what your referees need.',
		'steps'    => array(
			array(
				'title' => 'Modern Day Refereeing',
				'text'  => 'How refereeing is done at today’s game: the current rules, positioning and decision making.',
				'ticks' => '',
			),
			array(
				'title' => 'Common Causes of Interference',
				'text'  => 'The situations that most often lead to interference, and how to judge them consistently.',
				'ticks' => '',
			),
			array(
				'title' => 'Match Review Sessions',
				'text'  => 'Reviewing recorded matches together to see decisions in context and learn from them.',
				'ticks' => '',
			),
		),
		'imageUrl' => $wso_images . 'event-steps.jpg',
		'imageAlt' => 'Two players mid-rally on a glass court',
	)
) . "\n\n" . BlueWorx_Blocks::block_markup(
	'wso/section-options',
	array(
		'eyebrow'   => 'Choose how it’s delivered',
		'heading'   => 'IN PERSON OR ONLINE',
		'imageUrl'  => $wso_images . 'appraisal-options.jpg',
		'imageAlt'  => 'Two players mid-rally on a glass court in front of a crowd',
		'optionOne' => array(
			'title'        => 'In-Person Workshops',
			'intro'        => 'A WSO tutor delivers the workshop face to face at your venue.',
			'detail'       => '',
			'stepsHeading' => 'How it works',
			'steps'        => "Choose a workshop from the catalogue.\nAgree a date and venue with WSO.\nA WSO tutor delivers the workshop to your group.",
			'costLabel'    => 'Cost',
			'costNote'     => 'per workshop',
			'prices'       => '$200',
			'costText'     => '',
			'asideHeading' => 'Add appraisals',
			'asideText'    => 'Appraisals work well when carried out at the end of a face-to-face WSO workshop — see <a href="/products/appraisals/">Appraisals</a>.',
		),
		'optionTwo' => array(
			'title'        => 'Online Workshops',
			'intro'        => 'The same workshops, delivered live over a video call, wherever your referees are.',
			'detail'       => '',
			'stepsHeading' => 'How it works',
			'steps'        => "Choose a workshop from the catalogue.\nAgree a date and time with WSO.\nYour group joins the online session.",
			'costLabel'    => 'Cost',
			'costNote'     => 'per workshop',
			'prices'       => '$200',
			'costText'     => '',
			'asideHeading' => '',
			'asideText'    => '',
		),
	)
) . "\n\n" . BlueWorx_Blocks::block_markup(
	'wso/section-cta',
	array(
		'eyebrow'     => 'Next step',
		'heading'     => 'BOOK A WORKSHOP',
		'sideText'    => 'Tell us which workshop you would like and whether you want it in person or online, and WSO will arrange it.',
		'buttonLabel' => 'ENQUIRE NOW',
		'buttonUrl'   => '/contact/',
	)
) . "\n\n" . BlueWorx_Blocks::block_markup(
	'wso/section-related',
	array(
		'label' => 'Also from WSO',
		'items' => array(
			array(
				'title' => 'Event Management',
				'text'  => 'Turnkey referee appointments for your event',
				'url'   => '/products/event-management/',
			),
			array(
				'title' => 'Appraisals',
				'text'  => 'Official appraisals, in person or online',
				'url'   => '/products/appraisals/',
			),
		),
	)
);
