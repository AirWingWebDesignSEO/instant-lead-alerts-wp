<?php

if (!defined('ABSPATH')) {
    exit;
}

class ILA_Settings {
    const OPTION_KEY = 'ila_settings';

    public function init() {
        add_action('admin_menu', array($this, 'register_settings_page'));
        add_action('admin_init', array($this, 'register_settings'));
    }

    public function register_settings_page() {
        add_options_page(
            esc_html__('Instant Lead Alerts', 'instant-lead-alerts'),
            esc_html__('Instant Lead Alerts', 'instant-lead-alerts'),
            'manage_options',
            'instant-lead-alerts',
            array($this, 'render_settings_page')
        );
    }

    public function register_settings() {
        register_setting(
            'ila_settings_group',
            self::OPTION_KEY,
            array($this, 'sanitize_settings')
        );

        add_settings_section(
            'ila_main_section',
            esc_html__('API Settings', 'instant-lead-alerts'),
            '__return_false',
            'instant-lead-alerts'
        );

        add_settings_field(
            'api_url',
            esc_html__('API URL', 'instant-lead-alerts'),
            array($this, 'render_api_url_field'),
            'instant-lead-alerts',
            'ila_main_section'
        );

        add_settings_field(
            'api_key',
            esc_html__('API Key', 'instant-lead-alerts'),
            array($this, 'render_api_key_field'),
            'instant-lead-alerts',
            'ila_main_section'
        );

        add_settings_field(
            'enable_logging',
            esc_html__('Enable logging', 'instant-lead-alerts'),
            array($this, 'render_enable_logging_field'),
            'instant-lead-alerts',
            'ila_main_section'
        );

        add_settings_field(
            'include_technical_fields',
            esc_html__('Include technical fields', 'instant-lead-alerts'),
            array($this, 'render_include_technical_fields_field'),
            'instant-lead-alerts',
            'ila_main_section'
        );
    }

    public function sanitize_settings($input) {
        $input = is_array($input) ? $input : array();

        $sanitized = array();
        $sanitized['api_key'] = isset($input['api_key']) ? sanitize_text_field($input['api_key']) : '';
        $sanitized['enable_logging'] = !empty($input['enable_logging']) ? 1 : 0;
        $sanitized['include_technical_fields'] = !empty($input['include_technical_fields']) ? 1 : 0;

        $default_url = $this->get_default_api_url();
        $provided_url = isset($input['api_url']) ? esc_url_raw($input['api_url']) : $default_url;
        $sanitized['api_url'] = $this->is_valid_url($provided_url) ? $provided_url : $default_url;

        return $sanitized;
    }

    public function render_settings_page() {
        if (!current_user_can('manage_options')) {
            return;
        }
        ?>
        <div class="wrap">
            <h1><?php echo esc_html__('Instant Lead Alerts', 'instant-lead-alerts'); ?></h1>
            <form method="post" action="options.php">
                <?php
                settings_fields('ila_settings_group');
                do_settings_sections('instant-lead-alerts');
                submit_button();
                ?>
            </form>
        </div>
        <?php
    }

    public function render_api_url_field() {
        $settings = $this->get_settings();
        ?>
        <input
            type="url"
            class="regular-text"
            name="<?php echo esc_attr(self::OPTION_KEY); ?>[api_url]"
            value="<?php echo esc_attr($settings['api_url']); ?>"
            placeholder="https://api.instantleadalerts.com/leads"
        />
        <?php
    }

    public function render_api_key_field() {
        $settings = $this->get_settings();
        ?>
        <input
            type="text"
            class="regular-text"
            name="<?php echo esc_attr(self::OPTION_KEY); ?>[api_key]"
            value="<?php echo esc_attr($settings['api_key']); ?>"
        />
        <?php
    }

    public function render_enable_logging_field() {
        $settings = $this->get_settings();
        ?>
        <label>
            <input
                type="checkbox"
                name="<?php echo esc_attr(self::OPTION_KEY); ?>[enable_logging]"
                value="1"
                <?php checked(!empty($settings['enable_logging']), true); ?>
            />
            <?php echo esc_html__('Log payloads, API responses, and errors', 'instant-lead-alerts'); ?>
        </label>
        <?php
    }

    public function render_include_technical_fields_field() {
        $settings = $this->get_settings();
        ?>
        <label>
            <input
                type="checkbox"
                name="<?php echo esc_attr(self::OPTION_KEY); ?>[include_technical_fields]"
                value="1"
                <?php checked(!empty($settings['include_technical_fields']), true); ?>
            />
            <?php echo esc_html__('Include CAPTCHA, nonce, and other technical fields in payload', 'instant-lead-alerts'); ?>
        </label>
        <?php
    }

    public function get_settings() {
        $stored = get_option(self::OPTION_KEY, array());

        return wp_parse_args(
            is_array($stored) ? $stored : array(),
            array(
                'api_url' => $this->get_default_api_url(),
                'api_key' => '',
                'enable_logging' => 0,
                'include_technical_fields' => 0,
            )
        );
    }

    public function get_api_url() {
        $settings = $this->get_settings();
        return $settings['api_url'];
    }

    public function get_api_key() {
        $settings = $this->get_settings();
        return $settings['api_key'];
    }

    public function is_logging_enabled() {
        $settings = $this->get_settings();
        return !empty($settings['enable_logging']);
    }

    public function include_technical_fields() {
        $settings = $this->get_settings();
        return !empty($settings['include_technical_fields']);
    }

    private function get_default_api_url() {
        return 'https://api.instantleadalerts.com/leads';
    }

    private function is_valid_url($url) {
        if (empty($url)) {
            return false;
        }

        $validated = filter_var($url, FILTER_VALIDATE_URL);
        if (!$validated) {
            return false;
        }

        $scheme = wp_parse_url($validated, PHP_URL_SCHEME);
        return in_array($scheme, array('http', 'https'), true);
    }
}
