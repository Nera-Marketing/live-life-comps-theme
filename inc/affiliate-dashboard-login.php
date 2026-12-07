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

    ob_start();
    echo '<div class="woocommerce">';
    wc_get_template('myaccount/form-login.php');
    echo '</div>';

    return ob_get_clean();
  });
}, 99);
