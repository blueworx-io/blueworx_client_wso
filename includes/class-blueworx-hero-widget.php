<?php

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * The Elementor face of BlueWorx_Hero: the editing panel, and nothing else.
 * The markup is BlueWorx_Hero::render()'s, so it survives the move off
 * Elementor.
 *
 * Loaded only from Elementor's own widget-registration hook — this class
 * extends Elementor's, and would be a fatal error on a site without it.
 */
final class BlueWorx_Hero_Widget extends \Elementor\Widget_Base {

	public function get_name(): string {
		return 'wso-hero';
	}

	public function get_title(): string {
		return __( 'WSO Hero', 'blueworx-client-wso' );
	}

	public function get_icon(): string {
		return 'eicon-video-camera';
	}

	public function get_categories(): array {
		return array( 'general' );
	}

	public function get_keywords(): array {
		return array( 'hero', 'video', 'banner', 'wso' );
	}

	public function get_style_depends(): array {
		return array( BlueWorx_Hero::STYLE_HANDLE );
	}

	protected function register_controls(): void {
		$this->start_controls_section(
			'section_background',
			array( 'label' => __( 'Background', 'blueworx-client-wso' ) )
		);

		$this->add_control(
			'video_source',
			array(
				'label'   => __( 'Video source', 'blueworx-client-wso' ),
				'type'    => \Elementor\Controls_Manager::SELECT,
				'default' => 'media',
				'options' => array(
					'media'   => __( 'Media library', 'blueworx-client-wso' ),
					'youtube' => __( 'YouTube', 'blueworx-client-wso' ),
				),
			)
		);

		$this->add_control(
			'video',
			array(
				'label'       => __( 'Video', 'blueworx-client-wso' ),
				'type'        => \Elementor\Controls_Manager::MEDIA,
				'media_types' => array( 'video' ),
				'description' => __( 'Plays muted, on a loop, with no controls. An MP4 works in every browser.', 'blueworx-client-wso' ),
				'condition'   => array( 'video_source' => 'media' ),
			)
		);

		$this->add_control(
			'youtube_url',
			array(
				'label'       => __( 'YouTube link', 'blueworx-client-wso' ),
				'type'        => \Elementor\Controls_Manager::TEXT,
				'placeholder' => 'https://www.youtube.com/watch?v=…',
				'description' => __( 'Plays muted, on a loop, with YouTube\'s controls switched off. YouTube may briefly show its own title bar while it loads.', 'blueworx-client-wso' ),
				'label_block' => true,
				'condition'   => array( 'video_source' => 'youtube' ),
			)
		);

		$this->add_control(
			'poster',
			array(
				'label'       => __( 'Still image', 'blueworx-client-wso' ),
				'type'        => \Elementor\Controls_Manager::MEDIA,
				'description' => __( 'Shown while the video loads, and instead of it for visitors who have asked their device for less motion.', 'blueworx-client-wso' ),
			)
		);

		$this->add_control(
			'overlay_color',
			array(
				'label'   => __( 'Overlay colour', 'blueworx-client-wso' ),
				'type'    => \Elementor\Controls_Manager::COLOR,
				'default' => '#1e1450',
			)
		);

		$this->add_control(
			'overlay_opacity',
			array(
				'label'   => __( 'Overlay strength', 'blueworx-client-wso' ),
				'type'    => \Elementor\Controls_Manager::SLIDER,
				'range'   => array(
					'px' => array(
						'min'  => 0,
						'max'  => 1,
						'step' => 0.05,
					),
				),
				'default' => array(
					'size' => 0.6,
					'unit' => 'px',
				),
			)
		);

		$this->end_controls_section();

		$this->start_controls_section(
			'section_content',
			array( 'label' => __( 'Content', 'blueworx-client-wso' ) )
		);

		$this->add_control(
			'heading',
			array(
				'label'   => __( 'Heading', 'blueworx-client-wso' ),
				'type'    => \Elementor\Controls_Manager::TEXTAREA,
				'rows'    => 3,
				'default' => __( 'World Class Officiating Education Trusted By World Squash, And The PSA.', 'blueworx-client-wso' ),
			)
		);

		$buttons = array(
			1 => __( 'Start your journey', 'blueworx-client-wso' ),
			2 => __( 'Explore courses', 'blueworx-client-wso' ),
		);

		foreach ( $buttons as $n => $default_label ) {
			$this->add_control(
				"button_{$n}_text",
				array(
					/* translators: %d: the button's position, 1 or 2. */
					'label'     => sprintf( __( 'Button %d text', 'blueworx-client-wso' ), $n ),
					'type'      => \Elementor\Controls_Manager::TEXT,
					'default'   => $default_label,
					'separator' => 'before',
				)
			);

			$this->add_control(
				"button_{$n}_link",
				array(
					/* translators: %d: the button's position, 1 or 2. */
					'label'       => sprintf( __( 'Button %d link', 'blueworx-client-wso' ), $n ),
					'type'        => \Elementor\Controls_Manager::URL,
					'description' => __( 'The button is hidden until it has both text and a link.', 'blueworx-client-wso' ),
				)
			);
		}

		$this->add_control(
			'founded_label',
			array(
				'label'     => __( 'Logos label', 'blueworx-client-wso' ),
				'type'      => \Elementor\Controls_Manager::TEXT,
				'default'   => __( 'Founded by', 'blueworx-client-wso' ),
				'separator' => 'before',
			)
		);

		$logo = new \Elementor\Repeater();

		$logo->add_control(
			'logo',
			array(
				'label' => __( 'Logo', 'blueworx-client-wso' ),
				'type'  => \Elementor\Controls_Manager::MEDIA,
			)
		);

		$logo->add_control(
			'name',
			array(
				'label'       => __( 'Organisation name', 'blueworx-client-wso' ),
				'type'        => \Elementor\Controls_Manager::TEXT,
				'description' => __( 'Read out by screen readers in place of the logo.', 'blueworx-client-wso' ),
			)
		);

		$this->add_control(
			'logos',
			array(
				'label'       => __( 'Logos', 'blueworx-client-wso' ),
				'type'        => \Elementor\Controls_Manager::REPEATER,
				'fields'      => $logo->get_controls(),
				'title_field' => '{{{ name }}}',
				'default'     => array(),
			)
		);

		$this->end_controls_section();
	}

	protected function render(): void {
		// phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- BlueWorx_Hero::render() escapes every part it renders.
		echo BlueWorx_Hero::render( $this->get_settings_for_display() );
	}
}
