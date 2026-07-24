<?php
/**
 * BlueWorx Report Scope — the single answer to "what may this viewer see".
 *
 * Resolves the current user into a row-level scope used by the User Database
 * page and by the reporting export endpoints. Centralised deliberately: the
 * same rule would otherwise be restated at six call sites and drift apart,
 * and a divergent call site is a data leak rather than a cosmetic bug.
 *
 * Tiers:
 *   manage_options            -> unrestricted (every row, every report)
 *   EXPORT_CAP without admin  -> pinned to their own ACF country and its region
 *   anyone else               -> no access
 *
 * @package BlueWorx_Client_WSO
 */

if (!defined('ABSPATH')) {
    exit;
}

final class BlueWorx_Report_Scope
{
    use BlueWorx_Acf_Reader;

    /**
     * Region/country map — verbatim from WSO snippet 56, moved here from
     * BlueWorx_Reporting so the User Database and the reporting endpoints
     * share one copy. Keys, labels, spellings and ordering are preserved
     * byte-for-byte, including quirks such as 'Nederlands', 'Panam_North',
     * 'Panam_CS', and comma-containing country names.
     */
    public const REGIONS = [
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

    /** @var bool True when the viewer may open the User Database at all. */
    public $can_view = false;

    /** @var bool True for administrators; no row filtering is applied. */
    public $is_unrestricted = false;

    /** @var string Country the viewer is pinned to; '' when unrestricted or unset. */
    public $country = '';

    /** @var string Region key for $country; '' when unrestricted, unset or unmapped. */
    public $region = '';

    /**
     * Resolve the scope for the current WordPress user.
     *
     * The ACF country is only read for the restricted tier — administrators
     * never need it, and skipping the read keeps the common path to two
     * capability checks.
     */
    public function __construct()
    {
        $is_admin = current_user_can('manage_options');
        $has_cap  = current_user_can(BlueWorx_Config::EXPORT_CAP);

        $country = '';
        if (!$is_admin && $has_cap) {
            $country = $this->acf_user_value(get_current_user_id(), 'country');
        }

        $state = self::resolve($is_admin, $has_cap, $country);

        $this->can_view        = $state['can_view'];
        $this->is_unrestricted = $state['is_unrestricted'];
        $this->country         = $state['country'];
        $this->region          = $state['region'];
    }

    /**
     * Pure scope decision — no WordPress calls, unit-testable outside WP.
     *
     * @param bool   $is_admin       Viewer holds manage_options.
     * @param bool   $has_export_cap Viewer holds BlueWorx_Config::EXPORT_CAP.
     * @param string $country        Viewer's ACF country ('' when unset).
     * @return array{can_view: bool, is_unrestricted: bool, country: string, region: string}
     */
    public static function resolve(bool $is_admin, bool $has_export_cap, string $country): array
    {
        if ($is_admin) {
            return [
                'can_view'        => true,
                'is_unrestricted' => true,
                'country'         => '',
                'region'          => '',
            ];
        }

        if (!$has_export_cap) {
            return [
                'can_view'        => false,
                'is_unrestricted' => false,
                'country'         => '',
                'region'          => '',
            ];
        }

        return [
            'can_view'        => true,
            'is_unrestricted' => false,
            'country'         => $country,
            'region'          => self::region_for_country($country),
        ];
    }

    /**
     * Return the region key for a country, or '' when unmatched.
     *
     * Matching is strict and case-sensitive, preserving snippet 56's
     * in_array( $country, $region['countries'], true ) semantics. This is why
     * 'USA' does not match 'United States'; see the rollout risk in the spec.
     *
     * @param string $country Country name as stored in user meta.
     * @return string Region key (e.g. 'europe'), or '' when not matched.
     */
    public static function region_for_country(string $country): string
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

    /**
     * Human-readable label for a region key, or '' when the key is unknown.
     *
     * @param string $region_key Region key.
     * @return string
     */
    public static function region_label(string $region_key): string
    {
        return (string) (self::REGIONS[$region_key]['label'] ?? '');
    }

    /**
     * A tidied, human-facing label for a region — used in the UI (report
     * buttons and pickers) only. The stored REGIONS labels are kept verbatim
     * from the legacy snippet because they also seed the export filenames;
     * this method presents the two underscored keys nicely without disturbing
     * those filenames. Unknown keys and the already-clean labels pass through.
     *
     * @param string $region_key Region key.
     * @return string
     */
    public static function region_display_label(string $region_key): string
    {
        $overrides = [
            'panam_north' => 'Pan-Am North',
            'panam_cs'    => 'Pan-Am Central & South',
        ];

        return $overrides[$region_key] ?? self::region_label($region_key);
    }

    /**
     * Country list for a region key, or [] when the key is unknown.
     *
     * @param string $region_key Region key.
     * @return array<int, string>
     */
    public static function region_countries(string $region_key): array
    {
        return (array) (self::REGIONS[$region_key]['countries'] ?? []);
    }
}
