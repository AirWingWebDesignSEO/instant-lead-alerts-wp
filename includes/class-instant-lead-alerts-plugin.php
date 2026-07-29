<?php

if (!defined('ABSPATH')) {
    exit;
}

require_once ILA_PLUGIN_DIR . 'includes/class-ila-settings.php';
require_once ILA_PLUGIN_DIR . 'includes/class-ila-logger.php';
require_once ILA_PLUGIN_DIR . 'includes/class-ila-api-client.php';
require_once ILA_PLUGIN_DIR . 'includes/class-ila-form-signals.php';
require_once ILA_PLUGIN_DIR . 'integrations/class-ila-fluentforms.php';
require_once ILA_PLUGIN_DIR . 'integrations/class-ila-cf7.php';

class Instant_Lead_Alerts_Plugin {
    public function init() {
        $settings = new ILA_Settings();
        $settings->init();

        $logger = new ILA_Logger($settings);
        $api_client = new ILA_API_Client($settings, $logger);

        $signals = new ILA_Form_Signals();
        $signals->register_hooks();

        $fluentforms_integration = new ILA_FluentForms_Integration($api_client, $logger, $settings);
        $fluentforms_integration->register_hooks();

        $cf7_integration = new ILA_CF7_Integration($api_client, $logger, $settings);
        $cf7_integration->register_hooks();
    }
}
