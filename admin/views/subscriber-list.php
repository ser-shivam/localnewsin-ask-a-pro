<?php
/**
 * Subscribers admin view.
 *
 * Server-side paginated, searchable list of subscribers joined to their latest
 * subscription row. Inline plan-change UI offers three modes:
 *   • Sync to Stripe   — runs the real proration upgrade against Stripe
 *   • Comp / no billing — DB-only override (for grandfathered customers)
 *   • Cancel in Stripe — schedules cancellation at period end
 *
 * @package LocalNewsIn_Ask_A_Pro
 */

if (!defined('ABSPATH')) {
    exit;
}

global $wpdb;
$subscribers_table   = $wpdb->prefix . 'ask_a_pro_subscribers';
$subscriptions_table = $wpdb->prefix . 'ask_a_pro_subscriptions';

// ---------------------------------------------------------------------------
// Filters from the query string. Sanitized once, reused everywhere.
// ---------------------------------------------------------------------------
$search        = isset($_GET['s']) ? sanitize_text_field(wp_unslash($_GET['s'])) : '';
$plan_filter   = isset($_GET['plan_filter']) ? sanitize_key((string) $_GET['plan_filter']) : '';
$status_filter = isset($_GET['status_filter']) ? sanitize_key((string) $_GET['status_filter']) : '';
$paged         = isset($_GET['paged']) ? max(1, (int) $_GET['paged']) : 1;
$per_page      = 25;
$offset        = ($paged - 1) * $per_page;

$valid_plans   = array('silver', 'gold', 'platinum');
if (!in_array($plan_filter, $valid_plans, true)) {
    $plan_filter = '';
}
$valid_statuses = array('active', 'past_due', 'cancelled', 'none');
if (!in_array($status_filter, $valid_statuses, true)) {
    $status_filter = '';
}

// ---------------------------------------------------------------------------
// Build the list query (count + page) with the same JOIN+filters.
//
// We keep the existing "latest subscription per subscriber via MAX(id)" pattern
// because it matches what was on screen before, but the WHERE goes on the joined
// row when relevant (plan / status filters), and the search runs on subscribers.
// ---------------------------------------------------------------------------
$where_clauses = array('1=1');
$params        = array();

if ($search !== '') {
    $like            = '%' . $wpdb->esc_like($search) . '%';
    $where_clauses[] = '(s.first_name LIKE %s OR s.last_name LIKE %s OR s.email LIKE %s OR CONCAT(s.first_name, " ", s.last_name) LIKE %s)';
    array_push($params, $like, $like, $like, $like);
}
if ($plan_filter !== '') {
    $where_clauses[] = 'sub.plan_type = %s';
    $params[]        = $plan_filter;
}
if ($status_filter === 'none') {
    $where_clauses[] = 'sub.id IS NULL';
} elseif ($status_filter !== '') {
    $where_clauses[] = 'sub.status = %s';
    $params[]        = $status_filter;
}

$where_sql = implode(' AND ', $where_clauses);

// Build the latest-subscription subquery once.
$latest_sub_sql = "
    SELECT sub1.*
    FROM {$subscriptions_table} sub1
    INNER JOIN (
        SELECT subscriber_id, MAX(id) AS max_id
        FROM {$subscriptions_table}
        WHERE status IN ('active', 'past_due', 'cancelled')
        GROUP BY subscriber_id
    ) sub2
       ON sub1.subscriber_id = sub2.subscriber_id
      AND sub1.id = sub2.max_id
";

// Count for pagination.
$count_sql = "
    SELECT COUNT(*)
    FROM {$subscribers_table} s
    LEFT JOIN ({$latest_sub_sql}) sub ON s.id = sub.subscriber_id
    WHERE {$where_sql}
";
$total_items = empty($params)
    ? (int) $wpdb->get_var($count_sql)
    : (int) $wpdb->get_var($wpdb->prepare($count_sql, $params));

// Page query.
$list_sql = "
    SELECT s.*,
           sub.id                     AS subscription_id,
           sub.plan_type,
           sub.status                 AS subscription_status,
           sub.amount,
           sub.expires_at,
           sub.cancelled_at,
           sub.stripe_subscription_id,
           sub.stripe_customer_id,
           sub.started_at             AS subscription_started_at
    FROM {$subscribers_table} s
    LEFT JOIN ({$latest_sub_sql}) sub ON s.id = sub.subscriber_id
    WHERE {$where_sql}
    ORDER BY s.created_at DESC
    LIMIT %d OFFSET %d
";

$page_params  = array_merge($params, array($per_page, $offset));
$subscribers  = $wpdb->get_results($wpdb->prepare($list_sql, $page_params));
$total_pages  = max(1, (int) ceil($total_items / $per_page));

// One nonce per page render — every row reuses it.
$plan_nonce = wp_create_nonce('aap_admin_nonce');

$plans = AAP_Subscription_Manager::get_all_plans();

$base_query_args = array_filter(array(
    'page'          => 'ask-a-pro-subscribers',
    's'             => $search,
    'plan_filter'   => $plan_filter,
    'status_filter' => $status_filter,
), static function ($v) { return $v !== '' && $v !== null; });
?>
<div class="wrap aap-admin-subscribers">
    <h1 class="wp-heading-inline"><?php esc_html_e('Subscribers', 'localnewsin-ask-a-pro'); ?></h1>
    <span class="aap-subtitle">
        <?php
        printf(
            esc_html(
                /* translators: 1: total subscribers shown 2: total in DB */
                _n('%1$s subscriber', '%1$s subscribers', $total_items, 'localnewsin-ask-a-pro')
            ),
            number_format_i18n($total_items)
        );
        ?>
    </span>
    <hr class="wp-header-end">
    
    <div id="aap-admin-notices-container" style="margin: 12px 0 0 0;"></div>
    
    <form method="get" class="aap-admin-filters">
        <input type="hidden" name="page" value="ask-a-pro-subscribers">
        
        <p class="search-box">
            <label class="screen-reader-text" for="aap-subscriber-search"><?php esc_html_e('Search subscribers', 'localnewsin-ask-a-pro'); ?></label>
            <input type="search" id="aap-subscriber-search" name="s" value="<?php echo esc_attr($search); ?>" placeholder="<?php esc_attr_e('Name or email…', 'localnewsin-ask-a-pro'); ?>">
            
            <select name="plan_filter">
                <option value=""><?php esc_html_e('Any plan', 'localnewsin-ask-a-pro'); ?></option>
                <?php foreach ($valid_plans as $plan_key) : ?>
                    <option value="<?php echo esc_attr($plan_key); ?>" <?php selected($plan_filter, $plan_key); ?>>
                        <?php echo esc_html(ucfirst($plan_key)); ?>
                    </option>
                <?php endforeach; ?>
            </select>
            
            <select name="status_filter">
                <option value=""><?php esc_html_e('Any status', 'localnewsin-ask-a-pro'); ?></option>
                <option value="active"    <?php selected($status_filter, 'active'); ?>><?php esc_html_e('Active', 'localnewsin-ask-a-pro'); ?></option>
                <option value="past_due"  <?php selected($status_filter, 'past_due'); ?>><?php esc_html_e('Past due', 'localnewsin-ask-a-pro'); ?></option>
                <option value="cancelled" <?php selected($status_filter, 'cancelled'); ?>><?php esc_html_e('Cancelled', 'localnewsin-ask-a-pro'); ?></option>
                <option value="none"      <?php selected($status_filter, 'none'); ?>><?php esc_html_e('No subscription', 'localnewsin-ask-a-pro'); ?></option>
            </select>
            
            <button type="submit" class="button"><?php esc_html_e('Filter', 'localnewsin-ask-a-pro'); ?></button>
            <?php if ($search !== '' || $plan_filter !== '' || $status_filter !== '') : ?>
                <a href="<?php echo esc_url(admin_url('admin.php?page=ask-a-pro-subscribers')); ?>" class="button-link"><?php esc_html_e('Clear filters', 'localnewsin-ask-a-pro'); ?></a>
            <?php endif; ?>
        </p>
    </form>
    
    <table class="wp-list-table widefat fixed striped aap-subscribers-table">
        <thead>
            <tr>
                <th scope="col" class="aap-col-id"><?php esc_html_e('ID', 'localnewsin-ask-a-pro'); ?></th>
                <th scope="col"><?php esc_html_e('Name', 'localnewsin-ask-a-pro'); ?></th>
                <th scope="col"><?php esc_html_e('Email', 'localnewsin-ask-a-pro'); ?></th>
                <th scope="col" class="aap-col-plan"><?php esc_html_e('Plan & change mode', 'localnewsin-ask-a-pro'); ?></th>
                <th scope="col"><?php esc_html_e('Status', 'localnewsin-ask-a-pro'); ?></th>
                <th scope="col"><?php esc_html_e('Amount', 'localnewsin-ask-a-pro'); ?></th>
                <th scope="col"><?php esc_html_e('Next billing', 'localnewsin-ask-a-pro'); ?></th>
                <th scope="col" class="aap-col-stripe"><?php esc_html_e('Stripe', 'localnewsin-ask-a-pro'); ?></th>
                <th scope="col"><?php esc_html_e('Actions', 'localnewsin-ask-a-pro'); ?></th>
            </tr>
        </thead>
        <tbody>
            <?php if (empty($subscribers)) : ?>
                <tr>
                    <td colspan="9">
                        <div class="aap-empty-state">
                            <?php if ($search !== '' || $plan_filter !== '' || $status_filter !== '') : ?>
                                <p><?php esc_html_e('No subscribers match those filters.', 'localnewsin-ask-a-pro'); ?></p>
                                <p>
                                    <a href="<?php echo esc_url(admin_url('admin.php?page=ask-a-pro-subscribers')); ?>" class="button"><?php esc_html_e('Clear filters', 'localnewsin-ask-a-pro'); ?></a>
                                </p>
                            <?php else : ?>
                                <p><?php esc_html_e('No subscribers yet — once someone signs up they will appear here.', 'localnewsin-ask-a-pro'); ?></p>
                            <?php endif; ?>
                        </div>
                    </td>
                </tr>
            <?php else : ?>
                <?php foreach ($subscribers as $subscriber) :
                    $user_deleted = false;
                    if (!empty($subscriber->user_id)) {
                        $user_deleted = !AAP_User_Cleanup::user_exists($subscriber->user_id);
                    }
                    
                    $current_plan       = (string) ($subscriber->plan_type ?? '');
                    $status             = (string) ($subscriber->subscription_status ?? 'none');
                    $has_stripe_sub     = !empty($subscriber->stripe_subscription_id);
                    $is_comped          = !$has_stripe_sub && $current_plan !== '' && $status === 'active';
                    $cancel_at_pe       = !empty($subscriber->cancelled_at) && $status === 'active';
                    
                    $name = trim((string) ($subscriber->first_name ?? '') . ' ' . (string) ($subscriber->last_name ?? ''));
                    if ($name === '') {
                        $name = (string) $subscriber->email;
                    }
                ?>
                    <tr data-subscriber-id="<?php echo (int) $subscriber->id; ?>">
                        <td><?php echo (int) $subscriber->id; ?></td>
                        
                        <td>
                            <strong><?php echo esc_html($name); ?></strong>
                            <?php if ($user_deleted) : ?>
                                <br>
                                <span class="aap-pill aap-pill--failed" title="<?php esc_attr_e('WordPress user has been deleted', 'localnewsin-ask-a-pro'); ?>">
                                    <?php esc_html_e('User deleted', 'localnewsin-ask-a-pro'); ?>
                                </span>
                            <?php endif; ?>
                            <?php if ($is_comped) : ?>
                                <br>
                                <span class="aap-pill aap-pill--comp" title="<?php esc_attr_e('Plan is set in our database but not billed by Stripe.', 'localnewsin-ask-a-pro'); ?>">
                                    <?php esc_html_e('Comp / no billing', 'localnewsin-ask-a-pro'); ?>
                                </span>
                            <?php endif; ?>
                            <?php if ($cancel_at_pe) : ?>
                                <br>
                                <span class="aap-pill aap-pill--pending" title="<?php esc_attr_e('Stripe subscription will end at the next billing date.', 'localnewsin-ask-a-pro'); ?>">
                                    <?php esc_html_e('Cancels at period end', 'localnewsin-ask-a-pro'); ?>
                                </span>
                            <?php endif; ?>
                        </td>
                        
                        <td><?php echo esc_html((string) $subscriber->email); ?></td>
                        
                        <td class="aap-plan-cell">
                            <select class="aap-plan-select"
                                    data-subscriber-id="<?php echo (int) $subscriber->id; ?>"
                                    data-original="<?php echo esc_attr($current_plan); ?>">
                                <option value=""><?php esc_html_e('— No plan —', 'localnewsin-ask-a-pro'); ?></option>
                                <?php foreach ($plans as $plan_key => $plan) : ?>
                                    <option value="<?php echo esc_attr($plan_key); ?>" <?php selected($current_plan, $plan_key); ?>>
                                        <?php echo esc_html(ucfirst((string) $plan_key)) . ' — $' . number_format((float) $plan['price'], 0); ?>
                                    </option>
                                <?php endforeach; ?>
                            </select>
                            
                            <select class="aap-plan-mode" aria-label="<?php esc_attr_e('How to apply this plan change', 'localnewsin-ask-a-pro'); ?>">
                                <option value="stripe_sync" <?php disabled(!$has_stripe_sub); ?>>
                                    <?php esc_html_e('Sync to Stripe (real billing)', 'localnewsin-ask-a-pro'); ?>
                                </option>
                                <option value="comp" selected>
                                    <?php esc_html_e('Comp / no billing', 'localnewsin-ask-a-pro'); ?>
                                </option>
                            </select>
                            
                            <button type="button"
                                    class="button button-primary aap-plan-apply"
                                    data-subscriber-id="<?php echo (int) $subscriber->id; ?>"
                                    data-nonce="<?php echo esc_attr($plan_nonce); ?>"
                                    disabled>
                                <?php esc_html_e('Apply', 'localnewsin-ask-a-pro'); ?>
                            </button>
                        </td>
                        
                        <td>
                            <?php
                            $status_label = ucfirst($status);
                            $status_class = 'aap-pill aap-pill--' . sanitize_html_class($status, 'default');
                            ?>
                            <span class="<?php echo esc_attr($status_class); ?>"><?php echo esc_html($status_label); ?></span>
                        </td>
                        
                        <td>
                            <?php if ((float) ($subscriber->amount ?? 0) > 0) : ?>
                                $<?php echo number_format((float) $subscriber->amount, 2); ?><span class="aap-amount-suffix">/mo</span>
                            <?php else : ?>
                                <span class="aap-muted">—</span>
                            <?php endif; ?>
                        </td>
                        
                        <td>
                            <?php
                            if (!empty($subscriber->expires_at)) {
                                echo esc_html(date_i18n(get_option('date_format'), strtotime((string) $subscriber->expires_at)));
                            } else {
                                echo '<span class="aap-muted">—</span>';
                            }
                            ?>
                        </td>
                        
                        <td class="aap-col-stripe">
                            <?php if ($has_stripe_sub) : ?>
                                <code class="aap-id-code" title="<?php echo esc_attr((string) $subscriber->stripe_subscription_id); ?>">
                                    <?php echo esc_html(substr((string) $subscriber->stripe_subscription_id, 0, 14) . '…'); ?>
                                </code>
                                <?php if (!empty($subscriber->stripe_customer_id)) : ?>
                                    <br>
                                    <code class="aap-id-code aap-id-code--cus" title="<?php echo esc_attr((string) $subscriber->stripe_customer_id); ?>">
                                        <?php echo esc_html(substr((string) $subscriber->stripe_customer_id, 0, 14) . '…'); ?>
                                    </code>
                                <?php endif; ?>
                            <?php else : ?>
                                <span class="aap-muted">—</span>
                            <?php endif; ?>
                        </td>
                        
                        <td class="aap-actions-cell">
                            <?php if (!$user_deleted && !empty($subscriber->user_id)) : ?>
                                <a href="<?php echo esc_url(admin_url('user-edit.php?user_id=' . (int) $subscriber->user_id)); ?>"
                                   class="button button-small">
                                    <?php esc_html_e('User', 'localnewsin-ask-a-pro'); ?>
                                </a>
                            <?php endif; ?>
                            
                            <?php if ($has_stripe_sub && !$cancel_at_pe) : ?>
                                <button type="button"
                                        class="button button-small aap-cancel-stripe-btn"
                                        data-subscriber-id="<?php echo (int) $subscriber->id; ?>"
                                        data-nonce="<?php echo esc_attr($plan_nonce); ?>">
                                    <?php esc_html_e('Cancel in Stripe', 'localnewsin-ask-a-pro'); ?>
                                </button>
                            <?php endif; ?>
                            
                            <?php if ($user_deleted) : ?>
                                <button type="button"
                                        class="button button-small aap-delete-subscriber-btn"
                                        data-subscriber-id="<?php echo (int) $subscriber->id; ?>"
                                        data-nonce="<?php echo esc_attr($plan_nonce); ?>">
                                    <?php esc_html_e('Delete data', 'localnewsin-ask-a-pro'); ?>
                                </button>
                            <?php endif; ?>
                        </td>
                    </tr>
                <?php endforeach; ?>
            <?php endif; ?>
        </tbody>
    </table>
    
    <?php if ($total_pages > 1) :
        $pagination_links = paginate_links(array(
            'base'      => add_query_arg('paged', '%#%', add_query_arg($base_query_args, admin_url('admin.php'))),
            'format'    => '',
            'current'   => $paged,
            'total'     => $total_pages,
            'prev_text' => '&laquo;',
            'next_text' => '&raquo;',
            'type'      => 'plain',
        ));
    ?>
        <div class="tablenav bottom">
            <div class="tablenav-pages">
                <span class="displaying-num">
                    <?php
                    printf(
                        esc_html(
                            /* translators: %s: number of subscribers */
                            _n('%s subscriber', '%s subscribers', $total_items, 'localnewsin-ask-a-pro')
                        ),
                        number_format_i18n($total_items)
                    );
                    ?>
                </span>
                <span class="pagination-links"><?php echo $pagination_links; // already escaped by core ?></span>
            </div>
        </div>
    <?php endif; ?>
</div>
