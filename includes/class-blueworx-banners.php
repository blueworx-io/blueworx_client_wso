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
        add_action('init', [$this, 'maybe_migrate'], 20);
        add_action('add_meta_boxes', [$this, 'add_metabox']);
        add_action('save_post_' . self::POST_TYPE, [$this, 'save_metabox']);

        if (!BlueWorx_Feature_Registry::enabled('banners')) {
            return;
        }

        add_shortcode('wso_banner', [$this, 'render_shortcode']);
        add_action('wp_footer', [$this, 'render_floating']);
        add_action('wp_enqueue_scripts', [$this, 'maybe_enqueue_portal']);
        add_action('rest_api_init', [$this, 'register_rest']);
    }

    /**
     * Registers the bw_banner post type with its own top-level admin menu,
     * sitting directly below BlueWorx Labs (which occupies position 58).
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
            'show_in_menu'        => true,
            'menu_icon'           => 'dashicons-megaphone',
            'menu_position'       => 59,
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

    /**
     * Splits a newline-separated path-fragment textarea into a clean list.
     *
     * Pure — no WordPress calls, unit-testable outside WP.
     *
     * @param string $raw Raw textarea value.
     * @return list<string> Trimmed, non-empty fragments in input order.
     */
    public static function sanitize_paths(string $raw): array
    {
        $lines = preg_split('/\r\n|\r|\n/', $raw);
        $clean = [];
        foreach ((array) $lines as $line) {
            $line = trim((string) $line);
            if ($line !== '') {
                $clean[] = $line;
            }
        }

        return $clean;
    }

    /**
     * Returns $raw when it is a real calendar date in Y-m-d form, else ''.
     *
     * Pure — no WordPress calls. Rejects impossible dates ('2026-02-30') as
     * well as wrong formats, so the resolver never compares against nonsense.
     *
     * @param string $raw Raw date input.
     * @return string A valid 'Y-m-d' string, or ''.
     */
    public static function sanitize_date(string $raw): string
    {
        $raw = trim($raw);
        if ($raw === '') {
            return '';
        }
        $parsed = DateTime::createFromFormat('Y-m-d', $raw);
        if (!$parsed instanceof DateTime) {
            return '';
        }
        // createFromFormat rolls impossible dates forward, so round-trip to catch them.
        return $parsed->format('Y-m-d') === $raw ? $raw : '';
    }

    /**
     * Registers the single settings metabox on the banner edit screen.
     */
    public function add_metabox(): void
    {
        add_meta_box(
            'bw-banner-settings',
            __('Banner settings', 'blueworx-client-wso'),
            [$this, 'render_metabox'],
            self::POST_TYPE,
            'normal',
            'high'
        );
    }

    /**
     * Reads one meta value as a string, falling back to $default when unset.
     *
     * @param int    $post_id Post id.
     * @param string $key     Meta key including the leading underscore.
     * @param string $default Fallback when the meta row does not exist.
     * @return string
     */
    private function meta(int $post_id, string $key, string $default = ''): string
    {
        $value = get_post_meta($post_id, $key, true);

        return $value === '' || $value === null ? $default : (string) $value;
    }

    /**
     * Renders the four-block settings metabox.
     *
     * Every value is escaped on output. The whole form is a plain set of
     * inputs — no rich text, no HTML is ever accepted from the admin.
     *
     * @param WP_Post $post The banner being edited.
     */
    public function render_metabox(WP_Post $post): void
    {
        wp_nonce_field('bw_banner_save', 'bw_banner_nonce');

        $id          = (int) $post->ID;
        $roles       = get_post_meta($id, '_bw_roles', true);
        $roles       = is_array($roles) ? $roles : [];
        $paths       = get_post_meta($id, '_bw_paths', true);
        $paths       = is_array($paths) ? $paths : [];
        $type        = $this->meta($id, '_bw_type', 'stacked');
        $placement   = $this->meta($id, '_bw_placement', 'portal');
        $dismissible = $this->meta($id, '_bw_dismissible', '1');
        ?>
        <style>
            .bw-bn-admin h3 { margin: 1.4em 0 .6em; }
            .bw-bn-admin label.bw-bn-field { display: block; margin-bottom: .8em; }
            .bw-bn-admin label.bw-bn-field span { display: block; font-weight: 600; margin-bottom: .2em; }
            .bw-bn-admin input[type="text"], .bw-bn-admin input[type="url"], .bw-bn-admin textarea { width: 100%; max-width: 640px; }
            .bw-bn-admin .bw-bn-roles label { display: inline-block; width: 15em; margin-bottom: .3em; }
        </style>
        <div class="bw-bn-admin">

            <h3><?php esc_html_e('Content', 'blueworx-client-wso'); ?></h3>

            <label class="bw-bn-field">
                <span><?php esc_html_e('Eyebrow', 'blueworx-client-wso'); ?></span>
                <input type="text" name="bw_eyebrow" value="<?php echo esc_attr($this->meta($id, '_bw_eyebrow')); ?>">
            </label>
            <label class="bw-bn-field">
                <span><?php esc_html_e('Headline (required)', 'blueworx-client-wso'); ?></span>
                <input type="text" name="bw_headline" value="<?php echo esc_attr($this->meta($id, '_bw_headline')); ?>">
            </label>
            <label class="bw-bn-field">
                <span><?php esc_html_e('Hero text', 'blueworx-client-wso'); ?></span>
                <textarea name="bw_hero_text" rows="3"><?php echo esc_textarea($this->meta($id, '_bw_hero_text')); ?></textarea>
            </label>
            <label class="bw-bn-field">
                <span><?php esc_html_e('Sub text (short — used on narrow screens and on strips)', 'blueworx-client-wso'); ?></span>
                <input type="text" name="bw_sub_text" value="<?php echo esc_attr($this->meta($id, '_bw_sub_text')); ?>">
            </label>
            <label class="bw-bn-field">
                <span><?php esc_html_e('Button 1 label', 'blueworx-client-wso'); ?></span>
                <input type="text" name="bw_btn1_label" value="<?php echo esc_attr($this->meta($id, '_bw_btn1_label')); ?>">
            </label>
            <label class="bw-bn-field">
                <span><?php esc_html_e('Button 1 URL', 'blueworx-client-wso'); ?></span>
                <input type="url" name="bw_btn1_url" value="<?php echo esc_attr($this->meta($id, '_bw_btn1_url')); ?>">
            </label>
            <label class="bw-bn-field">
                <span><?php esc_html_e('Button 2 label', 'blueworx-client-wso'); ?></span>
                <input type="text" name="bw_btn2_label" value="<?php echo esc_attr($this->meta($id, '_bw_btn2_label')); ?>">
            </label>
            <label class="bw-bn-field">
                <span><?php esc_html_e('Button 2 URL', 'blueworx-client-wso'); ?></span>
                <input type="url" name="bw_btn2_url" value="<?php echo esc_attr($this->meta($id, '_bw_btn2_url')); ?>">
            </label>

            <h3><?php esc_html_e('Appearance', 'blueworx-client-wso'); ?></h3>

            <label class="bw-bn-field">
                <span><?php esc_html_e('Banner type', 'blueworx-client-wso'); ?></span>
                <select name="bw_type">
                    <?php foreach (self::types() as $slug => $label) : ?>
                        <option value="<?php echo esc_attr($slug); ?>" <?php selected($type, $slug); ?>><?php echo esc_html($label); ?></option>
                    <?php endforeach; ?>
                </select>
            </label>
            <label class="bw-bn-field">
                <span><?php esc_html_e('Theme', 'blueworx-client-wso'); ?></span>
                <select name="bw_theme">
                    <option value="dark" <?php selected($this->meta($id, '_bw_theme', 'dark'), 'dark'); ?>><?php esc_html_e('Dark', 'blueworx-client-wso'); ?></option>
                    <option value="light" <?php selected($this->meta($id, '_bw_theme', 'dark'), 'light'); ?>><?php esc_html_e('Light', 'blueworx-client-wso'); ?></option>
                </select>
            </label>
            <label class="bw-bn-field">
                <span><?php esc_html_e('Alignment (hero types only)', 'blueworx-client-wso'); ?></span>
                <select name="bw_align">
                    <option value="left" <?php selected($this->meta($id, '_bw_align', 'left'), 'left'); ?>><?php esc_html_e('Left', 'blueworx-client-wso'); ?></option>
                    <option value="center" <?php selected($this->meta($id, '_bw_align', 'left'), 'center'); ?>><?php esc_html_e('Centre', 'blueworx-client-wso'); ?></option>
                </select>
            </label>
            <label class="bw-bn-field">
                <span><?php esc_html_e('Tone (announcement strip only)', 'blueworx-client-wso'); ?></span>
                <select name="bw_tone">
                    <?php foreach (self::tones() as $slug => $label) : ?>
                        <option value="<?php echo esc_attr($slug); ?>" <?php selected($this->meta($id, '_bw_tone', 'notice'), $slug); ?>><?php echo esc_html($label); ?></option>
                    <?php endforeach; ?>
                </select>
            </label>

            <h3><?php esc_html_e('Placement', 'blueworx-client-wso'); ?></h3>

            <label class="bw-bn-field">
                <span><?php esc_html_e('Where does this banner appear?', 'blueworx-client-wso'); ?></span>
                <select name="bw_placement">
                    <?php foreach (self::placements() as $slug => $label) : ?>
                        <option value="<?php echo esc_attr($slug); ?>" <?php selected($placement, $slug); ?>><?php echo esc_html($label); ?></option>
                    <?php endforeach; ?>
                </select>
            </label>
            <label class="bw-bn-field">
                <span><?php esc_html_e('Floating position', 'blueworx-client-wso'); ?></span>
                <select name="bw_position">
                    <?php foreach (self::positions() as $slug => $label) : ?>
                        <option value="<?php echo esc_attr($slug); ?>" <?php selected($this->meta($id, '_bw_position', 'bottom-right'), $slug); ?>><?php echo esc_html($label); ?></option>
                    <?php endforeach; ?>
                </select>
            </label>
            <label class="bw-bn-field">
                <span><?php esc_html_e('Restrict to URL paths (one per line, blank = no restriction)', 'blueworx-client-wso'); ?></span>
                <textarea name="bw_paths" rows="3" placeholder="/portal/my-courses/"><?php echo esc_textarea(implode("\n", array_map('strval', $paths))); ?></textarea>
            </label>

            <h3><?php esc_html_e('Visibility', 'blueworx-client-wso'); ?></h3>

            <div class="bw-bn-roles">
                <p><strong><?php esc_html_e('Who can see this banner?', 'blueworx-client-wso'); ?></strong></p>
                <?php foreach (self::roles() as $slug => $label) : ?>
                    <label>
                        <input type="checkbox" name="bw_roles[]" value="<?php echo esc_attr($slug); ?>" <?php checked(in_array($slug, $roles, true)); ?>>
                        <?php echo esc_html($label); ?>
                    </label>
                <?php endforeach; ?>
                <p class="description"><?php esc_html_e('Tick nothing and the banner shows to nobody.', 'blueworx-client-wso'); ?></p>
            </div>

            <p>
                <label>
                    <input type="checkbox" name="bw_dismissible" value="1" <?php checked($dismissible, '1'); ?>>
                    <?php esc_html_e('Visitors can dismiss this banner', 'blueworx-client-wso'); ?>
                </label>
            </p>
            <label class="bw-bn-field">
                <span><?php esc_html_e('Start date (blank = no start limit)', 'blueworx-client-wso'); ?></span>
                <input type="date" name="bw_start" value="<?php echo esc_attr($this->meta($id, '_bw_start')); ?>">
            </label>
            <label class="bw-bn-field">
                <span><?php esc_html_e('End date (blank = no end limit)', 'blueworx-client-wso'); ?></span>
                <input type="date" name="bw_end" value="<?php echo esc_attr($this->meta($id, '_bw_end')); ?>">
            </label>
        </div>
        <?php
    }

    /**
     * Persists the metabox fields.
     *
     * Every enum field is validated against its whitelist and falls back to the
     * default, so a tampered POST can never store an unknown value. The
     * `_bw_condition` meta is deliberately NOT saved here — it is set only by
     * the migration and is not editable in the UI.
     *
     * @param int $post_id The banner being saved.
     */
    public function save_metabox(int $post_id): void
    {
        if (defined('DOING_AUTOSAVE') && DOING_AUTOSAVE) {
            return;
        }
        if (!isset($_POST['bw_banner_nonce'])) {
            return;
        }
        $nonce = sanitize_text_field(wp_unslash($_POST['bw_banner_nonce']));
        if (!wp_verify_nonce($nonce, 'bw_banner_save')) {
            return;
        }
        if (!current_user_can('edit_post', $post_id)) {
            return;
        }

        $text = static function (string $key): string {
            return isset($_POST[$key]) ? sanitize_text_field(wp_unslash($_POST[$key])) : '';
        };
        $url = static function (string $key): string {
            return isset($_POST[$key]) ? esc_url_raw(wp_unslash($_POST[$key])) : '';
        };
        $enum = static function (string $key, array $allowed, string $default) use ($text): string {
            $value = $text($key);

            return isset($allowed[$value]) ? $value : $default;
        };

        update_post_meta($post_id, '_bw_eyebrow', $text('bw_eyebrow'));
        update_post_meta($post_id, '_bw_headline', $text('bw_headline'));
        update_post_meta($post_id, '_bw_hero_text', $text('bw_hero_text'));
        update_post_meta($post_id, '_bw_sub_text', $text('bw_sub_text'));
        update_post_meta($post_id, '_bw_btn1_label', $text('bw_btn1_label'));
        update_post_meta($post_id, '_bw_btn1_url', $url('bw_btn1_url'));
        update_post_meta($post_id, '_bw_btn2_label', $text('bw_btn2_label'));
        update_post_meta($post_id, '_bw_btn2_url', $url('bw_btn2_url'));

        update_post_meta($post_id, '_bw_type', $enum('bw_type', self::types(), 'stacked'));
        update_post_meta($post_id, '_bw_theme', $enum('bw_theme', ['dark' => 1, 'light' => 1], 'dark'));
        update_post_meta($post_id, '_bw_align', $enum('bw_align', ['left' => 1, 'center' => 1], 'left'));
        update_post_meta($post_id, '_bw_tone', $enum('bw_tone', self::tones(), 'notice'));

        update_post_meta($post_id, '_bw_placement', $enum('bw_placement', self::placements(), 'portal'));
        update_post_meta($post_id, '_bw_position', $enum('bw_position', self::positions(), 'bottom-right'));
        update_post_meta($post_id, '_bw_paths', self::sanitize_paths($text('bw_paths')));

        $allowed_roles = self::roles();
        $posted_roles  = isset($_POST['bw_roles']) && is_array($_POST['bw_roles'])
            ? array_map('sanitize_text_field', wp_unslash($_POST['bw_roles']))
            : [];
        $clean_roles = [];
        foreach ($posted_roles as $role) {
            if (isset($allowed_roles[$role])) {
                $clean_roles[] = $role;
            }
        }
        update_post_meta($post_id, '_bw_roles', $clean_roles);

        update_post_meta($post_id, '_bw_dismissible', empty($_POST['bw_dismissible']) ? '0' : '1');
        update_post_meta($post_id, '_bw_start', self::sanitize_date($text('bw_start')));
        update_post_meta($post_id, '_bw_end', self::sanitize_date($text('bw_end')));
    }

    /** @var bool True once at least one banner has rendered this request. */
    private $rendered = false;

    /** @var bool True once the shared dismissal payload has been emitted. */
    private $payload_emitted = false;

    /**
     * Records that a banner rendered, so the stylesheet is enqueued exactly
     * once and only on pages that actually needed it.
     */
    public function mark_rendered(): void
    {
        if ($this->rendered) {
            return;
        }
        $this->rendered = true;
        $this->enqueue_assets();
    }

    /**
     * Enqueues the banner stylesheet and the shared script, and emits the
     * dismissal payload every delivery path needs.
     *
     * The payload lives here rather than in maybe_enqueue_portal() so that
     * shortcode and floating banners can record their dismissals too — without
     * it assets/banners.js has no endpoint to call and the banner returns on
     * every reload.
     *
     * The nonce is sent only to logged-in viewers. A guest nonce is identical
     * for every guest and expires after about a day, so a full-page-cached page
     * would serve a stale one and rest_cookie_check_errors() would answer 403.
     * With no nonce the request is simply treated as unauthenticated, which is
     * exactly what the guest cookie path wants.
     *
     * Safe to call more than once — wp_enqueue_* are idempotent and the inline
     * payload is guarded so it is printed at most once per request.
     */
    public function enqueue_assets(): void
    {
        wp_enqueue_style(
            'blueworx-banners',
            BLUEWORX_CLIENT_WSO_URL . 'assets/banners.css',
            [],
            BLUEWORX_CLIENT_WSO_VERSION
        );

        wp_enqueue_script(
            'blueworx-banners',
            BLUEWORX_CLIENT_WSO_URL . 'assets/banners.js',
            [],
            BLUEWORX_CLIENT_WSO_VERSION,
            true
        );

        if ($this->payload_emitted) {
            return;
        }
        $this->payload_emitted = true;

        $rest_url = esc_url_raw(rest_url('blueworx/v1/banner-dismiss'));
        $nonce    = is_user_logged_in() ? wp_create_nonce('wp_rest') : '';

        // Merged into, never over, whatever else has already been emitted.
        wp_add_inline_script(
            'blueworx-banners',
            'window.blueworxBanners = window.blueworxBanners || {};'
            . ' window.blueworxBanners.restUrl = ' . wp_json_encode($rest_url) . ';'
            . ' window.blueworxBanners.nonce = ' . wp_json_encode($nonce) . ';',
            'before'
        );
    }

    /**
     * [wso_banner id="123"] — renders one banner inline when the current
     * viewer passes its visibility rules.
     *
     * Returns '' for a missing id, an id that is not a banner, a banner whose
     * placement is not 'shortcode', or a viewer who does not qualify.
     *
     * @param array|string $atts Shortcode attributes.
     * @return string
     */
    public function render_shortcode($atts): string
    {
        $atts = shortcode_atts(['id' => ''], is_array($atts) ? $atts : []);
        $id   = (int) $atts['id'];
        if ($id <= 0) {
            return '';
        }

        $record = BlueWorx_Banner_Visibility::record_by_id($id);
        if ($record === []) {
            return '';
        }

        if (!BlueWorx_Banner_Visibility::matches($record, BlueWorx_Banner_Visibility::viewer(), 'shortcode')) {
            return '';
        }

        $html = BlueWorx_Banner_Renderer::render($record);
        if ($html === '') {
            return '';
        }

        $this->mark_rendered();

        return $html;
    }

    /**
     * Prints floating banners into one fixed container per position slot.
     *
     * Slot containers are only emitted when they have content, so a page with
     * no floating banners adds nothing to the DOM.
     */
    public function render_floating(): void
    {
        if (is_admin()) {
            return;
        }

        $banners = BlueWorx_Banner_Visibility::for_placement('floating');
        if ($banners === []) {
            return;
        }

        $slots     = self::positions();
        $by_slot   = [];
        foreach ($banners as $banner) {
            $position = (string) ($banner['position'] ?? 'bottom-right');
            if (!isset($slots[$position])) {
                $position = 'bottom-right';
            }
            $html = BlueWorx_Banner_Renderer::render($banner);
            if ($html === '') {
                continue;
            }
            $by_slot[$position][] = $html;
        }

        if ($by_slot === []) {
            return;
        }

        $this->mark_rendered();

        foreach ($by_slot as $position => $items) {
            printf('<div class="bw-bn-float bw-bn-float--%s">', esc_attr($position));
            foreach ($items as $html) {
                // Already fully escaped by the renderer — every text value went
                // through esc_html(), every URL through esc_url().
                echo $html; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
            }
            echo '</div>';
        }
    }

    /**
     * True anywhere under the SureDash portal. Same technique as the banner it
     * replaces: appending a slash lets the bare "/portal" home match.
     */
    private function is_portal_page(): bool
    {
        $path = BlueWorx_Banner_Visibility::current_path();

        return strpos($path . '/', BlueWorx_Config::PORTAL_PATH) !== false;
    }

    /**
     * On portal pages, resolve the portal-placement banners and hand their
     * markup to assets/banners.js, which inserts them into SureDash's
     * client-rendered portal.
     *
     * Admin-only extras, never exposed to referees:
     *   - ?wso_banner_preview=<id> force-renders that one banner regardless of
     *     its visibility rules, so placement and styling can be checked live.
     *   - A `debug` payload makes the browser console report what rendered, or
     *     why nothing did.
     */
    public function maybe_enqueue_portal(): void
    {
        if (is_admin() || !$this->is_portal_page()) {
            return;
        }

        $is_admin_user = current_user_can('manage_options');

        $banners = BlueWorx_Banner_Visibility::for_placement('portal');
        $html    = [];
        foreach ($banners as $banner) {
            $markup = BlueWorx_Banner_Renderer::render($banner);
            if ($markup !== '') {
                $html[] = $markup;
            }
        }

        // Admin-only preview override. Read-only display toggle gated by
        // manage_options — no nonce needed.
        $preview_id = 0;
        // phpcs:ignore WordPress.Security.NonceVerification.Recommended
        if ($is_admin_user && isset($_GET['wso_banner_preview'])) {
            // phpcs:ignore WordPress.Security.NonceVerification.Recommended
            $preview_id = (int) sanitize_text_field(wp_unslash($_GET['wso_banner_preview']));
        }
        if ($preview_id > 0) {
            $record = BlueWorx_Banner_Visibility::record_by_id($preview_id);
            if ($record !== []) {
                $markup = BlueWorx_Banner_Renderer::render($record);
                if ($markup !== '') {
                    $html[] = $markup;
                }
            }
        }

        // Regular users with nothing to show get nothing enqueued. Admins
        // continue so the console diagnostics can explain the state.
        if ($html === [] && !$is_admin_user) {
            return;
        }

        // restUrl and nonce come from enqueue_assets(), which every delivery
        // path calls. Only the portal-specific keys are set here.
        $payload = [
            'portal' => $html,
            'debug'  => null,
        ];

        if ($is_admin_user) {
            $viewer           = BlueWorx_Banner_Visibility::viewer();
            $payload['debug'] = [
                'path'      => $viewer['path'],
                'logged_in' => $viewer['logged_in'],
                'roles'     => $viewer['roles'],
                'today'     => $viewer['today'],
                'dismissed' => $viewer['dismissed'],
                'matched'   => count($banners),
                'preview'   => $preview_id,
                'rendered'  => count($html),
            ];
        }

        $this->enqueue_assets();

        // Merge, so the restUrl and nonce enqueue_assets() emitted survive.
        wp_add_inline_script(
            'blueworx-banners',
            'window.blueworxBanners = window.blueworxBanners || {};'
            . ' window.blueworxBanners.portal = ' . wp_json_encode($payload['portal']) . ';'
            . ' window.blueworxBanners.debug = ' . wp_json_encode($payload['debug']) . ';',
            'before'
        );
    }

    /** Cookie name holding dismissed banner ids for logged-out visitors. */
    private const DISMISS_COOKIE = 'bw_banner_dismissed';

    /**
     * Registers the dismissal endpoint.
     *
     * Public by design — a logged-out visitor must be able to dismiss a
     * guest-targeted banner. The nonce still gates cross-origin abuse, and the
     * worst a forged call can do is hide a banner from the caller's own
     * browser.
     */
    public function register_rest(): void
    {
        register_rest_route('blueworx/v1', '/banner-dismiss', [
            'methods'             => 'POST',
            'callback'            => [$this, 'handle_dismiss'],
            'permission_callback' => '__return_true',
            'args'                => [
                'id' => [
                    'required'          => true,
                    'type'              => 'integer',
                    'sanitize_callback' => 'absint',
                ],
            ],
        ]);
    }

    /**
     * Records one dismissal: user meta when logged in, cookie when not.
     *
     * @param WP_REST_Request $request Request carrying the banner id.
     * @return WP_REST_Response
     */
    public function handle_dismiss(WP_REST_Request $request)
    {
        $id = (int) $request->get_param('id');
        if ($id <= 0) {
            return new WP_REST_Response(['dismissed' => false], 400);
        }

        // Only real banner ids are stored, so the meta/cookie cannot be used as
        // arbitrary storage.
        $post = get_post($id);
        if (!$post instanceof WP_Post || $post->post_type !== self::POST_TYPE) {
            return new WP_REST_Response(['dismissed' => false], 404);
        }

        $user_id = get_current_user_id();
        if ($user_id > 0) {
            $stored = get_user_meta($user_id, '_bw_dismissed', true);
            $stored = is_array($stored) ? array_map('intval', $stored) : [];
            if (!in_array($id, $stored, true)) {
                $stored[] = $id;
            }
            update_user_meta($user_id, '_bw_dismissed', array_values($stored));

            return new WP_REST_Response(['dismissed' => true], 200);
        }

        $existing = [];
        if (!empty($_COOKIE[self::DISMISS_COOKIE])) {
            $raw      = sanitize_text_field(wp_unslash($_COOKIE[self::DISMISS_COOKIE]));
            $existing = array_map('intval', array_filter(explode(',', $raw), 'is_numeric'));
        }
        if (!in_array($id, $existing, true)) {
            $existing[] = $id;
        }

        setcookie(
            self::DISMISS_COOKIE,
            implode(',', $existing),
            [
                'expires'  => time() + YEAR_IN_SECONDS,
                'path'     => COOKIEPATH ? COOKIEPATH : '/',
                'domain'   => COOKIE_DOMAIN,
                'secure'   => is_ssl(),
                // Nothing in assets/banners.js reads this cookie, so keep it
                // out of reach of any script running on the page.
                'httponly' => true,
                'samesite' => 'Lax',
            ]
        );

        return new WP_REST_Response(['dismissed' => true], 200);
    }

    /** Option flag marking the one-time migration as done. */
    private const MIGRATED_OPTION = 'blueworx_banners_migrated';

    /**
     * The banner posts created on first run: the two migrated hardcoded
     * banners plus the Level 0 upgrade upsell.
     *
     * Pure — returns data only, so the shapes can be asserted outside
     * WordPress. Keyed by the marker stored in _bw_migrated_from, which is what
     * makes the migration idempotent.
     *
     * Copy for the two migrated banners is verbatim from the code they replace.
     *
     * @return array<string, array{title: string, meta: array<string, mixed>}>
     */
    public static function seed_definitions(): array
    {
        $blank = [
            '_bw_eyebrow'     => '',
            '_bw_headline'    => '',
            '_bw_hero_text'   => '',
            '_bw_sub_text'    => '',
            '_bw_btn1_label'  => '',
            '_bw_btn1_url'    => '',
            '_bw_btn2_label'  => '',
            '_bw_btn2_url'    => '',
            '_bw_type'        => 'stacked',
            '_bw_theme'       => 'dark',
            '_bw_align'       => 'left',
            '_bw_tone'        => 'notice',
            '_bw_placement'   => 'portal',
            '_bw_position'    => 'bottom-right',
            '_bw_paths'       => [],
            '_bw_roles'       => [],
            '_bw_dismissible' => '1',
            '_bw_start'       => '',
            '_bw_end'         => '',
            '_bw_condition'   => '',
        ];

        // Every real role. The banner this replaces showed to any logged-in
        // user enrolled in the course and not yet complete, so enrolment stays
        // the only real filter and the role list excludes nothing but
        // logged-out visitors. Built from roles() so the two cannot drift.
        $level4_roles = array_values(array_diff(array_keys(self::roles()), [self::LOGGED_OUT]));

        return [
            'level4_banner' => [
                'title' => 'Level 4 status (migrated)',
                'meta'  => array_merge($blank, [
                    '_bw_headline'    => "You're not a Level 4 referee yet",
                    '_bw_hero_text'   => 'Complete the WSO Level 4 – Continental course to earn your certificate and unlock Level 4 referee status.',
                    // Narrow screens show sub_text in place of hero_text, so
                    // this has to be the message itself, not the small print.
                    '_bw_sub_text'    => 'Finish the WSO Level 4 – Continental course to earn your certificate.',
                    '_bw_btn1_label'  => 'Continue the Level 4 course',
                    '_bw_btn1_url'    => BlueWorx_Config::LEVEL_4_COURSE_URL,
                    '_bw_type'        => 'stacked',
                    '_bw_placement'   => 'portal',
                    '_bw_roles'       => $level4_roles,
                    '_bw_dismissible' => '0',
                    '_bw_condition'   => 'level4_incomplete',
                ]),
            ],
            'level0_upsell' => [
                'title' => 'Level 0 upgrade offer',
                'meta'  => array_merge($blank, [
                    '_bw_eyebrow'     => 'WSO Level 1 Accreditation',
                    '_bw_headline'    => 'Ready to referee at national level?',
                    '_bw_hero_text'   => "You've completed Level 0. The Level 1 course is the next step — it qualifies you to referee national tournaments and is open to book now.",
                    '_bw_sub_text'    => 'Level 1 is open to book now.',
                    '_bw_btn1_label'  => 'Start Level 1',
                    '_bw_btn1_url'    => BlueWorx_Config::LEVEL_1_COURSE_URL,
                    '_bw_btn2_label'  => 'See what Level 1 covers',
                    '_bw_btn2_url'    => BlueWorx_Config::LEVEL_1_COURSE_URL,
                    '_bw_type'        => 'stacked',
                    '_bw_placement'   => 'portal',
                    '_bw_roles'       => ['wso_level_0'],
                    '_bw_dismissible' => '1',
                ]),
            ],
        ];
    }

    /**
     * Creates the seeded banner posts once, then retires the two old feature
     * toggles.
     *
     * Idempotent three ways: an option flag short-circuits the whole run, each
     * seed is skipped if a post already carries its _bw_migrated_from marker,
     * and the flag is set even when every seed was skipped.
     *
     * The flag is set only when every seed either already existed or inserted
     * cleanly. A partial failure leaves the flag unset so the next request
     * retries just the seeds that are still missing, and leaves the old feature
     * toggles alone until there is a replacement banner for them.
     */
    public function maybe_migrate(): void
    {
        if (get_option(self::MIGRATED_OPTION) === '1') {
            return;
        }

        $complete = true;

        foreach (self::seed_definitions() as $marker => $seed) {
            $existing = get_posts([
                'post_type'      => self::POST_TYPE,
                'post_status'    => 'any',
                'posts_per_page' => 1,
                'no_found_rows'  => true,
                'fields'         => 'ids',
                'meta_key'       => '_bw_migrated_from',
                'meta_value'     => $marker,
            ]);
            if (!empty($existing)) {
                continue;
            }

            $post_id = wp_insert_post([
                'post_type'   => self::POST_TYPE,
                'post_status' => 'publish',
                'post_title'  => $seed['title'],
            ], true);

            if (is_wp_error($post_id) || !$post_id) {
                $complete = false;
                continue;
            }

            foreach ($seed['meta'] as $key => $value) {
                update_post_meta((int) $post_id, $key, $value);
            }
            update_post_meta((int) $post_id, '_bw_migrated_from', $marker);
        }

        if (!$complete) {
            return;
        }

        // Retire the old Level 4 toggle so the removed code cannot be
        // re-enabled from a stale stored option. level3_banner is deliberately
        // left in place — that shortcode still exists in BlueWorx_Frontend.
        $features = get_option(BlueWorx_Feature_Registry::OPTION, []);
        $features = is_array($features) ? $features : [];
        unset($features['level4_banner']);
        update_option(BlueWorx_Feature_Registry::OPTION, $features);

        update_option(self::MIGRATED_OPTION, '1', false);
    }
}
