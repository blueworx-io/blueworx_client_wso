<?php
/**
 * Plugin Name: Blueworx - WSO Enhancements
 * Description: Custom BlueWorx WordPress functions, including DataTalks user registration sync.
 * Version: 1.0.10
 * Author: BlueWorx
 * License: GPLv2 or later
 * License URI: https://www.gnu.org/licenses/gpl-2.0.html
 */

if (!defined('ABSPATH')) {
    exit;
}

require_once __DIR__ . '/includes/class-blueworx-datatalks-sync.php';
require_once __DIR__ . '/includes/class-blueworx-wso-enhancements.php';

new BlueWorx_DataTalks_Sync();
new BlueWorx_WSO_Enhancements();
