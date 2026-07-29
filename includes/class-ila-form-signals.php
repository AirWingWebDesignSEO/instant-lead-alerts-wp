<?php

if (!defined('ABSPATH')) {
    exit;
}

/**
 * Injects a CSS-hidden honeypot + page-load timestamp into forms when possible.
 * Bots that fill every input trigger honeypot_filled on the API.
 */
class ILA_Form_Signals {
    public function register_hooks() {
        add_action('wp_enqueue_scripts', array($this, 'enqueue_script'));
        // Fluent Forms HTML output
        add_filter('fluentform_rendering_form', array($this, 'append_fluent_fields'), 10, 2);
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
        $js = <<<'JS'
(function () {
  function stamp(form) {
    if (!form || form.querySelector('input[name="ila_loaded_at"]')) return;
    var hp = document.createElement('input');
    hp.type = 'text';
    hp.name = 'ila_hp';
    hp.value = '';
    hp.setAttribute('autocomplete', 'off');
    hp.setAttribute('tabindex', '-1');
    hp.setAttribute('aria-hidden', 'true');
    hp.style.cssText = 'position:absolute;left:-9999px;height:0;width:0;opacity:0;';
    form.appendChild(hp);
    var loaded = document.createElement('input');
    loaded.type = 'hidden';
    loaded.name = 'ila_loaded_at';
    loaded.value = new Date().toISOString();
    form.appendChild(loaded);
  }
  function scan() {
    document.querySelectorAll('form').forEach(stamp);
  }
  if (document.readyState === 'loading') {
    document.addEventListener('DOMContentLoaded', scan);
  } else {
    scan();
  }
  document.addEventListener('wpcf7mailsent', scan);
})();
JS;
        wp_add_inline_script('ila-form-signals', $js);
    }

    public function append_fluent_fields($form, $form_object = null) {
        return $form;
    }
}
