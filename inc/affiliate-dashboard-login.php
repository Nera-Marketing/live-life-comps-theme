<?php
/**
 * Affiliate dashboard page: logged-out visitors get the My Account tabbed
 * Login / Register card instead of the affiliate plugin's two-column form.
 */

if (!defined('ABSPATH')) {
  exit();
}

function live_life_affiliate_dashboard_page_id(): int
{
  return (int) get_option('_ddwcaf_affiliate_dashboard_page_id');
}

const LIVE_LIFE_AFFILIATE_TAB_FIELD = '_live_life_affiliate_tab';

/**
 * The theme form has its own full name and Terms fields, so the plugin's
 * First Name, Last Name and Terms registration fields are switched off for it
 * whatever the plugin settings say: not rendered, not required, not saved.
 * Hooked on pre_option so the plugin's built-in defaults (option unset) are
 * covered too; the nested get_option() call passes through.
 */
function live_life_affiliate_registration_fields_without_duplicates($pre)
{
  static $busy = false;
  $helper_class = 'DDWCAffiliates\\Helper\\Affiliate\\DDWCAF_Affiliate_Helper';
  if ($busy || !class_exists($helper_class)) {
    return $pre;
  }
  $busy = true;
  $fields = (new $helper_class($GLOBALS['ddwcaf_configuration'] ?? []))->ddwcaf_get_affiliate_registration_fields();
  $busy = false;
  if (!is_array($fields)) {
    return $pre;
  }
  foreach ($fields as &$field) {
    if (in_array($field['name'] ?? '', ['first_name', 'last_name', 'terms'], true)) {
      $field['status'] = 'inactive';
    }
  }
  unset($field);
  return $fields;
}

// Registration posted from the affiliate tab: validation and saving read the same fields.
add_action('init', function (): void {
  if (
    !empty($_POST[LIVE_LIFE_AFFILIATE_TAB_FIELD]) &&
    'ddwcaf_affiliate' === sanitize_text_field(wp_unslash($_POST['_ddwcaf_user_role'] ?? ''))
  ) {
    add_filter('pre_option__ddwcaf_affiliate_registration_fields', 'live_life_affiliate_registration_fields_without_duplicates');
  }
});

/**
 * Treat the affiliate dashboard page as an account page for logged-out
 * visitors, so it gets the account body class, styles and hero handling.
 * Before the main query runs is_page() is false, so login processing and
 * the plugin's redirect URL are unaffected.
 */
add_filter('woocommerce_is_account_page', function ($is_account_page) {
  if ($is_account_page || is_user_logged_in()) {
    return $is_account_page;
  }
  $page_id = live_life_affiliate_dashboard_page_id();
  return $page_id > 0 && is_page($page_id) ? true : $is_account_page;
});

/**
 * Wrap the plugin's dashboard shortcode: logged-in visitors still get the
 * plugin's own output, logged-out visitors get the theme's login form.
 * Runs on `wp`, after the plugin has registered the shortcode.
 */
add_action('wp', function (): void {
  $tag = trim((string) get_option('_ddwcaf_affiliate_dashboard_shortcode', '[ddwcaf_affiliate_dashboard_shortcode]'), "[] \t\n");
  if ($tag === '') {
    $tag = 'ddwcaf_affiliate_dashboard_shortcode';
  }
  $plugin_callback = $GLOBALS['shortcode_tags'][$tag] ?? null;
  if (!$plugin_callback || !function_exists('wc_get_template')) {
    return;
  }

  add_shortcode($tag, function ($atts = [], $content = '', $shortcode_tag = '') use ($plugin_callback, $tag) {
    if (is_user_logged_in()) {
      return call_user_func($plugin_callback, $atts, $content, $shortcode_tag ?: $tag);
    }

    // The theme form fires woocommerce_register_form; on this page it also has to
    // carry the plugin's hidden affiliate role and registration fields, which the
    // plugin only adds there itself when its WooCommerce-registration setting is on.
    $affiliate_fields = static function (): void {
      do_action('ddwcaf_add_affiliate_registration_fields');
    };
    $tab_marker = static function (): void {
      echo '<input type="hidden" name="' . esc_attr(LIVE_LIFE_AFFILIATE_TAB_FIELD) . '" value="1" />';
    };
    $plugin_adds_fields = !empty(get_option('_ddwcaf_fields_enabled_on_woocommerce_registration'));
    if (!$plugin_adds_fields) {
      add_action('woocommerce_register_form', $affiliate_fields);
    }
    add_action('woocommerce_register_form', $tab_marker);
    add_filter('pre_option__ddwcaf_affiliate_registration_fields', 'live_life_affiliate_registration_fields_without_duplicates');

    ob_start();
    echo '<div class="woocommerce">';
    wc_get_template('myaccount/form-login.php');
    echo '</div>';

    remove_filter('pre_option__ddwcaf_affiliate_registration_fields', 'live_life_affiliate_registration_fields_without_duplicates');
    remove_action('woocommerce_register_form', $tab_marker);
    if (!$plugin_adds_fields) {
      remove_action('woocommerce_register_form', $affiliate_fields);
    }
    return ob_get_clean();
  });
}, 99);
