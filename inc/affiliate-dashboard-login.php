<?php
/**
 * The affiliate dashboard lives in the My Account tab. The plugin's standalone
 * dashboard page forwards there (keeping any dashboard sub-tab), and logged-out
 * visitors go to the My Account login with a return to the tab.
 */

if (!defined('ABSPATH')) {
  exit();
}

function live_life_affiliate_account_endpoint(): string
{
  $endpoint = $GLOBALS['ddwcaf_configuration']['my_account_endpoint'] ?? '';
  return $endpoint !== '' ? (string) $endpoint : 'affiliate-dashboard';
}

// The plugin joins an empty sub-tab onto its dashboard base, which leaves a trailing "//".
add_filter('ddwcaf_modify_affiliate_dashboard_url', function ($url) {
  return is_string($url) ? preg_replace('#(?<!:)/{2,}$#', '/', $url) : $url;
});

add_action('template_redirect', function (): void {
  if (!function_exists('wc_get_page_permalink')) {
    return;
  }

  global $wp;
  $endpoint = live_life_affiliate_account_endpoint();
  $page_id = (int) get_option('_ddwcaf_affiliate_dashboard_page_id');
  $on_page = $page_id > 0 && is_page($page_id);
  $on_tab = !$on_page && is_account_page() && isset($wp->query_vars[$endpoint]);

  if (!$on_page && !($on_tab && !is_user_logged_in())) {
    return;
  }

  $account = wc_get_page_permalink('myaccount');

  if ($on_tab) {
    $target = wc_get_endpoint_url($endpoint, $wp->query_vars[$endpoint], $account);
  } else {
    $target = wc_get_endpoint_url($endpoint, '', $account);
    // The plugin registers its dashboard sub-tabs on every page, so /<page>/commissions/ maps to the same sub-tab.
    $helper_class = 'DDWCAffiliates\\Helper\\Affiliate\\DDWCAF_Affiliate_Helper';
    if (class_exists($helper_class) && isset($GLOBALS['ddwcaf_configuration'])) {
      $helper = new $helper_class($GLOBALS['ddwcaf_configuration']);
      foreach ($helper->ddwcaf_get_dashboard_endpoints() as $sub) {
        if (isset($wp->query_vars[$sub['endpoint']])) {
          $target = wc_get_endpoint_url($sub['endpoint'], $wp->query_vars[$sub['endpoint']], $target);
          break;
        }
      }
    }
  }

  if (!is_user_logged_in()) {
    $target = add_query_arg('redirect_to', rawurlencode($target), $account);
  }

  wp_safe_redirect($target);
  exit();
});
