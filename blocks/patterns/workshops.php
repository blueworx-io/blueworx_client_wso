<?php
/**
 * The Workshops page: every section, with the wording from the approved design
 * (Figma file ezeOEATd6XxX8UtPM0rQOw, node 1:4186).
 *
 * Workshop details and prices still read "TBC" and "Price to be confirmed", as in the
 * design, until WSO confirms them. The request form is a SureForms form: until its ID is
 * set on the page, the section shows a button to the contact page instead.
 *
 * @package BlueWorx_Client_WSO
 */

defined( 'ABSPATH' ) || exit;

$wso_images = BLUEWORX_CLIENT_WSO_URL . 'assets/images/products/';

$wso_card = static function ( string $number, string $level, string $title, string $text ): array {
	return array(
		'number'      => $number,
		'level'       => $level,
		'title'       => $title,
		'text'        => $text,
		'details'     => array(
			array(
				'label' => 'Duration',
				'value' => 'TBC',
			),
			array(
				'label' => 'Group size',
				'value' => 'TBC',
			),
			array(
				'label' => 'Format',
				'value' => 'TBC',
			),
		),
		'price'       => 'Price to be confirmed',
		'buttonLabel' => 'REQUEST THIS WORKSHOP',
		'buttonUrl'   => '#request',
	);
};

return BlueWorx_Blocks::block_markup(
	'wso/section-hero',
	array(
		'eyebrow'        => 'FOR THE REFEREE, THE PLAYER AND THE COACH',
		'heading'        => 'WORKSHOPS',
		'text'           => 'Defined WSO workshops, delivered in person or online. Choose the workshop that fits your group, add what you need, and WSO handles the rest.',
		'buttonLabel'    => 'SEE THE WORKSHOPS',
		'buttonUrl'      => '#workshops',
		'buttonTwoLabel' => 'BUILD A CUSTOM PROGRAMME',
		'buttonTwoUrl'   => '#custom-programme',
		'imageUrl'       => $wso_images . 'workshops-hero.jpg',
		'imageAlt'       => 'Two players mid-rally on a glass court',
		'size'           => 'large',
	)
) . "\n\n" . BlueWorx_Blocks::block_markup(
	'wso/section-intro',
	array(
		'eyebrow'   => 'Workshops',
		'heading'   => 'WSO workshops take the guesswork out of planning and ensure your participants are <strong>informed and have the best possible preparation.</strong>',
		'tagsLabel' => 'Designed for',
		'tags'      => array( 'REFEREES', 'APPRAISERS', 'COACHES', 'PLAYERS', 'PARENTS' ),
		'text'      => 'Workshops are delivered In-Person or Online by WSO’s expert referees or coaches, using the rules and their interpretations to help inform and educate.',
	)
) . "\n\n" . BlueWorx_Blocks::block_markup(
	'wso/section-catalogue',
	array(
		'anchor'  => 'workshops',
		'eyebrow' => 'Step 1',
		'heading' => 'CHOOSE YOUR WORKSHOP',
		'text'    => 'Each workshop has a fixed format and price, so you know exactly what you are buying.',
		'note'    => 'All workshops are a flat rate. Prices are + VAT in the UK.',
		'items'   => array(
			$wso_card( '01', 'ENTRY LEVEL', 'Calling the Shots', 'For new referees, clubs and anyone ready to start officiating.' ),
			$wso_card( '02', 'CORE', 'Match Management', 'Controlling a match from first rally to last.' ),
			$wso_card( '03', 'CORE', 'Modern Day Refereeing', 'Refereeing the game as it is played today.' ),
			$wso_card( '04', 'CORE', 'Common Causes of Interference', 'Recognising and judging interference with confidence.' ),
			$wso_card( '05', 'CORE', '3I’s 3C’s', 'Summary to be confirmed.' ),
		),
	)
) . "\n\n" . BlueWorx_Blocks::block_markup(
	'wso/section-addons',
	array(
		'eyebrow'   => 'Step 2',
		'heading'   => 'ADD WHAT YOU NEED',
		'text'      => 'Make any workshop fit your group. Tick the options you want and mention them when you enquire.',
		'note'      => 'Add-on prices to be confirmed.',
		'items'     => array(
			array(
				'title' => 'Appraising',
				'text'  => 'Official WSO appraisals for participants alongside the workshop.',
			),
			array(
				'title' => 'Follow-up mentoring session',
				'text'  => 'A check-in after the workshop to turn learning into practice.',
			),
		),
		'moreTitle' => 'Something else in mind?',
		'moreText'  => 'Tell us in your enquiry and we will price it with you.',
	)
) . "\n\n" . BlueWorx_Blocks::block_markup(
	'wso/section-programme',
	array(
		'anchor'      => 'custom-programme',
		'eyebrow'     => 'Custom programmes',
		'heading'     => 'NEED A PROGRAMME BUILT AROUND YOU?',
		'text'        => 'WSO training activities are developed for the referee, the player, and the coach. They are developed specifically to suit your individual needs to help prepare your personnel to achieve their best performance possible.',
		'ticks'       => array( 'Player-focused group coaching workshops', 'Coach information programme', 'Referee workshops' ),
		'buttonLabel' => 'TALK TO US ABOUT A PROGRAMME',
		'buttonUrl'   => '#request',
		'note'        => 'Quoted individually',
		'imageUrl'    => $wso_images . 'workshops-programme.jpg',
		'imageAlt'    => 'A player diving for the ball on a glass court',
	)
) . "\n\n" . BlueWorx_Blocks::block_markup(
	'wso/section-process',
	array(
		'eyebrow' => 'Booking',
		'heading' => 'HOW BOOKING WORKS',
		'steps'   => array(
			array(
				'title' => 'Choose a workshop and any add-ons',
				'text'  => 'Pick the workshop that fits your group and tick any add-ons you need.',
			),
			array(
				'title' => 'Send your enquiry',
				'text'  => 'Tell us about your group, dates and location.',
			),
			array(
				'title' => 'WSO confirms and delivers',
				'text'  => 'WSO confirms the details with you, and WSO’s expert referees or coaches deliver the workshop, in person or online.',
			),
		),
	)
) . "\n\n" . BlueWorx_Blocks::block_markup(
	'wso/section-testimonials',
	array(
		'eyebrow' => 'From the clubs we’ve worked with',
		'quotes'  => array(
			array(
				'quote'    => 'Our club members really enjoyed the inclusive nature of the course and asked lots of questions which were all answered succinctly and with clarity. I’d really recommend investing in this kind of course for any grassroots, amateur club who host tournaments.',
				'name'     => 'Northern Rebound',
				'role'     => '',
				'imageId'  => 0,
				'imageUrl' => $wso_images . 'logo-northern-rebound.jpg',
				'imageAlt' => 'Northern Rebound logo',
			),
			array(
				'quote'    => '“This course was a fantastic educational experience. We aimed to do the course to up skill our local coaches and keen players ahead of hosting a number of events this year. This was our initial call to action. It turned into a strong learning environment where a lot of discussion was had by all involved, in a very interactive format. I was happy to see the individuals grow more widely in their squash knowledge and wider skillsets as a result. Daniel as a lead was superb; informative, open minded, and used his teaching skills to guide a strong group through some beneficial content that they all enjoyed. 5 stars!”',
				'name'     => 'Josh Taylor',
				'role'     => 'Director of Squash, Bee Squash',
				'imageId'  => 0,
				'imageUrl' => $wso_images . 'logo-bee-squash.jpg',
				'imageAlt' => 'Bee Squash logo',
			),
			array(
				'quote'    => '“It was a great event, and Jason organized a very nice workshop. Besides learning about the rules, it was also good to hear the perspective of a pro referee, and how he approaches matches and handles certain issues.”',
				'name'     => 'Voorzitter',
				'role'     => 'Victoria Squash',
				'imageId'  => 0,
				'imageUrl' => $wso_images . 'logo-victoria-squash.jpg',
				'imageAlt' => 'Victoria Squash logo',
			),
			array(
				'quote'    => '“The workshop was generally very well received, people were quite engaged and everyone did their best to absorb as much as possible. Tomas was very professional and applied a mixture of explaining, but also letting us do our own thing and ‘fail’ so that we better understand the implications of our own actions.”',
				'name'     => 'Gabor Bary',
				'role'     => 'CEO, City Squash Club',
				'imageId'  => 0,
				'imageUrl' => '',
				'imageAlt' => '',
			),
		),
	)
) . "\n\n" . BlueWorx_Blocks::block_markup(
	'wso/section-request',
	array(
		'anchor'      => 'request',
		'eyebrow'     => 'Next step',
		'heading'     => 'REQUEST A WORKSHOP',
		'text'        => 'Tell us which workshop you would like and any add-ons, and WSO will come back to you to confirm dates and price.',
		'formId'      => 0,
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
				'title' => 'Appraisals',
				'text'  => 'Official WSO appraisals, face to face or online',
				'url'   => '/appraisals/',
			),
		),
	)
);
