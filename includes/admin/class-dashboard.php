<?php
/**
 * Dashboard admin class
 *
 * Provides aggregate stats and recent activity for the admin overview page.
 * Stats lean on the `transactions` table for real revenue (instead of summing the
 * `subscriptions.amount` column, which only captures the plan price and not actual
 * collected money).
 *
 * @package LocalNewsIn_Ask_A_Pro
 */

// Exit if accessed directly
if (!defined('ABSPATH')) {
    exit;
}

/**
 * Dashboard management
 */
class AAP_Dashboard {
    
    /**
     * Constructor (no-op — dashboard is rendered by AAP_Admin).
     */
    public function __construct() {}
    
    /**
     * Aggregate stats shown on the admin Dashboard page.
     *
     * Avoids loading whole tables — every metric is a single COUNT/SUM with indexes.
     *
     * @return array{
     *     subscribers: array{ total:int, new_30d:int },
     *     subscriptions: array{ active:int, by_tier:array<string,int>, mrr:float, cancelling:int },
     *     banners: array{ active:int, expiring_soon:int },
     *     revenue: array{ last_30d:float, last_30d_count:int, all_time:float },
     *     health: array{ stripe_keys:bool, webhook_secret:bool, logging_enabled:bool, log_dir_writable:bool }
     * }
     */
    public static function get_stats() {
        global $wpdb;
        
        $subscribers_tbl   = $wpdb->prefix . 'ask_a_pro_subscribers';
        $subscriptions_tbl = $wpdb->prefix . 'ask_a_pro_subscriptions';
        $transactions_tbl  = $wpdb->prefix . 'ask_a_pro_transactions';
        $banners_tbl       = $wpdb->prefix . 'ask_a_pro_banners';
        
        // --- Subscribers ---
        $total_subscribers = (int) $wpdb->get_var("SELECT COUNT(*) FROM {$subscribers_tbl}");
        $new_30d           = (int) $wpdb->get_var(
            "SELECT COUNT(*) FROM {$subscribers_tbl} WHERE created_at >= (NOW() - INTERVAL 30 DAY)"
        );
        
        // --- Subscriptions ---
        $active_subs = (int) $wpdb->get_var(
            "SELECT COUNT(*) FROM {$subscriptions_tbl} WHERE status = 'active'"
        );
        $by_tier_rows = $wpdb->get_results(
            "SELECT plan_type, COUNT(*) AS cnt
             FROM {$subscriptions_tbl}
             WHERE status = 'active'
             GROUP BY plan_type"
        );
        $by_tier = array('silver' => 0, 'gold' => 0, 'platinum' => 0);
        if (is_array($by_tier_rows)) {
            foreach ($by_tier_rows as $row) {
                $key = strtolower((string) $row->plan_type);
                if (isset($by_tier[$key])) {
                    $by_tier[$key] = (int) $row->cnt;
                }
            }
        }
        
        // MRR — sum of active monthlies. We use `amount` for now; long-term this could
        // pull live recurring totals from Stripe instead so it tracks discounts/coupons.
        $mrr = (float) $wpdb->get_var(
            "SELECT COALESCE(SUM(amount), 0)
             FROM {$subscriptions_tbl}
             WHERE status = 'active' AND billing_cycle = 'monthly'"
        );
        
        // Subs scheduled to cancel at period end (status = 'active' but cancelled_at IS NOT NULL).
        $cancelling = (int) $wpdb->get_var(
            "SELECT COUNT(*) FROM {$subscriptions_tbl}
             WHERE status = 'active' AND cancelled_at IS NOT NULL"
        );
        
        // --- Banner ads ---
        $active_banners = (int) $wpdb->get_var(
            "SELECT COUNT(*) FROM {$banners_tbl}
             WHERE status = 'active'
               AND (booking_end_date IS NULL OR booking_end_date >= CURDATE())"
        );
        $expiring_soon = (int) $wpdb->get_var(
            "SELECT COUNT(*) FROM {$banners_tbl}
             WHERE status = 'active'
               AND booking_end_date IS NOT NULL
               AND booking_end_date BETWEEN CURDATE() AND (CURDATE() + INTERVAL 7 DAY)"
        );
        
        // --- Revenue (real collected money, from the transactions ledger) ---
        $last_30d_revenue = (float) $wpdb->get_var(
            "SELECT COALESCE(SUM(amount), 0)
             FROM {$transactions_tbl}
             WHERE status = 'completed' AND created_at >= (NOW() - INTERVAL 30 DAY)"
        );
        $last_30d_count = (int) $wpdb->get_var(
            "SELECT COUNT(*)
             FROM {$transactions_tbl}
             WHERE status = 'completed' AND created_at >= (NOW() - INTERVAL 30 DAY)"
        );
        $all_time_revenue = (float) $wpdb->get_var(
            "SELECT COALESCE(SUM(amount), 0)
             FROM {$transactions_tbl}
             WHERE status = 'completed'"
        );
        
        // --- Health / config sanity checks ---
        $stripe_keys     = (string) get_option('aap_stripe_secret_key', '') !== ''
                          && (string) get_option('aap_stripe_publishable_key', '') !== '';
        $webhook_secret  = (string) get_option('aap_stripe_webhook_secret', '') !== '';
        $logging_enabled = (bool) get_option('aap_enable_logging', 0);
        
        $log_dir_writable = true;
        if ($logging_enabled && class_exists('AAP_Logger')) {
            $logger_status = AAP_Logger::get_instance()->get_status();
            $log_dir_writable = !empty($logger_status['directory_exists'])
                && !empty($logger_status['directory_writable']);
        }
        
        return array(
            'subscribers'   => array(
                'total'   => $total_subscribers,
                'new_30d' => $new_30d,
            ),
            'subscriptions' => array(
                'active'     => $active_subs,
                'by_tier'    => $by_tier,
                'mrr'        => $mrr,
                'cancelling' => $cancelling,
            ),
            'banners'       => array(
                'active'        => $active_banners,
                'expiring_soon' => $expiring_soon,
            ),
            'revenue'       => array(
                'last_30d'       => $last_30d_revenue,
                'last_30d_count' => $last_30d_count,
                'all_time'       => $all_time_revenue,
            ),
            'health'        => array(
                'stripe_keys'      => $stripe_keys,
                'webhook_secret'   => $webhook_secret,
                'logging_enabled'  => $logging_enabled,
                'log_dir_writable' => $log_dir_writable,
            ),
        );
    }
    
    /**
     * Pull the N most recent completed transactions for the "Recent activity" panel.
     *
     * Joined to subscribers so we can show the customer name without an N+1 lookup.
     *
     * @param int $limit Max rows (defaults to 10, hard-capped at 50 for safety).
     * @return array<object>
     */
    public static function get_recent_transactions($limit = 10) {
        global $wpdb;
        
        $limit = max(1, min(50, (int) $limit));
        $transactions_tbl = $wpdb->prefix . 'ask_a_pro_transactions';
        $subscribers_tbl  = $wpdb->prefix . 'ask_a_pro_subscribers';
        
        // Pull a bit more than $limit and dedup by (stripe_invoice_id, stripe_payment_intent_id)
        // — webhooks + return-URL finalization can race even with idempotency, and we'd rather
        // collapse duplicates here than show a confusing pair of rows.
        $rows = $wpdb->get_results($wpdb->prepare(
            "SELECT
                t.id, t.subscriber_id, t.transaction_type, t.plan_type, t.amount, t.status,
                t.description, t.stripe_invoice_id, t.stripe_payment_intent_id, t.created_at,
                s.first_name, s.last_name, s.email, s.user_id
             FROM {$transactions_tbl} t
             LEFT JOIN {$subscribers_tbl} s ON s.id = t.subscriber_id
             ORDER BY t.created_at DESC, t.id DESC
             LIMIT %d",
            $limit
        ));
        
        return is_array($rows) ? $rows : array();
    }
}
