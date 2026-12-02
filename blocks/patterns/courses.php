<?php
/**
 * The Courses landing page: every section, with the wording from the approved design
 * (Figma file 2T8kLnGHB3NBbhyngS0YPJ, page "5.4 · Courses", node 351:1300), including the changes
 * made on 30 Nov: Level 0 leads the Players row, and the referee cards Level 1 to 4/5 have a Benefits row.
 *
 * Each VIEW COURSE button goes to that course's page on the WSO site. Where this layout does not yet know the
 * address (Level 0 and the Tournament player certificate), the button is left out until WSO sets the link.
 * The Fans course has no real title yet: "Fan course title" is a placeholder for WSO to replace.
 *
 * The newsletter band in the design is not part of this layout: the site's footer already carries it.
 *
 * @package BlueWorx_Client_WSO
 */

defined( 'ABSPATH' ) || exit;

$wso_images = BLUEWORX_CLIENT_WSO_URL . 'assets/images/products/';
$wso_site   = 'https://worldsquashofficiating.com/courses/';

/**
 * One course card.
 *
 * @param string $level    The level label.
 * @param string $tag      The yellow tag, or ''.
 * @param string $title    Course title.
 * @param string $text     Summary.
 * @param string $format   The Format fact.
 * @param string $price    The Price fact.
 * @param string $benefits The Benefits fact, or '' for no row.
 * @param string $url      Where VIEW COURSE goes, or '' until WSO sets it.
 * @return array
 */
$wso_course = static function ( string $level, string $tag, string $title, string $text, string $format, string $price, string $benefits, string $url ): array {
	$facts = array(
		array(
			'label' => 'Format',
			'value' => $format,
		),
		array(
			'label' => 'Price',
			'value' => $price,
		),
	);
	if ( '' !== $benefits ) {
		$facts[] = array(
			'label' => 'Benefits',
			'value' => $benefits,
		);
	}

	return array(
		'level'       => $level,
		'tag'         => $tag,
		'title'       => $title,
		'text'        => $text,
		'details'     => $facts,
		'buttonLabel' => 'VIEW COURSE',
		'buttonUrl'   => $url,
	);
};

$wso_level_zero = $wso_course(
	'LEVEL 0',
	'FREE',
	'WSO Level 0 – Rules',
	'A free, basic introduction to the rules of squash for players, coaches, referees, enthusiasts and parents.',
	'Online',
	'Free',
	'',
	''
);

return BlueWorx_Blocks::block_markup(
	'wso/section-hero',
	array(
		'size'     => 'large',
		'eyebrow'  => 'WSO COURSES',
		'heading'  => 'FIND YOUR COURSE',
		'text'     => 'Courses for referees, players and fans, all in one place. Pick the path that fits you and start learning online today.',
		'imageUrl' => $wso_images . 'courses-hero.jpg',
		'imageAlt' => 'A WSO referee in a headset calls a decision to a player during a match, with spectators in the stand behind',
	)
) . "\n\n" . BlueWorx_Blocks::block_markup(
	'wso/section-jumpbar',
	array(
		'label' => 'Jump to',
		'items' => array(
			array(
				'label' => 'For Referees',
				'url'   => '#for-referees',
			),
			array(
				'label' => 'For Players',
				'url'   => '#for-players',
			),
			array(
				'label' => 'For Fans',
				'url'   => '#for-fans',
			),
		),
	)
) . "\n\n" . BlueWorx_Blocks::block_markup(
	'wso/section-courses',
	array(
		'anchor'  => 'for-referees',
		'eyebrow' => 'Courses',
		'heading' => 'FOR REFEREES',
		'text'    => 'From your first look at the rules to refereeing on the world stage. Courses are listed in the order most referees take them.',
		'items'   => array(
			$wso_level_zero,
			$wso_course(
				'LEVEL 1',
				'',
				'WSO Level 1 – Club',
				'The first step for aspiring referees: the theory of squash officiating, the rules and the role of a referee.',
				'Online · 2 modules',
				'See pricing',
				'10% off SquashTV / 50% off SquashPlayer',
				$wso_site . 'wso-level-1-national/'
			),
			$wso_course(
				'LEVEL 2',
				'',
				'WSO Level 2 – Tournament',
				'Apply the rules, present and control a match. Online coursework, periodic testing and appraisals.',
				'Online + appraisals',
				'See pricing',
				'25% off SquashTV / 50% off SquashPlayer',
				$wso_site . 'wso-level-2-tournament/'
			),
			$wso_course(
				'LEVEL 3',
				'',
				'WSO Level 3 – National',
				'Officiate at national level: elite movement, match management and composure under stress.',
				'Online + appraisals',
				'See pricing',
				'50% off SquashTV / 50% off SquashPlayer',
				$wso_site . 'wso-level-3-national/'
			),
			$wso_course(
				'LEVEL 4 / 5',
				'',
				'WSO Level 4/5 – Continental / World',
				'For officials aiming for the highest levels of squash, including coping strategies for pressure.',
				'Online + appraisals',
				'See pricing',
				'Free SquashPlayer',
				$wso_site . 'wso-level-4-continental/'
			),
			$wso_course(
				'SQUASH57',
				'',
				'Squash57 – ‘Fast Track’',
				'Introductory course on the rules and officiating of Squash57, for players and WSO Officials L1 & L2.',
				'Online · 3 modules',
				'See pricing',
				'',
				$wso_site . 'squash57-fast-track-course/'
			),
		),
	)
) . "\n\n" . BlueWorx_Blocks::block_markup(
	'wso/section-courses',
	array(
		'anchor'     => 'for-players',
		'background' => 'white',
		'eyebrow'    => 'Courses',
		'heading'    => 'FOR PLAYERS',
		'text'       => 'Know the rules, understand the calls and play with more confidence, in friendly games or in competition.',
		'items'      => array(
			$wso_level_zero,
			$wso_course(
				'INTRODUCTORY',
				'',
				'Player Certificate – Introductory Level',
				'A beginner-friendly course in 4 modules: the rules and officiating, for fairer calls and more confident play.',
				'Online · 4 modules',
				'See pricing',
				'',
				$wso_site . 'player-certificate-introductory-level/'
			),
			$wso_course(
				'TOURNAMENT',
				'',
				'Player Certificate – Tournament Level',
				'For competitive players: lines of interpretation, common causes of interference and movement, in 5 modules.',
				'Online · 5 modules',
				'See pricing',
				'',
				''
			),
		),
	)
) . "\n\n" . BlueWorx_Blocks::block_markup(
	'wso/section-spotlight',
	array(
		'anchor'      => 'for-fans',
		'eyebrow'     => 'Courses',
		'heading'     => 'FOR FANS',
		'text'        => 'Watch squash with a referee’s eye. A short course for anyone who follows the PSA World Tour and wants to understand the decisions.',
		'cardTag'     => 'COMING SOON',
		'cardTitle'   => 'Fan course title',
		'cardText'    => 'A short guide to the rules, the calls and the language of the game, so every let, stroke and no let makes sense from the gallery or the couch.',
		'details'     => array(
			array(
				'label' => 'Format',
				'value' => 'Online · short videos',
			),
			array(
				'label' => 'Duration',
				'value' => 'TBC',
			),
			array(
				'label' => 'Price',
				'value' => 'TBC',
			),
		),
		'buttonLabel' => 'REGISTER INTEREST',
		'buttonUrl'   => '/contact/',
	)
);
