<?php
/**
 * Plugin Name: Instant Lead Alerts
 * Description: Sends form submissions to Instant Lead Alerts API for SMS notifications
 * Version: 1.0.0
 * Author: Instant Lead Alerts
 * Text Domain: instant-lead-alerts
 */

if (!defined('ABSPATH')) {
    exit;
}

define('ILA_PLUGIN_FILE', __FILE__);
define('ILA_PLUGIN_DIR', plugin_dir_path(__FILE__));
define('ILA_PLUGIN_VERSION', '1.0.0');

require_once ILA_PLUGIN_DIR . 'includes/class-instant-lead-alerts-plugin.php';

function ila_bootstrap_plugin() {
    $plugin = new Instant_Lead_Alerts_Plugin();
    $plugin->init();
}

add_action('plugins_loaded', 'ila_bootstrap_plugin');
