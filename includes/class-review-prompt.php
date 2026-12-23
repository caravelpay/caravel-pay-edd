<?php
/**
 * Non-intrusive, honest WordPress.org review request for Caravel Pay for Easy Digital Downloads.
 *
 * - Counts real (not test) EDD orders completed by Caravel Pay (autoload-off option, capped).
 * - Triggers after (>=3 paid orders AND >=3 days since first) OR (>=5 paid orders).
 * - Shown ONLY to shop managers (manage_shop_settings), ONLY on:
 *   1) Downloads > Settings > Payments > Caravel Pay,
 *   2) the EDD Orders list (page=edd-payment-history), or
 *   3) the detail screen of a completed Caravel Pay EDD order.
 *   Never on the WordPress dashboard, Plugins screen, or other admin pages.
 * - Passive page renders never mutate stored state. State changes only on an explicit merchant action:
 *   "Write a review on WordPress.org" or "Don't ask again" permanently closes it;
 *   "Not now" or WordPress's native notice dismiss button snoozes it for 30 days, at most twice before closing permanently.
 * - Entirely local: zero remote calls are made for counting or rendering.
 *
 * @package CaravelPayEdd
 */

namespace CaravelPay\Edd;

if (!defined('ABSPATH')) {
    exit;
}

final class ReviewPrompt
{
    /** Option (autoload off): array{count:int,first:int} real (not test) orders completed by Caravel Pay. */
    const PAID = 'caravel_pay_edd_paid_orders';
    /** Option (autoload off): array{shown:int,last:int,done:bool} review request state. */
    const RATING = 'caravel_pay_edd_rating_request';
    const RATING_ORDERS = 3;
    const RATING_AFTER = 259200; // 3 days after first paid order.
    const RATING_FAST_ORDERS = 5; // Active stores qualify at 5 paid orders without waiting 3 days.
    const RATING_AGAIN = 2592000; // 30 days between explicit snoozes.
    const RATING_MAX = 2;
    const COUNT_CAP = 100;
    const ACTION = 'caravel_pay_edd_rating';
    const REVIEW_URL = 'https://wordpress.org/support/plugin/caravel-pay-edd/reviews/#new-post';

    /**
     * Record a real (not test) Caravel Pay EDD order that just completed.
     *
     * @param array<string, mixed> $checkout Verified checkout payload.
     */
    public static function record_paid(array $checkout = array())
    {
        if (!empty($checkout['test'])) {
            return;
        }
        $state = get_option(self::PAID, null);
        if (!is_array($state)) {
            $state = self::count_paid_orders();
        } else {
            $state = self::normalize($state);
        }
        $state['count'] = min(self::COUNT_CAP, $state['count'] + 1);
        if ($state['first'] < 1) {
            $state['first'] = time();
        }
        update_option(self::PAID, $state, false);
    }

    /**
     * Store's paid Caravel Pay EDD orders (count and first paid unix timestamp).
     * Backfilled once from EDD orders if no option exists yet, then maintained by record_paid().
     *
     * @return array{count:int,first:int}
     */
    public static function paid()
    {
        $state = get_option(self::PAID, null);
        if (is_array($state)) {
            return self::normalize($state);
        }
        $state = self::count_paid_orders();
        update_option(self::PAID, $state, false);
        return $state;
    }

    /**
     * One-time backfill of up to 10 oldest verified Caravel Pay sales in EDD 3.x: sales only (EDD keeps each refund
     * as its own order, complete and with the same gateway), and only orders backed by an applied live Caravel Pay
     * checkout. Paginates (bounded) so earlier ineligible/manual orders do not hide genuine payments.
     *
     * @return array{count:int,first:int}
     */
    public static function count_paid_orders()
    {
        $count = 0;
        $first = 0;
        if (function_exists('edd_get_orders')) {
            $target = 10;
            $batch = 25;
            $max_pages = 20;
            for ($page = 0; $page < $max_pages && $count < $target; $page++) {
                $orders = edd_get_orders(array(
                    'type' => 'sale',
                    'gateway' => Plugin::GATEWAY,
                    'status__in' => array('complete', 'publish'),
                    'number' => $batch,
                    'offset' => $page * $batch,
                    'orderby' => 'date_created',
                    'order' => 'ASC',
                ));
                if (!is_array($orders) || empty($orders)) {
                    break;
                }
                foreach ($orders as $order) {
                    if (!is_object($order) || !self::paid_with_caravel($order)) {
                        continue;
                    }
                    $count++;
                    $ts = self::order_timestamp($order);
                    if ($ts > 0 && (0 === $first || $ts < $first)) {
                        $first = $ts;
                    }
                    if ($count >= $target) {
                        break;
                    }
                }
                if (count($orders) < $batch) {
                    break;
                }
            }
        }
        if ($count > 0 && 0 === $first) {
            $first = time();
        }
        return array('count' => min(self::COUNT_CAP, $count), 'first' => $first);
    }

    /**
     * @param object $order EDD order object.
     * @return int
     */
    private static function order_timestamp($order)
    {
        foreach (array('date_completed', 'date_created') as $prop) {
            if (isset($order->$prop) && is_string($order->$prop) && '' !== $order->$prop) {
                $ts = strtotime($order->$prop . ' UTC');
                if (false !== $ts && $ts > 0) {
                    return (int) $ts;
                }
            }
        }
        return 0;
    }

    /**
     * A sale that Caravel Pay completed: EDD recorded the sale as complete/publish with a transaction id,
     * and Caravel Pay's own checkouts table has an applied live (non-test) paid checkout for that order.
     * Manually created or completed orders (even with a manually entered transaction id) and test checkouts do not count.
     *
     * @param mixed $order EDD order object.
     * @return bool
     */
    private static function paid_with_caravel($order)
    {
        return is_object($order)
            && isset($order->id, $order->gateway, $order->status)
            && Plugin::GATEWAY === (string) $order->gateway
            && (!isset($order->type) || 'sale' === (string) $order->type)
            && in_array((string) $order->status, array('complete', 'publish'), true)
            && (!function_exists('edd_get_payment_transaction_id') || '' !== (string) edd_get_payment_transaction_id((int) $order->id))
            && self::has_applied_live_checkout((int) $order->id);
    }

    /**
     * @param int $order_id EDD order id.
     * @return bool
     */
    private static function has_applied_live_checkout($order_id)
    {
        if ($order_id < 1) {
            return false;
        }
        global $wpdb;
        if (!is_object($wpdb) || !isset($wpdb->prefix)) {
            return false;
        }
        try {
            $storage = new WpdbStorage($wpdb, $wpdb->prefix . 'caravelpay_edd_');
            return $storage->hasAppliedLiveCheckout((string) $order_id);
        } catch (\Throwable $e) {
            return false;
        }
    }

    /**
     * @param array<string, mixed> $state
     * @return array{count:int,first:int}
     */
    private static function normalize(array $state)
    {
        return array(
            'count' => isset($state['count']) ? max(0, min(self::COUNT_CAP, (int) $state['count'])) : 0,
            'first' => isset($state['first']) ? max(0, (int) $state['first']) : 0,
        );
    }

    /**
     * Where the review request may appear on this admin page load:
     * 'settings' (Caravel Pay EDD gateway settings), 'orders' (EDD Orders list),
     * 'order' (single completed Caravel Pay EDD order), or '' anywhere else.
     *
     * @return array{screen:string,order:int}
     */
    public static function rating_screen()
    {
        $none = array('screen' => '', 'order' => 0);
        // phpcs:disable WordPress.Security.NonceVerification.Recommended -- display only.
        $page = isset($_GET['page']) ? sanitize_key(wp_unslash($_GET['page'])) : '';
        $tab = isset($_GET['tab']) ? sanitize_key(wp_unslash($_GET['tab'])) : '';
        $section = isset($_GET['section']) ? sanitize_key(wp_unslash($_GET['section'])) : '';
        $view = isset($_GET['view']) ? sanitize_key(wp_unslash($_GET['view'])) : '';
        $order_id = isset($_GET['id']) ? absint(wp_unslash($_GET['id'])) : 0;
        // phpcs:enable WordPress.Security.NonceVerification.Recommended

        if ('edd-settings' === $page && 'gateways' === $tab && Plugin::GATEWAY === $section) {
            return array('screen' => 'settings', 'order' => 0);
        }
        if ('edd-payment-history' === $page) {
            if ('' === $view) {
                return array('screen' => 'orders', 'order' => 0);
            }
            if ('view-order-details' === $view && $order_id > 0 && function_exists('edd_get_order') && self::paid_with_caravel(edd_get_order($order_id))) {
                return array('screen' => 'order', 'order' => $order_id);
            }
        }
        return $none;
    }

    /**
     * Whether the small admin stylesheet/script is needed on this page load.
     *
     * @return bool
     */
    public static function assets_needed()
    {
        return function_exists('current_user_can')
            && current_user_can('manage_shop_settings')
            && '' !== self::rating_screen()['screen']
            && self::rating_due();
    }

    /**
     * Enqueue local stylesheet and dismiss script only on loads that render this notice or the one about the shop's address.
     */
    public static function enqueue_assets()
    {
        if (!self::assets_needed() && '' === AddressCheck::notice_origin()) {
            return;
        }
        wp_enqueue_style('caravel-pay-edd-admin', plugins_url('assets/admin.css', CARAVEL_PAY_EDD_FILE), array(), CARAVEL_PAY_EDD_VERSION);
        wp_enqueue_script('caravel-pay-edd-admin', plugins_url('assets/admin.js', CARAVEL_PAY_EDD_FILE), array(), CARAVEL_PAY_EDD_VERSION, true);
    }

    /**
     * Whether the review request is due right now.
     *
     * @param int|null $now Unix timestamp.
     * @return bool
     */
    public static function rating_due($now = null)
    {
        $now = null === $now ? time() : (int) $now;
        $paid = self::paid();
        $eligible = $paid['count'] >= self::RATING_FAST_ORDERS
            || ($paid['count'] >= self::RATING_ORDERS && $paid['first'] >= 1 && $now - $paid['first'] >= self::RATING_AFTER);
        if (!$eligible || AddressCheck::shop_refused()) {
            return false; // Not while Caravel Pay refuses this store's address: first things first.
        }
        $state = self::rating_state();
        if ($state['done'] || $state['shown'] >= self::RATING_MAX) {
            return false;
        }
        return 0 === $state['shown'] || $now - $state['last'] >= self::RATING_AGAIN;
    }

    /**
     * @return array{shown:int,last:int,done:bool}
     */
    public static function rating_state()
    {
        $state = get_option(self::RATING, array());
        $state = is_array($state) ? $state : array();
        return array(
            'shown' => isset($state['shown']) ? max(0, (int) $state['shown']) : 0,
            'last' => isset($state['last']) ? max(0, (int) $state['last']) : 0,
            'done' => !empty($state['done']),
        );
    }

    /**
     * admin_notices callback. Never mutates state on passive renders.
     */
    public static function rating_notice()
    {
        if (!function_exists('current_user_can') || !current_user_can('manage_shop_settings')) {
            return;
        }
        $where = self::rating_screen();
        if ('' === $where['screen'] || !self::rating_due()) {
            return;
        }
        $state = self::rating_state();
        ?>
        <div class="notice edd-notice notice-info is-dismissible caravel-pay-edd-rating" data-dismiss-url="<?php echo esc_url(self::dismiss_url()); ?>">
            <p><strong><?php echo esc_html('Is Caravel Pay working for your store?'); ?></strong>
                <?php
                echo esc_html(sprintf('Your store has had %d or more paid orders through Caravel Pay.', self::RATING_ORDERS));
                echo ' ' . esc_html('If you have a minute, an honest review on WordPress.org, good or bad, helps other store owners decide whether it suits them.');
                ?>
            </p>
            <p class="caravel-pay-edd-rating__actions">
                <a class="button button-primary caravel-pay-edd-rating__review" href="<?php echo esc_url(self::choice_url('review', $where)); ?>" target="_blank" rel="noopener noreferrer"><?php echo esc_html('Write a review on WordPress.org'); ?></a>
                <?php if ($state['shown'] + 1 < self::RATING_MAX) : ?>
                    <a class="button" href="<?php echo esc_url(self::choice_url('later', $where)); ?>"><?php echo esc_html('Not now'); ?></a>
                <?php endif; ?>
                <a class="button-link" href="<?php echo esc_url(self::choice_url('never', $where)); ?>"><?php echo esc_html('Don\'t ask again'); ?></a>
            </p>
        </div>
        <?php
    }

    /** @return string */
    private static function dismiss_url()
    {
        return wp_nonce_url(admin_url('admin-ajax.php?action=' . self::ACTION . '&choice=later'), self::ACTION);
    }

    /**
     * @param string                          $choice review, later or never.
     * @param array{screen:string,order:int} $where  Where the notice was shown.
     * @return string
     */
    private static function choice_url($choice, array $where = array('screen' => 'settings', 'order' => 0))
    {
        $back = '';
        if ('orders' === $where['screen']) {
            $back = '&back=orders';
        } elseif ('order' === $where['screen']) {
            $back = '&back=order&order=' . (int) $where['order'];
        }
        return wp_nonce_url(admin_url('admin-post.php?action=' . self::ACTION . '&choice=' . $choice . $back), self::ACTION);
    }

    /**
     * Fixed-allowlist return URL for "Not now" and "Don't ask again" (never an arbitrary request URL).
     *
     * @return string
     */
    private static function back_url()
    {
        // phpcs:disable WordPress.Security.NonceVerification.Recommended -- nonce verified in handle().
        $back = isset($_GET['back']) ? sanitize_key(wp_unslash($_GET['back'])) : '';
        $order_id = isset($_GET['order']) ? absint(wp_unslash($_GET['order'])) : 0;
        // phpcs:enable WordPress.Security.NonceVerification.Recommended
        if ('order' === $back && $order_id > 0) {
            return admin_url('edit.php?post_type=download&page=edd-payment-history&view=view-order-details&id=' . $order_id);
        }
        if ('order' === $back || 'orders' === $back) {
            return admin_url('edit.php?post_type=download&page=edd-payment-history');
        }
        return admin_url('edit.php?post_type=download&page=edd-settings&tab=gateways&section=' . Plugin::GATEWAY);
    }

    /**
     * Apply an explicit merchant choice.
     *
     * @param string $choice review, later or never.
     * @return array{shown:int,last:int,done:bool}
     */
    private static function apply_choice($choice)
    {
        $state = self::rating_state();
        if ('later' === $choice) {
            $state['shown']++;
            $state['last'] = time();
            if ($state['shown'] >= self::RATING_MAX) {
                $state['done'] = true;
            }
        } elseif ('review' === $choice || 'never' === $choice) {
            $state['done'] = true;
        } else {
            return $state;
        }
        update_option(self::RATING, $state, false);
        return $state;
    }

    /**
     * admin-post handler for review / later / never.
     */
    public static function handle()
    {
        if (!current_user_can('manage_shop_settings')) {
            wp_die(esc_html('You are not allowed to do this.'), '', array('response' => 403));
        }
        check_admin_referer(self::ACTION);
        $choice = isset($_GET['choice']) ? sanitize_key(wp_unslash($_GET['choice'])) : '';
        self::apply_choice($choice);
        if ('review' === $choice) {
            add_filter('allowed_redirect_hosts', array(__CLASS__, 'allow_review_host'));
            try {
                wp_safe_redirect(self::REVIEW_URL);
            } finally {
                remove_filter('allowed_redirect_hosts', array(__CLASS__, 'allow_review_host'));
            }
            exit;
        }
        wp_safe_redirect(self::back_url());
        exit;
    }

    /**
     * wp_ajax handler for WordPress's native notice dismiss button (snoozes like "Not now").
     */
    public static function handle_ajax()
    {
        if (!current_user_can('manage_shop_settings')) {
            wp_send_json_error(array('message' => 'You are not allowed to do this.'), 403);
        }
        check_ajax_referer(self::ACTION, '_wpnonce');
        $choice = isset($_GET['choice']) ? sanitize_key(wp_unslash($_GET['choice'])) : 'later';
        if ('' === $choice) {
            $choice = 'later';
        }
        if (!in_array($choice, array('later', 'never', 'review'), true)) {
            wp_send_json_error(array('message' => 'Invalid Caravel Pay request.'), 400);
        }
        wp_send_json_success(self::apply_choice($choice));
    }

    /**
     * @param string[] $hosts Allowed redirect hosts.
     * @return string[]
     */
    public static function allow_review_host($hosts)
    {
        $hosts[] = 'wordpress.org';
        return $hosts;
    }
}
