<?php

if (!defined('ABSPATH')) {
    exit;
}

class ILA_CF7_Integration {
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
        add_action('wpcf7_mail_sent', array($this, 'handle_submission'), 10, 1);
    }

    /**
     * @param WPCF7_ContactForm $contact_form
     */
    public function handle_submission($contact_form) {
        if (!class_exists('WPCF7_Submission')) {
            return;
        }

        $submission = WPCF7_Submission::get_instance();
        if (!$submission) {
            return;
        }

        $posted = $submission->get_posted_data();
        if (!is_array($posted)) {
            $posted = array();
        }

        $fields = $this->sanitize_recursive($posted, '');
        $honeypot_value = '';
        if (isset($fields['ila_hp'])) {
            $honeypot_value = is_string($fields['ila_hp']) ? $fields['ila_hp'] : '';
            unset($fields['ila_hp']);
        }

        $page_loaded_at = null;
        $submit_latency_ms = null;
        if (isset($fields['ila_loaded_at'])) {
            $page_loaded_at = is_string($fields['ila_loaded_at']) ? $fields['ila_loaded_at'] : null;
            unset($fields['ila_loaded_at']);
            if ($page_loaded_at) {
                $loaded_ms = strtotime($page_loaded_at);
                if ($loaded_ms) {
                    $submit_latency_ms = max(0, (time() - $loaded_ms) * 1000);
                }
            }
        }

        $form_id = method_exists($contact_form, 'id') ? absint($contact_form->id()) : 0;
        $form_name = method_exists($contact_form, 'title')
            ? sanitize_text_field($contact_form->title())
            : 'Contact Form 7';

        $payload = array(
            'source' => 'wordpress',
            'connector' => 'wordpress',
            'form_plugin' => 'contact_form_7',
            'plugin_version' => ILA_PLUGIN_VERSION,
            'form_name' => $form_name,
            'form_id' => $form_id,
            'submission_id' => 0,
            'submitted_at' => gmdate('c'),
            'site_url' => esc_url_raw(home_url('/')),
            'page_url' => $this->extract_page_url(),
            'visitor_ip' => $this->extract_visitor_ip(),
            'user_agent' => isset($_SERVER['HTTP_USER_AGENT'])
                ? sanitize_text_field(wp_unslash($_SERVER['HTTP_USER_AGENT']))
                : '',
            'honeypot_filled' => $honeypot_value !== '',
            'page_loaded_at' => $page_loaded_at,
            'submit_latency_ms' => $submit_latency_ms,
            'hints' => $this->build_hints($fields),
            'fields' => $fields,
        );

        $result = $this->api_client->sendLead($payload);
        if (empty($result['success'])) {
            $this->logger->error(
                'API rejected CF7 lead payload',
                array(
                    'form_name' => $form_name,
                    'result' => $result,
                )
            );
        }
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

    private function extract_page_url() {
        $referer = wp_get_referer();
        return $referer ? esc_url_raw($referer) : '';
    }

    private function sanitize_recursive($value, $path) {
        if (is_array($value)) {
            $output = array();
            foreach ($value as $key => $child) {
                $safe_key = is_string($key) ? sanitize_text_field($key) : $key;
                $output[$safe_key] = $this->sanitize_recursive($child, '');
            }
            return $output;
        }

        if (is_bool($value) || is_int($value) || is_float($value)) {
            return $value;
        }

        if (null === $value) {
            return null;
        }

        return sanitize_text_field((string) $value);
    }

    private function build_hints($fields) {
        $flat = array();
        $this->flatten_fields($fields, '', $flat);
        return array_filter(
            array(
                'name_hint' => $this->find_hint_value($flat, array('name', 'your-name', 'full_name')),
                'phone_hint' => $this->find_hint_value($flat, array('phone', 'tel', 'your-phone')),
                'message_hint' => $this->find_hint_value($flat, array('message', 'your-message', 'comments')),
            )
        );
    }

    private function flatten_fields($value, $path, &$result) {
        if (is_array($value)) {
            foreach ($value as $key => $child) {
                $next = $path === '' ? (string) $key : $path . '.' . (string) $key;
                $this->flatten_fields($child, $next, $result);
            }
            return;
        }
        $result[$path] = $value;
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
