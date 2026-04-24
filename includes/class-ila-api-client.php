<?php

if (!defined('ABSPATH')) {
    exit;
}

class ILA_API_Client {
    /**
     * @var ILA_Settings
     */
    private $settings;

    /**
     * @var ILA_Logger
     */
    private $logger;

    public function __construct($settings, $logger) {
        $this->settings = $settings;
        $this->logger = $logger;
    }

    public function sendLead($data) {
        $api_url = $this->settings->get_api_url();
        $api_key = $this->settings->get_api_key();

        if (!$this->is_valid_api_url($api_url)) {
            $this->logger->error('API URL is invalid', array('api_url' => $api_url));
            return array('success' => false, 'error' => 'invalid_api_url');
        }

        if (empty($api_key)) {
            $this->logger->error('API key is missing');
            return array('success' => false, 'error' => 'missing_api_key');
        }

        $body = wp_json_encode($data);
        if (false === $body) {
            $this->logger->error('Failed to encode payload as JSON');
            return array('success' => false, 'error' => 'json_encode_failed');
        }

        $this->logger->info('Sending lead payload', array('payload' => $data));

        $response = wp_remote_post(
            $api_url,
            array(
                'method' => 'POST',
                'timeout' => 10,
                'headers' => array(
                    'Content-Type' => 'application/json',
                    'x-api-key' => $api_key,
                ),
                'body' => $body,
            )
        );

        if (is_wp_error($response)) {
            $this->logger->error(
                'Lead delivery failed',
                array('error' => $response->get_error_message())
            );
            return array('success' => false, 'error' => $response->get_error_message());
        }

        $status_code = wp_remote_retrieve_response_code($response);
        $response_body = wp_remote_retrieve_body($response);

        $this->logger->info(
            'Lead delivery response received',
            array(
                'status_code' => $status_code,
                'response_body' => $response_body,
            )
        );

        return array(
            'success' => ($status_code >= 200 && $status_code < 300),
            'status_code' => $status_code,
            'body' => $response_body,
        );
    }

    private function is_valid_api_url($url) {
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
