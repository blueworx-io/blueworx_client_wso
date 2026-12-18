<?php
/**
 * The Appraisals page: every section, with the approved wording.
 *
 * @package BlueWorx_Client_WSO
 */

defined( 'ABSPATH' ) || exit;

$wso_images = BLUEWORX_CLIENT_WSO_URL . 'assets/images/products/';

return BlueWorx_Blocks::block_markup(
	'wso/section-hero',
	array(
		'eyebrow'     => 'THE OFFICIALLY RECOGNISED STANDARD',
		'heading'     => 'APPRAISALS',
		'text'        => 'Official WSO appraisals with expert feedback — face to face at your event, or online from a recording of your match.',
		'buttonLabel' => 'BOOK AN APPRAISAL',
		'buttonUrl'   => '/contact/',
		'imageUrl'    => $wso_images . 'hero.jpg',
		'imageAlt'    => 'A referee officiating a squash match from the front row',
	)
) . "\n\n" . BlueWorx_Blocks::block_markup(
	'wso/section-statement',
	array(
		'eyebrow' => 'What is a WSO appraisal?',
		'heading' => 'Our appraisals are the officially recognised standard in officiating and are <strong>required to confirm your refereeing levels from L2+.</strong>',
		'textOne' => 'WSO appraisals are the ideal solution to meet your appraising needs. Appraisals are specific to developing individual referees because they offer accurate and detailed feedback to understand the current level of performance in the appraised matches.',
		'textTwo' => 'They are an excellent tool for gaining insight into areas of strength and areas which require extra attention.',
		'cards'   => array(
			array(
				'label' => "IF YOU'RE DELIVERING A PATHWAY",
				'text'  => 'If you do not have the resources to deliver your officiating pathway or are missing important components, such as appraisers/appraisals.',
			),
			array(
				'label' => "IF YOU'RE AN INDIVIDUAL",
				'text'  => 'If you are an individual wanting to progress in a location that does not have an officiating pathway.',
			),
		),
	)
) . "\n\n" . BlueWorx_Blocks::block_markup(
	'wso/section-framework',
	array(
		'eyebrow'    => 'ONE FRAMEWORK, TWO WAYS TO BE APPRAISED',
		'headingOne' => 'TECHNICAL',
		'headingTwo' => 'PRESENTATION',
		'statValue'  => '17',
		'statLabel'  => 'areas of competence',
		'text'       => 'Appraisals break down your performance into two main skillsets, technical and presentation. The appraisal delves further into the detail by dividing the technical and presentation subheadings into a further seventeen areas of competence that help to provide you with personalised feedback.',
		'notes'      => array(
			array(
				'label' => 'SHARED TEMPLATE',
				'text'  => 'Face-to-face appraisals use the same template and competencies as the online counterpart.',
			),
			array(
				'label' => 'RECOGNITION',
				'text'  => 'WSO fully recognises completed and signed-off appraisals as part of your practical work. Appraisals will count towards your practical portfolio.',
			),
		),
	)
) . "\n\n" . BlueWorx_Blocks::block_markup(
	'wso/section-options',
	array(
		'eyebrow'   => "Choose how you're appraised",
		'heading'   => 'FACE TO FACE OR ONLINE',
		'imageUrl'  => $wso_images . 'appraisal-options.jpg',
		'imageAlt'  => 'Two players mid-rally on a glass court in front of a crowd',
		'optionOne' => array(
			'title'        => 'In-Person Appraisals',
			'intro'        => 'Face-to-face appraisals allow the appraiser to fully understand the atmosphere and environment of each match while being able to provide face-to-face feedback on the same day as the event.',
			'detail'       => '',
			'stepsHeading' => 'How it works',
			'steps'        => array(
				'A WSO appraiser visits an event to conduct live appraisals of matches.',
				'At an appropriate time after the match, WSO will offer feedback from the appraisal to each candidate.',
				'Appraisers can appraise multiple referees throughout the day.',
			),
			'costLabel'    => 'Cost',
			'costNote'     => 'per appraiser per day',
			'prices'       => array(
				array(
					'label'  => '',
					'amount' => '$300',
				),
			),
			'costText'     => 'Plus reimbursement of all out-of-pocket costs incurred by the WSO, including flights, accommodation, per diems, local transport, and other incidentals.',
			'asideHeading' => 'When should we book an appraiser?',
			'asideText'    => 'A WSO appraiser is best utilised for events that have multiple matches in a day or over several days. Appraisals work well when carried out at the conclusion of a face-to-face WSO training course — see <a href="/workshops/">Workshops</a>.',
		),
		'optionTwo' => array(
			'title'        => 'Online Appraisals',
			'intro'        => 'This service is designed for those of you who need appraisals but do not have anyone to deliver them locally.',
			'detail'       => 'All you need to provide is a high-quality recording with good sound, filmed from a rear-view camera angle, and you can receive an appraisal with feedback from one of the top appraisers in the world.',
			'stepsHeading' => 'How it works',
			'steps'        => array(
				'You send WSO a high-quality recording with clear audio, filmed from a rear-view camera angle, of a competitive match that you refereed.',
				'A WSO appraiser will review the match.',
				'You will receive your official appraisal documentation for the appraised match.',
				'WSO will offer feedback via an online call.',
			),
			'costLabel'    => 'Cost',
			'costNote'     => 'per online appraisal, + VAT in the UK',
			'prices'       => array(
				array(
					'label'  => 'Tier 1',
					'amount' => '$100',
					'url'    => '/customer-dashboard/checkout/?line_items%5B0%5D%5Bprice_id%5D=882cb012-bf54-4e22-baf6-21b2232119d9&line_items%5B0%5D%5Bquantity%5D=1',
				),
				array(
					'label'  => 'Tier 2',
					'amount' => '$80',
					'url'    => '/customer-dashboard/checkout/?line_items%5B0%5D%5Bprice_id%5D=9c9f4c76-62af-4b25-8db7-0105b9850b5c&line_items%5B0%5D%5Bquantity%5D=1',
				),
				array(
					'label'  => 'Tier 3',
					'amount' => '$50',
					'url'    => '/customer-dashboard/checkout/?line_items%5B0%5D%5Bprice_id%5D=400d9d07-f6a3-427d-8515-cf1477dcc493&line_items%5B0%5D%5Bquantity%5D=1',
				),
			),
			'byCountry'    => true,
			'buttonLabel'  => 'BOOK ONLINE APPRAISAL',
			'costText'     => 'Your price is set by the country you are in.',
			'asideHeading' => '',
			'asideText'    => '',
		),
	)
) . "\n\n" . BlueWorx_Blocks::block_markup(
	'wso/section-cta',
	array(
		'eyebrow'     => 'Next step',
		'heading'     => 'BOOK AN APPRAISAL',
		'sideText'    => 'Tell us whether you need an appraiser at your event or an online appraisal of a recorded match, and WSO will arrange it.',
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
				'url'   => '/event-management/',
			),
			array(
				'title' => 'Workshops',
				'text'  => 'A catalogue of defined WSO workshops',
				'url'   => '/workshops/',
			),
		),
	)
);
