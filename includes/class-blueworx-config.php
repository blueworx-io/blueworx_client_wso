<?php

if (!defined('ABSPATH')) {
    exit;
}

/**
 * Centralised site-specific configuration shared across BlueWorx Labs
 * modules. Values are copied verbatim from the original WSO code snippets
 * and MUST match the live site exactly.
 */
final class BlueWorx_Config
{
    public const HOST = 'https://worldsquashofficiating.com';
    public const PORTAL_URL = 'https://worldsquashofficiating.com/portal/';
    public const CUSTOMER_DASHBOARD_URL = 'https://worldsquashofficiating.com/customer-dashboard/';
    public const REFEREE_PROFILE_URL = 'https://worldsquashofficiating.com/portal/referee-profile/';
    public const REGISTER_SUCCESS_URL = 'https://worldsquashofficiating.com/customer-dashboard/register-success/';
    public const PORTAL_LOGIN_PATH = '/portal-login/';
    public const CUSTOMER_DASHBOARD_PATH = '/customer-dashboard/';

    public const PSA_OAUTH_BASE = 'https://account.psasquashtour.com/oauth/authorize';
    public const PSA_OAUTH_CLIENT_ID = 'M04EkdsDkt0IziiG9B7qRcULR-gev1HkTQAob3ggLY8';

    public const SSO_BUTTON_SELECTOR = '.mo_oauth_login_button_text_widget';

    /** Custom capability gating the reporting CSV exports. */
    public const EXPORT_CAP = 'export_wso_reports';

    /** LearnDash course id for WSO Level 4 – Continental. */
    public const LEVEL_4_COURSE_ID = 3468;

    /** Public URL of the Level 4 course (for the portal banner CTA). */
    public const LEVEL_4_COURSE_URL = 'https://worldsquashofficiating.com/courses/wso-level-4-continental/';

    /** Public URL of the Level 1 course (for the Level 0 upgrade banner CTA). */
    public const LEVEL_1_COURSE_URL = 'https://worldsquashofficiating.com/courses/wso-level-1-national/';

    /** Request path of the SureDash portal home. */
    public const PORTAL_PATH = '/portal/';
}
