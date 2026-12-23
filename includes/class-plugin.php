<?php
/**
 * Hooks: gateway registration, settings, connect on save, purchase → checkout → redirect,
 * webhook route and a signed status check on the success page.
 *
 * @package CaravelPayEdd
 */

namespace CaravelPay\Edd;

use CaravelPay\Currency;
use CaravelPay\FeeMode;
use CaravelPay\Kit\ConnectException;
use CaravelPay\Kit\Gateway;
use CaravelPay\Kit\Invoice;

if (!defined('ABSPATH')) {
    exit;
}

final class Plugin
{
    const GATEWAY = 'caravel_pay';
    const REST_NAMESPACE = 'caravel-pay-edd/v1';
    const NOTICE = 'caravel_pay_edd_notice';
    const DEFAULT_LABEL = 'Card, Apple Pay or Google Pay';

    public static function init()
    {
        // 1.2.5: without Easy Digital Downloads there is nothing to hook into. Say so in wp-admin instead of
        // calling EDD functions that do not exist (which stopped every wp-admin page with a fatal error).
        if (!self::edd_active()) {
            add_action('admin_notices', array(__CLASS__, 'missing_edd_notice'));
            return;
        }
        add_filter('edd_payment_gateways', array(__CLASS__, 'register_gateway'));
        add_action('edd_' . self::GATEWAY . '_cc_form', array(__CLASS__, 'checkout_notice'));
        add_action('edd_gateway_' . self::GATEWAY, array(__CLASS__, 'process_purchase'));
        add_filter('edd_settings_sections_gateways', array(__CLASS__, 'settings_section'));
        add_filter('edd_settings_gateways', array(__CLASS__, 'settings'));
        add_action('update_option_edd_settings', array(__CLASS__, 'settings_saved'), 10, 2);
        add_action('admin_notices', array(__CLASS__, 'admin_notice'));
        // 1.2.8: an address Caravel Pay refuses. EDD builds every list of payment methods, and its own check of the chosen
        // one, on this filter.
        add_filter('edd_enabled_payment_gateways_before_sort', array(__NAMESPACE__ . '\\AddressCheck', 'hide_refused'));
        add_action('admin_notices', array(__NAMESPACE__ . '\\AddressCheck', 'admin_notice'));
        add_action('admin_post_' . AddressCheck::ACTION, array(__NAMESPACE__ . '\\AddressCheck', 'handle'));
        add_action('wp_ajax_' . AddressCheck::ACTION, array(__NAMESPACE__ . '\\AddressCheck', 'dismiss'));
        add_action('rest_api_init', array(__CLASS__, 'register_routes'));
        add_action('template_redirect', array(__CLASS__, 'check_on_return'));
        add_action('admin_notices', array(__NAMESPACE__ . '\\ReviewPrompt', 'rating_notice'));
        add_action('admin_post_' . ReviewPrompt::ACTION, array(__NAMESPACE__ . '\\ReviewPrompt', 'handle'));
        add_action('wp_ajax_' . ReviewPrompt::ACTION, array(__NAMESPACE__ . '\\ReviewPrompt', 'handle_ajax'));
        add_action('admin_enqueue_scripts', array(__NAMESPACE__ . '\\ReviewPrompt', 'enqueue_assets'));
    }

    /** @param array<string, array<string, mixed>> $gateways */
    public static function register_gateway($gateways)
    {
        // Test mode (1.2.3): only shop managers see Caravel Pay at checkout, so a real buyer never reaches a test checkout.
        if (self::test_mode() && !self::test_visible()) {
            return $gateways;
        }
        $label = trim((string) edd_get_option('caravel_pay_checkout_label', ''));
        $gateways[self::GATEWAY] = array(
            'admin_label' => 'Caravel Pay',
            'checkout_label' => '' !== $label ? $label : self::DEFAULT_LABEL,
            'supports' => array(),
        );
        return $gateways;
    }

    /**
     * The checkout area of this gateway: no card fields (payment happens on the hosted page). When the store
     * passes fees to the buyer, one line says so before they continue.
     *
     * @return false
     */
    public static function checkout_notice()
    {
        // A store that doesn't price in US dollars: say that the charge is in US dollars, with an estimate when a rate is at hand.
        $currency = Currency::code(edd_get_currency());
        if (Currency::USD !== $currency && Currency::isSupported($currency)) {
            try {
                $total = function_exists('edd_get_cart_total') ? (float) edd_get_cart_total() : 0.0;
                $line = $total > 0
                    ? self::gateway()->buyerNotice(new Invoice('cart', Invoice::UNPAID, number_format($total, 2, '.', ''), $currency, ''))
                    : Currency::buyerNotice($currency);
            } catch (\Throwable $e) {
                $line = Currency::buyerNotice($currency);
            }
            echo '<p class="caravel-pay-edd-currency">' . esc_html($line) . '</p>';
        }
        $notice = FeeMode::buyerNotice(edd_get_option('caravel_pay_fee_mode', FeeMode::SELLER));
        if ('' !== $notice) {
            echo '<p class="caravel-pay-edd-fees">' . esc_html($notice) . '</p>';
        }
        return false;
    }

    /** @param array<string, string> $sections */
    public static function settings_section($sections)
    {
        $sections[self::GATEWAY] = 'Caravel Pay';
        return $sections;
    }

    /** @param array<string, mixed> $settings */
    public static function settings($settings)
    {
        $settings[self::GATEWAY] = array(
            'caravel_pay_header' => array('id' => 'caravel_pay_header', 'name' => '<strong>Caravel Pay</strong>', 'type' => 'header'),
            'caravel_pay_wallet' => array(
                'id' => 'caravel_pay_wallet',
                'name' => 'Payout wallet (Polygon)',
                'desc' => self::status_html(),
                'type' => 'text',
                'size' => 'regular',
            ),
            'caravel_pay_email' => array(
                'id' => 'caravel_pay_email',
                'name' => 'Contact email',
                'desc' => 'Optional. For operational notices from Caravel Pay. Never used to log in.',
                'type' => 'text',
                'size' => 'regular',
            ),
            'caravel_pay_checkout_label' => array(
                'id' => 'caravel_pay_checkout_label',
                'name' => 'Checkout label',
                'desc' => 'What buyers see at checkout.',
                'type' => 'text',
                'size' => 'regular',
                'std' => self::DEFAULT_LABEL,
            ),
            'caravel_pay_fee_mode' => array(
                'id' => 'caravel_pay_fee_mode',
                'name' => 'Who pays the fees',
                'desc' => esc_html(FeeMode::help() . ' Some payment methods are only shown when the shop pays the fee.'),
                'type' => 'select',
                'options' => FeeMode::labels(),
                'std' => FeeMode::SELLER,
            ),
            'caravel_pay_test_mode' => array(
                'id' => 'caravel_pay_test_mode',
                'name' => 'Test mode',
                'desc' => esc_html('Create test checkouts (no real payment). The payment page shows a test panel instead of payment options: pick paid, underpaid, late or expired, and your store gets the same signed webhooks, marked as test. A test checkout never completes an order (it is noted "TEST — not paid"). While this is on, only shop managers see Caravel Pay at checkout. Turn it off before taking real payments.'),
                'type' => 'checkbox',
            ),
            'caravel_pay_fx_buffer' => array(
                'id' => 'caravel_pay_fx_buffer',
                'name' => Currency::bufferLabel(),
                'desc' => esc_html(Currency::bufferHelp()),
                'type' => 'text',
                'size' => 'small',
                'std' => '0',
            ),
        );
        return $settings;
    }

    /**
     * Connect when the wallet is saved (and on later payments if this fails for a temporary reason).
     *
     * @param mixed $old Previous edd_settings.
     * @param mixed $new New edd_settings.
     */
    public static function settings_saved($old, $new)
    {
        $wallet = is_array($new) && isset($new['caravel_pay_wallet']) ? trim((string) $new['caravel_pay_wallet']) : '';
        if ('' === $wallet) {
            return;
        }
        $before = is_array($old) ? $old : array();
        $changed = !isset($before['caravel_pay_wallet']) || trim((string) $before['caravel_pay_wallet']) !== $wallet
            || (isset($before['caravel_pay_email']) ? $before['caravel_pay_email'] : '') !== (isset($new['caravel_pay_email']) ? $new['caravel_pay_email'] : '');
        $gateway = self::gateway(array('wallet' => $wallet, 'email' => isset($new['caravel_pay_email']) ? (string) $new['caravel_pay_email'] : ''));
        if (!$changed && $gateway->summary()['matches']) {
            return;
        }
        self::connect($gateway);
    }

    /**
     * Connect and leave the outcome for the next admin page.
     *
     * @param Gateway $gateway Gateway.
     * @param bool    $force   Also when the store is already connected with this wallet and address (Reconnect).
     */
    public static function connect(Gateway $gateway, $force = false)
    {
        try {
            $credentials = $gateway->ensureConnected($force);
            AddressCheck::clear();
            set_transient(self::NOTICE, array('success', 'Caravel Pay is connected as ' . $credentials['merchant_id'] . '. Payouts go to ' . $credentials['payout_address'] . '.'), 300);
        } catch (ConnectException $e) {
            set_transient(self::NOTICE, array('error', 'Caravel Pay could not connect: ' . $e->getMessage()), 300);
        }
    }

    /** Test mode (1.2.3): new checkouts are test checkouts (no real payment). */
    public static function test_mode()
    {
        return in_array(edd_get_option('caravel_pay_test_mode', ''), array('1', 1, true, 'on', 'yes'), true);
    }

    /**
     * Who sees Caravel Pay at checkout while test mode is on: shop managers (manage_shop_settings). The filter
     * caravel_pay_edd_test_mode_public can open it on a staging site that real buyers can't reach.
     */
    public static function test_visible()
    {
        $manager = function_exists('current_user_can') && current_user_can('manage_shop_settings');
        return (bool) apply_filters('caravel_pay_edd_test_mode_public', $manager);
    }

    /** Easy Digital Downloads is loaded (its option and order functions exist). */
    public static function edd_active()
    {
        return function_exists('edd_get_option') && function_exists('edd_insert_payment');
    }

    /**
     * 1.2.6: notices stay on the screens they are about (WordPress.org guideline 11): the Plugins screen and
     * Easy Digital Downloads' own admin screens, never the whole dashboard.
     * 1.2.8: without `false`, Easy Digital Downloads also counts the dashboard and the post editor as its own.
     */
    public static function on_notice_screen()
    {
        $screen = function_exists('get_current_screen') ? get_current_screen() : null;
        if (is_object($screen) && isset($screen->id) && in_array($screen->id, array('plugins', 'plugins-network'), true)) {
            return true;
        }
        return function_exists('edd_is_admin_page') && edd_is_admin_page('', '', false);
    }

    public static function missing_edd_notice()
    {
        if (!current_user_can('activate_plugins') || !self::on_notice_screen()) {
            return;
        }
        echo '<div class="notice notice-error"><p>'
            . esc_html('Caravel Pay for Easy Digital Downloads needs Easy Digital Downloads 3.x. Install and activate Easy Digital Downloads to take payments with Caravel Pay.')
            . '</p></div>';
    }

    /**
     * 1.2.7: Easy Digital Downloads hides every notice on its own admin screens that is not marked edd-notice, so these
     * two (test mode, and what saving the wallet did) carry that class.
     */
    public static function admin_notice()
    {
        if (self::test_mode() && current_user_can('manage_shop_settings') && self::on_notice_screen()) {
            echo '<div class="notice edd-notice notice-warning"><p><strong>' . esc_html('Caravel Pay is in test mode.') . '</strong> '
                . esc_html('Only shop managers see it at checkout, and its orders are test orders that are never marked complete. Turn test mode off before taking real payments.') . '</p></div>';
        }
        $notice = get_transient(self::NOTICE);
        if (!is_array($notice) || !current_user_can('manage_shop_settings')) {
            return;
        }
        delete_transient(self::NOTICE);
        echo '<div class="notice edd-notice notice-' . ('success' === $notice[0] ? 'success' : 'error') . ' is-dismissible"><p>' . esc_html($notice[1]) . '</p></div>';
    }

    /**
     * Purchase → pending order → checkout → redirect to the hosted checkout.
     *
     * @param array<string, mixed> $purchase_data
     */
    public static function process_purchase($purchase_data)
    {
        if (self::test_mode() && !self::test_visible()) {
            edd_set_error('caravel_pay_unavailable', 'This payment method is not available yet. Please choose another one.');
            edd_send_back_to_checkout('?payment-mode=' . self::GATEWAY);
            return;
        }
        if (!Currency::isSupported(Currency::code(edd_get_currency()))) {
            edd_set_error('caravel_pay_currency', 'Caravel Pay can\'t take orders in this store\'s currency. Please choose another payment method.');
            edd_send_back_to_checkout('?payment-mode=' . self::GATEWAY);
            return;
        }
        $payment_id = edd_insert_payment(array(
            'price' => $purchase_data['price'],
            'date' => $purchase_data['date'],
            'user_email' => $purchase_data['user_email'],
            'purchase_key' => $purchase_data['purchase_key'],
            'currency' => edd_get_currency(),
            'downloads' => $purchase_data['downloads'],
            'user_info' => $purchase_data['user_info'],
            'cart_details' => $purchase_data['cart_details'],
            'gateway' => self::GATEWAY,
            'status' => 'pending',
        ));
        if (!$payment_id) {
            edd_record_gateway_error('Caravel Pay', 'The order could not be created before payment.');
            edd_set_error('caravel_pay_order', 'Your order could not be created. Please try again.');
            edd_send_back_to_checkout('?payment-mode=' . self::GATEWAY);
            return;
        }
        $ledger = new EddLedger();
        $invoice = $ledger->invoice((string) $payment_id);
        $return_url = add_query_arg('payment_key', rawurlencode((string) $purchase_data['purchase_key']), edd_get_success_page_uri());
        $cancel_url = edd_get_checkout_uri();
        $result = null === $invoice ? array('error' => 'order', 'message' => 'Your order could not be created. Please try again.')
            : self::gateway()->startPayment($invoice, $return_url, $cancel_url);
        $urls = array('site_url' => home_url('/'), 'return_url' => $return_url, 'cancel_url' => $cancel_url, 'callback_url' => self::callback_url());
        if (isset($result['refused'])) {
            AddressCheck::order_refused($result['refused'], $urls);
        }
        if (isset($result['redirect'])) {
            AddressCheck::order_accepted($urls);
            $host = wp_parse_url($result['redirect'], PHP_URL_HOST);
            $allow = static function ($hosts) use ($host) {
                if (is_string($host) && '' !== $host) {
                    $hosts[] = $host;
                }
                return $hosts;
            };
            add_filter('allowed_redirect_hosts', $allow);
            try {
                wp_safe_redirect($result['redirect'], 303);
            } finally {
                remove_filter('allowed_redirect_hosts', $allow);
            }
            edd_die();
            return;
        }
        edd_insert_payment_note($payment_id, 'Caravel Pay: the checkout could not be started (' . $result['error'] . ').');
        edd_set_error('caravel_pay', $result['message']);
        edd_send_back_to_checkout('?payment-mode=' . self::GATEWAY);
    }

    public static function register_routes()
    {
        register_rest_route(self::REST_NAMESPACE, '/webhook', array(
            'methods' => 'POST',
            'callback' => array(__CLASS__, 'webhook'),
            'permission_callback' => '__return_true', // Authenticated by the HMAC over the raw request.
        ));
    }

    /**
     * @param \WP_REST_Request $request
     *
     * @return \WP_REST_Response
     */
    public static function webhook($request)
    {
        $urls = array(
            self::callback_url(),
            untrailingslashit(home_url('/')) . '/wp-json/' . self::REST_NAMESPACE . '/webhook',
            untrailingslashit(home_url('/')) . '/index.php?rest_route=/' . self::REST_NAMESPACE . '/webhook',
        );
        // Caravel Pay waits ten seconds for the answer: give up on a slow request before that, so the webhook is sent again.
        $result = self::gateway(array('timeout' => 8))->handleWebhook((string) $request->get_body(), (array) $request->get_headers(), $urls);
        $response = new \WP_REST_Response($result['body'], $result['status']);
        $response->header('Cache-Control', 'no-store');
        return $response;
    }

    /** On the purchase confirmation page, ask the API (signed) whether a pending order was paid and clear the cart when complete. */
    public static function check_on_return()
    {
        if (!function_exists('edd_is_success_page') || !edd_is_success_page()) {
            return;
        }
        $payment_key = isset($_GET['payment_key']) ? sanitize_text_field(wp_unslash($_GET['payment_key'])) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- buyer returning from external hosted checkout; payment_key is an opaque EDD token used only to trigger a signed API reconciliation check.
        if ('' === $payment_key) {
            return;
        }
        $order_id = edd_get_purchase_id_by_key($payment_key);
        $order = $order_id ? edd_get_order($order_id) : null;
        if ($order && self::GATEWAY === $order->gateway) {
            if ('pending' === $order->status) {
                self::gateway()->reconcile((string) $order_id);
                $order = edd_get_order($order_id);
            }
            if ($order && in_array($order->status, array('complete', 'publish'), true) && function_exists('edd_empty_cart')) {
                edd_empty_cart();
            }
        }
    }

    public static function callback_url()
    {
        return rest_url(self::REST_NAMESPACE . '/webhook');
    }

    /**
     * @param array{wallet?: string, email?: string, timeout?: int} $override Values being saved; seconds to wait for Caravel Pay.
     */
    public static function gateway(array $override = array())
    {
        global $wpdb;
        $config = array(
            'platform' => 'edd',
            'platform_name' => 'EDD',
            'version' => CARAVEL_PAY_EDD_VERSION,
            'payout_address' => isset($override['wallet']) ? $override['wallet'] : trim((string) edd_get_option('caravel_pay_wallet', '')),
            'email' => isset($override['email']) ? $override['email'] : trim((string) edd_get_option('caravel_pay_email', '')),
            // Who pays the fees: the saved select value; anything else (or nothing saved yet) is the default.
            'fee_mode' => (string) edd_get_option('caravel_pay_fee_mode', FeeMode::SELLER),
            // The margin on the converted amount, for a store that doesn't price in US dollars (default 0).
            'fx_buffer' => (string) edd_get_option('caravel_pay_fx_buffer', '0'),
            'test_mode' => self::test_mode(),
            'site_url' => untrailingslashit(preg_replace('/\?.*/s', '', home_url('/'))), // Without a language plugin's ?lang=de: Caravel Pay takes no query here.
            'callback_url' => self::callback_url(),
        );
        if (isset($override['timeout'])) {
            $config['timeout'] = $config['connect_timeout'] = (int) $override['timeout'];
        }
        if (defined('CARAVEL_PAY_API_BASE')) {
            $config['api_base'] = (string) constant('CARAVEL_PAY_API_BASE');
        }
        /**
         * Filters the Caravel Pay gateway configuration (for staging: api_base).
         *
         * @param array $config Gateway configuration.
         */
        $config = apply_filters('caravel_pay_edd_gateway_config', $config);
        return new Gateway(new WpdbStorage($wpdb, $wpdb->prefix . 'caravelpay_edd_'), new EddLedger(), $config);
    }

    /** The wallet saved by PayGate's EDD gateway, read-only, so the admin can paste it. */
    public static function paygate_wallet()
    {
        $settings = function_exists('edd_get_settings') ? edd_get_settings() : array();
        foreach ((array) $settings as $key => $value) {
            if (false !== stripos((string) $key, 'paygate') && is_string($value) && preg_match('/^\s*(0x[0-9a-fA-F]{40})\s*$/D', $value, $match)) {
                return $match[1];
            }
        }
        return '';
    }

    private static function status_html()
    {
        $lines = array('Your Polygon address (0x…). Every payout is sent here, minus the 2% Caravel fee. Saving connects your store to Caravel Pay; a new wallet gets new API keys.');
        try {
            $summary = self::gateway()->summary();
            $lines[] = $summary['connected']
                ? '<strong>Connected</strong> as ' . esc_html($summary['merchant_id']) . ' for ' . esc_html($summary['payout_address']) . ($summary['matches'] ? '.' : '. The wallet or site address changed: it connects again on the next save or payment.')
                : '<strong>Not connected yet.</strong>';
            $address = AddressCheck::check_text();
            if ('' !== $address) {
                $lines[] = esc_html($address);
            }
        } catch (\Throwable $e) {
            $lines[] = 'Connection status unavailable.';
        }
        $paygate = self::paygate_wallet();
        if ('' !== $paygate) {
            $lines[] = 'Your PayGate gateway pays out to ' . esc_html($paygate) . '. Paste it above to keep the same wallet.';
        }
        $lines[] = 'A store in US dollars is charged as it is. A store in EUR, GBP or another supported currency is converted to US dollars when the buyer pays.';
        return implode('<br>', $lines);
    }
}
