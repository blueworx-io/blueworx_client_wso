<?php
/**
 * BlueWorx Banners — role-targeted promotional banners.
 *
 * This class owns the post type, the admin metabox, the delivery hooks and the
 * one-time migration of the old hardcoded Level 3/4 banners. The visibility
 * decision lives in BlueWorx_Banner_Visibility; the markup lives in
 * BlueWorx_Banner_Renderer.
 *
 * @package BlueWorx_Client_WSO
 */

if (!defined('ABSPATH')) {
    exit;
}

final class BlueWorx_Banners
{
    /** Custom post type slug. */
    public const POST_TYPE = 'bw_banner';

    /** Pseudo-role matching visitors who are not logged in. */
    public const LOGGED_OUT = '__logged_out__';

    /**
     * @param bool $test_mode When true, no hooks are registered. Lets the unit
     *                        tests construct the class outside WordPress.
     */
    public function __construct(bool $test_mode = false)
    {
        if ($test_mode) {
            return;
        }

        // The post type is registered even when the feature is switched off, so
        // existing banner posts are never orphaned or hidden from the admin.
        add_action('init', [$this, 'register_post_type']);
    }

    /**
     * Registers the bw_banner post type as a submenu of the BlueWorx Labs menu.
     *
     * Not publicly queryable: banners have no front-end permalink of their own,
     * they are only ever rendered inside another page.
     */
    public function register_post_type(): void
    {
        register_post_type(self::POST_TYPE, [
            'labels' => [
                'name'               => __('Banners', 'blueworx-client-wso'),
                'singular_name'      => __('Banner', 'blueworx-client-wso'),
                'add_new_item'       => __('Add New Banner', 'blueworx-client-wso'),
                'edit_item'          => __('Edit Banner', 'blueworx-client-wso'),
                'new_item'           => __('New Banner', 'blueworx-client-wso'),
                'view_item'          => __('View Banner', 'blueworx-client-wso'),
                'search_items'       => __('Search Banners', 'blueworx-client-wso'),
                'not_found'          => __('No banners found.', 'blueworx-client-wso'),
                'not_found_in_trash' => __('No banners found in Trash.', 'blueworx-client-wso'),
                'all_items'          => __('Banners', 'blueworx-client-wso'),
            ],
            'public'              => false,
            'publicly_queryable'  => false,
            'exclude_from_search' => true,
            'show_ui'             => true,
            'show_in_menu'        => 'blueworx-wso-enhancements',
            'show_in_rest'        => false,
            'capability_type'     => 'post',
            'capabilities'        => ['create_posts' => 'manage_options'],
            'map_meta_cap'        => true,
            'hierarchical'        => false,
            'supports'            => ['title', 'page-attributes'],
            'has_archive'         => false,
            'rewrite'             => false,
            'query_var'           => false,
        ]);
    }

    /**
     * Role slug => label for the visibility checkbox list.
     *
     * Labels match the ones already used on the Users list screen so the two
     * screens cannot drift apart in the admin's mental model.
     *
     * @return array<string, string>
     */
    public static function roles(): array
    {
        return [
            'administrator'         => 'Administrator',
            'author'                => 'WSO Rep',
            'sc_customer'           => 'New Referee',
            'wso_level_0'           => 'WSO Level 0',
            'wso_level_1'           => 'WSO Level 1',
            'wso_level_2'           => 'WSO Level 2',
            'wso_level_3'           => 'WSO Level 3',
            'wso_appraiser'         => 'WSO Appraiser',
            'wso_level_45'          => 'WSO Level 4+',
            'wso_tournament'        => 'WSO Tournament',
            'wso_introductory'      => 'WSO Introductory',
            'wso_admin'             => 'WSO Admin',
            'squash57_-_fast_track' => 'Squash57 - Fast Track',
            self::LOGGED_OUT        => 'Logged-out visitors',
        ];
    }

    /**
     * Layout type => label.
     *
     * @return array<string, string>
     */
    public static function types(): array
    {
        return [
            'stacked'  => 'Stacked hero',
            'split'    => 'Split rule hero',
            'centered' => 'Centered marque hero',
            'strip'    => 'Announcement strip',
        ];
    }

    /**
     * Floating position slug => label. Seven slots: four corners, top and
     * bottom centre, and dead centre.
     *
     * @return array<string, string>
     */
    public static function positions(): array
    {
        return [
            'top-left'      => 'Top left',
            'top-center'    => 'Top centre',
            'top-right'     => 'Top right',
            'center'        => 'Centre',
            'bottom-left'   => 'Bottom left',
            'bottom-center' => 'Bottom centre',
            'bottom-right'  => 'Bottom right',
        ];
    }

    /**
     * Strip tone => label.
     *
     * @return array<string, string>
     */
    public static function tones(): array
    {
        return [
            'notice'    => 'Notice',
            'scheduled' => 'Scheduled',
            'event'     => 'Event',
        ];
    }

    /**
     * Placement mode => label.
     *
     * @return array<string, string>
     */
    public static function placements(): array
    {
        return [
            'portal'    => 'Portal pages (automatic)',
            'shortcode' => 'Shortcode only',
            'floating'  => 'Floating (sitewide)',
        ];
    }
}
