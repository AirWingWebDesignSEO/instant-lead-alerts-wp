<?php

if (!defined('ABSPATH')) {
    exit;
}

class ILA_FluentForms_Integration {
    /**
     * @var ILA_API_Client
     */
    private $api_client;

    /**
     * @var ILA_Logger
     */
    private $logger;
    /**
     * @var ILA_Settings
     */
    private $settings;

    public function __construct($api_client, $logger, $settings) {
        $this->api_client = $api_client;
        $this->logger = $logger;
        $this->settings = $settings;
    }

    public function register_hooks() {
        // Prefer namespaced hook; fall back for older Fluent. Guard against double-fire
        // when both actions run on the same submission.
        add_action('fluentform/submission_inserted', array($this, 'handle_submission'), 10, 3);
        add_action('fluentform_submission_inserted', array($this, 'handle_submission'), 10, 3);
    }

    /**
     * @var array<int,bool>
     */
    private $handled_entries = array();

    public function handle_submission($entry_id, $form_data, $form) {
        $submission_id = absint($entry_id);
        if ($submission_id && isset($this->handled_entries[$submission_id])) {
            return;
        }
        if ($submission_id) {
            $this->handled_entries[$submission_id] = true;
        }

        $form_name = $this->extract_form_name($form);
        $form_id = $this->extract_form_id($form);
        $fields = $this->sanitize_recursive($form_data, '');
        $fields = $this->maybe_strip_technical_fields($fields);

        $payload = $this->normalize_payload($submission_id, $form_id, $form_name, $fields);
        $result = $this->api_client->sendLead($payload);
        ILA_Form_Signals::clear_stash();

        if (empty($result['success'])) {
            $this->logger->error(
                'API rejected lead payload',
                array(
                    'submission_id' => $submission_id,
                    'form_name' => $form_name,
                    'result' => $result,
                )
            );
        }
    }

    private function normalize_payload($submission_id, $form_id, $form_name, $fields) {
        $signals = ILA_Form_Signals::extract_signals($fields);
        $fields = ILA_Form_Signals::strip_signal_fields($fields);

        return array(
            'source' => 'wordpress',
            'connector' => 'wordpress',
            'form_plugin' => 'fluentforms',
            'plugin_version' => ILA_PLUGIN_VERSION,
            'form_name' => $form_name,
            'form_id' => $form_id,
            'submission_id' => $submission_id,
            'submitted_at' => gmdate('c'),
            'site_url' => esc_url_raw(home_url('/')),
            'page_url' => $this->extract_page_url(),
            'visitor_ip' => $this->extract_visitor_ip(),
            'user_agent' => isset($_SERVER['HTTP_USER_AGENT'])
                ? sanitize_text_field(wp_unslash($_SERVER['HTTP_USER_AGENT']))
                : '',
            'honeypot_filled' => $signals['honeypot_filled'],
            'page_loaded_at' => $signals['page_loaded_at'],
            'submit_latency_ms' => $signals['submit_latency_ms'],
            'form_signals_captured' => $signals['form_signals_captured'],
            'hints' => $this->build_hints($fields),
            'fields' => $fields,
        );
    }

    private function extract_visitor_ip() {
        $candidates = array('HTTP_CF_CONNECTING_IP', 'HTTP_X_FORWARDED_FOR', 'REMOTE_ADDR');
        foreach ($candidates as $key) {
            if (empty($_SERVER[$key])) {
                continue;
            }
            $raw = sanitize_text_field(wp_unslash($_SERVER[$key]));
            $first = trim(explode(',', $raw)[0]);
            if ($first !== '') {
                return $first;
            }
        }
        return '';
    }

    private function sanitize_recursive($value, $path) {
        if (is_array($value)) {
            $output = array();
            foreach ($value as $key => $child) {
                $safe_key = is_string($key) ? $this->sanitize_array_key($key) : $key;
                $child_path = $path === '' ? (string) $safe_key : $path . '.' . (string) $safe_key;
                $output[$safe_key] = $this->sanitize_recursive($child, $child_path);
            }
            return $output;
        }

        if (is_object($value)) {
            return $this->sanitize_recursive((array) $value, $path);
        }

        if (is_bool($value) || is_int($value) || is_float($value)) {
            return $value;
        }

        if (null === $value) {
            return null;
        }

        return sanitize_text_field((string) $value);
    }

    private function sanitize_array_key($key) {
        $clean = wp_strip_all_tags((string) $key);
        $clean = trim($clean);
        $clean = preg_replace('/[\x00-\x1F\x7F]/u', '', $clean);
        return $clean === '' ? 'field' : $clean;
    }

    private function extract_form_name($form) {
        if (is_array($form) && !empty($form['title'])) {
            return sanitize_text_field($form['title']);
        }

        if (is_object($form) && !empty($form->title)) {
            return sanitize_text_field($form->title);
        }

        return 'Unknown Form';
    }

    private function extract_form_id($form) {
        if (is_array($form) && !empty($form['id'])) {
            return absint($form['id']);
        }

        if (is_object($form) && !empty($form->id)) {
            return absint($form->id);
        }

        return 0;
    }

    private function extract_page_url() {
        $referer = wp_get_referer();
        return $referer ? esc_url_raw($referer) : '';
    }

    private function maybe_strip_technical_fields($fields) {
        if ($this->settings->include_technical_fields()) {
            return $fields;
        }

        return $this->strip_technical_fields_recursive($fields, '');
    }

    private function strip_technical_fields_recursive($value, $path) {
        if (!is_array($value)) {
            return $value;
        }

        $output = array();
        foreach ($value as $key => $child) {
            $key_string = (string) $key;
            $next_path = $path === '' ? $key_string : $path . '.' . $key_string;
            if ($this->is_technical_key($next_path)) {
                continue;
            }

            $output[$key] = $this->strip_technical_fields_recursive($child, $next_path);
        }

        return $output;
    }

    private function is_technical_key($path) {
        $needle = strtolower($path);

        return (bool) preg_match('/g[-_]?recaptcha|captcha|nonce|^_wp|_fluentform|__fluent_form|utm_|fbclid/i', $needle);
    }

    private function build_hints($fields) {
        $flat = $this->flatten_fields($fields);
        $name_hint = $this->find_hint_value($flat, array('name', 'full_name', 'first_name', 'last_name', 'contact_name'));
        $phone_hint = $this->find_hint_value($flat, array('phone', 'mobile', 'telephone', 'tel'));
        $message_hint = $this->find_hint_value($flat, array('message', 'comments', 'details', 'note', 'notes'));

        return array_filter(
            array(
                'name_hint' => $name_hint,
                'phone_hint' => $phone_hint,
                'message_hint' => $message_hint,
            ),
            function($value) {
                return $value !== null && $value !== '';
            }
        );
    }

    private function flatten_fields($value, $path = '', &$result = array()) {
        if (is_array($value)) {
            foreach ($value as $key => $child) {
                $next_path = $path === '' ? (string) $key : $path . '.' . (string) $key;
                $this->flatten_fields($child, $next_path, $result);
            }
            return $result;
        }

        $result[$path] = $value;
        return $result;
    }

    private function find_hint_value($flat, $aliases) {
        foreach ($flat as $path => $value) {
            if (!is_string($value) || trim($value) === '') {
                continue;
            }

            $normalized = strtolower(preg_replace('/[^a-z0-9]/', '', (string) $path));
            foreach ($aliases as $alias) {
                $alias_normalized = strtolower(preg_replace('/[^a-z0-9]/', '', $alias));
                if ($alias_normalized && strpos($normalized, $alias_normalized) !== false) {
                    return sanitize_text_field($value);
                }
            }
        }

        return null;
    }
}
