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

    public function __construct($api_client, $logger) {
        $this->api_client = $api_client;
        $this->logger = $logger;
    }

    public function register_hooks() {
        add_action('fluentform_submission_inserted', array($this, 'handle_submission'), 10, 3);
    }

    public function handle_submission($entry_id, $form_data, $form) {
        $submission_id = absint($entry_id);
        $form_name = $this->extract_form_name($form);
        $fields = $this->sanitize_recursive($form_data);

        $payload = $this->normalize_payload($submission_id, $form_name, $fields);
        $result = $this->api_client->sendLead($payload);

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

    private function normalize_payload($submission_id, $form_name, $fields) {
        return array(
            'source' => 'wordpress',
            'form_plugin' => 'fluentforms',
            'form_name' => $form_name,
            'submission_id' => $submission_id,
            'submitted_at' => gmdate('c'),
            'fields' => $fields,
        );
    }

    private function sanitize_recursive($value) {
        if (is_array($value)) {
            $output = array();
            foreach ($value as $key => $child) {
                $safe_key = is_string($key) ? sanitize_key($key) : $key;
                $output[$safe_key] = $this->sanitize_recursive($child);
            }
            return $output;
        }

        if (is_object($value)) {
            return $this->sanitize_recursive((array) $value);
        }

        if (is_bool($value) || is_int($value) || is_float($value)) {
            return $value;
        }

        if (null === $value) {
            return null;
        }

        return sanitize_text_field((string) $value);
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
}
