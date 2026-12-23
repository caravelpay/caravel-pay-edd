<?php
/**
 * The store's address and the connected address (since 1.2.8).
 *
 * Caravel Pay creates a checkout only when its return, cancel and webhook URLs are on the address the store connected with
 * (https, with or without www; the path doesn't matter). A store that moved to another https domain connects again by itself
 * at the next payment. What is left are addresses Caravel Pay refuses every time: a test copy on localhost, an IP address or
 * a port, a store without https, or checkout pages on a second domain (one domain per language, for example).
 *
 * - Only a refused order hides the payment method, never a comparison made here. Caravel Pay refuses it, or this plugin does
 *   before asking because the store has no https, which Caravel Pay never accepts.
 * - A refusal hides for one hour at most. Then one buyer can try again: refused again, it is hidden for another hour. So a
 *   repaired address comes back by itself.
 * - Refusals are kept per address: a refused language domain or test copy never hides the store on its connected address.
 * - A checkout created on an address, an answer of Caravel Pay that lists it, or a new connection clears it.
 *
 * @package CaravelPayEdd
 */

namespace CaravelPay\Edd;

if (!defined('ABSPATH')) {
    exit;
}

final class AddressCheck
{
    /** Option {merchant, origins, refused: origin => {at, by: api|plugin, dismissed: user ids}}. Absent on a store without a refusal. */
    const OPTION = 'caravel_pay_edd_address';
    const ACTION = 'caravel_pay_edd_address';
    /** The checkout fields Caravel Pay checks, in its order. */
    const FIELDS = array('return_url', 'cancel_url', 'callback_url');
    const KEEP = 5;
    /** Seconds a refusal hides the payment method. */
    const HIDE = 3600;

    /**
     * scheme://host[:port] of an http(s) URL, in lowercase ASCII without a default port; '' for anything else.
     *
     * @param mixed $url URL.
     * @return string
     */
    public static function origin($url)
    {
        $parts = is_string($url) && strlen($url) <= 2048 ? wp_parse_url(trim($url)) : false;
        if (!is_array($parts) || empty($parts['host']) || empty($parts['scheme'])) {
            return '';
        }
        $scheme = strtolower($parts['scheme']);
        if ('https' !== $scheme && 'http' !== $scheme) {
            return '';
        }
        $host = strtolower($parts['host']);
        if (preg_match('/[^\x00-\x7f]/', $host) && class_exists('WpOrg\\Requests\\IdnaEncoder')) {
            try {
                $host = strtolower(\WpOrg\Requests\IdnaEncoder::encode(function_exists('mb_strtolower') ? mb_strtolower($host, 'UTF-8') : $host));
            } catch (\Exception $e) {
                return '';
            }
        }
        $port = isset($parts['port']) && ('https' === $scheme ? 443 : 80) !== (int) $parts['port'] ? ':' . (int) $parts['port'] : '';
        return $scheme . '://' . $host . $port;
    }

    /**
     * @param mixed $urls URLs.
     * @return string[] Their origins, without duplicates and unusable values.
     */
    private static function origins_of($urls)
    {
        return is_array($urls) ? array_slice(array_values(array_unique(array_filter(array_map(array(__CLASS__, 'origin'), $urls), 'strlen'))), 0, 20) : array();
    }

    /** @return array{merchant_id: string, site_url: string} The current connection; empty strings without one. */
    private static function connection()
    {
        try {
            $row = Plugin::gateway()->current();
        } catch (\Throwable $e) {
            $row = null;
        }
        return array(
            'merchant_id' => isset($row['merchant_id']) ? (string) $row['merchant_id'] : '',
            'site_url' => isset($row['site_url']) ? (string) $row['site_url'] : '',
        );
    }

    /**
     * The stored refusals of the current connection.
     *
     * @return array{merchant: string, origins: string[], refused: array<string, array{at: int, by: string, dismissed: int[]}>}
     */
    private static function state()
    {
        $state = array('merchant' => '', 'origins' => array(), 'refused' => array());
        $stored = get_option(self::OPTION, false);
        if (!is_array($stored) || empty($stored['merchant']) || empty($stored['refused']) || !is_array($stored['refused'])) {
            return $state;
        }
        if (self::connection()['merchant_id'] !== $stored['merchant']) {
            return $state; // Connected again since: the old refusals say nothing about the new connection.
        }
        $state['merchant'] = $stored['merchant'];
        $state['origins'] = self::origins_of(isset($stored['origins']) ? $stored['origins'] : array());
        foreach ($stored['refused'] as $origin => $entry) {
            if (is_string($origin) && is_array($entry) && isset($entry['at'], $entry['by'])) {
                $state['refused'][$origin] = array('at' => (int) $entry['at'], 'by' => 'api' === $entry['by'] ? 'api' : 'plugin', 'dismissed' => isset($entry['dismissed']) && is_array($entry['dismissed']) ? $entry['dismissed'] : array());
            }
        }
        return $state;
    }

    /** @param array<string, mixed> $state */
    private static function save(array $state)
    {
        if ($state['refused']) {
            update_option(self::OPTION, $state, true); // Read on every checkout page while there is a refusal.
        } else {
            delete_option(self::OPTION);
        }
    }

    /**
     * The addresses Caravel Pay accepts for this store: its own list when it was read, otherwise the connected site address
     * with and without www, which is how Caravel Pay makes that list. Empty without a connection.
     *
     * @param array<string, mixed>|null $state
     * @return string[]
     */
    public static function accepted_origins(?array $state = null)
    {
        $state = null === $state ? self::state() : $state;
        if ($state['origins']) {
            return $state['origins'];
        }
        $origin = self::origin(self::connection()['site_url']);
        if ('' === $origin) {
            return array();
        }
        $bare = preg_replace('#^(https?://)www\.#', '$1', $origin);
        return array($bare, str_replace('://', '://www.', $bare));
    }

    /** Forget every refusal (a new connection was made). */
    public static function clear()
    {
        if (false !== get_option(self::OPTION, false)) {
            delete_option(self::OPTION);
        }
    }

    /**
     * Caravel Pay created a checkout with these URLs: their addresses are accepted.
     *
     * @param array<string, mixed> $urls site_url, return_url, cancel_url, callback_url.
     */
    public static function order_accepted(array $urls)
    {
        if (false === get_option(self::OPTION, false)) {
            return;
        }
        $state = self::state();
        $state['refused'] = array_diff_key($state['refused'], array_flip(self::origins_of($urls)));
        self::save($state);
    }

    /**
     * A payment could not be started. Remember the address when it is the reason: `invalid_url` for an address that is not a
     * connected one. An `invalid_url` for another reason (a fragment another plugin added, for example) is not.
     *
     * @param array{code: string, param: string, by_api: bool} $refused From the gateway.
     * @param array<string, mixed>                             $urls    site_url, return_url, cancel_url, callback_url.
     */
    public static function order_refused(array $refused, array $urls)
    {
        $connection = self::connection();
        if ('invalid_url' !== $refused['code'] || '' === $connection['merchant_id']) {
            return; // A store that never connected sees that on the settings page.
        }
        $state = self::state();
        // Caravel Pay's own list decides, read once per refused order and before anything is hidden. The address stored here can
        // be wrong: a move that rewrites the whole database changes it too. Without an answer the stored one has to do; when it
        // says that all is well, nothing is recorded and the next refused order asks again.
        $listed = self::ask(3);
        $state['origins'] = $listed ? $listed : $state['origins'];
        $accepted = self::accepted_origins($state);
        $param = (string) $refused['param'];
        $origin = '';
        foreach ('site_url' === $param ? array($param) : ('' === $param ? self::FIELDS : array_intersect(self::FIELDS, array($param))) as $field) {
            $origin = self::origin(isset($urls[$field]) ? $urls[$field] : '');
            if ('' !== $origin && !in_array($origin, $accepted, true)) {
                break;
            }
            $origin = '';
        }
        if ('' === $origin) {
            return;
        }
        $entry = array(
            'at' => time(),
            'by' => $refused['by_api'] ? 'api' : 'plugin',
            'dismissed' => isset($state['refused'][$origin]) ? $state['refused'][$origin]['dismissed'] : array(),
        );
        $state['merchant'] = $connection['merchant_id'];
        $state['refused'] = array_slice(array($origin => $entry) + $state['refused'], 0, self::KEEP, true); // Newest first.
        self::save($state);
    }

    /**
     * The addresses GET /v1/merchant lists for this store; null when it could not be read.
     *
     * @param int $timeout Seconds.
     * @return string[]|null
     */
    private static function ask($timeout)
    {
        try {
            $merchant = Plugin::gateway(array('timeout' => $timeout))->merchant();
        } catch (\Throwable $e) {
            return null;
        }
        return self::origins_of(isset($merchant['origins']) ? $merchant['origins'] : array());
    }

    /**
     * Easy Digital Downloads' enabled payment methods: without Caravel Pay where a payment would use an address that Caravel
     * Pay doesn't accept. Never in wp-admin, so the settings stay as they are.
     *
     * @param array<string, mixed> $gateways
     * @return array<string, mixed>
     */
    public static function hide_refused($gateways)
    {
        if (is_array($gateways) && isset($gateways[Plugin::GATEWAY]) && (!is_admin() || wp_doing_ajax()) && self::blocks_checkout()) {
            unset($gateways[Plugin::GATEWAY]);
        }
        return $gateways;
    }

    /**
     * Whether the site, checkout or webhook address in this request was refused within the last hour. An accepted address never
     * counts, however its refusal got here: tools that move a database can turn a test copy's address into the live one.
     *
     * @return bool
     */
    public static function blocks_checkout()
    {
        if (false === get_option(self::OPTION, false)) {
            return false;
        }
        $state = self::state();
        $recent = array_filter($state['refused'], static function ($entry) {
            $age = time() - $entry['at'];
            return $age >= 0 && $age < self::HIDE; // A time in the future (the clock was set back) must not hide it for longer.
        });
        return $recent && array() !== array_diff(array_intersect(self::used(), array_keys($recent)), self::accepted_origins($state));
    }

    /** @return string[] The addresses a payment started in this request would send. */
    private static function used()
    {
        return self::origins_of(array(home_url('/'), edd_get_success_page_uri(), edd_get_checkout_uri(), Plugin::callback_url()));
    }

    /** @return string The connected address, for display. */
    private static function connected()
    {
        $origin = self::origin(self::connection()['site_url']);
        $accepted = self::accepted_origins();
        return in_array($origin, $accepted, true) ? $origin : (string) reset($accepted);
    }

    /**
     * True when this store's own address was refused, also longer than an hour ago. A second domain is not: the site address
     * is still the connected one.
     *
     * @return bool
     */
    public static function shop_refused()
    {
        $shop = self::origin(home_url('/'));
        return isset(self::state()['refused'][$shop]) && !in_array($shop, self::accepted_origins(), true);
    }

    /**
     * For the settings page: both addresses, and whether they match as far as this store knows (Caravel Pay is not asked here).
     * Display only, this never hides anything.
     *
     * @return string '' without a connection.
     */
    public static function check_text()
    {
        $accepted = self::accepted_origins();
        if (!$accepted) {
            return '';
        }
        foreach (self::used() as $origin) {
            if (!in_array($origin, $accepted, true)) {
                return self::both_text($origin) . ' They differ. Caravel Pay accepts orders only on the connected address, with or without www.';
            }
        }
        return self::both_text(self::origin(home_url('/'))) . ' They match in this store\'s own records. Caravel Pay compares them again with every order.';
    }

    /**
     * @param string $shop Address in use now.
     * @return string
     */
    private static function both_text($shop)
    {
        return sprintf('Connected address: %1$s. This store\'s address: %2$s.', self::connected(), $shop);
    }

    /** @return bool The Plugins screen or Caravel Pay's own settings page, the only places for this notice. */
    private static function own_screen()
    {
        $screen = function_exists('get_current_screen') ? get_current_screen() : null;
        return (is_object($screen) && isset($screen->id) && in_array($screen->id, array('plugins', 'plugins-network'), true))
            || 'settings' === ReviewPrompt::rating_screen()['screen'];
    }

    /**
     * The refused address to tell this user about now: the store's own first, then the newest other one; '' for none.
     *
     * @return string
     */
    public static function notice_origin()
    {
        if (false === get_option(self::OPTION, false) || !current_user_can('manage_shop_settings') || !self::own_screen()) {
            return '';
        }
        $refused = self::state()['refused'];
        $shop = self::origin(home_url('/'));
        $own = self::shop_refused() ? array($shop) : array();
        foreach (array_merge($own, array_diff(array_keys($refused), array($shop))) as $origin) {
            if (!in_array(get_current_user_id(), $refused[$origin]['dismissed'], true)) {
                return $origin;
            }
        }
        return '';
    }

    /** admin_notices callback: with one-click Reconnect (only for the store's own address) and Check again. */
    public static function admin_notice()
    {
        $origin = self::notice_origin();
        if ('' === $origin) {
            return;
        }
        $own = self::origin(home_url('/')) === $origin;
        $again = ' An hour after each refused order it is shown again for one try.';
        add_action('admin_footer', array(__CLASS__, 'form'));
        $dismiss = wp_nonce_url(admin_url('admin-ajax.php?action=' . self::ACTION . '&address=' . rawurlencode($origin)), self::ACTION);
        // Easy Digital Downloads hides every notice on its own screens that is not marked edd-notice.
        echo '<div class="notice edd-notice notice-error is-dismissible caravel-pay-edd-address" data-dismiss-url="' . esc_url($dismiss) . '"><p><strong>'
            . esc_html($own ? 'Your shop\'s address has changed since you connected Caravel Pay. Reconnect to accept payments again.' : sprintf('A Caravel Pay order that used the address %s was refused.', $origin)) . '</strong></p><p>';
        if ($own) {
            echo esc_html(self::both_text($origin) . ' Caravel Pay is hidden at checkout until this is fixed.' . $again
                . ' Caravel Pay connects only a public https address: not http, localhost, an IP address or a port. Change the address first, then reconnect.'
                . ' On a test copy of your store, reconnecting connects only the copy; your live store keeps its connection.');
        } else {
            echo esc_html(sprintf('This store is connected as %s. Orders are accepted only there, over https, with or without www, so Caravel Pay is hidden where the checkout uses the refused address.', self::connected()) . $again
                . ' Keep the checkout on the connected address, also when each language has its own domain. If this store no longer uses the refused address, dismiss this notice.');
        }
        echo '</p><p class="caravel-pay-edd-address__actions">'
            . ($own ? '<button type="submit" form="caravel-pay-edd-address" name="run" value="reconnect" class="button button-primary">' . esc_html('Reconnect') . '</button> ' : '')
            . '<button type="submit" form="caravel-pay-edd-address" name="run" value="check" class="button">' . esc_html('Check again') . '</button></p></div>';
    }

    /** Outside every other form on the page, so a click cannot save anything else. */
    public static function form()
    {
        echo '<form method="post" id="caravel-pay-edd-address" action="' . esc_url(admin_url('admin-post.php')) . '">'
            . '<input type="hidden" name="action" value="' . esc_attr(self::ACTION) . '">';
        wp_nonce_field(self::ACTION);
        echo '</form>';
    }

    /** The notice's buttons. The outcome is shown on the settings page. */
    public static function handle()
    {
        $method = isset($_SERVER['REQUEST_METHOD']) ? sanitize_text_field(wp_unslash($_SERVER['REQUEST_METHOD'])) : '';
        if (!current_user_can('manage_shop_settings') || 'POST' !== $method) {
            wp_die(esc_html('You are not allowed to do this.'), '', array('response' => 403));
        }
        check_admin_referer(self::ACTION);
        if ('reconnect' === (isset($_POST['run']) ? sanitize_key(wp_unslash($_POST['run'])) : '')) {
            Plugin::connect(Plugin::gateway(), true);
        } else {
            set_transient(Plugin::NOTICE, self::check(), 300);
        }
        // WordPress allows redirects to the site address only; after a move wp-admin can be on another one.
        add_filter('allowed_redirect_hosts', static function ($hosts) {
            $hosts[] = (string) wp_parse_url(admin_url(), PHP_URL_HOST);
            return $hosts;
        });
        wp_safe_redirect(admin_url('edit.php?post_type=download&page=edd-settings&tab=gateways&section=' . Plugin::GATEWAY));
        exit;
    }

    /**
     * Ask Caravel Pay again which addresses it accepts.
     *
     * @return array{0: string, 1: string} 'success' or 'error', and the message.
     */
    private static function check()
    {
        $listed = self::ask(5);
        if (null === $listed) {
            return array('error', 'Caravel Pay could not be reached just now. Please try again in a minute.');
        }
        $state = self::state();
        $state['origins'] = $listed;
        // Without a list the next order decides.
        $state['refused'] = $listed ? array_diff_key($state['refused'], array_flip($listed)) : array();
        self::save($state);
        return $state['refused']
            ? array('error', sprintf('Caravel Pay still doesn\'t accept orders on %s.', implode(', ', array_keys($state['refused']))))
            : array('success', 'Caravel Pay accepts this store\'s address. The payment method can be shown at checkout again.');
    }

    /** The notice's close button: this user has read about this address. */
    public static function dismiss()
    {
        if (!current_user_can('manage_shop_settings')) {
            wp_send_json_error(array('message' => 'You are not allowed to do this.'), 403);
        }
        check_ajax_referer(self::ACTION, '_wpnonce');
        $origin = isset($_GET['address']) ? self::origin(sanitize_text_field(wp_unslash($_GET['address']))) : '';
        $state = self::state();
        if (isset($state['refused'][$origin]) && !in_array(get_current_user_id(), $state['refused'][$origin]['dismissed'], true)) {
            $state['refused'][$origin]['dismissed'][] = get_current_user_id();
            self::save($state);
        }
        wp_send_json_success();
    }
}
