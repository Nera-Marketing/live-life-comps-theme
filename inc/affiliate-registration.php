<?php
/**
 * WooCommerce Register form: the affiliate plugin's registration fields sit behind
 * an opt-in "Join our affiliate program" tickbox, so an unticked sign-up stays a
 * normal customer. Shown only while the plugin is enabled and its "fields on
 * WooCommerce registration" setting is on. The role gate applies only to POSTs
 * from the theme's Register form (they carry a hidden marker field); other
 * register forms, such as the plugin's own shortcode form, keep the role they post.
 */

if (!defined('ABSPATH')) {
  exit();
}

const LIVE_LIFE_JOIN_AFFILIATE_FIELD = 'live_life_join_affiliate';
const LIVE_LIFE_REGISTER_FORM_FIELD = 'live_life_register_form';

function live_life_affiliate_fields_on_registration(): bool
{
  // The plugin fills this config only while it is active, and loads its front hooks only when enabled.
  return !empty($GLOBALS['ddwcaf_configuration']['enabled']) &&
    !empty(get_option('_ddwcaf_fields_enabled_on_woocommerce_registration'));
}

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

/**
 * The plugin's registration hooks turn any sign-up that posts its hidden role
 * into an affiliate. On a POST from the theme's Register form, only a ticked
 * opt-in while the opt-in is available keeps the role; otherwise it is dropped
 * before WooCommerce processes the registration (wp_loaded, priority 20), so the
 * plugin treats the sign-up as a customer.
 */
add_action(
  'wp_loaded',
  function (): void {
    if (!isset($_POST['_ddwcaf_user_role'], $_POST['woocommerce-register-nonce'], $_POST[LIVE_LIFE_REGISTER_FORM_FIELD])) {
      return;
    }
    if (live_life_affiliate_fields_on_registration() && !empty($_POST[LIVE_LIFE_JOIN_AFFILIATE_FIELD])) {
      add_filter('pre_option__ddwcaf_affiliate_registration_fields', 'live_life_affiliate_registration_fields_without_duplicates');
      return;
    }
    unset($_POST['_ddwcaf_user_role'], $_REQUEST['_ddwcaf_user_role']);
  },
  0,
);

/**
 * The plugin prints its fields straight onto woocommerce_register_form; take
 * that callback off and print them inside the opt-in block instead, after the
 * date of birth block.
 */
add_action('wp', function (): void {
  if (!live_life_affiliate_fields_on_registration()) {
    return;
  }
  $hook = $GLOBALS['wp_filter']['woocommerce_register_form'] ?? null;
  foreach ($hook ? $hook->callbacks : [] as $priority => $callbacks) {
    foreach ($callbacks as $callback) {
      $fn = $callback['function'];
      if (is_array($fn) && ($fn[1] ?? '') === 'ddwcaf_add_affiliate_registration_fields') {
        remove_action('woocommerce_register_form', $fn, $priority);
      }
    }
  }
  add_action('woocommerce_register_form', 'live_life_affiliate_opt_in', 11);
});

function live_life_affiliate_opt_in(): void
{
  // Re-tick after a failed submit so the posted affiliate fields show with their error.
  $joined = !empty($_POST[LIVE_LIFE_JOIN_AFFILIATE_FIELD]); ?>
  <div class="live-life-affiliate-opt-in mb-6">
    <label class="flex items-start gap-3 cursor-pointer group">
      <input
        type="checkbox"
        name="<?php echo esc_attr(LIVE_LIFE_JOIN_AFFILIATE_FIELD); ?>"
        id="reg_join_affiliate"
        value="1"
        aria-controls="live-life-affiliate-fields"
        aria-expanded="<?php echo $joined ? 'true' : 'false'; ?>"
        class="mt-0.5 w-4 h-4 text-primary bg-surface border-2 border-gray-300 rounded focus:ring-2 focus:ring-primary/20 transition-all cursor-pointer flex-shrink-0"
        <?php checked($joined); ?> />
      <span class="text-sm text-text-secondary group-hover:text-text-primary transition-colors leading-snug">
        <?php esc_html_e('Join our affiliate program', 'live-life-comps-theme'); ?>
      </span>
    </label>
    <?php // A disabled fieldset keeps the plugin's hidden role and fields out of the post while unticked. ?>
    <fieldset id="live-life-affiliate-fields" class="live-life-affiliate-fields"<?php echo $joined ? '' : ' hidden disabled'; ?>>
      <?php
      add_filter('pre_option__ddwcaf_affiliate_registration_fields', 'live_life_affiliate_registration_fields_without_duplicates');
      do_action('ddwcaf_add_affiliate_registration_fields');
      remove_filter('pre_option__ddwcaf_affiliate_registration_fields', 'live_life_affiliate_registration_fields_without_duplicates');
      ?>
    </fieldset>
  </div>
  <script>
  (function () {
    var box = document.getElementById('reg_join_affiliate');
    var fields = document.getElementById('live-life-affiliate-fields');
    if (!box || !fields) return;
    function sync() {
      fields.hidden = !box.checked;
      fields.disabled = !box.checked;
      box.setAttribute('aria-expanded', box.checked ? 'true' : 'false');
    }
    box.addEventListener('change', sync);
    sync();
  }());
  </script>
  <?php
}
