<?php
/**
 * BlueWorx Reporting — continent/region export scaffold.
 *
 * Ports WSO snippet 56 (continent reporting endpoint).
 * Phase 4.1: export capability registration + region map + pure resolver.
 * Export endpoints are wired in 4.3/4.4 — not yet.
 *
 * @package BlueWorx_Client_WSO
 */

if (!defined('ABSPATH')) {
    exit;
}

final class BlueWorx_Reporting
{
    use BlueWorx_Csv_Export, BlueWorx_Acf_Reader;

    /**
     * Region/country map — verbatim from WSO snippet 56.
     * Keys, labels, spellings, and ordering are preserved byte-for-byte,
     * including quirks such as 'Nederlands', 'Panam_North', 'Panam_CS',
     * and comma-containing country names.
     */
    private const REGIONS = [
        'africa' => [
            'label'     => 'Africa',
            'countries' => [
                'Botswana', 'DR Congo', 'Egypt', 'Gambia', 'Kenya', 'Libya',
                'Malawi', 'Mauritius', 'Namibia', 'Nigeria', 'Seychelles',
                'Sierra Leone', 'Uganda', 'Zimbabwe',
            ],
        ],
        'asia' => [
            'label'     => 'Asia',
            'countries' => [
                'Bahrain', 'Bangladesh', 'China', 'Chinese Taipei', 'Hong Kong',
                'India', 'Indonesia', 'Iran, Islamic Republic of', 'Iraq', 'Japan',
                'Jordan', 'South Korea', 'Kuwait', 'Nepal', 'Macao', 'Malaysia',
                'Pakistan', 'Philippines', 'Qatar', 'Saudi Arabia', 'Singapore',
                'Sri Lanka', 'United Arab Emirates', 'Thailand',
            ],
        ],
        'europe' => [
            'label'     => 'Europe',
            'countries' => [
                'Armenia', 'Austria', 'Belarus', 'Belgium', 'Bulgaria', 'Croatia',
                'Cyprus', 'Czech Republic', 'Denmark', 'Estonia', 'Finland', 'France',
                'Germany', 'Gibraltar', 'Greece', 'Guernsey', 'Hungary', 'Iceland',
                'Ireland', 'Isle of Man', 'Israel', 'Italy', 'Jersey', 'Latvia',
                'Liechtenstein', 'Lithuania', 'Luxembourg', 'Malta', 'Monaco',
                'Nederlands', 'Norway', 'Poland', 'Portugal', 'Romania', 'Russia',
                'Scotland', 'Serbia', 'Slovakia', 'Slovenia', 'Spain', 'Sweden',
                'Switzerland', 'Turkey', 'Ukraine', 'Wales',
            ],
        ],
        'oceania' => [
            'label'     => 'Oceania',
            'countries' => [
                'Australia', 'Cook Islands', 'Fiji', 'New Caledonia', 'New Zealand',
                'Norfolk Island', 'Papua New Guinea', 'Samoa', 'French Polynesia',
            ],
        ],
        'panam_north' => [
            'label'     => 'Panam_North',
            'countries' => [ 'Canada', 'Mexico', 'United States' ],
        ],
        'panam_cs' => [
            'label'     => 'Panam_CS',
            'countries' => [
                'Argentina', 'Barbados', 'Bermuda', 'Bolivia', 'Brazil',
                'Virgin Islands, British', 'Cayman Islands', 'Chile', 'Colombia',
                'Costa Rica', 'Ecuador', 'El Salvador', 'Guatemala', 'Guyana',
                'Jamaica', 'Peru', 'St Lucia', 'St Vincent & the Grenadines',
                'Trinidad & Tobago',
            ],
        ],
    ];

    public function __construct(bool $test_mode = false)
    {
        if ($test_mode) {
            return;
        }

        add_action('admin_init', [$this, 'ensure_export_cap']);
    }

    // -------------------------------------------------------------------------
    // Capability registration
    // -------------------------------------------------------------------------

    /**
     * Activation hook — adds export_wso_reports cap to administrator and author.
     * Safe to call repeatedly; get_role() + add_cap() are both idempotent.
     */
    public static function activate(): void
    {
        foreach (['administrator', 'author'] as $role_name) {
            $role = get_role($role_name);
            if (!$role) {
                continue;
            }
            $role->add_cap(BlueWorx_Config::EXPORT_CAP);
        }
    }

    /**
     * admin_init safety net — adds the cap if missing, so existing installs
     * get it without requiring reactivation. Kept cheap: one get_role() per role.
     */
    public function ensure_export_cap(): void
    {
        foreach (['administrator', 'author'] as $role_name) {
            $role = get_role($role_name);
            if ($role && !$role->has_cap(BlueWorx_Config::EXPORT_CAP)) {
                $role->add_cap(BlueWorx_Config::EXPORT_CAP);
            }
        }
    }

    // -------------------------------------------------------------------------
    // Pure resolver (no WP calls — unit-testable)
    // -------------------------------------------------------------------------

    /**
     * Return the region key for a given country string, or '' if not found.
     * Matching is strict / case-sensitive, mirroring the original snippet's
     * in_array( $country, $region['countries'], true ) semantics.
     *
     * @param string $country Country name as stored in the database.
     * @return string Region key (e.g. 'europe'), or '' when not matched.
     */
    private function region_for_country(string $country): string
    {
        if ($country === '') {
            return '';
        }

        foreach (self::REGIONS as $region_key => $region) {
            if (in_array($country, $region['countries'], true)) {
                return $region_key;
            }
        }

        return '';
    }
}
