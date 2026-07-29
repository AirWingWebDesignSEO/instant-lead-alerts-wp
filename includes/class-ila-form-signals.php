<?php

if (!defined('ABSPATH')) {
    exit;
}

/**
 * Injects a CSS-hidden honeypot + page-load timestamp into forms, and extracts
 * those signals from submissions.
 *
 * Fluent Forms strips unknown fields from $form_data (schema whitelist), but the
 * values remain in the raw AJAX body ($_POST['data']). Always read both.
 */
class ILA_Form_Signals {
    const HP_NAME = 'ila_hp';
    const LOADED_NAME = 'ila_loaded_at';

    /**
     * Raw Fluent form fields captured before schema whitelist stripping.
     *
     * @var array<string,mixed>
     */
    private static $stashed_raw = array();

    /**
     * @var array<int|string,bool>
     */
    private static $printed_forms = array();

    public function register_hooks() {
        add_action('wp_enqueue_scripts', array($this, 'enqueue_script'));

        // Server-rendered markup so signals work even if JS is blocked/late.
        add_action('fluentform_form_element_start', array($this, 'print_fluent_markup'), 10, 1);
        add_action('fluentform/form_element_start', array($this, 'print_fluent_markup'), 10, 1);
        add_filter('wpcf7_form_elements', array($this, 'append_cf7_markup'), 10, 1);

        // Fluent: $formDataRaw still has unknown fields; $form_data later does not.
        add_action('fluentform_before_insert_submission', array($this, 'stash_fluent_raw'), 10, 2);
        add_action('fluentform/before_insert_submission', array($this, 'stash_fluent_raw'), 10, 2);
    }

    /**
     * @param mixed $insert_data Unused.
     * @param mixed $form_data_raw Pre-whitelist field map.
     */
    public function stash_fluent_raw($insert_data, $form_data_raw) {
        self::$stashed_raw = is_array($form_data_raw) ? $form_data_raw : array();
    }

    /**
     * @param mixed $form Fluent form object/array when provided.
     */
    public function print_fluent_markup($form = null) {
        $form_id = 0;
        if (is_object($form) && isset($form->id)) {
            $form_id = (int) $form->id;
        } elseif (is_array($form) && isset($form['id'])) {
            $form_id = (int) $form['id'];
        }
        $key = $form_id > 0 ? $form_id : 'anon_' . (string) count(self::$printed_forms);
        if (isset(self::$printed_forms[$key])) {
            return;
        }
        self::$printed_forms[$key] = true;
        // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- static markup + escaped attrs.
        echo self::markup_html();
    }

    /**
     * @param array $fields Sanitized submission fields (may lack ILA keys on Fluent).
     * @return array{honeypot_filled:bool,page_loaded_at:?string,submit_latency_ms:?int,form_signals_captured:bool}
     */
    public static function extract_signals($fields = array()) {
        if (!is_array($fields)) {
            $fields = array();
        }

        $raw = self::collect_raw_inputs();
        if (!empty(self::$stashed_raw)) {
            foreach (array(self::HP_NAME, self::LOADED_NAME) as $key) {
                if (!array_key_exists($key, $raw) && array_key_exists($key, self::$stashed_raw)
                    && is_scalar(self::$stashed_raw[$key])) {
                    $raw[$key] = sanitize_text_field((string) self::$stashed_raw[$key]);
                }
            }
        }

        $honeypot_value = self::pick_string($fields, self::HP_NAME);
        if ($honeypot_value === null) {
            $honeypot_value = self::pick_string($raw, self::HP_NAME);
        }
        if ($honeypot_value === null) {
            $honeypot_value = '';
        }

        $page_loaded_at = self::pick_string($fields, self::LOADED_NAME);
        if ($page_loaded_at === null || $page_loaded_at === '') {
            $from_raw = self::pick_string($raw, self::LOADED_NAME);
            $page_loaded_at = ($from_raw !== null && $from_raw !== '') ? $from_raw : null;
        }

        $hp_present = array_key_exists(self::HP_NAME, $fields)
            || array_key_exists(self::HP_NAME, $raw);
        $loaded_present = ($page_loaded_at !== null && $page_loaded_at !== '')
            || array_key_exists(self::LOADED_NAME, $fields)
            || array_key_exists(self::LOADED_NAME, $raw);

        $submit_latency_ms = null;
        if ($page_loaded_at) {
            $loaded_ts = strtotime($page_loaded_at);
            if ($loaded_ts) {
                $submit_latency_ms = max(0, (int) ((time() - $loaded_ts) * 1000));
            }
        }

        return array(
            'honeypot_filled' => $honeypot_value !== '',
            'page_loaded_at' => $page_loaded_at,
            'submit_latency_ms' => $submit_latency_ms,
            'form_signals_captured' => $hp_present || $loaded_present,
        );
    }

    /**
     * Clear request-scoped Fluent raw stash (optional; PHP-FPM resets per request).
     */
    public static function clear_stash() {
        self::$stashed_raw = array();
    }

    /**
     * Remove ILA technical keys from a fields array before sending to the API.
     *
     * @param array $fields
     * @return array
     */
    public static function strip_signal_fields($fields) {
        if (!is_array($fields)) {
            return array();
        }
        unset($fields[self::HP_NAME], $fields[self::LOADED_NAME]);
        return $fields;
    }

    /**
     * @param string $content
     * @return string
     */
    public function append_cf7_markup($content) {
        if (!is_string($content)) {
            return $content;
        }
        if (strpos($content, 'name="' . self::HP_NAME . '"') !== false) {
            return $content;
        }
        return $content . self::markup_html();
    }

    public function enqueue_script() {
        wp_register_script(
            'ila-form-signals',
            '',
            array(),
            ILA_PLUGIN_VERSION,
            true
        );
        wp_enqueue_script('ila-form-signals');
        $hp_js = wp_json_encode(self::HP_NAME);
        $loaded_js = wp_json_encode(self::LOADED_NAME);
        $js = <<<JS
(function () {
  var HP = {$hp_js};
  var LOADED = {$loaded_js};

  function stamp(form) {
    if (!form || !form.tagName || form.tagName.toLowerCase() !== 'form') return;
    var hp = form.querySelector('input[name="' + HP + '"]');
    if (!hp) {
      hp = document.createElement('input');
      hp.type = 'text';
      hp.name = HP;
      hp.value = '';
      hp.setAttribute('autocomplete', 'off');
      hp.setAttribute('tabindex', '-1');
      hp.setAttribute('aria-hidden', 'true');
      hp.style.cssText = 'position:absolute;left:-9999px;height:0;width:0;opacity:0;overflow:hidden;';
      form.appendChild(hp);
    }
    var loaded = form.querySelector('input[name="' + LOADED + '"]');
    var iso = new Date().toISOString();
    if (!loaded) {
      loaded = document.createElement('input');
      loaded.type = 'hidden';
      loaded.name = LOADED;
      loaded.value = iso;
      form.appendChild(loaded);
    } else if (!loaded.value) {
      loaded.value = iso;
    }
  }

  function scan(root) {
    var scope = root && root.querySelectorAll ? root : document;
    scope.querySelectorAll('form').forEach(stamp);
  }

  function boot() {
    scan(document);
    if (typeof MutationObserver !== 'undefined') {
      var obs = new MutationObserver(function (mutations) {
        for (var i = 0; i < mutations.length; i++) {
          var nodes = mutations[i].addedNodes;
          for (var j = 0; j < nodes.length; j++) {
            var node = nodes[j];
            if (!node || node.nodeType !== 1) continue;
            if (node.tagName && node.tagName.toLowerCase() === 'form') stamp(node);
            else scan(node);
          }
        }
      });
      obs.observe(document.documentElement, { childList: true, subtree: true });
    }
  }

  if (document.readyState === 'loading') {
    document.addEventListener('DOMContentLoaded', boot);
  } else {
    boot();
  }

  document.addEventListener('wpcf7mailsent', function () { scan(document); });
  document.addEventListener('fluentform_init_success', function (e) {
    if (e && e.detail && e.detail.form) stamp(e.detail.form);
    else scan(document);
  });
  if (typeof jQuery !== 'undefined') {
    jQuery(document).on('fluentform_init_success', function (_e, \$form) {
      if (\$form && \$form[0]) stamp(\$form[0]);
      else scan(document);
    });
  }
})();
JS;
        wp_add_inline_script('ila-form-signals', $js);
    }

    /**
     * @return string
     */
    private static function markup_html() {
        $hp = esc_attr(self::HP_NAME);
        $loaded = esc_attr(self::LOADED_NAME);
        $iso = esc_attr(gmdate('c'));
        // No element ids — multiple forms on one page would otherwise collide.
        return '<div class="ila-form-signals" aria-hidden="true" style="position:absolute;left:-9999px;height:0;width:0;overflow:hidden;">'
            . '<input type="text" name="' . $hp . '" value="" autocomplete="off" tabindex="-1" />'
            . '<input type="hidden" name="' . $loaded . '" value="' . $iso . '" />'
            . '</div>';
    }

    /**
     * @return array<string,string>
     */
    private static function collect_raw_inputs() {
        $out = array();

        // phpcs:disable WordPress.Security.NonceVerification.Missing -- reading spam signals from the same request Fluent/CF7 already accepted.
        foreach (array(self::HP_NAME, self::LOADED_NAME) as $key) {
            if (isset($_POST[$key]) && is_scalar($_POST[$key])) {
                $out[$key] = sanitize_text_field(wp_unslash((string) $_POST[$key]));
            }
        }

        if (!isset($_POST['data'])) {
            return $out;
        }

        $data = wp_unslash($_POST['data']);
        $parsed = array();
        if (is_string($data)) {
            parse_str($data, $parsed);
        } elseif (is_array($data)) {
            $parsed = $data;
        }
        // phpcs:enable WordPress.Security.NonceVerification.Missing

        if (!is_array($parsed)) {
            return $out;
        }

        foreach (array(self::HP_NAME, self::LOADED_NAME) as $key) {
            if (isset($out[$key])) {
                continue;
            }
            if (isset($parsed[$key]) && is_scalar($parsed[$key])) {
                $out[$key] = sanitize_text_field((string) $parsed[$key]);
            }
        }

        return $out;
    }

    /**
     * @param array  $source
     * @param string $key
     * @return string|null Null when key absent; string (possibly empty) when present.
     */
    private static function pick_string($source, $key) {
        if (!is_array($source) || !array_key_exists($key, $source)) {
            return null;
        }
        $value = $source[$key];
        if (is_bool($value) || is_int($value) || is_float($value)) {
            return (string) $value;
        }
        if ($value === null) {
            return '';
        }
        if (!is_scalar($value)) {
            return null;
        }
        return sanitize_text_field((string) $value);
    }

}
