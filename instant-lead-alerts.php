<?php
/**
 * Plugin Name: Instant Lead Alerts
 * Description: Sends form submissions to Instant Lead Alerts API for SMS notifications
 * Version: 1.1.0
 * Author: Air Wing Web Design & SEO
 * Text Domain: instant-lead-alerts
 * License: GPLv2 or later
 * License URI: https://www.gnu.org/licenses/gpl-2.0.html
 */

if (!defined('ABSPATH')) {
    exit;
}

/*
|--------------------------------------------------------------------------
| Plugin Update Checker
|--------------------------------------------------------------------------
*/

require_once __DIR__ . '/plugin-update-checker/plugin-update-checker.php';

use YahnisElsts\PluginUpdateChecker\v5\PucFactory;

$updateChecker = PucFactory::buildUpdateChecker(
    'https://github.com/AirWingWebDesignSEO/instant-lead-alerts-wp/',
    __FILE__,
    'instant-lead-alerts-wp'
);
$updateChecker->setBranch('main');
$updateChecker->getVcsApi()->enableReleaseAssets('/^instant-lead-alerts-wp.*\\.zip$/');

define('ILA_PLUGIN_FILE', __FILE__);
define('ILA_PLUGIN_DIR', plugin_dir_path(__FILE__));
define('ILA_PLUGIN_VERSION', '1.1.0');

require_once ILA_PLUGIN_DIR . 'includes/class-instant-lead-alerts-plugin.php';

function ila_bootstrap_plugin() {
    $plugin = new Instant_Lead_Alerts_Plugin();
    $plugin->init();
}

add_action('plugins_loaded', 'ila_bootstrap_plugin');
