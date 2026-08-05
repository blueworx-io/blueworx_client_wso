<?php
/**
 * BlueWorx Banners — markup.
 *
 * Turns a banner record into escaped HTML. Knows nothing about visibility: if
 * render() is called, the caller has already decided the viewer may see it.
 *
 * Every text value goes through esc_html(), every URL through esc_url(), every
 * attribute through esc_attr(). No admin-supplied HTML is ever accepted.
 *
 * @package BlueWorx_Client_WSO
 */

if (!defined('ABSPATH')) {
    exit;
}

final class BlueWorx_Banner_Renderer
{
    /**
     * Renders one banner record.
     *
     * @param array $banner Banner record.
     * @return string Escaped HTML, or '' when the record cannot be rendered.
     */
    public static function render(array $banner): string
    {
        if ($banner === []) {
            return '';
        }
        if (trim((string) ($banner['headline'] ?? '')) === '') {
            return '';
        }

        switch ((string) ($banner['type'] ?? '')) {
            case 'stacked':
                return self::render_stacked($banner);
            case 'split':
                return self::render_split($banner);
            case 'centered':
                return self::render_centered($banner);
            case 'strip':
                return self::render_strip($banner);
            default:
                return '';
        }
    }

    /**
     * Opening tag for a hero banner, carrying the type, theme and alignment
     * modifiers plus the id the dismissal script reads.
     *
     * @param array  $banner Banner record.
     * @param string $type   Type modifier suffix.
     * @return string
     */
    private static function open(array $banner, string $type): string
    {
        $theme = ((string) ($banner['theme'] ?? 'dark')) === 'light' ? 'light' : 'dark';
        // The centred marque is centred by definition; alignment is ignored there.
        $align = ($type === 'centered' || ((string) ($banner['align'] ?? 'left')) === 'center')
            ? 'center'
            : 'left';

        $classes = 'bw-bn bw-bn--' . $type . ' bw-bn--' . $theme . ' bw-bn--' . $align;

        return '<div class="' . esc_attr($classes) . '"'
            . ' data-bw-banner="' . esc_attr((string) (int) ($banner['id'] ?? 0)) . '"'
            . ' role="region">';
    }

    /**
     * Renders one button, or '' when either its label or its URL is missing.
     *
     * A label with no URL would be a control that does nothing, so both are
     * required.
     *
     * @param array  $banner  Banner record.
     * @param int    $n       1 or 2.
     * @param string $variant primary|secondary|link.
     * @return string
     */
    private static function button(array $banner, int $n, string $variant): string
    {
        $label = trim((string) ($banner['btn' . $n . '_label'] ?? ''));
        $url   = trim((string) ($banner['btn' . $n . '_url'] ?? ''));
        if ($label === '' || $url === '') {
            return '';
        }
        $href = esc_url($url);
        if ($href === '') {
            return '';
        }

        return '<a class="bw-bn__btn bw-bn__btn--' . esc_attr($variant) . '" href="' . $href . '">'
            . esc_html($label) . '</a>';
    }

    /**
     * Both buttons wrapped in their row, or '' when neither renders.
     *
     * @param array $banner Banner record.
     * @return string
     */
    private static function buttons(array $banner): string
    {
        $one = self::button($banner, 1, 'primary');
        $two = self::button($banner, 2, 'secondary');
        if ($one === '' && $two === '') {
            return '';
        }

        return '<div class="bw-bn__actions">' . $one . $two . '</div>';
    }

    /**
     * The eyebrow element, or '' when blank.
     *
     * @param array $banner Banner record.
     * @return string
     */
    private static function eyebrow(array $banner): string
    {
        $text = trim((string) ($banner['eyebrow'] ?? ''));

        return $text === '' ? '' : '<p class="bw-bn__eyebrow">' . esc_html($text) . '</p>';
    }

    /**
     * The dismiss control, or '' when the banner is not dismissible.
     *
     * @param array $banner Banner record.
     * @return string
     */
    private static function dismiss(array $banner): string
    {
        if (empty($banner['dismissible'])) {
            return '';
        }

        return '<button type="button" class="bw-bn__dismiss" aria-label="'
            . esc_attr__('Dismiss this banner', 'blueworx-client-wso') . '">&times;</button>';
    }

    /**
     * Direction A — eyebrow, display headline, hero text, buttons.
     *
     * @param array $banner Banner record.
     * @return string
     */
    private static function render_stacked(array $banner): string
    {
        $hero = trim((string) ($banner['hero_text'] ?? ''));
        $sub  = trim((string) ($banner['sub_text'] ?? ''));

        return self::open($banner, 'stacked')
            . '<div class="bw-bn__tint" aria-hidden="true"></div>'
            . self::dismiss($banner)
            . '<div class="bw-bn__inner">'
            . self::eyebrow($banner)
            . '<h2 class="bw-bn__headline">' . esc_html((string) $banner['headline']) . '</h2>'
            . ($hero !== '' ? '<p class="bw-bn__hero-text">' . esc_html($hero) . '</p>' : '')
            . ($sub !== '' ? '<p class="bw-bn__sub-text">' . esc_html($sub) . '</p>' : '')
            . self::buttons($banner)
            . '</div>'
            . '</div>';
    }

    /** Direction B — implemented in Task 7. */
    private static function render_split(array $banner): string
    {
        return '';
    }

    /** Direction C — implemented in Task 7. */
    private static function render_centered(array $banner): string
    {
        return '';
    }

    /** Announcement strip — implemented in Task 7. */
    private static function render_strip(array $banner): string
    {
        return '';
    }
}
