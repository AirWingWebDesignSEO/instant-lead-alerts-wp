<?php

if (!defined('ABSPATH')) {
    exit;
}

class ILA_Logger {
    /**
     * @var ILA_Settings
     */
    private $settings;

    public function __construct($settings) {
        $this->settings = $settings;
    }

    public function info($message, $context = array()) {
        $this->write_log('INFO', $message, $context);
    }

    public function error($message, $context = array()) {
        $this->write_log('ERROR', $message, $context);
    }

    private function write_log($level, $message, $context = array()) {
        if (!$this->settings->is_logging_enabled()) {
            return;
        }

        $log_line = sprintf(
            '[Instant Lead Alerts] [%s] %s %s',
            sanitize_text_field($level),
            sanitize_text_field($message),
            wp_json_encode($context)
        );

        error_log($log_line);
    }
}
